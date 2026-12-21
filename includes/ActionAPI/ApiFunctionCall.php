<?php
/**
 * WikiLambda function call API
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ActionAPI;

use JsonException;
use MediaWiki\Api\ApiMain;
use MediaWiki\Api\ApiUsageException;
use MediaWiki\Auth\AuthManager;
use MediaWiki\Extension\TestKitchen\Sdk\InstrumentManagerInterface;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiCaller;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\OrchestratorRequest;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZErrorFactory;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Permissions\RateLimiter;
use MediaWiki\Permissions\RateLimitSubject;
use MediaWiki\User\CentralId\CentralIdLookup;
use MediaWiki\User\User;
use MediaWiki\User\UserFactory;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\Stats\StatsFactory;
use Wikimedia\Telemetry\SpanInterface;
use Wikimedia\Telemetry\TracerInterface;
use Wikimedia\Timestamp\ConvertibleTimestamp;

class ApiFunctionCall extends WikiLambdaApiBase {

	/** Rate limit action for the calls that Abstract Wikipedia makes for logged-out readers */
	public const ABSTRACT_ANON_RATE_LIMIT_ACTION = 'wikilambda-execute-abstract-anon';

	public function __construct(
		ApiMain $mainModule,
		string $moduleName,
		StatsFactory $statsFactory,
		private readonly TracerInterface $tracer,
		OrchestratorRequest $orchestrator,
		RateLimiter $rateLimiter,
		private readonly UserFactory $userFactory,
		private readonly AuthManager $authManager,
		private readonly CentralIdLookup $centralIdLookup,
		?InstrumentManagerInterface $instrumentManager = null,
	) {
		parent::__construct(
			$mainModule,
			$moduleName,
			$statsFactory,
			'wikilambda_function_call_',
			$rateLimiter,
			$instrumentManager
		);

		$this->setUp( $orchestrator );
	}

	/**
	 * @inheritDoc
	 */
	protected function run() {
		$start = microtime( true );

		// Get input parameters
		$params = $this->extractRequestParams();
		$zObjectString = $params[ 'zobject' ];

		// (T432869) Get origin from header, which can be
		// * aw-fragment: set by AbstractWikiRequest before requesting an AW fragment render
		// * wp-fragment: set by WikifunctionsClientRequestJob, and propagated through the
		//   RESTAPI FunctionCallHandler, before requesting the execution of an embedded
		//   function call with the parser function {{#function:Z*}}
		$origin = $this->getRequest()->getHeader( 'X-WikiLambda-Request-Origin' );
		$origin = is_string( $origin ) ? $origin : '';

		// Initialize output
		$pageResult = $this->getResult();

		// Initialize span
		$span = $this->tracer->createSpan( 'WikiLambda ApiFunctionCall' )
			->setSpanKind( SpanInterface::SPAN_KIND_CLIENT )
			->start();
		$span->activate();

		// 1. JSON decode input zobject and die with ZError if invalid syntax
		try {
			$zObjectAsStdClass = json_decode( $zObjectString, false, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			// (T389702) If the JSON is invalid, we return a 400 error rather than have PHP die
			$this->submitFunctionCallEvent( HttpStatus::BAD_REQUEST, null, $start );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_INVALID_SYNTAX, [
				'message' => $e->getMessage(),
				'input' => $zObjectString
			] );
			$span
				->setSpanStatus( SpanInterface::SPAN_STATUS_ERROR )
				->setAttributes( [ 'error.message' => $e->getMessage() ] )
				->end();
			WikiLambdaApiBase::dieWithZError( $zError, HttpStatus::BAD_REQUEST );
		}

		// Cautionary canonicalization
		$zObjectAsStdClass = ZObjectUtils::canonicalize( $zObjectAsStdClass );

		// Initialize flags:
		$flags = [
			'validate' => true,
			'isUnsavedCode' => false,
			// Get bypassCache boolean flag if set to any truthy value, false otherwise
			'bypassCache' => filter_var( $params[ 'bypass-cache' ], FILTER_VALIDATE_BOOLEAN ),
			// Get getFreshResult boolean flag if set to any truthy value, false otherwise
			'getFreshResult' => filter_var( $params[ 'fresh-result' ], FILTER_VALIDATE_BOOLEAN )
		];

		// Get function zid for logging
		$function = ZObjectUtils::getFunctionZidOrNull( $zObjectAsStdClass );
		if ( !ZObjectUtils::isValidZObjectReference( (string)$function ) ) {
			$function = 'No valid ZID';
			$this->getLogger()->info(
				__METHOD__ . ' unable to find a ZID for the function called',
				[
					'zobject' => $zObjectString
				]
			);
		}

		// Arbitrary implementation calls need more than wikilambda-execute;
		// require wikilambda-execute-unsaved-code, so that it can be independently
		// activated/deactivated (to run an arbitrary implementation, you have to
		// pass a custom function with the raw implementation rather than a ZID string.)
		if ( $this->hasUnsavedCode( $zObjectAsStdClass ) ) {
			$flags[ 'isUnsavedCode' ] = true;
		}

		try {
			$response = $this->executeFunctionCall(
				$zObjectAsStdClass, $flags, $origin, $this->getAbstractCallerPayer( $params )
			);

			$result = [
				'success' => true,
				'data' => $response['result'],
				'orchestratorHttpStatusCode' => $response['httpStatusCode']
			];

			// Get the Http status code returned by the orchestrator, and:
			// * For 2xx or 4xx, log it as a successful request
			// * For 5xx (server errors), log it as a failed request
			$httpStatusCode = $response['httpStatusCode'];
			if ( $httpStatusCode < HttpStatus::INTERNAL_SERVER_ERROR ) {
				$span->setSpanStatus( SpanInterface::SPAN_STATUS_OK );
			} else {
				$result['success'] = false;
				$span
					->setSpanStatus( SpanInterface::SPAN_STATUS_ERROR )
					->setAttributes( [
						'response.status_code' => $httpStatusCode,
						'exception.message' => $response['result']
					] );
			}

			$pageResult->addValue( [], $this->getModuleName(), $result );
			$this->submitFunctionCallEvent( $httpStatusCode, $function, $start );

		} catch ( ApiUsageException $e ) {
			// Whenever executeFunctionCall dies with error, we intercept it so that:
			// * we submit a function call metrics event,
			// * we rethrow the error
			// * finally we end the span
			$errorCode = $e->getCode();
			$httpStatusCode = ( is_int( $errorCode ) && $errorCode >= 100 && $errorCode < 600 ) ?
				$errorCode : HttpStatus::BAD_REQUEST;
			$this->submitFunctionCallEvent( $httpStatusCode, $function, $start );
			throw $e;

		} catch ( \Throwable $e ) {
			// Whatever we catch here is an unexpected system error:
			// * we log accordingly as error
			// * we rethrow the error
			// * finally we end the span
			$this->getLogger()->error(
				__METHOD__ . ' caused an unexpected system failure',
				[
					'zobject' => $zObjectString,
					'exception' => $e
				]
			);
			throw $e;

		} finally {
			// End the span
			$span->end();
		}
	}

	/**
	 * Get the payer for a call that Abstract Wikipedia makes for one of its readers (T449037).
	 *
	 * Abstract Wikipedia sends the name of the reader, whether it considers the reader a newbie,
	 * and a signature of these and the call with the shared secret. A logged-out reader or a
	 * temporary account has no name.
	 *
	 * A reader with a global account but no local one here gets a local account.
	 *
	 * The call keeps the rights of the requester; only its rate limit and PoolCounter key change.
	 *
	 * Core marks the RateLimitSubject constructor as internal, but it is the only way to leave
	 * out the IP of the job runner.
	 *
	 * @param array $params
	 * @return ?FunctionCallPayer Null if the request has no signature, or this wiki expects none
	 * @throws ApiUsageException if the signature is wrong or too old
	 */
	private function getAbstractCallerPayer( array $params ): ?FunctionCallPayer {
		$secret = $this->getConfig()->get( 'WikiLambdaAbstractCallerSecret' );
		$givenSignature = $params[ 'aw-signature' ];
		if ( $secret === null || $givenSignature === null ) {
			return null;
		}

		$outcomeCounter = $this->statsFactory->withComponent( 'WikiLambda' )
			->getCounter( 'abstract_caller_calls_total' );

		$signatureAge = abs( ConvertibleTimestamp::time() - $params[ 'aw-timestamp' ] );
		if ( $signatureAge > AbstractWikiCaller::SIGNATURE_MAX_AGE ) {
			$outcomeCounter->setLabel( 'outcome', 'expired' )->increment();
			$this->getLogger()->warning(
				__METHOD__ . ' refused a request with an Abstract Wikipedia signature that is {age} seconds old',
				[ 'age' => $signatureAge ]
			);
			$this->dieWithError( [ 'apierror-wikilambda_function_call-bad-abstract-signature' ], null, null,
				HttpStatus::FORBIDDEN );
		}
		$expectedSignature = AbstractWikiCaller::makeSignature(
			$secret, $params[ 'aw-timestamp' ], $params[ 'aw-caller' ], $params[ 'aw-caller-newbie' ],
			$params[ 'fresh-result' ], $params[ 'zobject' ]
		);
		if ( !hash_equals( $expectedSignature, $givenSignature ) ) {
			$outcomeCounter->setLabel( 'outcome', 'refused' )->increment();
			$this->getLogger()->warning( __METHOD__ . ' refused a request with a wrong Abstract Wikipedia signature' );
			$this->dieWithError( [ 'apierror-wikilambda_function_call-bad-abstract-signature' ], null, null,
				HttpStatus::FORBIDDEN );
		}

		$callerUser = $params[ 'aw-caller' ] === '' ? null : $this->userFactory->newFromName( $params[ 'aw-caller' ] );
		$isCreated = $callerUser && !$callerUser->isRegistered() && $this->autoCreateCaller( $callerUser );
		if ( $callerUser && $callerUser->isNamed() ) {
			$outcomeCounter->setLabel( 'outcome', $isCreated ? 'caller-created' : 'caller' )->increment();
			// Abstract Wikipedia decides who is a newbie.
			$rateLimitSubject = new RateLimitSubject( $callerUser, null, [
				RateLimitSubject::NEWBIE => $params[ 'aw-caller-newbie' ],
			] );
			return new FunctionCallPayer(
				$callerUser->getName(), $rateLimitSubject, 'wikilambda-execute', $callerUser->getName()
			);
		}

		// A logged-out caller, or one with no local account here: all such calls share one rate limit.
		// Keep the IP of the Abstract Wikipedia server that sends the call as the PoolCounter key,
		// because one shared key gives all of them one slot.
		$outcomeCounter->setLabel( 'outcome', $callerUser ? 'caller-without-account' : 'logged-out' )->increment();
		$rateLimitSubject = new RateLimitSubject( $this->getUser(), null, [ RateLimitSubject::NEWBIE => true ] );
		return new FunctionCallPayer(
			$this->getUser()->getName(), $rateLimitSubject, self::ABSTRACT_ANON_RATE_LIMIT_ACTION,
			$callerUser && !$callerUser->isTemp() ? $params[ 'aw-caller' ] : ''
		);
	}

	/**
	 * Create the local account of a caller from Abstract Wikipedia, so that their own limits apply.
	 *
	 * Only a caller with a global account gets one. If the creation fails, the call counts as
	 * logged out.
	 *
	 * @param User $callerUser Updated in place if the account is created
	 * @return bool Whether the account was created
	 */
	private function autoCreateCaller( User $callerUser ): bool {
		if ( $callerUser->isTemp() ||
			!$this->centralIdLookup->centralIdFromName( $callerUser->getName(), CentralIdLookup::AUDIENCE_RAW )
		) {
			return false;
		}

		$status = $this->authManager->autoCreateUser(
			$callerUser,
			AuthManager::AUTOCREATE_SOURCE_SESSION,
			/* login= */ false
		);
		if ( !$status->isGood() ) {
			$this->getLogger()->info( __METHOD__ . ' could not create the account of "{user}": {status}', [
				'user' => $callerUser->getName(),
				'status' => (string)$status,
			] );
		}
		return $callerUser->isRegistered();
	}

	/**
	 * @inheritDoc
	 * @codeCoverageIgnore
	 */
	protected function getAllowedParams(): array {
		return [
			'zobject' => [
				ParamValidator::PARAM_TYPE => 'text',
				ParamValidator::PARAM_REQUIRED => true,
			],
			'bypass-cache' => [
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_REQUIRED => false,
				ParamValidator::PARAM_DEFAULT => false
			],
			'fresh-result' => [
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_REQUIRED => false,
				ParamValidator::PARAM_DEFAULT => false
			],
			'aw-signature' => [
				ParamValidator::PARAM_TYPE => 'string',
				// A captured signature can be sent again until it expires.
				ParamValidator::PARAM_SENSITIVE => true,
			],
			'aw-timestamp' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'aw-caller' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
				// These can come from regular page reads.
				ParamValidator::PARAM_SENSITIVE => true,
			],
			'aw-caller-newbie' => [
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_DEFAULT => false,
			],
		];
	}

	/**
	 * Reads file contents from test data directory as JSON array.
	 * @param string $fileName
	 * @return array file contents (JSON-decoded)
	 * @codeCoverageIgnore
	 */
	private function readTestFileAsArray( $fileName ): array {
		return json_decode( ZObjectUtils::readTestFile( $fileName ), true );
	}

	/**
	 * Generates URL-encoded example function call exercising user-defined validation function.
	 * This function call produces a validation error. Replace
	 * Z1000000K1: 'a' with Z1000000K1: 'A' in order to see successful validation.
	 * @return string URL-encoded Function Call
	 * @codeCoverageIgnore
	 */
	private function createUserDefinedValidationExample(): string {
		$ZMillionOuter = $this->readTestFileAsArray( 'user-defined-validation-type.json' );
		$ZMillionInner = $this->readTestFileAsArray( 'user-defined-validation-type.json' );
		$validationZ7 = $this->readTestFileAsArray( 'example-user-defined-validation.json' );
		$ZMillionOuter["Z4K3"]["Z8K1"][1]["Z17K1"] = $ZMillionInner;
		$validationZ7["Z801K1"]["Z1K1"] = $ZMillionOuter;
		return urlencode( json_encode( $validationZ7 ) );
	}

	/**
	 * Generates URL-encoded example function call exercising curry function.
	 * @return string URL-encoded Function Call
	 * @codeCoverageIgnore
	 */
	private function createCurryExample(): string {
		$curryImplementation = $this->readTestFileAsArray( 'curry-implementation-Z409.json' );
		$curryFunction = $this->readTestFileAsArray( 'curry-Z408.json' );
		$curryFunction["Z8K4"][1] = $curryImplementation;
		$curryFunctionCall = $this->readTestFileAsArray( 'curry-call-Z410.json' );
		$curryFunctionCall["Z8K4"][1]["Z14K2"]["Z7K1"]["Z7K1"] = $curryFunction;
		$andFunction = $this->readTestFileAsArray( 'and-Z407.json' );
		$curry = [
			"Z1K1" => "Z7",
			"Z7K1" => $curryFunctionCall,
			"Z410K1" => $andFunction,
			"Z410K2" => [
				"Z1K1" => "Z40",
				"Z40K1" => "Z41"
			],
			"Z410K3" => [
				"Z1K1" => "Z40",
				"Z40K1" => "Z41"
			]
		];
		return urlencode( json_encode( $curry ) );
	}

	/**
	 * Generates URL-encoded example function call from JSON file contents.
	 * @param string $fileName
	 * @return string URL-encoded contents
	 * @codeCoverageIgnore
	 */
	private function createExample( $fileName ): string {
		return urlencode( ZObjectUtils::readTestFile( $fileName ) );
	}

	/**
	 * @inheritDoc
	 * @codeCoverageIgnore
	 */
	protected function getExamplesMessages() {
		return [
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'Z902_false.json' )
				=> 'apihelp-wikilambda_function_call-example-if',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'evaluated-js.json' )
				=> 'apihelp-wikilambda_function_call-example-native-js-code',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'evaluated-python.json' )
				=> 'apihelp-wikilambda_function_call-example-native-python-code',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-composition.json' )
				=> 'apihelp-wikilambda_function_call-example-composition',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-notempty.json' )
				=> 'apihelp-wikilambda_function_call-example-notempty',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-map.json' )
				=> 'apihelp-wikilambda_function_call-example-map',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-apply.json' )
				=> 'apihelp-wikilambda_function_call-example-apply',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-generic-list.json' )
				=> 'apihelp-wikilambda_function_call-example-generic-list',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-generic-pair.json' )
				=> 'apihelp-wikilambda_function_call-example-generic-pair',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-generic-map.json' )
				=> 'apihelp-wikilambda_function_call-example-generic-map',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-user-defined-python.json' )
				=> 'apihelp-wikilambda_function_call-example-user-defined-python',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-user-defined-javascript.json' )
				=> 'apihelp-wikilambda_function_call-example-user-defined-javascript',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createUserDefinedValidationExample()
				=> 'apihelp-wikilambda_function_call-example-user-defined-validation',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-user-defined-generic-type.json' )
				=> 'apihelp-wikilambda_function_call-example-user-defined-generic-type',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createCurryExample()
				=> 'apihelp-wikilambda_function_call-example-curry',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-socket.json' )
				=> 'apihelp-wikilambda_function_call-example-socket',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-timeout.json' )
				=> 'apihelp-wikilambda_function_call-example-timeout',
			'action=wikilambda_function_call&wikilambda_function_call_zobject='
				. $this->createExample( 'example-orchestrator-timeout.json' )
				=> 'apihelp-wikilambda_function_call-example-orchestrator-timeout',
		];
	}

	/**
	 * Mark as internal. This isn't meant to be user-facing, and can change at any time.
	 * @return bool
	 */
	public function isInternal() {
		return true;
	}
}
