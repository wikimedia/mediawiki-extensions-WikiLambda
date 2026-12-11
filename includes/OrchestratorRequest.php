<?php
/**
 * WikiLambda Orchestrator Interface base class
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TooManyRedirectsException;
use JsonException;
use MediaWiki\Extension\WikiLambda\Cache\MemcachedWrapper;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZObjects\ZBoolean;
use MediaWiki\Extension\WikiLambda\ZObjects\ZError;
use MediaWiki\Extension\WikiLambda\ZObjects\ZObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZReference;
use MediaWiki\Extension\WikiLambda\ZObjects\ZResponseEnvelope;
use MediaWiki\Extension\WikiLambda\ZObjects\ZString;
use MediaWiki\Json\FormatJson;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Utils\GitInfo;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use stdClass;
use Wikimedia\RequestTimeout\TimeoutException;
use Wikimedia\Telemetry\TracerInterface;
use Wikimedia\Timestamp\ConvertibleTimestamp;
use Wikimedia\Timestamp\TimestampFormat as TS;

class OrchestratorRequest {

	protected string $userAgentString;
	protected MemcachedWrapper $objectCache;
	protected LoggerInterface $logger;

	public const AW_FRAGMENT_ORIGIN_HEADER = 'aw-fragment';
	public const WF_CLIENT_ORIGIN_HEADER = 'wf-client';
	public const FUNCTIONCALL_CACHE_KEY_PREFIX = 'WikiLambdaFunctionCall';
	/** Change this to stop reading all earlier entries. */
	public const FUNCTIONCALL_CACHE_KEY_VERSION = 'v2';

	/**
	 * The specialised request interface to control all network access to the function-orchestrator.
	 *
	 * @param TracerInterface $tracer Telemetry tracer used to propagate the trace context
	 * @param Client $guzzleClient GuzzleHttp Client used for requests
	 * @param NlgFunctionDispatcher $nlgFunctionDispatcher
	 */
	public function __construct(
		protected readonly TracerInterface $tracer,
		protected readonly Client $guzzleClient,
		protected readonly NlgFunctionDispatcher $nlgFunctionDispatcher
	) {
		// We generate a user agent string for better traceability of requests
		$this->userAgentString = 'wikifunctions-request/' . MW_VERSION;
		$gitInfo = new GitInfo( MW_INSTALL_PATH . '/extensions/WikiLambda' );
		$gitHash = $gitInfo->getHeadSHA1();
		if ( $gitHash !== false ) {
			$this->userAgentString .= '-WL' . substr( $gitHash, 0, 8 );
		}

		// Non-injected items
		$this->objectCache = WikiLambdaServices::getMemcachedWrapper();

		// Use a separate channel for the orchestrator. This class writes a message for each
		// call, and those messages can hide the other messages on the WikiLambda channel.
		$this->logger = LoggerFactory::getInstance( 'WikiLambdaOrchestrator' );
	}

	/**
	 * Returns the orchestrator host
	 *
	 * @return string
	 */
	public function getHost(): string {
		return $this->guzzleClient->getConfig( 'base_uri' );
	}

	/**
	 * Returns the evaluated result for a given function call.
	 *
	 * First checks whether the value is cached. If miss, it requests the
	 * evaluation to the backend services. When the new value returns, it
	 * sets it in the cache.
	 *
	 * The following flags alter the cache-related behavior:
	 * * If bypassCache is true, sends the request directly to the orchestrator and
	 *   does not update the cached value.
	 * * If evaluateOnMis is false, after a cache miss it returns false, rather than
	 *   triggering a call
	 *
	 * @param array $query
	 * @param bool $bypassCache - Whether to bypass the MediaWiki-side function call cache; this is
	 *   only to be used for special circumstances, as it's potentially expensive.
	 * @param bool $evaluateOnMiss - Whether to make an http request to the evaluate endpoint on cache miss.
	 *   Default behavior is true, but we can disable this flag if we want to orchestrate asynchronous
	 *   calls when there's no cached result (e.g. with bulk requests).
	 * @param string $origin - Content of the X-WikiLambda-Request-Origin header from the caller request
	 * @return array|false containing Response object (Z22) returned by orchestrator, down-cast to a
	 *   string, the actual http status code from the Orchestrator, and a 'cached' flag that states
	 *   whether the object cache served the value
	 * @throws OrchestratorException on any transport failure
	 */
	public function orchestrate(
		array $query,
		$bypassCache = false,
		$evaluateOnMiss = true,
		$origin = ''
	): array|false {
		// (T365053) Propagate request tracing headers
		$requestHeaders = $this->tracer->getRequestHeaders();
		$requestHeaders['User-Agent'] = $this->userAgentString;

		$getFreshResult = (bool)( $query[ 'getFreshResult' ] ?? false );

		// Dispatch before the cache key is made, so that a change to an NLG Function has effect at once.
		if ( isset( $query[ 'zobject' ] ) ) {
			try {
				$query[ 'zobject' ] = $this->nlgFunctionDispatcher->dispatch( $query[ 'zobject' ] );
			} catch ( ZErrorException $e ) {
				$errorResponse = new ZResponseEnvelope(
					null, ZResponseEnvelope::wrapErrorInResponseMap( $e->getZError() )
				);
				return [
					'result' => FormatJson::encode( $errorResponse->getSerialized() ),
					'httpStatusCode' => HttpStatus::BAD_REQUEST
				];
			}
		}

		// Remove getFreshResult from cache key
		$cacheableQuery = $query;
		unset( $cacheableQuery[ 'getFreshResult' ] );

		$requestKey = $this->objectCache->makeKey(
			self::FUNCTIONCALL_CACHE_KEY_PREFIX,
			self::FUNCTIONCALL_CACHE_KEY_VERSION,
			self::getFunctionZidForCacheKey( $cacheableQuery ),
			ZObjectUtils::makeCacheKeyFromZObject( $cacheableQuery )
		);

		// 1. Get from the Object Cache (except when bypassCache=true or getFreshResult=true)
		if ( !$bypassCache && !$getFreshResult ) {
			$response = $this->objectCache->get( $requestKey );

			// 1.a. Cache hit, exit early with validated cached value
			if ( $response !== false ) {
				$this->logger->debug( __METHOD__ . ' cache hit for {key}', [ 'key' => $requestKey ] );
				// The flag is set here, not stored, so that an entry written before this code
				// shipped still reports correctly.
				return array_merge(
					$this->validateCachedResponse( $response, $requestKey ),
					[ 'cached' => true ]
				);
			}

			// 1.b. Cache miss, re-evaluate or return false (if evaluateOnMiss is unset)
			$this->logger->info( __METHOD__ . ' cache miss for {key}', [ 'key' => $requestKey ] );
			if ( !$evaluateOnMiss ) {
				return false;
			}
		}

		// 2. Call the orchestrator
		try {
			$response = $this->handleGuzzleRequestForEvaluate( $query, $requestHeaders );
		} catch ( GuzzleException $e ) {
			throw new OrchestratorException( $e->getMessage(), $query, 0, $e );
		}

		// 3. Standardized log for Orchestrator Request result for every case
		$httpStatus = $response['httpStatusCode'] ?? HttpStatus::INTERNAL_SERVER_ERROR;
		$loggerArgs = [ __METHOD__ . ' evaluated response for {key} returned HTTP {status}', [
			'key' => $requestKey,
			'status' => $httpStatus,
			'source' => $origin ?: 'wf-repo'
		] ];

		if (
			( $httpStatus >= HttpStatus::INTERNAL_SERVER_ERROR ) ||
			( $httpStatus === HttpStatus::TOO_MANY_REQUESTS ) ||
			( $httpStatus === HttpStatus::REQUEST_TIMEOUT )
		) {
			// System error (http 408, 429 or >=500): log as WARNING
			$this->logger->warning( ...$loggerArgs );
		} else {
			// Successful request or content error: log as INFO
			$this->logger->info( ...$loggerArgs );
		}

		// 4. Write to the Object Cache (except when bypassCache=true)
		if ( !$bypassCache ) {
			// Get TTL conditioned by status and origin
			$exptime = self::getOrchestratorResponseTTL( $httpStatus, $origin );

			// Let's avoid deserializing-serializing just to add a few metadata keys before caching
			$stampedResponse = json_decode( $response[ 'result' ] );
			$requestTimestamp = ConvertibleTimestamp::now( TS::ISO_8601 );
			$stampedResponse = ZObjectUtils::setMetaDataValue( $stampedResponse,
				'functionCallCachedOn', $requestTimestamp );
			$stampedResponse = ZObjectUtils::setMetaDataValue( $stampedResponse,
				'functionCallCacheKey', $requestKey );

			// Cache stamped response metadata if it was stamped on successfully, else don't worry,
			// this is not critical data. However, make sure to return the unstamped response, so
			// we don't give the impression the call was retrieved from the cache when it was not.
			$cachedResponse = $stampedResponse !== null
				? array_merge( $response, [ 'result' => json_encode( $stampedResponse ) ] )
				: $response;

			$this->objectCache->set( $requestKey, $cachedResponse, $exptime );
			$this->logger->debug( __METHOD__ . ' cache store for {key}, TTL {ttl}', [
				'key' => $requestKey,
				'ttl' => $exptime
			] );
		}

		// 5. Add metadata key about the call being newly generated with latest data;
		// get cachedWikidataEntities key: if missing, the call is considered fresh
		$stampedResponse = json_decode( $response[ 'result' ] );
		$cachedWikidataEntities = ZObjectUtils::getMetaDataValue( $stampedResponse, 'cachedWikidataEntities' );
		if ( $cachedWikidataEntities === null ) {
			$ts = ConvertibleTimestamp::now( TS::ISO_8601 );
			$stampedResponse = ZObjectUtils::setMetaDataValue( $stampedResponse, 'functionCallFreshResult', $ts );
			if ( $stampedResponse !== null ) {
				// Assign new stamped response only if valid (e.g. no change if Z22 contained a Z24
				$response['result'] = json_encode( $stampedResponse );
			}
		} else {
			// When the call was evaluated but used cached entities, return in the response array
			// so that the caller logs the information without having to parse the response again.
			// Note than when returning a cached response, we don't inspect the cached wikidata
			// entities, as this information is most likely irrelevant and outdated, and extracting
			// this information at this point is costless while parsing cached response to get
			// the metadata is not.
			$response['cachedEntities'] = $cachedWikidataEntities;
		}

		return array_merge( $response, [ 'cached' => false ] );
	}

	/**
	 * Orchestrates a full test execution: runs the test call (Z20K2) and validation
	 * call (Z20K3) against the orchestrator, interprets the result, and returns it.
	 *
	 * The returned array contains the keys:
	 * * passed: boolean flag
	 * * value: ZObject with ZBoolean containing passed or not passed
	 * * metadata: ZObject with ZTypedMap containing overall test metadata
	 * * hasErrors: boolean flag
	 *
	 * Returns false if either call is a cache miss and $evaluateOnMiss is false,
	 * meaning the caller should queue a job to execute the test asynchronously.
	 *
	 * @param stdClass $testCall Dereferenced ZFunctionCall for the test (Z20K2)
	 * @param stdClass $validationCall ZFunctionCall for the validation (Z20K3), without K1 set
	 * @param bool $evaluateOnMiss Whether to call the orchestrator on a cache miss
	 * @param bool $getFreshResult Whether to run both calls with the latest data, bypassing the
	 *   function-call cache and the orchestrator's Wikidata cache (T445783)
	 * @return array|false
	 * @throws OrchestratorException
	 * @throws TimeoutException
	 */
	public function orchestrateTestExecution(
		stdClass $testCall,
		stdClass $validationCall,
		bool $evaluateOnMiss,
		bool $getFreshResult = false
	) {
		// 1. Execute the test call (Z20K2)
		// ================================

		// 1.a. validate test call; if not a function call then this
		// test is not valid and we need to return an error (object type mismatch/Z518)
		if ( !ZObjectUtils::isFunctionCall( $testCall ) ) {
			$this->logger->warning( __METHOD__ . ' input test call is not a valid function call', [
				'testCall' => $testCall
			] );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_OBJECT_TYPE_MISMATCH, [
				'expected' => ZTypeRegistry::Z_FUNCTIONCALL,
				'actual' => $testCall
			] );
			return [
				'passed' => false,
				'value' => new ZBoolean( false ),
				'metadata' => ZResponseEnvelope::wrapInResponseMap( 'errors', $zError ),
				'hasErrors' => true
			];
		}

		// 1.b. call orchestrator service with evaluateOnMiss flag
		// can throw OrchestratorException or TimoutException
		$response = $this->orchestrate(
			[ 'zobject' => $testCall, 'doValidate' => true, 'getFreshResult' => $getFreshResult ],
			/* bypassCache= */ false,
			$evaluateOnMiss
		);

		// 1.c. if response is false, there was a cache miss with evaluateOnMiss=false
		if ( $response === false ) {
			return false;
		}

		// 1.d. parse the response, into a ZResponseEnvelope object
		$callResponse = $this->getResponseEnvelope(
			$response['result'],
			json_encode( $testCall )
		);

		// 1.e. (T394107) check that Z22K1 contains a valid object, else set validateErrors
		$callResponseValue = $callResponse->getZValue();
		if ( !( $callResponseValue instanceof ZObject ) ) {
			$this->logger->warning( __METHOD__ . ' test call does not return a valid response envelope', [
				'testCallResponse' => var_export( $callResponseValue, true )
			] );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, [
				'message' => 'Test call returned invalid Z22K1'
			] );
			return [
				'passed' => false,
				'value' => new ZBoolean( false ),
				'metadata' => ZResponseEnvelope::wrapInResponseMap( 'validateErrors', $zError ),
				'hasErrors' => true
			];
		}

		// 1.f. If the call was retrieved from the cache, get stored timestamp from the response;
		// if it was newly generated with the latest data, get that timestamp (T445782)
		$callCachedTimestamp = ZObjectUtils::getMetaDataValue(
			$callResponse->getSerialized(), 'functionCallCachedOn' );
		$callFreshTimestamp = ZObjectUtils::getMetaDataValue(
			$callResponse->getSerialized(), 'functionCallFreshResult' );

		// 2. Execute the validation call (Z20K3)
		// ======================================

		// 2.a. validate test validation call; if not a function call then this
		// test is not valid and we need to return an error (object type mismatch/Z518)
		if ( !ZObjectUtils::isFunctionCall( $validationCall ) ) {
			$this->logger->warning( __METHOD__ . ' input validation call is not a valid function call', [
				'validationCall' => $validationCall
			] );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_OBJECT_TYPE_MISMATCH, [
				'expected' => ZTypeRegistry::Z_FUNCTIONCALL,
				'actual' => $validationCall
			] );
			return [
				'passed' => false,
				'value' => new ZBoolean( false ),
				'metadata' => ZResponseEnvelope::wrapInResponseMap( 'errors', $zError ),
				'hasErrors' => true
			];
		}

		$testMetadata = $callResponse->getValueByKey( ZTypeRegistry::Z_RESPONSEENVELOPE_METADATA );
		'@phan-var \MediaWiki\Extension\WikiLambda\ZObjects\ZTypedMap $testMetadata';

		// 2.b. build the validation call by adding the first key
		$validationCallFunctionZid = $validationCall->{ ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION };
		$validationCall->{ $validationCallFunctionZid . 'K1' } = $callResponseValue->getSerialized();

		// 2.c. call orchestrator service with evaluateOnMiss flag
		// can throw OrchestratorException or TimeoutException
		$response = $this->orchestrate(
			[ 'zobject' => $validationCall, 'doValidate' => false, 'getFreshResult' => $getFreshResult ],
			/* bypassCache= */ false,
			$evaluateOnMiss
		);

		// 2.d. if response is false, there was a cache miss with evaluateOnMiss=false
		if ( $response === false ) {
			return false;
		}

		// 2.e. parse the response into a Response Envelope Z22
		$validationResponse = $this->getResponseEnvelope(
			$response['result'],
			json_encode( $validationCall )
		);

		// 2.f. If the call was retrieved from the cache, get stored timestamp from the response;
		// if it was newly generated with the latest data, get that timestamp (T445782)
		$validationCachedTimestamp = ZObjectUtils::getMetaDataValue(
			$validationResponse->getSerialized(), 'functionCallCachedOn' );
		$validationFreshTimestamp = ZObjectUtils::getMetaDataValue(
			$validationResponse->getSerialized(), 'functionCallFreshResult' );

		// 3. Interpret the result and compile additional metadata
		// =======================================================

		// must be ZBoolean( true or false ):
		$validationResponseValue = $validationResponse->getZValue();
		$passed = true;

		// 3.a. If the validation call fails, set it as false in the metadata map
		if ( $validationResponse->hasErrors() ) {
			$validationResponseValue = new ZReference( ZTypeRegistry::Z_BOOLEAN_FALSE );
			$testMetadata->setValueForKey( new ZString( 'validateErrors' ), $validationResponse->getErrors() );
		}

		// 3.b. If the validation call is false, set metadata keys with actual vs expected result
		if ( ZObjectUtils::isFalse( $validationResponseValue ) ) {
			$passed = false;
			// The expected value is author-supplied (the validator's second input) and might not
			// round-trip through ZObjectFactory, e.g. an incomplete literal missing a required key.
			// That's only metadata enrichment for an already-failed test, so degrade to Z24/Void
			// rather than letting the ZErrorException bubble up and fail the whole request. (T430082)
			try {
				// validator might not be a two-input call, set expected as Z24/Void if that's the case
				$expectedValue = ZObjectFactory::create(
					$validationCall->{ $validationCallFunctionZid . 'K2' } ?? ZTypeRegistry::Z_VOID
				);
			} catch ( ZErrorException $e ) {
				$this->logger->info(
					__METHOD__ . ' could not build expected test result: {message}',
					[ 'message' => $e->getMessage(), 'exception' => $e ]
				);
				$expectedValue = new ZReference( ZTypeRegistry::Z_VOID );
			}
			$testMetadata->setValueForKey( new ZString( 'actualTestResult' ), $callResponseValue );
			$testMetadata->setValueForKey( new ZString( 'expectedTestResult' ), $expectedValue );
		}

		// 3.c. If any of the calls was retrieved from the cache, or newly generated with the
		// latest data, add timestamps to metadata
		if ( $callCachedTimestamp ) {
			$testMetadata->setValueForKey(
				new ZString( 'testCallCachedOn' ),
				new ZString( $callCachedTimestamp )
			);
		}
		if ( $validationCachedTimestamp ) {
			$testMetadata->setValueForKey(
				new ZString( 'validationCallCachedOn' ),
				new ZString( $validationCachedTimestamp )
			);
		}
		// (T445782) Likewise, keep when each call was newly generated with the latest data. The
		// generic key removed below describes only the test call, but would be read as describing
		// the whole test result (T440537).
		if ( $callFreshTimestamp ) {
			$testMetadata->setValueForKey(
				new ZString( 'testCallFreshResult' ),
				new ZString( $callFreshTimestamp )
			);
		}
		if ( $validationFreshTimestamp ) {
			$testMetadata->setValueForKey(
				new ZString( 'validationCallFreshResult' ),
				new ZString( $validationFreshTimestamp )
			);
		}

		// 3.d. Remove generic function call cache metadata keys
		$testMetadata->setValueForKey( new ZString( 'functionCallCachedOn' ), null );
		$testMetadata->setValueForKey( new ZString( 'functionCallFreshResult' ), null );

		return [
			'passed' => $passed,
			'value' => $validationResponseValue,
			'metadata' => $testMetadata,
			'hasErrors' => $validationResponse->hasErrors(),
		];
	}

	/**
	 * Validates and returns an orchestrator cache response.
	 * If the stored value is not an array, it deletes.
	 *
	 * @param mixed $response
	 * @param string $requestKey
	 * @return array
	 */
	private function validateCachedResponse( $response, string $requestKey ): array {
		if ( is_array( $response ) ) {
			return $response;
		}

		$this->logger->error(
			'Cached orchestrator response was somehow not an array',
			[
				'requestKey' => $requestKey,
				// Shortened to avoid over-loading the logging system
				'response' => substr( var_export( $response, true ), 0, 1000 )
			]
		);
		$this->objectCache->delete( $requestKey );
		return [ 'result' => null, 'httpStatusCode' => 500 ];
	}

	/**
	 * Helper function to handle client-side HTTP error codes.
	 *
	 * Guzzle by default throws an exception on any non-2xx status, in this case returned from the Orchestrator.
	 * By calling the post method with `http_errors => false`, 400 and 500 errors are returned in the
	 * response payload instead of being thrown as ClientException or ServerException.
	 *
	 * Guzzle throws four types of exception, all extend TransferException (implements GuzzleException):
	 * * ConnectException: in case of networking error
	 * * ClientException: for http 400 errors; with `http_errors => false` these are not thrown.
	 * * ServerException: for http 500 errors; with `http_errors => false` these are not thrown.
	 * * TooManyRedirectsException: in case of too many redirects followed
	 *
	 * See: https://docs.guzzlephp.org/en/stable/quickstart.html#exceptions
	 *
	 * @param stdClass|array $query
	 * @param array $requestHeaders
	 * @return array containing Response object (Z22) returned by orchestrator, down-cast to a string
	 * and the actual http status code from the Orchestrator
	 * @throws ConnectException If the request fails to connect
	 * @throws TooManyRedirectsException If the request exceeds the allowed number of redirects
	 */
	private function handleGuzzleRequestForEvaluate( $query, $requestHeaders ): array {
		// TODO (T338242): Use postAsync here.
		$response = $this->guzzleClient->post( '/1/v2/evaluate/', [
			'json' => $query,
			'headers' => $requestHeaders,
			// http 400/500 errors from Orchestrator will be suppressed so that they will not throw exceptions
			'http_errors' => false
		] );
		$httpStatusCode = $response->getStatusCode();
		$responseBody = $response->getBody()->getContents();

		try {
			// (T414062) Check if the response body is a valid JSON string, and a Z22 as expected.
			try {
				$responseBodyObject = json_decode( $responseBody, true, 512, JSON_THROW_ON_ERROR );
			} catch ( JsonException $e ) {
				// The orchestrator runs on Node.js, whose UTF-16 strings (and thus JSON.stringify)
				// tolerate lone surrogates; when it echoes back malformed user input it can emit
				// escapes such as "\udff3" or "\ud83c" that PHP's json_decode rejects outright with
				// JSON_ERROR_UTF16. Substitute any lone surrogate with U+FFFD and retry, so that we
				// recover from this one tolerable case but still let genuinely malformed JSON throw.
				if ( $e->getCode() !== JSON_ERROR_UTF16 ) {
					throw $e;
				}
				$responseBody = self::substituteLoneSurrogates( $responseBody );
				$responseBodyObject = json_decode( $responseBody, true, 512, JSON_THROW_ON_ERROR );
			}
			// Z1K1 may be canonical ("Z22") or in normal form ({ Z1K1: "Z9", Z9K1: "Z22" }); accept either.
			$responseType = is_array( $responseBodyObject ) ? ( $responseBodyObject['Z1K1'] ?? null ) : null;
			if ( is_array( $responseType ) ) {
				$responseType = $responseType['Z9K1'] ?? null;
			}
			if ( $responseType !== ZTypeRegistry::Z_RESPONSEENVELOPE ) {
				throw new JsonException( 'Response is not a Z22: ' . var_export( $responseBody, true ) );
			}
		} catch ( JsonException $e ) {
			$this->logger->warning(
				'Orchestrator response was either not JSON, or somehow not a Z22',
				[
					// Shortened to avoid over-loading the logging system
					'responseBody' => substr( $responseBody, 0, 1000 ),
					'httpStatusCode' => $httpStatusCode,
					'exceptionMessage' => $e->getMessage(),
					'exception' => $e,
				]
			);

			// Make an actual Z22 response for the user of a Z24 with with a Z577 error inside, quoting the bad response
			$responseError = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_INVALID_ORCHESTRATOR_RESULT,
				[ 'request' => $query, 'response' => $responseBody ]
			);
			$badResponse = new ZResponseEnvelope( null, ZResponseEnvelope::wrapErrorInResponseMap( $responseError ) );
			return [ 'result' => FormatJson::encode( $badResponse->getSerialized() ), 'httpStatusCode' => 500 ];
		}

		return [ 'result' => $responseBody, 'httpStatusCode' => $httpStatusCode ];
	}

	/**
	 * Replace any lone UTF-16 surrogate escape in a JSON string with the U+FFFD replacement
	 * character, leaving valid high+low surrogate pairs (and all other content) untouched.
	 *
	 * PHP's json_decode rejects lone surrogate escapes with JSON_ERROR_UTF16, whereas the
	 * Node.js orchestrator can emit them when serialising mangled user input. This lets us
	 * recover from that specific case without masking otherwise-malformed JSON.
	 *
	 * @param string $json A JSON string that failed to decode with JSON_ERROR_UTF16
	 * @return string The same JSON with lone surrogate escapes replaced by "�"
	 */
	private static function substituteLoneSurrogates( string $json ): string {
		return preg_replace_callback(
			// Branch 1 consumes a complete high+low pair (kept as-is); anything left matching
			// branch 2 is therefore a lone surrogate and is replaced.
			'/\\\\u(d[89ab][0-9a-f]{2})\\\\u(d[c-f][0-9a-f]{2})|\\\\u(d[89a-f][0-9a-f]{2})/i',
			static function ( array $matches ): string {
				return isset( $matches[3] ) && $matches[3] !== '' ? '\\ufffd' : $matches[0];
			},
			$json
		// On a PCRE engine failure preg_replace_callback returns null; fall back to the original
		// string, which then re-throws JSON_ERROR_UTF16 and is wrapped as a Z577 error as before.
		) ?? $json;
	}

	/**
	 * Ask the function-orchestrator for the list of programming languages with evaluators currently configured.
	 *
	 * @return ResponseInterface Response interface returned by orchestrator network call.
	 * @throws OrchestratorException If the orchestrator cannot be reached
	 */
	public function getSupportedProgrammingLanguages(): ResponseInterface {
		// TODO (T338242): Use getAsync here.
		try {
			return $this->guzzleClient->get( '/1/v1/supported-programming-languages/', [ 'http_errors' => false ] );
		} catch ( GuzzleException $e ) {
			throw new OrchestratorException( $e->getMessage(), [], 0, $e );
		}
	}

	/**
	 * Ask the function-orchestrator to store a Persistent ZObject (Z2) in its cache.
	 *
	 * @param stdClass $Z2 The ZObject to persist to cache.
	 * @return ResponseInterface Response interface returned by orchestrator network call.
	 */
	public function persistToCache( $Z2 ): ResponseInterface {
		// (T365053) Propagate request tracing headers
		$requestHeaders = $this->tracer->getRequestHeaders();
		$requestHeaders['User-Agent'] = $this->userAgentString;

		$query = [
			'ZObject' => $Z2,
			'ZID' => $Z2->{ 'Z2K1' }->{ 'Z6K1' }
		];

		// TODO (T338242): Use postAsync here.
		return $this->guzzleClient->post( '/1/v1/persist-to-cache', [
			'json' => $query,
			'headers' => $requestHeaders,
			'http_errors' => false
		] );
	}

	/**
	 * Converts a response string into a valid ZResponseEnvelope and
	 * handles all possible errors from the conversion.
	 *
	 * If the response cannot be validated or the response type is
	 * not correct, it builds a new failure Response Envelope/Z22
	 * with the error details in its "errors" key.
	 *
	 * All errors captured and returned in this method will be wrapped
	 * in a Z507/Evaluator error, as they are errors carried by the
	 * response from the orchestrator service.
	 *
	 * This method will NOT throw any exception nor cause the API
	 * to die with error.
	 *
	 * @param string $response The JSON string being decoded
	 * @param string $call The JSON string of the function call
	 * @return ZResponseEnvelope
	 */
	private function getResponseEnvelope( string $response, string $call ): ZResponseEnvelope {
		try {
			// Decode string JSON into stdClass
			$responseContents = json_decode( $response, false, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			$this->logger->error(
				__METHOD__ . ' failed to execute, server response not valid Json: {exception}',
				[
					'request' => $call,
					'response' => $response,
					'exception' => $e,
				]
			);
			// ZError: Invalid JSON returned by the evaluator
			$zErrorJson = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_INVALID_JSON, [
				'message' => $e->getMessage(),
				'data' => $response
			] );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_EVALUATION, [
				'functionCall' => $call,
				'error' => $zErrorJson
			] );
			return $this->getFailedResponseEnvelope( $zError );
		}

		// (T414752) Trivial check if server hasn't responded with a ZObject, rather than loading all of ZObjectFactory
		// e.g. "{"error":"Payload too large"}"
		if ( !property_exists( $responseContents, ZTypeRegistry::Z_OBJECT_TYPE ) ) {
			$this->logger->warning(
				__METHOD__ . ' failed to execute, server response was not a ZObject: {response}',
				[
					'request' => $call,
					'response' => $response
				]
			);
			// ZError: Invalid ZObject returned by the evaluator
			$zErrorType = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_OBJECT_TYPE_MISMATCH, [
				'expected' => ZTypeRegistry::Z_RESPONSEENVELOPE,
				// If it's not a ZObject at all, just say it's a string
				'actual' => ZTypeRegistry::Z_STRING
			] );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_EVALUATION, [
				'functionCall' => $call,
				'error' => $zErrorType
			] );
			return $this->getFailedResponseEnvelope( $zError );
		}

		// Convert stdClass into ZObject by passing it through ZObjectFactory::create
		try {
			$responseObject = ZObjectFactory::create( $responseContents );
		} catch ( ZErrorException $e ) {
			$this->logger->error(
				__METHOD__ . ' failed to execute, server response not wellformed: {exception}',
				[
					'request' => $call,
					'response' => $response,
					'exception' => $e,
				]
			);
			// ZError: Invalid ZObject returned by the evaluator
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_EVALUATION, [
				'functionCall' => $call,
				'error' => $e->getZError()
			] );
			return $this->getFailedResponseEnvelope( $zError );
		}

		// Check that returned object is of the right type
		if ( !( $responseObject instanceof ZResponseEnvelope ) ) {
			$this->logger->error(
				__METHOD__ . ' failed to execute, server response was not a Response Envelope',
				[
					'request' => $call,
					'response' => $response
				]
			);
			// ZError: Invalid ZObject returned by the evaluator
			$zErrorType = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_OBJECT_TYPE_MISMATCH, [
				'expected' => ZTypeRegistry::Z_RESPONSEENVELOPE,
				'actual' => $responseObject->getZType()
			] );
			$zError = ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_EVALUATION, [
				'functionCall' => $call,
				'error' => $zErrorType
			] );
			return $this->getFailedResponseEnvelope( $zError );
		}

		// Response Envelope returned by the orchestrator is valid!
		return $responseObject;
	}

	/**
	 * Builds and returns a Z22/ResponseEnvelope object wrapping a failure, so:
	 * * Z22K1 is Void/Z24, and
	 * * Z22K2 contains a Map with an "error" key with the given zError object
	 *
	 * @param ZError $zErrorObject
	 * @return ZResponseEnvelope
	 */
	private function getFailedResponseEnvelope( $zErrorObject ): ZResponseEnvelope {
		$zResponseMap = ZResponseEnvelope::wrapErrorInResponseMap( $zErrorObject );
		return new ZResponseEnvelope( null, $zResponseMap );
	}

	/**
	 * Returns the TTL for the caching of the response received from the Orchestrator.
	 *
	 * (T338243) Set TTL conditionally depending on the returned status:
	 * - success (http 200): TTL_MONTH
	 * - failure due to a content error (http 400-422): TTL_WEEK
	 * - failure due to a recoverable error (http 408, 429 or >=500): TTL_MINUTE
	 *
	 * (T432869) Set all values to a minute TTL when the request
	 * is for rendering an Abstract Wiki or an Embedded fragment.
	 *
	 * @param int $httpStatus
	 * @param string $origin
	 * @return int
	 */
	private static function getOrchestratorResponseTTL( $httpStatus, $origin ): int {
		// Request originated from an AW or Embedded fragment: set to TTL_MINUTE
		if ( self::isAWFragmentRequest( $origin ) || self::isWikifunctionsClientRequest( $origin ) ) {
			return MemcachedWrapper::TTL_MINUTE;
		}

		// Recoverable system errors: set to TTL_MINUTE
		if (
			( $httpStatus >= HttpStatus::INTERNAL_SERVER_ERROR ) ||
			( $httpStatus === HttpStatus::TOO_MANY_REQUESTS ) ||
			( $httpStatus === HttpStatus::REQUEST_TIMEOUT )
		) {
			return MemcachedWrapper::TTL_MINUTE;
		}

		// Successful value: set to TTL_MONTH
		if ( $httpStatus === HttpStatus::OK ) {
			return MemcachedWrapper::TTL_MONTH;
		}

		// Default: TTL_WEEK
		return MemcachedWrapper::TTL_WEEK;
	}

	/**
	 * Returns whether the value of the X-WikiLambda-Request-Origin header (passed as
	 * parameter) identifies this request as coming from an Abstract Wiki fragment call.
	 *
	 * @param string $origin
	 * @return bool
	 */
	private static function isAWFragmentRequest( string $origin ): bool {
		return $origin === self::AW_FRAGMENT_ORIGIN_HEADER;
	}

	/**
	 * Returns whether the value of the X-WikiLambda-Request-Origin header (passed as parameter)
	 * parameter) identifies this request as coming from a Wikifunctions Client embedded fragment.
	 *
	 * @param string $origin
	 * @return bool
	 */
	private static function isWikifunctionsClientRequest( string $origin ): bool {
		return $origin === self::WF_CLIENT_ORIGIN_HEADER;
	}

	/**
	 * Returns the ZID of the called function, so that a cache key is easy to find in the logs.
	 *
	 * @param array $query
	 * @return string The function ZID, or Z0 if the call has no function reference
	 */
	private static function getFunctionZidForCacheKey( array $query ): string {
		$functionZid = ( (array)( $query['zobject'] ?? [] ) )[ ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION ] ?? null;
		return is_string( $functionZid ) && ZObjectUtils::isValidZObjectReference( $functionZid ) ?
			$functionZid :
			ZTypeRegistry::Z_NULL_REFERENCE;
	}
}
