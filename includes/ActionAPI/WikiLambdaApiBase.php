<?php

namespace MediaWiki\Extension\WikiLambda\ActionAPI;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiMain;
use MediaWiki\Api\ApiUsageException;
use MediaWiki\Extension\TestKitchen\Sdk\InstrumentManagerInterface;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\OrchestratorException;
use MediaWiki\Extension\WikiLambda\OrchestratorRequest;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZErrorFactory;
use MediaWiki\Extension\WikiLambda\ZObjects\ZError;
use MediaWiki\Extension\WikiLambda\ZObjects\ZFunctionCall;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Permissions\RateLimiter;
use MediaWiki\PoolCounter\PoolCounterWorkViaCallback;
use MediaWiki\Status\Status;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use stdClass;
use Wikimedia\RequestTimeout\TimeoutException;
use Wikimedia\Stats\StatsFactory;

/**
 * WikiLambda Base API util
 *
 * This abstract class extends the Wikimedia's ApiBase class
 * and provides specific additional methods.
 *
 * @stable to extend
 *
 * @ingroup API
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
abstract class WikiLambdaApiBase extends ApiBase implements LoggerAwareInterface {

	use WikiLambdaApiModeGuardTrait;

	protected LoggerInterface $logger;
	protected ?OrchestratorRequest $orchestrator;

	public const FUNCTIONCALL_POOL_COUNTER_TYPE = 'WikiLambdaFunctionCall';

	/** Header that FunctionCallHandler sets to show that the REST route made the inner call. */
	public const REST_REENTRY_HEADER = 'X-WikiLambda-Rest-Reentry';

	public const INSTRUMENT_NAME = 'WikiLambdaApi';
	public const SCHEMA_ID = '/analytics/mediawiki/product_metrics/wikilambda/api/2.0.0';

	/**
	 * Maximum number of objects and lists that containsCodeLiteral() looks at.
	 *
	 * A real function call is much smaller than this. If a request has more nodes,
	 * we stop the walk and report unsaved code, so that a very large request cannot
	 * hide code behind the limit.
	 */
	private const MAX_CODE_SCAN_NODES = 100000;

	/**
	 * @param ApiMain $mainModule
	 * @param string $moduleName
	 * @param StatsFactory $statsFactory
	 * @param string $modulePrefix
	 * @param ?RateLimiter $rateLimiter Null for the modules that do not run function calls
	 * @param ?InstrumentManagerInterface $instrumentManager Null if TestKitchen is not installed
	 */
	public function __construct(
		ApiMain $mainModule,
		string $moduleName,
		protected readonly StatsFactory $statsFactory,
		string $modulePrefix = '',
		private readonly ?RateLimiter $rateLimiter = null,
		protected readonly ?InstrumentManagerInterface $instrumentManager = null,
	) {
		parent::__construct( $mainModule, $moduleName, $modulePrefix );
	}

	protected function isPublicApi(): bool {
		return false;
	}

	/**
	 * @param ?OrchestratorRequest $orchestrator
	 */
	protected function setUp( ?OrchestratorRequest $orchestrator = null ): void {
		$this->setLogger( LoggerFactory::getInstance( 'WikiLambda' ) );
		$this->orchestrator = $orchestrator;
	}

	/**
	 * @inheritDoc
	 */
	public function execute() {
		$this->dieIfNotRepoMode();
		$this->run();
	}

	protected function run() {
		// Failure Level #3: Service is not implemented, die with error
		// (throws ApiUsageException)
		self::dieWithZError(
			ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
				[ 'You must implement your run() method when using WikiLambdaApiBase' ]
			),
			HttpStatus::NOT_IMPLEMENTED
		);
	}

	/**
	 * @param ZError $zerror The ZError object to return to the user
	 * @param int $code HTTP error code, defaulting to 400/Bad Request
	 * @throws ApiUsageException
	 */
	public static function dieWithZError( $zerror, $code = HttpStatus::BAD_REQUEST ): never {
		try {
			$errorData = $zerror->getErrorData();
		} catch ( ZErrorException ) {
			$errorData = [
				'zerror' => $zerror->getSerialized()
			];
		}

		// Copied from ApiBase in an ugly way, so that we can be static.
		throw ApiUsageException::newWithMessage(
			null,
			[ 'wikilambda-zerror', $zerror->getZErrorType() ],
			null,
			$errorData,
			$code
		);
	}

	/**
	 * Execute the Function Call passed as parameter.
	 *
	 * The following error handling contract enables the caller APIs to
	 * continue with more calls or exit early as needed:
	 *
	 * * If the orchestrator executes the function call successfully,
	 *   (even if the response contains an error)
	 *   it will return the resulting Response Envelope/Z22 object.
	 *
	 * * Failure Level #1: Request Failure.
	 *   If the orchestrator fails to execute this particular function
	 *   call, it will build and return a failure Response Envelope/Z22 object.
	 *
	 * * Failure Level #2: Temporary Service Failure.
	 *   If the orchestrator fails to execute the function call due to
	 *   service issues that might be temporary, such as:
	 *   * the concurrency limit was reached,
	 *   it will throw an exception so that the caller can decide how to handle it.
	 *
	 * * Failure Level #3: Execution Prohibited.
	 *   If the orchestrator fails to execute the function call due to
	 *   service issues that will make any call impossible, such as:
	 *   * the user doesn't have execute permission,
	 *   * the backend server is not reachable,
	 *   * the service is not implemented or disabled (e.g. client mode),
	 *   it will directly die with error.
	 *
	 * @param ZFunctionCall|stdClass $zObject - Function call, either canonical or normal form.
	 * @param array $flags - Array with the boolean flags 'validate', 'bypassCache' and 'isUnsavedCode'
	 * @param string $origin - Content of the X-WikiLambda-Request-Origin header; empty string if missing
	 * @param ?FunctionCallPayer $payer - Who the call is charged to; null for the requesting user
	 * @return array - Response from the orchestrator, with the keys 'result' and 'httpStatusCode'
	 * @throws ApiUsageException
	 */
	protected function executeFunctionCall( $zObject, $flags, $origin = '', ?FunctionCallPayer $payer = null ) {
		// Extract flags and set their default values
		$validate = (bool)( $flags[ 'validate' ] ?? true );
		$bypassCache = (bool)( $flags[ 'bypassCache' ] ?? false );
		$isUnsavedCode = (bool)( $flags[ 'isUnsavedCode' ] ?? false );
		$getFreshResult = (bool)( $flags[ 'getFreshResult' ] ?? false );

		$zObjectAsStdClass = ( $zObject instanceof ZFunctionCall ) ? $zObject->getSerialized() : $zObject;
		$zObjectAsString = json_encode( $zObjectAsStdClass );

		// Get user authority for rights
		$userAuthority = $this->getContext()->getAuthority();

		// Initial LOG: request and flags
		$this->getLogger()->debug( __METHOD__ . ' called', [
			'request' => $zObjectAsString,
			'validate' => $validate,
			'bypassCache' => $bypassCache,
			'getFreshResult' => $getFreshResult
		] );

		// 1. Check that input ZObject is a (normal or canonical) Z7/Function Call
		// Exit with failed response if zObject is:
		// * null, a string, not an object, doesn't have Z1K1 or Z1K1 is not Z7
		if ( !ZObjectUtils::isFunctionCall( $zObjectAsStdClass ) ) {
			$this->failWithTypeMismatch( $zObjectAsStdClass );
		}

		// 2. Check that the user has the appropriate permissions to run the function call
		// 2.a. User can execute functions from public or internal API
		$executionRight = $this->isPublicApi() ? 'wikifunctions-run' : 'wikilambda-execute';
		if ( !$userAuthority->isAllowed( $executionRight ) ) {
			$this->failWithPermissionDenied( $executionRight, $zObjectAsStdClass );
		}

		// 2.b. If user is trying to run unsaved code (a literal function with a literal implementation)
		// from the internal API, check for special right. From public API, always deny.
		// (T445539) Also always deny it to Abstract Wikipedia, whatever the account it calls as.
		// Every request that Abstract Wikipedia sends carries AW_FRAGMENT_ORIGIN_HEADER.
		if ( $isUnsavedCode && (
			$this->isPublicApi() ||
			$origin === OrchestratorRequest::AW_FRAGMENT_ORIGIN_HEADER ||
			!$userAuthority->isAllowed( 'wikilambda-execute-unsaved-code' )
		) ) {
			$this->failWithPermissionDenied( 'wikilambda-execute-unsaved-code', $zObjectAsStdClass );
		}

		// 2.c. User can bypass the cache if flag bypassCache is true
		if ( $bypassCache && !$userAuthority->isAllowed( 'wikilambda-bypass-cache' ) ) {
			$this->failWithPermissionDenied( 'wikilambda-bypass-cache', $zObjectAsStdClass );
		}

		// 2.d. User can request fresh result if flag getFreshResult is true
		$freshResultRight = 'wikilambda-request-fresh-result';
		// (T449755) Abstract Wikipedia checks its own fresh-result right and rate limit before it
		// signs a fresh request for a named reader, so such a request skips ours; the general
		// limits below still apply. It never signs one for a logged-out reader.
		$abstractCallerName = $payer?->abstractCallerName;
		$isAbstractFreshRequest = $getFreshResult && $abstractCallerName !== null;
		if ( $isAbstractFreshRequest && $abstractCallerName === '' ) {
			$this->failWithPermissionDenied( $freshResultRight, $zObjectAsStdClass );
		}
		if ( $getFreshResult && !$isAbstractFreshRequest && !$userAuthority->isAllowed( $freshResultRight ) ) {
			$this->failWithPermissionDenied( $freshResultRight, $zObjectAsStdClass );
		}

		// 2.e. User has remaining rate limit allowance, or this is a wrapped REST call
		$isRestReentry = $this->getMain()->isInternalMode()
			&& $this->getRequest()->getHeader( self::REST_REENTRY_HEADER ) !== false;

		// 2.e.1. Check rate limit for fresh result request; increment the counter
		// at this point, as we know that any call with getFreshResult flag will
		// reach the orchestrator.
		if (
			$getFreshResult &&
			!$isAbstractFreshRequest &&
			$this->rateLimiter->isLimitable( $freshResultRight ) &&
			$this->rateLimiter->limit( $this->getUser()->toRateLimitSubject(), $freshResultRight )
		) {
			$this->failWithRateLimited( $freshResultRight, $zObjectAsStdClass );
		}

		// 2.e.2. General execution rate limits:
		$payer ??= FunctionCallPayer::newFromUser( $this->getUser(), $executionRight );
		$limitAction = $payer->rateLimitAction;
		$limitSubject = $payer->rateLimitSubject;
		$limitCalls = !$isRestReentry && $this->rateLimiter->isLimitable( $limitAction );

		// Only a call that reaches the orchestrator costs us work, so check the allowance now
		// but charge it after we know that the cache did not serve the result. An increment of
		// 0 tells MW to check the limit without counting a hit.
		if ( $limitCalls && $this->rateLimiter->limit( $limitSubject, $limitAction, 0 ) ) {
			$this->failWithRateLimited( $executionRight, $zObjectAsStdClass );
		}

		// 3. Call OrchestratorRequest::orchestrate if there are not too many requests
		// being run at the same time by the same user.
		$queryArguments = [
			'zobject' => $zObjectAsStdClass,
			'doValidate' => $validate,
			'getFreshResult' => $getFreshResult
		];

		// Set when the orchestrator client runs:
		// - false if the PoolCounter refuses the request, or returns a cached result,
		// - true only if work was actually done, so that we can charge the rate limit.
		$wasEvaluated = false;

		try {
			$statsFactory = $this->statsFactory->withComponent( 'WikiLambda' );
			// (T405554) Capture the moment we start contending for a PoolCounter worker slot. The
			// existing 'mw_to_orchestrator_api_call_seconds' timer spans the whole handler, so both
			// the queue-wait and the orchestrator call are hidden inside it; record them separately
			// here so the SLO can tell true orchestrator latency (Envoy-bounded) from queue-wait.
			$poolAcquireStart = microtime( true );
			$response = $this->runOrchestratorWork(
				self::FUNCTIONCALL_POOL_COUNTER_TYPE,
				'apierror-wikilambda_function_call-concurrency-limit',
				function () use (
					$queryArguments, $bypassCache, $statsFactory, $poolAcquireStart, $origin, &$wasEvaluated
				) {
					// (T405554) Time spent waiting for a free worker slot ('observe' takes milliseconds).
					$statsFactory->getTiming( 'functioncall_pool_wait_seconds' )
						->observe( 1000 * ( microtime( true ) - $poolAcquireStart ) );

					// (T405554) Time only the orchestration round-trip (served from cache when hot),
					// excluding handler pre-processing and the queue-wait recorded above. Recorded in
					// a finally so a timed-out or failed call (e.g. the Envoy deadline, surfaced as an
					// OrchestratorException) is still measured -- those are the slow calls we care about.
					$orchestrateStart = microtime( true );
					try {
						// A throw leaves this set, because only an orchestrator call can fail here.
						$wasEvaluated = true;
						$response = $this->orchestrator->orchestrate( $queryArguments, $bypassCache, true, $origin );
						$wasEvaluated = !( $response['cached'] ?? false );
						return $response;
					} finally {
						$statsFactory->getTiming( 'orchestrator_call_seconds' )
							->observe( 1000 * ( microtime( true ) - $orchestrateStart ) );
					}
				},
				[ 'request' => $zObjectAsString, 'query' => $queryArguments ],
				$payer->poolKey
			);

			$responseOrigin = ( $response['cached'] ?? false ) ? 'cached' : 'evaluated';
			$responseCachedEntities = json_encode( $response['cachedEntities'] ?? [] );

			$this->getLogger()->debug(
				__METHOD__ . ' executed successfully',
				[
					'request' => $zObjectAsString,
					'query' => $queryArguments,
					'response' => $response['result'],
					'response.origin' => $responseOrigin,
					'response.cachedEntities' => $responseCachedEntities
				]
			);

			// 4. Everything went well: return the raw orchestrator response
			// (an array with 'result' and 'httpStatusCode' keys) so that the caller
			// does whatever they need (e.g. ApiPerformTest will convert it to a
			// response envelope object, while ApiFunctionCall will just track the
			// http status and return the result string without validating it)
			return $response;
		} finally {
			// Charge the allowance for an orchestrator call, whatever its outcome. A failed call
			// still costs the service, but a cached result and a request that the PoolCounter
			// refused cost nothing, and $wasEvaluated stays false for both.
			if ( $limitCalls && $wasEvaluated ) {
				$this->rateLimiter->limit( $limitSubject, $limitAction, 1 );
			}
		}
	}

	/**
	 * Make a request to the orchestrator, while the PoolCounter limits how many each user can run at once.
	 *
	 * Failure Levels #2 and #3 of executeFunctionCall() end the request with an error: too many
	 * requests at once, an orchestrator that we cannot reach, or a request that timed out.
	 *
	 * @param string $poolCounterType
	 * @param string $concurrencyErrorKey Message key of the error for too many requests at once
	 * @param callable $doWork Makes the request to the orchestrator
	 * @param array $logContext Extra context for the log messages
	 * @param ?string $poolKey PoolCounter key; null for the name of the requesting user
	 * @return mixed The return value of $doWork
	 * @throws ApiUsageException
	 */
	protected function runOrchestratorWork(
		string $poolCounterType,
		string $concurrencyErrorKey,
		callable $doWork,
		array $logContext = [],
		?string $poolKey = null
	): mixed {
		$userName = $poolKey ?? $this->getUser()->getName();
		$method = __METHOD__;
		$work = new PoolCounterWorkViaCallback( $poolCounterType, $userName, [
			'doWork' => function () use ( $doWork, $method, $logContext ) {
				$this->getLogger()->debug(
					'{method} running {caller} request',
					[ 'method' => $method, 'caller' => static::class ] + $logContext
				);
				return $doWork();
			},
			// Failure Level #2: Execution is temporarily forbidden due to too many requests
			// at once. Throw an exception so that the caller API can handle it as needed.
			// E.g. FunctionCall might want to die with error, while PerformTest will
			// return normally with all those tests that could be run before.
			'error' => function ( Status $status ) use (
				$concurrencyErrorKey, $userName, $method, $logContext
			): never {
				$this->getLogger()->info(
					'{method} rejected {caller} request due to too many requests from source "{user}"',
					[ 'method' => $method, 'caller' => static::class, 'user' => $userName ] + $logContext
				);
				$this->dieWithError( [ $concurrencyErrorKey ], null, null, HttpStatus::TOO_MANY_REQUESTS );
			}
		] );

		try {
			return $work->execute();
		} catch ( OrchestratorException $exception ) {
			// OrchestratorException can contain:
			// * ConnectException: thrown when networking error
			// * TooManyRedirectsException: in case of too many redirects are followed.
			// See: https://docs.guzzlephp.org/en/stable/quickstart.html#exceptions
			$this->getLogger()->error(
				__METHOD__ . ' failed to execute. {reason}: {exception}',
				[ 'reason' => $exception->getPrevious()->getMessage(), 'exception' => $exception ] + $logContext
			);

			// One ZError to rule them all: Connection Failure
			$zError = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_CONNECTION_FAILURE,
				[ 'host' => $this->orchestrator->getHost() ]
			);
			self::dieWithZError( $zError, HttpStatus::SERVICE_UNAVAILABLE );

		} catch ( TimeoutException $exception ) {
			// An exception generated by the RequestTimeout library.
			// See: https://doc.wikimedia.org/mediawiki-libs-RequestTimeout/master/

			// Failure Level #3: This request timed out, fully end the request
			// (throws ApiUsageException)
			$this->getLogger()->warning(
				__METHOD__ . ' failed to execute with a TimeoutException: {exception}',
				[ 'exception' => $exception ] + $logContext
			);

			$this->dieWithError(
				[ "timeouterror-text", $exception->getLimit() ],
				null, null, HttpStatus::SERVICE_UNAVAILABLE
			);
		}
	}

	/** @inheritDoc */
	public function setLogger( LoggerInterface $logger ): void {
		$this->logger = $logger;
	}

	public function getLogger(): LoggerInterface {
		return $this->logger;
	}

	/**
	 * Constructs and submits a metrics event representing this call.
	 *
	 * @param int $httpStatus
	 * @param string|null $function
	 * @param float $start
	 * @return void
	 */
	protected function submitFunctionCallEvent( $httpStatus, $function, $start ): void {
		$duration = 1000 * ( microtime( true ) - $start );

		// Module name: wikilambda_function_call | wikilambda_run | wikilambda_perform_test
		$action = $this->getModuleName();

		$eventData = [
			'http' => [ 'status_code' => $httpStatus ],
			'total_time_ms' => $duration,
		];
		if ( $function !== null ) {
			$eventData['function'] = $function;
		}

		// This is our submission to the Analytics / metrics system (private data stream);
		// if TestKitchen isn't enabled, this will be a no-op.
		$this->submitMetricsEvent( $action, $eventData );

		// (T390548) This is our submission to the Prometheus / SLO system (public data stream).
		// Note: There is already a metric stream provided out-of-the-box from us being part of the Action API,
		// mediawiki_api_executeTiming_seconds{module="wikilambda_function_call",…}, but that does not include
		// the HTTP status code, so we have to track our own.
		$this->statsFactory->withComponent( 'WikiLambda' )
			// Will end up as 'mediawiki.WikiLambda.mw_to_orchestrator_api_call_seconds{status=…}'
			->getTiming( 'mw_to_orchestrator_api_call_seconds' )
			// Note: We intentionally don't log the function here, for cardinality reasons
			->setLabel( 'status', (string)$httpStatus )
			// The "observe" method takes milliseconds.
			->observe( $duration );
	}

	/**
	 * @param string $action An arbitrary string describing what's being recorded
	 * @param array $eventData Key-value pairs stating various characteristics of the action;
	 *  these must conform to the specified schema.
	 * @return void
	 */
	protected function submitMetricsEvent( $action, $eventData ): void {
		// TestKitchen is not installed, so there is nowhere to send this
		if ( $this->instrumentManager === null ) {
			return;
		}

		$instrument = $this->instrumentManager->getInstrument( self::INSTRUMENT_NAME );
		$instrument->setSchema( self::SCHEMA_ID );
		$instrument->send( $action, $eventData );
	}

	/**
	 * Determines whether the input function call might execute unsaved code.
	 *
	 * The first test looks for the property that matters: does the request hold a
	 * literal code object, at any depth? Code is unsaved code whatever calls it. It
	 * can sit in the implementation list of the function called, below a Run
	 * Abstract Fragment/Z825 composition, or in the value of an argument.
	 *
	 * That last shape needs no literal function of its own. A saved higher-order
	 * function, e.g. Map Function/Z873, Filter Function/Z872 or Reduce
	 * Function/Z876, takes a function as an argument and applies it. A reference in
	 * Z7K1 therefore tells us nothing about what the request will run, which is why
	 * we look at the whole request and not only at the function called.
	 *
	 * The second test is structural, and it is wider than code: if the function
	 * called (Z7K1) is a literal, and one of its implementations is a literal too,
	 * we refuse the request even when it holds no code. There is one exception, an
	 * implementation of the Run Abstract Fragment/Z825 function. Abstract Wikipedia
	 * renders its fragments with such an implementation, anonymously or as an account
	 * without the right to run unsaved code, so we must let it through. The code test
	 * above makes sure that the fragment itself carries no code, and
	 * executeFunctionCall() refuses code from Abstract Wikipedia whatever the account
	 * it calls as. (T445539)
	 *
	 * @param stdClass $functionCall
	 * @return bool
	 */
	protected function hasUnsavedCode( $functionCall ): bool {
		// If the request holds code anywhere, danger! mark as unsaved code. This
		// covers code below a Z825/Run Abstract Fragment composition, which the
		// implementation loop below permits, and code in an argument value, which
		// the loop never looks at.
		if ( self::containsCodeLiteral( $functionCall ) ) {
			return true;
		}

		// If function is not an object, no danger; exit early
		if (
			!property_exists( $functionCall, ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION ) ||
			!is_object( $functionCall->{ ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION } )
		) {
			return false;
		}

		$function = $functionCall->{ ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION };

		// If function has no implementations, no danger; exit early
		if (
			!property_exists( $function, ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS ) ||
			count( $function->{ ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS } ) <= 1
		) {
			return false;
		}

		$implementations = $function->{ ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS };

		// We loop through all implementations for a chance of unsaved code;
		// the orchestrator will try them in order, and if it finds a non valid
		// implementation, it will continue with the next, making it possible to
		// bypass this security check if we only checked for the first.
		foreach ( array_slice( $implementations, 1 ) as $implementation ) {
			// If implementation is a zid, no danger; continue
			if ( !is_object( $implementation ) ) {
				continue;
			}

			// If implementation is a literal, danger! mark as unsaved code, except
			// when implementing Run Abstract Fragment/Z825 function. Such a literal
			// can only be a composition here, because containsCodeLiteral() above
			// already refused the request if it held any code.
			if (
				property_exists( $implementation, ZTypeRegistry::Z_IMPLEMENTATION_FUNCTION ) &&
				$implementation->{ ZTypeRegistry::Z_IMPLEMENTATION_FUNCTION } !== ZTypeRegistry::Z_RUN_ABSTRACT_FRAGMENT
			) {
				return true;
			}
		}

		// All checks passed, no danger
		return false;
	}

	/**
	 * Tells whether the given value holds a literal code object at any depth.
	 *
	 * A value holds code when it has:
	 * * an object of the type Code/Z16, or
	 * * an implementation with a code key/Z14K3.
	 *
	 * The callers canonicalize the request before this method sees it, so a type
	 * here is a string, and not a Reference/Z9 object.
	 *
	 * The walk keeps its own stack, and it stops at the first code object it finds.
	 * If the value has more nodes than MAX_CODE_SCAN_NODES, the walk stops and
	 * returns true, because we cannot show that the request holds no code.
	 *
	 * @param mixed $value Decoded and canonicalized JSON value
	 * @return bool
	 */
	private static function containsCodeLiteral( $value ): bool {
		$stack = ( is_object( $value ) || is_array( $value ) ) ? [ $value ] : [];
		$nodes = 0;

		while ( $stack ) {
			// Fail closed if the request is too big to walk
			if ( ++$nodes > self::MAX_CODE_SCAN_NODES ) {
				return true;
			}

			$current = array_pop( $stack );

			if ( is_array( $current ) ) {
				$children = $current;
			} else {
				// An implementation that gives code, e.g. below a Z825 composition
				if ( property_exists( $current, ZTypeRegistry::Z_IMPLEMENTATION_CODE ) ) {
					return true;
				}

				// A literal code object, wherever it sits in the request
				if (
					property_exists( $current, ZTypeRegistry::Z_OBJECT_TYPE ) &&
					$current->{ ZTypeRegistry::Z_OBJECT_TYPE } === ZTypeRegistry::Z_CODE
				) {
					return true;
				}

				$children = get_object_vars( $current );
			}

			// Only objects and lists can hold code, so we do not walk into strings
			foreach ( $children as $child ) {
				if ( is_object( $child ) || is_array( $child ) ) {
					$stack[] = $child;
				}
			}
		}

		return false;
	}

	/**
	 * @param stdClass $zobject
	 * @throws ApiUsageException
	 */
	protected function failWithTypeMismatch( $zobject ): never {
		// Failure Level #1: Bad Request, return Z22/Response Envalope with error
		$this->getLogger()->info(
			__METHOD__ . ' prevented from executing request "{request}" for user "{user}", not a valid Z7',
			[
				'request' => json_encode( $zobject ),
				'user' => $this->getUser()->getName(),
			]
		);

		$zError = ZErrorFactory::createZErrorInstance(
			ZErrorTypeRegistry::Z_ERROR_OBJECT_TYPE_MISMATCH,
			[
				'expected' => ZTypeRegistry::Z_FUNCTIONCALL,
				'actual' => $zobject
			]
		);
		self::dieWithZError( $zError, HttpStatus::BAD_REQUEST );
	}

	/**
	 * @param string $right
	 * @param stdClass $zobject
	 * @throws ApiUsageException
	 */
	protected function failWithPermissionDenied( $right, $zobject ): never {
		$action = $this->msg( "action-$right" )->text();

		// Failure Level #3: Execution is forbidden, die with error
		$this->getLogger()->info(
			__METHOD__ . ' prevented from executing, user "{user}" is not allowed to {action}',
			[
				'request' => $zobject,
				'right' => $right,
				'action' => $action,
				'user' => $this->getUser()->getName(),
			]
		);

		$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_RUN, [] );
		self::dieWithZError( $zError, HttpStatus::FORBIDDEN );
	}

	/**
	 * @param string $right
	 * @param stdClass $zobject
	 * @throws ApiUsageException
	 */
	protected function failWithRateLimited( $right, $zobject ): never {
		// Failure Level #2: Execution is temporarily forbidden due to rate limit
		$this->getLogger()->info(
			__METHOD__ . ' prevented from executing, user "{user}" is over the rate limit to {right}',
			[
				'request' => $zobject,
				'right' => $right,
				'user' => $this->getUser()->getName(),
			]
		);

		$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_RUN, [] );
		self::dieWithZError( $zError, HttpStatus::TOO_MANY_REQUESTS );
	}
}
