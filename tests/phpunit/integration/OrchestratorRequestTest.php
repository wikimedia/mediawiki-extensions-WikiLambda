<?php

/**
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TooManyRedirectsException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MediaWiki\Extension\WikiLambda\Cache\MemcachedWrapper;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\NlgFunctionDispatcher;
use MediaWiki\Extension\WikiLambda\OrchestratorException;
use MediaWiki\Extension\WikiLambda\OrchestratorRequest;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZErrorFactory;
use MediaWiki\Extension\WikiLambda\ZObjects\ZReference;
use MediaWiki\Extension\WikiLambda\ZObjects\ZResponseEnvelope;
use MediaWiki\Extension\WikiLambda\ZObjects\ZString;
use Wikimedia\TestingAccessWrapper;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @covers \MediaWiki\Extension\WikiLambda\OrchestratorRequest
 * @covers \MediaWiki\Extension\WikiLambda\ActionAPI\ApiFunctionCall
 * @group Database
 */
class OrchestratorRequestTest extends \MediaWikiIntegrationTestCase {

	private const TYPED_MAP_TYPE = '{"Z1K1":"Z7","Z7K1":"Z883","Z883K1":"Z6","Z883K2":"Z1"}';
	private const TYPED_PAIR_TYPE = '{"Z1K1":"Z7","Z7K1":"Z882","Z882K1":"Z6","Z882K2":"Z1"}';

	/**
	 * Builds the JSON string of a successful Z22/ResponseEnvelope given its value
	 * and the keys to add to the metadata map
	 *
	 * @param string $value
	 * @param array $keys
	 * @return string
	 */
	private function makeSuccessEnvelope( string $value, array $keys = [] ): string {
		$pairs = [ self::TYPED_PAIR_TYPE ];
		foreach ( $keys as $key => $keyValue ) {
			$pairs[] = '{"Z1K1":' . self::TYPED_PAIR_TYPE
				. ',"K1":"' . $key . '","K2":' . json_encode( $keyValue ) . '}';
		}
		$metadata = '{"Z1K1":' . self::TYPED_MAP_TYPE . ',"K1":[' . implode( ',', $pairs ) . ']}';
		return '{"Z1K1":"Z22","Z22K1":' . $value . ',"Z22K2":' . $metadata . '}';
	}

	/**
	 * Dispatch of NLG Functions has its own tests.
	 */
	private function getPassThroughDispatcher(): NlgFunctionDispatcher {
		$dispatcher = $this->createMock( NlgFunctionDispatcher::class );
		$dispatcher->method( 'dispatch' )->willReturnArgument( 0 );
		return $dispatcher;
	}

	// OrchestratorRequest::getHost
	// ============================

	public function testGetHost() {
		$client = new Client( [ 'base_uri' => 'http://some.test.host:1234' ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);
		$this->assertEquals( 'http://some.test.host:1234', $orchestrator->getHost() );
	}

	// OrchestratorRequest::orchestrate
	// ================================

	private function getOrchestratorWithMockResponse( Response $response ): OrchestratorRequest {
		$mock = new MockHandler( [ $response ] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		return new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);
	}

	private function mockMemcachedWrapper( $cachedResponse = false, ?array $setProps = null ) {
		$mockCache = $this->createMock( MemcachedWrapper::class );

		$mockCache
			->expects( $this->once() )
			->method( 'makeKey' )
			->willReturn( 'some-mock-key' );

		$mockCache
			->expects( $this->once() )
			->method( 'get' )
			->with( 'some-mock-key' )
			->willReturn( $cachedResponse );

		if ( $setProps !== null ) {
			$mockCache
				->expects( $this->once() )
				->method( 'set' )
				->with( 'some-mock-key', ...$setProps );
		} else {
			$mockCache
				->expects( $this->never() )
				->method( 'set' );
		}

		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );
	}

	public function testExecute() {
		// A real orchestrator response wraps the function-call value (here a Z40) inside a Z22
		// envelope, with Z22K2 holding the meta-data map (Z24/void as nothing reads it on success).
		$value = '{"Z1K1":{"Z1K1":"Z9","Z9K1":"Z40"},"Z40K1":{"Z1K1":"Z6","Z6K1":"Z42"}}';
		$envelopeString = '{"Z1K1":"Z22","Z22K1":' . $value . ',"Z22K2":"Z24"}';

		// Assert that successful execution sets response in the cache
		$expectCachedValue = [
			'result' => $envelopeString,
			'httpStatusCode' => HttpStatus::OK
		];
		$this->mockMemcachedWrapper( false, [ $expectCachedValue, MemcachedWrapper::TTL_MONTH ] );

		$guzzleResponse = new Response( HttpStatus::OK, [], $envelopeString );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$inputFile = __DIR__ .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'test_data' .
			DIRECTORY_SEPARATOR .
			'Z902_false.json';
		$Z902 = file_get_contents( $inputFile );
		$Z902 = preg_replace( '/[\s\n]/', '', $Z902 );

		$response = $orchestrator->orchestrate( json_decode( $Z902, true ) );

		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
		$this->assertEquals( json_decode( $envelopeString ), json_decode( $response['result'] ) );
		$this->assertFalse( $response['cached'], 'An evaluated call must report that it was not cached' );
	}

	public function testExecuteWithNormalFormEnvelope() {
		// (T414062) The trivial Z22 check must accept a Z22 whose Z1K1 is in normal form
		// ({ Z1K1: "Z9", Z9K1: "Z22" }), not just the canonical "Z22" string. The orchestrator
		// emits normal form for some responses (e.g. a Z24/void result carrying an internal error
		// in its meta-data); such envelopes are valid and must pass through unchanged rather than
		// being discarded and replaced with a Z577 error.
		$envelopeString = '{"Z1K1":{"Z1K1":"Z9","Z9K1":"Z22"},"Z22K1":{"Z1K1":"Z9","Z9K1":"Z24"},' .
			'"Z22K2":"Z24"}';

		$expectCachedValue = [
			'result' => $envelopeString,
			'httpStatusCode' => HttpStatus::OK
		];
		$this->mockMemcachedWrapper( false, [ $expectCachedValue, MemcachedWrapper::TTL_MONTH ] );

		$guzzleResponse = new Response( HttpStatus::OK, [], $envelopeString );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$inputFile = __DIR__ .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'test_data' .
			DIRECTORY_SEPARATOR .
			'Z902_false.json';
		$Z902 = file_get_contents( $inputFile );
		$Z902 = preg_replace( '/[\s\n]/', '', $Z902 );

		$response = $orchestrator->orchestrate( json_decode( $Z902, true ) );

		// Passed through verbatim: same body and status, NOT wrapped as a 500/Z577 error.
		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
		$this->assertEquals( json_decode( $envelopeString ), json_decode( $response['result'] ) );
	}

	public function testExecuteWithLoneSurrogateInResponse() {
		// The orchestrator runs on Node.js, which can serialise mangled user input as lone UTF-16
		// surrogate escapes (here a lone low surrogate \udff3 and a lone high surrogate \ud83c).
		// PHP's json_decode rejects these with JSON_ERROR_UTF16, but rather than wrapping the whole
		// response as a Z577 error we substitute the lone surrogates with U+FFFD and carry on; only
		// genuinely malformed JSON should fall through to the error-wrapping path.
		// substituteLoneSurrogates() rewrites each lone-surrogate escape into a \ufffd *escape*, so
		// the sanitised body stays pure ASCII: it decodes to U+FFFD (asserted below) but the raw
		// string we return and cache still holds the six-character escape, not the decoded byte. So
		// $cleanEnvelope here is the escape, not the glyph; the decode assertion proves the meaning.
		$dirtyEnvelope = '{"Z1K1":"Z22","Z22K1":"\udff3text\ud83c","Z22K2":"Z24"}';
		$cleanEnvelope = '{"Z1K1":"Z22","Z22K1":"\ufffdtext\ufffd","Z22K2":"Z24"}';

		// On success we cache (and return) the sanitised body, not the orchestrator's raw one.
		$expectCachedValue = [
			'result' => $cleanEnvelope,
			'httpStatusCode' => HttpStatus::OK
		];
		$this->mockMemcachedWrapper( false, [ $expectCachedValue, MemcachedWrapper::TTL_MONTH ] );

		$guzzleResponse = new Response( HttpStatus::OK, [], $dirtyEnvelope );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$inputFile = __DIR__ .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'test_data' .
			DIRECTORY_SEPARATOR .
			'Z902_false.json';
		$Z902 = file_get_contents( $inputFile );
		$Z902 = preg_replace( '/[\s\n]/', '', $Z902 );

		$response = $orchestrator->orchestrate( json_decode( $Z902, true ) );

		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
		$this->assertEquals( $cleanEnvelope, $response['result'] );
		$this->assertEquals( "\u{FFFD}text\u{FFFD}", json_decode( $response['result'], true )['Z22K1'] );
	}

	public function testUnsuccessfulExecute() {
		// Mock cache: miss on get, set failing response for a minute
		$expectCachedValue = $this->callback( static function ( $actual ) {
			return $actual[ 'httpStatusCode' ] === HttpStatus::INTERNAL_SERVER_ERROR;
		} );
		$this->mockMemcachedWrapper( false, [ $expectCachedValue, MemcachedWrapper::TTL_MINUTE ] );

		$guzzleResponse = new Response( HttpStatus::INTERNAL_SERVER_ERROR, [], 'Internal Server Error' );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$inputFile = __DIR__ .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'test_data' .
			DIRECTORY_SEPARATOR .
			'example-orchestrator-timeout.json';
		$timeout = file_get_contents( $inputFile );
		$timeout = preg_replace( '/[\s\n]/', '', $timeout );
		$queryObject = json_decode( $timeout, true );

		$response = $orchestrator->orchestrate( $queryObject );

		$this->assertEquals( HttpStatus::INTERNAL_SERVER_ERROR, $response['httpStatusCode'] );
		// (T414062) Non-JSON / non-Z22 orchestrator bodies are wrapped in a Z22 with a Z577 error
		// quoting the bad body.
		$decoded = json_decode( $response['result'], true );
		$this->assertEquals( 'Z22', $decoded['Z1K1'] );
		$this->assertEquals( 'Z24', $decoded['Z22K1'] );

		$error = $decoded['Z22K2']['K1'][1]['K2'];
		$this->assertEquals( 'Z577', $error['Z5K1'] );
		$this->assertEquals( $queryObject, $error['Z5K2']['K1']['Z99K1'] );
		$this->assertEquals( 'Internal Server Error', $error['Z5K2']['K2']['Z99K1'] );
	}

	public function testExecuteWithBadInput() {
		$now = '20260911000000';
		ConvertibleTimestamp::setFakeTime( $now );

		// Mock cache: miss on get, set failing response for a minute
		$expectCachedValue = $this->callback( static function ( $actual ) {
			return $actual[ 'httpStatusCode' ] === HttpStatus::NOT_FOUND;
		} );
		$this->mockMemcachedWrapper( false, [ $expectCachedValue, MemcachedWrapper::TTL_WEEK ] );

		// The orchestrator can answer with a well-formed Z22 envelope but a non-200 status when
		// the user-supplied call references something it cannot resolve — e.g. a ZID that does
		// not exist (Z504, mapped to HTTP 404). OrchestratorRequest must pass both body and
		// status through unchanged; the wrap-as-Z577 path is only for malformed responses.
		$errorString = '{"Z1K1":"Z5","Z5K1":"Z504","Z5K2":{'
			. '"Z1K1":{"Z1K1":"Z7","Z7K1":"Z885","Z885K1":"Z504"},'
			. '"Z504K1":"Z40404"}}';
		$envelopeString = $this->makeSuccessEnvelope( '"Z24"', [
			'errors' => json_decode( $errorString ),
			'functionCallFreshResult' => '2026-09-11T00:00:00Z',
		] );

		$guzzleResponse = new Response( HttpStatus::NOT_FOUND, [], $envelopeString );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$inputFile = __DIR__ .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'test_data' .
			DIRECTORY_SEPARATOR .
			'Z902_false.json';
		$Z902 = file_get_contents( $inputFile );
		$Z902 = preg_replace( '/[\s\n]/', '', $Z902 );

		$response = $orchestrator->orchestrate( json_decode( $Z902, true ) );

		$this->assertEquals( HttpStatus::NOT_FOUND, $response['httpStatusCode'] );
		$this->assertEquals( json_decode( $envelopeString ), json_decode( $response['result'] ) );
	}

	public function testExecuteCached() {
		// This is cached and should be retrieved
		$cachedValue = '{"Z1K1":"Z22","Z22K1":"this will be the one","Z22K2":"Z24"}';
		$cachedResponse = [
			'result' => $cachedValue,
			'httpStatusCode' => 200
		];
		$this->mockMemcachedWrapper( $cachedResponse );

		// Set guzzle response that will not be retrieved
		$evaluatedValue = '{"Z1K1":"Z22","Z22K1":"not this one","Z22K2":"Z24"}';
		$guzzleResponse = new Response( HttpStatus::OK, [], $evaluatedValue );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$call = '{"Z1K1": "Z7", "Z7K1": "Z10000", "Z10000K1": "input"}';

		$response = $orchestrator->orchestrate( json_decode( $call, true ) );

		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
		$this->assertEquals( json_decode( $cachedValue ), json_decode( $response['result'] ) );
		$this->assertTrue( $response['cached'], 'A cached call must report that it was cached' );
	}

	public function testExecute_dontEvaluateOnMiss() {
		// Mock as not cached
		$this->mockMemcachedWrapper( false );

		// Set guzzle response that will not be retrieved
		$evaluatedValue = '{"Z1K1":"Z22","Z22K1":"not this one","Z22K2":"Z24"}';
		$guzzleResponse = new Response( HttpStatus::OK, [], $evaluatedValue );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$call = json_decode( '{"Z1K1": "Z7", "Z7K1": "Z10000", "Z10000K1": "input"}', true );

		$response = $orchestrator->orchestrate(
			$call,
			/* bypassCache= */ false,
			/* evaluateOnMiss= */ false
		);

		// Once getting a cache miss, if evaluateOnMiss flag is false, exit with false
		$this->assertFalse( $response );
	}

	private function mockNoMemcachedWrapper() {
		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache
			->expects( $this->never() )
			->method( 'get' );
		$mockCache
			->expects( $this->never() )
			->method( 'set' );

		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );
	}

	public function testExecuteUncached_bypassCache() {
		// Mock memcached wrapper so that no methods are every called
		$this->mockNoMemcachedWrapper();

		// Set guzzle response that will not be retrieved
		$evaluatedValue = '{"Z1K1":"Z22","Z22K1":"some good response","Z22K2":"Z24"}';
		$guzzleResponse = new Response( HttpStatus::OK, [], $evaluatedValue );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$call = json_decode( '{"Z1K1": "Z7", "Z7K1": "Z10000", "Z10000K1": "input"}', true );

		$response = $orchestrator->orchestrate(
			$call,
			/* bypassCache= */ true,
			/* evaluateOnMiss= */ true
		);

		// Once getting a cache miss, if evaluateOnMiss flag is false, exit with false
		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
		$this->assertEquals( json_decode( $evaluatedValue ), json_decode( $response['result'] ) );
	}

	public function testOrchestrate_throwsOrchestratorExceptionOnConnectException(): void {
		$mock = new MockHandler( [
			new ConnectException( 'Connection refused', new Request( 'POST', '/1/v2/evaluate/' ) )
		] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$this->mockNoMemcachedWrapper();

		$this->expectException( OrchestratorException::class );
		$orchestrator->orchestrate( [ 'Z1K1' => 'Z7' ] );
	}

	public function testOrchestrate_throwsOrchestratorExceptionOnTooManyRedirectsException(): void {
		$mock = new MockHandler( [
			new TooManyRedirectsException( 'Too many redirects', new Request( 'POST', '/1/v2/evaluate/' ) )
		] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$this->mockNoMemcachedWrapper();

		$this->expectException( OrchestratorException::class );
		$orchestrator->orchestrate( [ 'Z1K1' => 'Z7' ] );
	}

	public function testOrchestrate_dispatchError(): void {
		$dispatchException = new ZErrorException(
			ZErrorFactory::createZErrorInstance( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, [ 'message' => 'no language' ] )
		);
		$this->mockNoMemcachedWrapper();
		$dispatcher = $this->createMock( NlgFunctionDispatcher::class );
		$dispatcher->method( 'dispatch' )->willThrowException( $dispatchException );
		// The mock handler has no responses, so a request to the orchestrator fails.
		$client = new Client( [ 'handler' => HandlerStack::create( new MockHandler( [] ) ) ] );
		$orchestrator = new OrchestratorRequest( $this->getServiceContainer()->getTracer(), $client, $dispatcher );

		$response = $orchestrator->orchestrate(
			[ 'zobject' => json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000","Z10000K1":"input"}' ) ]
		);

		$this->assertSame( HttpStatus::BAD_REQUEST, $response['httpStatusCode'] );
		$this->assertStringContainsString( 'no language', $response['result'] );
	}

	public function testOrchestrate_awFragmentOrigin_ttlMinute(): void {
		$value = '{"Z1K1":"Z6","Z6K1":"some result"}';
		$envelopeString = '{"Z1K1":"Z22","Z22K1":' . $value . ',"Z22K2":"Z24"}';

		// AW fragment requests must always cache with TTL_MINUTE, even on 200
		$this->mockMemcachedWrapper( false, [ $this->anything(), MemcachedWrapper::TTL_MINUTE ] );

		$guzzleResponse = new Response( HttpStatus::OK, [], $envelopeString );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );
		$call = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000","Z10000K1":"input"}', true );

		$response = $orchestrator->orchestrate(
			$call,
			/* bypassCache= */ false,
			/* evaluateOnMiss= */ true,
			/* origin= */ OrchestratorRequest::AW_FRAGMENT_ORIGIN_HEADER
		);

		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
	}

	public function testOrchestrate_wfClientOrigin_ttlMinute(): void {
		$value = '{"Z1K1":"Z6","Z6K1":"some result"}';
		$envelopeString = '{"Z1K1":"Z22","Z22K1":' . $value . ',"Z22K2":"Z24"}';

		// Embedded fragment requests must always cache with TTL_MINUTE, even on 200
		$this->mockMemcachedWrapper( false, [ $this->anything(), MemcachedWrapper::TTL_MINUTE ] );

		$guzzleResponse = new Response( HttpStatus::OK, [], $envelopeString );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );
		$call = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000","Z10000K1":"input"}', true );

		$response = $orchestrator->orchestrate(
			$call,
			/* bypassCache= */ false,
			/* evaluateOnMiss= */ true,
			/* origin= */ OrchestratorRequest::WF_CLIENT_ORIGIN_HEADER
		);

		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
	}

	public function testOrchestrate_getFreshResult() {
		$now = '20260911000000';
		ConvertibleTimestamp::setFakeTime( $now );

		$value = '{"Z1K1":"Z6","Z6K1":"some fresh result"}';
		$envelopeString = $this->makeSuccessEnvelope( $value, [
			'someExistingKey' => 'and its value',
		] );

		// When the call is run fresh...
		// 1. the expected returned envelope has functionCallFreshResult metadata key
		$expectedEnvelope = $this->makeSuccessEnvelope( $value, [
			'someExistingKey' => 'and its value',
			'functionCallFreshResult' => '2026-09-11T00:00:00Z',
		] );
		// 2. the expected cached envelope has functionCallCachedOn and
		//    functionCallCacheKey metadata keys
		$expectedCachedValue = [
			'result' => $this->makeSuccessEnvelope( $value, [
				'someExistingKey' => 'and its value',
				'functionCallCachedOn' => '2026-09-11T00:00:00Z',
				'functionCallCacheKey' => 'some-mock-key'
			] ),
			'httpStatusCode' => HttpStatus::OK
		];

		// With getFreshResult=true the cache read is skipped entirely, but the freshly
		// evaluated result is still written to the cache (200 => TTL_MONTH).
		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache
			->expects( $this->once() )
			->method( 'makeKey' )
			->willReturn( 'some-mock-key' );
		$mockCache
			->expects( $this->never() )
			->method( 'get' );
		$mockCache
			->expects( $this->once() )
			->method( 'set' )
			->with( 'some-mock-key', $expectedCachedValue, MemcachedWrapper::TTL_MONTH );
		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );

		$mock = new MockHandler( [ new Response( HttpStatus::OK, [], $envelopeString ) ] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$call = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000","Z10000K1":"input"}', true );
		$query = [ 'zobject' => $call, 'doValidate' => true, 'getFreshResult' => true ];

		$response = $orchestrator->orchestrate( $query );

		$this->assertEquals( HttpStatus::OK, $response['httpStatusCode'] );
		$this->assertEquals( json_decode( $expectedEnvelope ), json_decode( $response['result'] ) );

		// The getFreshResult property is forwarded to the orchestrator in the request body
		$sentBody = json_decode( (string)$mock->getLastRequest()->getBody(), true );
		$this->assertTrue( $sentBody['getFreshResult'] );
		$this->assertEquals( $query, $sentBody );
	}

	// OrchestratorRequest::isAWFragmentRequest
	// ========================================

	/**
	 * @dataProvider provideIsAWFragmentRequest
	 */
	public function testIsAWFragmentRequest( $origin, bool $expected ): void {
		$wrapper = $this->getOrchestratorWrapper();
		$this->assertSame( $expected, $wrapper->isAWFragmentRequest( $origin ) );
	}

	public static function provideIsAWFragmentRequest(): array {
		return [
			'aw-fragment returns true' => [ OrchestratorRequest::AW_FRAGMENT_ORIGIN_HEADER, true ],
			'wf-client returns false' => [ OrchestratorRequest::WF_CLIENT_ORIGIN_HEADER, false ],
			'empty string returns false' => [ '', false ],
			'arbitrary string is false' => [ 'something-else', false ],
		];
	}

	// OrchestratorRequest::isWikifunctionsClientRequest
	// ================================================

	/**
	 * @dataProvider provideIsWikifunctionsClientRequest
	 */
	public function testIsWikifunctionsClientRequest( $origin, bool $expected ): void {
		$wrapper = $this->getOrchestratorWrapper();
		$this->assertSame( $expected, $wrapper->isWikifunctionsClientRequest( $origin ) );
	}

	public static function provideIsWikifunctionsClientRequest(): array {
		return [
			'wf-client returns true' => [ OrchestratorRequest::WF_CLIENT_ORIGIN_HEADER, true ],
			'aw-fragment returns false' => [ OrchestratorRequest::AW_FRAGMENT_ORIGIN_HEADER, false ],
			'empty string returns false' => [ '', false ],
			'arbitrary string is false' => [ 'something-else', false ],
		];
	}

	// OrchestratorRequest::orchestrateTestExecution
	// =============================================

	public function testOrchestrateTestExecution_firstMissSecondHit() {
		$testCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000"}' );
		$validationCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10001"}' );

		$testValue = '{"Z1K1":"Z6","Z6K1":"some result"}';
		$testEnvelope = $this->makeSuccessEnvelope( $testValue );

		$validationValue = '{"Z1K1":"Z9","Z9K1":"Z41"}';
		$validationEnvelope = $this->makeSuccessEnvelope( $validationValue );

		$cachedValidationResponse = [ 'result' => $validationEnvelope, 'httpStatusCode' => HttpStatus::OK ];

		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache
			->method( 'makeKey' )
			->willReturn( 'some-mock-key' );
		$mockCache
			->method( 'get' )
			->willReturnOnConsecutiveCalls( false, $cachedValidationResponse );

		$mockCache
			->expects( $this->once() )
			->method( 'set' );

		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );

		$guzzleResponse = new Response( HttpStatus::OK, [], $testEnvelope );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$result = $orchestrator->orchestrateTestExecution( $testCall, $validationCall, true );

		$this->assertTrue( $result[ 'passed' ] );
		$this->assertFalse( $result[ 'hasErrors' ] );
	}

	public function testOrchestrateTestExecution_degradesUnconstructableExpectedValue() {
		// Regression test for T430082: when a test fails, step 3.b builds the
		// expectedTestResult metadata from the validator's second input (K2), which is
		// author-supplied and might not round-trip through ZObjectFactory. Here that K2
		// is an incomplete Z11 missing its required Z11K1, which makes create() throw a
		// Z511/"Key not found". That must degrade to Z24/Void rather than escaping as an
		// uncaught ZErrorException and failing the whole perform_test request.
		$testCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000"}' );
		$validationCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10001","Z10001K2":{"Z1K1":"Z11"}}' );

		$testValue = '{"Z1K1":"Z6","Z6K1":"some result"}';
		// Empty Z883(Z6,Z1) metadata map; the branch under test writes actual/expected into it
		$metadataMap = '{"Z1K1":{"Z1K1":"Z7","Z7K1":"Z883","Z883K1":"Z6","Z883K2":"Z1"},'
			. '"K1":[{"Z1K1":"Z7","Z7K1":"Z882","Z882K1":"Z6","Z882K2":"Z1"}]}';
		$testEnvelope = '{"Z1K1":"Z22","Z22K1":' . $testValue . ',"Z22K2":' . $metadataMap . '}';

		// Validation returns Z42/false, so we enter the actual-vs-expected branch (3.b)
		$validationEnvelope = '{"Z1K1":"Z22","Z22K1":{"Z1K1":"Z9","Z9K1":"Z42"},"Z22K2":"Z24"}';
		$cachedValidationResponse = [ 'result' => $validationEnvelope, 'httpStatusCode' => HttpStatus::OK ];

		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache
			->method( 'makeKey' )
			->willReturn( 'some-mock-key' );
		$mockCache
			->method( 'get' )
			->willReturnOnConsecutiveCalls( false, $cachedValidationResponse );

		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );

		$guzzleResponse = new Response( HttpStatus::OK, [], $testEnvelope );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$result = $orchestrator->orchestrateTestExecution( $testCall, $validationCall, true );

		$this->assertFalse( $result[ 'passed' ] );
		$this->assertFalse( $result[ 'hasErrors' ] );

		$expectedTestResult = $result[ 'metadata' ]->getValueGivenKey( new ZString( 'expectedTestResult' ) );
		$this->assertInstanceOf( ZReference::class, $expectedTestResult );
		$this->assertSame( ZTypeRegistry::Z_VOID, $expectedTestResult->getZValue() );
	}

	public function testOrchestrateTestExecution_setsTestMetadata() {
		$testCallTimestamp = '2026-09-11T00:00:00Z';
		$validationCallTimestamp = '2026-09-12T00:00:00Z';

		$testCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000"}' );
		$validationCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10001"}' );

		// Test call served from the cache, with both generic function call metadata keys
		$testEnvelope = $this->makeSuccessEnvelope( '{"Z1K1":"Z6","Z6K1":"some result"}', [
			'someExistingKey' => 'and its value',
			'functionCallCachedOn' => $testCallTimestamp,
			'functionCallFreshResult' => $testCallTimestamp,
		] );
		$cachedTestResponse = [ 'result' => $testEnvelope, 'httpStatusCode' => HttpStatus::OK ];

		// Validation call served from the cache, returning Z41/true
		$validationEnvelope = $this->makeSuccessEnvelope( '{"Z1K1":"Z9","Z9K1":"Z41"}', [
			'functionCallCachedOn' => $validationCallTimestamp,
		] );
		$cachedValidationResponse = [ 'result' => $validationEnvelope, 'httpStatusCode' => HttpStatus::OK ];

		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache
			->method( 'makeKey' )
			->willReturn( 'some-mock-key' );
		$mockCache
			->method( 'get' )
			->willReturnOnConsecutiveCalls( $cachedTestResponse, $cachedValidationResponse );
		$mockCache
			->expects( $this->never() )
			->method( 'set' );
		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );

		// Never consumed: both calls are cache hits
		$guzzleResponse = new Response( HttpStatus::OK, [], '' );
		$orchestrator = $this->getOrchestratorWithMockResponse( $guzzleResponse );

		$result = $orchestrator->orchestrateTestExecution( $testCall, $validationCall, true );

		$this->assertTrue( $result[ 'passed' ] );
		$this->assertFalse( $result[ 'hasErrors' ] );

		$metadata = $result[ 'metadata' ];

		// Test-specific cache timestamps are added
		$this->assertSame(
			$testCallTimestamp,
			$metadata->getValueGivenKey( new ZString( 'testCallCachedOn' ) )->getZValue()
		);
		$this->assertSame(
			$validationCallTimestamp,
			$metadata->getValueGivenKey( new ZString( 'validationCallCachedOn' ) )->getZValue()
		);

		// Generic function call cache metadata keys are removed
		$this->assertNull( $metadata->getValueGivenKey( new ZString( 'functionCallCachedOn' ) ) );
		$this->assertNull( $metadata->getValueGivenKey( new ZString( 'functionCallFreshResult' ) ) );

		// Other metadata keys are preserved
		$this->assertSame(
			'and its value',
			$metadata->getValueGivenKey( new ZString( 'someExistingKey' ) )->getZValue()
		);
	}

	/**
	 * (T445783) A fresh test run reads neither call from the function-call cache, and asks the
	 * orchestrator for a fresh result of both.
	 */
	public function testOrchestrateTestExecution_freshResult() {
		$testCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000"}' );
		$validationCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10001"}' );

		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache->method( 'makeKey' )->willReturn( 'some-mock-key' );
		$mockCache->expects( $this->never() )->method( 'get' );
		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );

		$history = [];
		$handler = HandlerStack::create( new MockHandler( [
			new Response( HttpStatus::OK, [], $this->makeSuccessEnvelope( '{"Z1K1":"Z6","Z6K1":"some result"}' ) ),
			new Response( HttpStatus::OK, [], $this->makeSuccessEnvelope( '{"Z1K1":"Z9","Z9K1":"Z41"}' ) ),
		] ) );
		$handler->push( Middleware::history( $history ) );
		$client = new Client( [ 'handler' => $handler ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$result = $orchestrator->orchestrateTestExecution( $testCall, $validationCall, true, true );

		$this->assertTrue( $result[ 'passed' ] );
		$this->assertCount( 2, $history );
		foreach ( $history as $transaction ) {
			$body = json_decode( (string)$transaction[ 'request' ]->getBody(), true );
			$this->assertTrue( $body[ 'getFreshResult' ] ?? null );
		}
	}

	public static function provideTestExecutionFreshness(): array {
		return [
			'both calls run with the latest data' => [ [], [], true, true ],
			'the test call used cached Wikidata entities' => [
				[ 'cachedWikidataEntities' => [ 'Z6', 'Q42' ] ], [], false, true
			],
		];
	}

	/**
	 * (T445782) When a test runs its calls instead of taking them from the function-call cache,
	 * the test metadata keeps when each call was newly generated with the latest data, under its
	 * own key, although the generic functionCallFreshResult key is removed. A call that used
	 * cached Wikidata entities is not newly generated with the latest data.
	 *
	 * @dataProvider provideTestExecutionFreshness
	 */
	public function testOrchestrateTestExecution_keepsEachCallsFreshness(
		array $testCallKeys,
		array $validationCallKeys,
		bool $expectTestCallFresh,
		bool $expectValidationCallFresh
	) {
		ConvertibleTimestamp::setFakeTime( '20260611000000' );
		$now = '2026-06-11T00:00:00Z';

		$testCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10000"}' );
		$validationCall = json_decode( '{"Z1K1":"Z7","Z7K1":"Z10001"}' );

		// Both calls miss the function-call cache, so both are run
		$mockCache = $this->createMock( MemcachedWrapper::class );
		$mockCache->method( 'makeKey' )->willReturn( 'some-mock-key' );
		$mockCache->method( 'get' )->willReturn( false );
		$this->setService( 'WikiLambdaMemcachedWrapper', $mockCache );

		$mock = new MockHandler( [
			new Response( HttpStatus::OK, [], $this->makeSuccessEnvelope(
				'{"Z1K1":"Z6","Z6K1":"some result"}', $testCallKeys
			) ),
			new Response( HttpStatus::OK, [], $this->makeSuccessEnvelope(
				'{"Z1K1":"Z9","Z9K1":"Z41"}', $validationCallKeys
			) ),
		] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$result = $orchestrator->orchestrateTestExecution( $testCall, $validationCall, true );
		$metadata = $result[ 'metadata' ];

		$testCallFresh = $metadata->getValueGivenKey( new ZString( 'testCallFreshResult' ) );
		$validationCallFresh = $metadata->getValueGivenKey( new ZString( 'validationCallFreshResult' ) );
		$this->assertSame( $expectTestCallFresh ? $now : null, $testCallFresh ? $testCallFresh->getZValue() : null );
		$this->assertSame(
			$expectValidationCallFresh ? $now : null,
			$validationCallFresh ? $validationCallFresh->getZValue() : null
		);

		// Neither call came from the cache, and the generic key is still removed (T440537)
		$this->assertNull( $metadata->getValueGivenKey( new ZString( 'testCallCachedOn' ) ) );
		$this->assertNull( $metadata->getValueGivenKey( new ZString( 'validationCallCachedOn' ) ) );
		$this->assertNull( $metadata->getValueGivenKey( new ZString( 'functionCallFreshResult' ) ) );
	}

	// OrchestratorRequest::getSupportedProgrammingLanguages
	// =====================================================

	public function testSupportedProgrammingLanguages() {
		$mock = new MockHandler();
		$handler = HandlerStack::create( $mock );
		$client = new Client( [ 'handler' => $handler ] );

		$expectedString = '[ "python3000" ]';

		$mock->append( new Response( HttpStatus::OK, [], $expectedString ) );

		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);
		$result = $orchestrator->getSupportedProgrammingLanguages()->getBody();
		$this->assertEquals( json_decode( $expectedString ), json_decode( $result ) );
	}

	public function testSupportedProgrammingLanguages_returnsErrorResponse() {
		$mock = new MockHandler( [ new Response( HttpStatus::SERVICE_UNAVAILABLE ) ] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$this->assertSame(
			HttpStatus::SERVICE_UNAVAILABLE,
			$orchestrator->getSupportedProgrammingLanguages()->getStatusCode()
		);
	}

	public function testSupportedProgrammingLanguages_throwsOrchestratorExceptionOnConnectException() {
		$mock = new MockHandler( [
			new ConnectException( 'Connection refused', new Request( 'GET', '/1/v1/supported-programming-languages/' ) )
		] );
		$client = new Client( [ 'handler' => HandlerStack::create( $mock ) ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);

		$this->expectException( OrchestratorException::class );
		$orchestrator->getSupportedProgrammingLanguages();
	}

	// OrchestratorRequest::persistToCache
	// ===================================

	public function testPersistToCache() {
		$mock = new MockHandler();
		$handler = HandlerStack::create( $mock );
		$client = new Client( [ 'handler' => $handler ] );

		$mock->append( new Response( HttpStatus::OK, [] ) );

		$inputFile = __DIR__ .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'..' .
			DIRECTORY_SEPARATOR .
			'function-schemata' .
			DIRECTORY_SEPARATOR .
			'data' .
			DIRECTORY_SEPARATOR .
			'definitions' .
			DIRECTORY_SEPARATOR .
			'Z6.json';
		$Z2String = file_get_contents( $inputFile );
		$Z2ForZ6 = json_decode( $Z2String );

		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);
		$result = $orchestrator->persistToCache( $Z2ForZ6 );
		$this->assertEquals( HttpStatus::OK, $result->getStatusCode() );
	}

	// Test private functions
	// ======================

	/**
	 * Get OrchestratorRequest TestingAccessWrapper to test
	 * private methods
	 *
	 * @return TestingAccessWrapper
	 */
	private function getOrchestratorWrapper(): TestingAccessWrapper {
		$mock = new MockHandler();
		$handler = HandlerStack::create( $mock );
		$client = new Client( [ 'handler' => $handler ] );
		$orchestrator = new OrchestratorRequest(
			$this->getServiceContainer()->getTracer(), $client, $this->getPassThroughDispatcher()
		);
		$wrapper = TestingAccessWrapper::newFromObject( $orchestrator );
		return $wrapper;
	}

	public function testGetResponseEnvelope_parsesValidZ22() {
		$wrapper = $this->getOrchestratorWrapper();

		$response = json_encode( [
			'Z1K1' => 'Z22',
			'Z22K1' => 'hello',
			'Z22K2' => [ 'Z1K1' => 'Z6', 'Z6K1' => 'no errors' ],
		] );

		$envelope = $wrapper->getResponseEnvelope( $response, '{}' );
		$this->assertInstanceOf( ZResponseEnvelope::class, $envelope );
	}

	public function testGetResponseEnvelope_returnsFailureForInvalidJson() {
		$wrapper = $this->getOrchestratorWrapper();

		$envelope = $wrapper->getResponseEnvelope( '{not json!!!', '{}' );
		$this->assertInstanceOf( ZResponseEnvelope::class, $envelope );
		$this->assertFailureEnvelopeContainsErrorType( $envelope, ZErrorTypeRegistry::Z_ERROR_EVALUATION );
	}

	public function testGetResponseEnvelope_returnsFailureWhenZ1K1Missing() {
		$wrapper = $this->getOrchestratorWrapper();

		$response = json_encode( [ 'error' => 'Payload too large' ] );
		$envelope = $wrapper->getResponseEnvelope( $response, '{}' );
		$this->assertInstanceOf( ZResponseEnvelope::class, $envelope );
		$this->assertFailureEnvelopeContainsErrorType( $envelope, ZErrorTypeRegistry::Z_ERROR_EVALUATION );
	}

	public function testGetResponseEnvelope_returnsFailureWhenNotZ22() {
		$wrapper = $this->getOrchestratorWrapper();

		$response = json_encode( [
			'Z1K1' => 'Z6',
			'Z6K1' => 'I am a string, not a response envelope',
		] );
		$envelope = $wrapper->getResponseEnvelope( $response, '{}' );
		$this->assertInstanceOf( ZResponseEnvelope::class, $envelope );
		$this->assertFailureEnvelopeContainsErrorType( $envelope, ZErrorTypeRegistry::Z_ERROR_EVALUATION );
	}

	public function testGetResponseEnvelope_returnsFailureWhenZObjectFactoryFails() {
		$wrapper = $this->getOrchestratorWrapper();

		// Valid JSON with Z1K1 present on the top-level object, but the inner Z22K1
		// value has Z1K1 set to an integer (not a valid type reference), which makes
		// ZObjectFactory::create throw a ZErrorException.
		$response = json_encode( [
			'Z1K1' => 'Z22',
			'Z22K1' => (object)[ 'Z1K1' => 42 ],
			'Z22K2' => (object)[ 'Z1K1' => 'Z6', 'Z6K1' => 'meta' ],
		] );
		$envelope = $wrapper->getResponseEnvelope( $response, '{}' );
		$this->assertInstanceOf( ZResponseEnvelope::class, $envelope );
		$this->assertFailureEnvelopeContainsErrorType( $envelope, ZErrorTypeRegistry::Z_ERROR_EVALUATION );
	}

	/**
	 * Assert that a failure ZResponseEnvelope's metadata contains the given
	 * error type somewhere in its serialized output.
	 */
	private function assertFailureEnvelopeContainsErrorType(
		ZResponseEnvelope $envelope,
		string $expectedErrorType
	): void {
		$serialized = json_encode( $envelope->getSerialized() );
		$this->assertStringContainsString(
			$expectedErrorType,
			$serialized,
			"Expected failure envelope to reference error type $expectedErrorType"
		);
	}

	public function testGetFailedResponseEnvelope() {
		$wrapper = $this->getOrchestratorWrapper();

		$zerror = ZErrorFactory::createZErrorInstance(
			ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
			[ 'message' => 'test error' ]
		);

		$envelope = $wrapper->getFailedResponseEnvelope( $zerror );
		$this->assertInstanceOf( ZResponseEnvelope::class, $envelope );
		$this->assertSame( 'Z24', $envelope->getZValue()->getSerialized() );
		$this->assertFailureEnvelopeContainsErrorType( $envelope, ZErrorTypeRegistry::Z_ERROR_UNKNOWN );
	}
}
