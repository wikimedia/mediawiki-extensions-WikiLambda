<?php

/**
 * WikiLambda integration test suite for the AbstractWikiRequest class
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiCaller;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRequest;
use MediaWiki\Extension\WikiLambda\AbstractContent\OAuthClientTokenProvider;
use MediaWiki\Extension\WikiLambda\AWStorage\AWFragmentStore;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\WikifunctionCallException;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Http\HttpRequestFactory;
use MediaWiki\Http\MWHttpRequest;
use Psr\Log\LogLevel;
use StatusValue;
use TestLogger;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @covers \MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRequest
 * @covers \MediaWiki\Extension\WikiLambda\WikifunctionCallException
 * @group Database
 */
class AbstractWikiRequestTest extends WikiLambdaAbstractModeIntegrationTestCase {

	private const TEST_TARGET_API = 'test.wikifunctions.org';

	protected function setUp(): void {
		parent::setUp();
		$this->overrideConfigValue( 'WikiLambdaClientTargetAPI', self::TEST_TARGET_API );
	}

	// callRenderFunctionCall
	// ======================

	public function testCallRenderFunctionCall_noTargetUrl() {
		$this->overrideConfigValue( 'WikiLambdaClientTargetAPI', '' );

		$request = $this->buildAbstractWikiRequest();

		$this->expectException( WikifunctionCallException::class );
		$this->expectExceptionMessage( 'not enabled' );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::NOT_IMPLEMENTED, $e->getHttpStatusCode() );
			// Re-throwing so we can use expectException/etc. above.
			throw $e;
		}
	}

	public function testCallRenderFunctionCall_transportFailure() {
		$factory = $this->getMockHttpFactory(
			StatusValue::newFatal( 'http-request-error' ),
			'',
			0
		);

		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::SERVICE_UNAVAILABLE, $e->getHttpStatusCode() );
		}
	}

	public function testCallRenderFunctionCall_nonJsonResponse() {
		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			'this is not JSON',
			200
		);

		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::INTERNAL_SERVER_ERROR, $e->getHttpStatusCode() );
		}
	}

	/**
	 * @dataProvider provideApiErrorResponses
	 */
	public function testCallRenderFunctionCall_apiError(
		int $httpStatusCode,
		int $expectedExceptionCode
	) {
		$responseBody = json_encode( [
			'error' => [
				'code' => 'some-error',
				'info' => 'Something went wrong'
			]
		] );

		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			$httpStatusCode
		);

		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( $expectedExceptionCode, $e->getHttpStatusCode() );
		}
	}

	public static function provideApiErrorResponses(): array {
		return [
			'503 service unavailable' => [
				HttpStatus::SERVICE_UNAVAILABLE,
				HttpStatus::SERVICE_UNAVAILABLE
			],
			'429 too many requests' => [
				HttpStatus::TOO_MANY_REQUESTS,
				HttpStatus::TOO_MANY_REQUESTS
			],
			'403 forbidden' => [
				HttpStatus::FORBIDDEN,
				HttpStatus::FORBIDDEN
			],
			'400 bad request' => [
				HttpStatus::BAD_REQUEST,
				HttpStatus::BAD_REQUEST
			],
			'200 with error key (unknown)' => [
				HttpStatus::OK,
				HttpStatus::INTERNAL_SERVER_ERROR
			],
		];
	}

	public function testCallRenderFunctionCall_missingFunctionCallKey() {
		$responseBody = json_encode( [
			'some_other_key' => 'value'
		] );

		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);

		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::INTERNAL_SERVER_ERROR, $e->getHttpStatusCode() );
		}
	}

	public function testCallRenderFunctionCall_invalidEnvelopeJson() {
		$responseBody = json_encode( [
			'wikilambda_function_call' => [
				'data' => 'not valid json {'
			]
		] );

		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);

		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::INTERNAL_SERVER_ERROR, $e->getHttpStatusCode() );
		}
	}

	/**
	 * @dataProvider provideOrchestratorVoidResponses
	 */
	public function testCallRenderFunctionCall_voidResponseWithZError( $responseZError, $responseHttpStatus ) {
		$factory = $this->getMockHttpFactoryForVoidZError( $responseZError, $responseHttpStatus );
		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
			$this->fail( 'Expected WikifunctionCallException was not thrown' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( $responseHttpStatus, $e->getHttpStatusCode() );
			$this->assertTrue( $e->hasZError() );
		}
	}

	public function testCallRenderFunctionCall_orchestratorRateLimitIsContentError() {
		// The orchestrator sends Z570 with http 429, but only a change to the content clears it
		$factory = $this->getMockHttpFactoryForVoidZError( 'Z570', HttpStatus::TOO_MANY_REQUESTS );
		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
			$this->fail( 'Expected WikifunctionCallException was not thrown' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::UNPROCESSABLE_ENTITY, $e->getHttpStatusCode() );
			$this->assertContains( $e->getHttpStatusCode(), HttpStatus::CONTENT_ERROR_CODES );
		}
	}

	public function testCallRenderFunctionCall_voidResponseCarriesFreshnessMetadata() {
		// (T441561) A failed response says how fresh it is, as a successful one does
		$freshnessMetadata = [
			'functionCallFreshResult' => '2026-10-23T10:00:00Z',
			'cachedWikidataEntities' => [ 'Z6', 'L1-F2' ]
		];
		$factory = $this->getMockHttpFactoryForVoidZError( 'Z507', 400, $freshnessMetadata + [
			'orchestrationDuration' => '120 ms'
		] );
		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
			$this->fail( 'Expected WikifunctionCallException was not thrown' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( $freshnessMetadata, $e->getFreshnessMetadata() );
			// The serialized error keeps its shape
			$this->assertArrayNotHasKey( 'metadata', $e->toArray() );
		}
	}

	public function testCallRenderFunctionCall_failureBeforeAnAnswerHasNoFreshnessMetadata() {
		// (T441561) Wikifunctions could not be reached: there is no response to say anything
		$factory = $this->getMockHttpFactory( StatusValue::newFatal( 'http-request-error' ), '', 0 );
		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
			$this->fail( 'Expected WikifunctionCallException was not thrown' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( [], $e->getFreshnessMetadata() );
		}
	}

	public static function provideOrchestratorVoidResponses(): array {
		return [
			// 4xx
			'error_in_evaluation (Z507) -> http 400' => [ 'Z507', 400 ],
			'user_not_permitted_to_evaluate_function (Z559) -> http 401' => [ 'Z559', 401 ],
			'disallowed_root_object (Z553) -> http 403' => [ 'Z553', 403 ],
			'id_not_found (Z504) -> http 404' => [ 'Z504', 404 ],
			'orchestrator_time_limit (Z574) -> http 408' => [ 'Z574', 408 ],
			'resolved_object_without_z2k2 (Z513) -> http 409' => [ 'Z513', 409 ],
			'unknown_error (Z500) -> http 422' => [ 'Z500', 422 ],
			'evaluator_rate_limit (Z571) -> http 429' => [ 'Z571', 429 ],
			// 5xx
			'api_failure (Z530) -> http 500' => [ 'Z530', 500 ],
			'not_implemented_yet (Z503) -> http 501' => [ 'Z503', 501 ],
			'invalid_orchestrator_result (Z577) -> http 502' => [ 'Z577', 502 ],
			'evaluator_wasm_limit (Z576) -> http 504' => [ 'Z576', 504 ],
		];
	}

	public function testCallRenderFunctionCall_responseNotHtmlFragment() {
		$responseBody = json_encode( [
			'wikilambda_function_call' => [
				'data' => json_encode( [
					'Z22K1' => (object)[ 'Z1K1' => 'Z6', 'Z6K1' => 'just a string' ],
					'Z22K2' => (object)[]
				] )
			]
		] );

		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);

		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::BAD_REQUEST, $e->getHttpStatusCode() );
		}
	}

	public function testCallRenderFunctionCall_success() {
		$htmlContent = '<b>Hello World</b>';
		$factory = $this->getMockHttpFactoryForSuccess( $htmlContent );
		$request = $this->buildAbstractWikiRequest( $factory );

		$result = $request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );

		$this->assertArrayHasKey( 'Z89K1', $result[ 'htmlFragment' ] );
		$this->assertSame( $htmlContent, $result[ 'htmlFragment' ][ 'Z89K1' ] );
		// No metadata in the response, so no freshness metadata
		$this->assertSame( [], $result[ 'metadata' ] );
	}

	public function testCallRenderFunctionCall_successWithNormalFormZ6() {
		// T426297 regression: the orchestrator may emit Z89K1 in Z6 normal form
		// ({ Z1K1: "Z6", Z6K1: "<html>" }) rather than as a plain string. Both
		// shapes must canonicalise down to the plain string downstream.
		$htmlContent = '<b>Hello World</b>';
		$responseBody = json_encode( [
			'wikilambda_function_call' => [
				'data' => json_encode( [
					'Z22K1' => (object)[
						'Z1K1' => 'Z89',
						'Z89K1' => (object)[
							'Z1K1' => 'Z6',
							'Z6K1' => $htmlContent,
						],
					],
					'Z22K2' => (object)[],
				] ),
			],
		] );
		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);
		$request = $this->buildAbstractWikiRequest( $factory );

		$result = $request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );

		$this->assertArrayHasKey( 'Z89K1', $result[ 'htmlFragment' ] );
		$this->assertSame( $htmlContent, $result[ 'htmlFragment' ][ 'Z89K1' ] );
	}

	/**
	 * (T441561) The freshness metadata of the response is returned with the fragment,
	 * canonicalised; other metadata keys, and malformed values, are left out.
	 *
	 * @dataProvider provideFreshnessMetadata
	 */
	public function testCallRenderFunctionCall_freshnessMetadata( array $metadataItems, array $expected ) {
		$factory = $this->getMockHttpFactoryForSuccess( '<b>Hello World</b>', $metadataItems );
		$request = $this->buildAbstractWikiRequest( $factory );

		$result = $request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );

		$this->assertSame( $expected, $result[ 'metadata' ] );
	}

	public static function provideFreshnessMetadata(): array {
		return [
			'cached call, canonical form' => [
				[
					'functionCallCachedOn' => '2026-10-23T10:00:00Z',
					'cachedWikidataEntities' => [ 'Z6', 'Q42', 'L1-F2' ],
					'orchestrationDuration' => '120 ms',
				],
				[
					'functionCallCachedOn' => '2026-10-23T10:00:00Z',
					'cachedWikidataEntities' => [ 'Z6', 'Q42', 'L1-F2' ],
				],
			],
			'fresh call' => [
				[ 'functionCallFreshResult' => '2026-10-23T10:00:00Z' ],
				[ 'functionCallFreshResult' => '2026-10-23T10:00:00Z' ],
			],
			'normal form strings and list' => [
				[
					'functionCallCachedOn' => (object)[ 'Z1K1' => 'Z6', 'Z6K1' => '2026-10-23T10:00:00Z' ],
					'cachedWikidataEntities' => [
						'Z6',
						(object)[ 'Z1K1' => 'Z6', 'Z6K1' => 'Q42' ],
						(object)[ 'Z1K1' => 'Z6', 'Z6K1' => 'P31' ],
					],
				],
				[
					'functionCallCachedOn' => '2026-10-23T10:00:00Z',
					'cachedWikidataEntities' => [ 'Z6', 'Q42', 'P31' ],
				],
			],
			'malformed values are left out' => [
				[
					'functionCallCachedOn' => [ 'Z6', 'not a timestamp' ],
					'cachedWikidataEntities' => 'Q42',
				],
				[],
			],
			'no freshness keys' => [
				[ 'orchestrationDuration' => '120 ms' ],
				[],
			],
		];
	}

	public function testCallRenderFunctionCall_z89k1NotStringLike() {
		// T426297: if Z89K1 doesn't canonicalise to a string (e.g. it's a list),
		// we surface a 400 rather than letting a non-string reach the sanitiser.
		$responseBody = json_encode( [
			'wikilambda_function_call' => [
				'data' => json_encode( [
					'Z22K1' => (object)[
						'Z1K1' => 'Z89',
						'Z89K1' => [ 'Z6', 'not', 'a', 'string' ],
					],
					'Z22K2' => (object)[],
				] ),
			],
		] );
		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);
		$request = $this->buildAbstractWikiRequest( $factory );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ] );
			$this->fail( 'Expected WikifunctionCallException for non-string Z89K1' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::BAD_REQUEST, $e->getHttpStatusCode() );
		}
	}

	/**
	 * (T442987) The fresh-result parameter is sent to Wikifunctions only when asked for.
	 *
	 * @dataProvider provideFreshResult
	 */
	public function testCallRenderFunctionCall_freshResult( bool $freshResult ) {
		$postData = null;
		$factory = $this->getMockHttpFactoryCapturingPostData( $postData );
		$request = $this->buildAbstractWikiRequest( $factory );

		$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], $freshResult );

		$this->assertSame( 'wikilambda_function_call', $postData[ 'action' ] );
		if ( $freshResult ) {
			$this->assertSame( '1', $postData[ 'wikilambda_function_call_fresh-result' ] );
		} else {
			$this->assertArrayNotHasKey( 'wikilambda_function_call_fresh-result', $postData );
		}
	}

	public static function provideFreshResult(): array {
		return [
			'fresh result' => [ true ],
			'cached result allowed' => [ false ],
		];
	}

	/**
	 * (T449037) With the shared secret, the call says who Wikifunctions charges it to,
	 * and signs this without sending the secret.
	 *
	 * @dataProvider provideCallerParams
	 */
	public function testCallRenderFunctionCall_callerParams(
		?string $secret, ?AbstractWikiCaller $caller, array $expected, bool $freshResult = false
	) {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', $secret );
		ConvertibleTimestamp::setFakeTime( 1_800_000_000 );
		$postData = null;
		$factory = $this->getMockHttpFactoryCapturingPostData( $postData );
		$request = $this->buildAbstractWikiRequest( $factory );

		$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], $freshResult, $caller );

		if ( $secret !== null ) {
			$expected[ 'wikilambda_function_call_aw-timestamp' ] = '1800000000';
			$expected[ 'wikilambda_function_call_aw-signature' ] = AbstractWikiCaller::makeSignature(
				$secret, 1_800_000_000, $caller?->name ?? '', $caller?->isNewbie ?? false, $freshResult,
				'{"Z1K1":"Z7"}'
			);
		}

		$callerParams = array_filter(
			$postData,
			static fn ( $key ) => str_starts_with( $key, 'wikilambda_function_call_aw-' ),
			ARRAY_FILTER_USE_KEY
		);
		$this->assertEquals( $expected, $callerParams );
	}

	public static function provideCallerParams(): array {
		return [
			'no secret configured' => [ null, new AbstractWikiCaller( 'Reader', false ), [] ],
			'named caller' => [ 'sesame', new AbstractWikiCaller( 'Reader', false ), [
				'wikilambda_function_call_aw-caller' => 'Reader',
			] ],
			'named newbie' => [ 'sesame', new AbstractWikiCaller( 'Reader', true ), [
				'wikilambda_function_call_aw-caller' => 'Reader',
				'wikilambda_function_call_aw-caller-newbie' => '1',
			] ],
			'fresh result' => [ 'sesame', new AbstractWikiCaller( 'Reader', false ), [
				'wikilambda_function_call_aw-caller' => 'Reader',
			], true ],
			'logged out' => [ 'sesame', null, [
				'wikilambda_function_call_aw-caller' => '',
			] ],
		];
	}

	/**
	 * (T444403) A fresh-result request carries the service account's access token; any other
	 * request stays anonymous, and does not even ask for a token.
	 *
	 * @dataProvider provideFreshResult
	 */
	public function testCallRenderFunctionCall_serviceToken( bool $freshResult ) {
		$headers = [];
		$factory = $this->getMockHttpFactoryWithResponses( [ self::getSuccessResponse() ], $headers );
		$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
		$tokenProvider->expects( $freshResult ? $this->once() : $this->never() )
			->method( 'getToken' )
			->willReturn( 'service-token' );
		$request = $this->buildAbstractWikiRequest( $factory, null, $tokenProvider );

		$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], $freshResult );

		$this->assertCount( 1, $headers );
		$this->assertSame( 'aw-fragment', $headers[ 0 ][ 'X-WikiLambda-Request-Origin' ] );
		if ( $freshResult ) {
			$this->assertSame( 'Bearer service-token', $headers[ 0 ][ 'Authorization' ] );
		} else {
			$this->assertArrayNotHasKey( 'Authorization', $headers[ 0 ] );
		}
	}

	/**
	 * (T444403) When Wikifunctions refuses the cached token, the request is sent once more,
	 * with a new token.
	 */
	public function testCallRenderFunctionCall_refusedTokenIsRenewedOnce() {
		$headers = [];
		$factory = $this->getMockHttpFactoryWithResponses(
			[ self::getRefusedTokenResponse(), self::getSuccessResponse() ],
			$headers
		);
		$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
		$tokenProvider->method( 'getToken' )->willReturnOnConsecutiveCalls( 'old-token', 'new-token' );
		$tokenProvider->expects( $this->once() )->method( 'forgetToken' );
		$logger = new TestLogger( true );
		$this->setLogger( 'WikiLambdaAbstract', $logger );
		$request = $this->buildAbstractWikiRequest( $factory, null, $tokenProvider );

		$response = $request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], true );

		// The logs show that the token was renewed
		$this->assertSame( [ LogLevel::INFO ], array_column( $logger->getBuffer(), 0 ) );
		$this->assertStringContainsString( 'refused the service token', $logger->getBuffer()[ 0 ][ 1 ] );

		$this->assertSame( '<b>Hello World</b>', $response[ 'htmlFragment' ][ 'Z89K1' ] );
		$this->assertCount( 2, $headers );
		$this->assertSame( 'Bearer old-token', $headers[ 0 ][ 'Authorization' ] );
		$this->assertSame( 'Bearer new-token', $headers[ 1 ][ 'Authorization' ] );
	}

	/**
	 * (T444403) A token that Wikifunctions refuses again is not renewed a second time, and
	 * the request fails as a permission error.
	 */
	public function testCallRenderFunctionCall_refusedTokenTwice() {
		$headers = [];
		$factory = $this->getMockHttpFactoryWithResponses(
			[ self::getRefusedTokenResponse(), self::getRefusedTokenResponse() ],
			$headers
		);
		$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
		$tokenProvider->method( 'getToken' )->willReturn( 'service-token' );
		$tokenProvider->expects( $this->once() )->method( 'forgetToken' );
		$request = $this->buildAbstractWikiRequest( $factory, null, $tokenProvider );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], true );
			$this->fail( 'Expected WikifunctionCallException for a refused token' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( 'apierror-abstractwiki_run_fragment-forbidden', $e->getMessageKey() );
			$this->assertSame( HttpStatus::FORBIDDEN, $e->getHttpStatusCode() );
			$this->assertSame( 'mwoauth-invalid-authorization', $e->getApiErrorCode() );
		}
		$this->assertCount( 2, $headers );
	}

	/**
	 * (T444403) Other refusals of our OAuth credentials, e.g. for a blocked service account,
	 * are permission errors, and a new token would not help.
	 */
	public function testCallRenderFunctionCall_otherOAuthRefusal() {
		$headers = [];
		$factory = $this->getMockHttpFactoryWithResponses( [ json_encode( [
			'error' => [ 'code' => 'mwoauth-invalid-authorization-blocked-user' ]
		] ) ], $headers );
		$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
		$tokenProvider->method( 'getToken' )->willReturn( 'service-token' );
		$tokenProvider->expects( $this->never() )->method( 'forgetToken' );
		$request = $this->buildAbstractWikiRequest( $factory, null, $tokenProvider );

		try {
			$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], true );
			$this->fail( 'Expected WikifunctionCallException for a refused account' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( HttpStatus::FORBIDDEN, $e->getHttpStatusCode() );
			$this->assertSame( 'mwoauth-invalid-authorization-blocked-user', $e->getApiErrorCode() );
		}
		$this->assertCount( 1, $headers );
	}

	/**
	 * (T444403) Without a token, a fresh-result request is not sent at all.
	 */
	public function testCallRenderFunctionCall_noTokenFromEndpoint() {
		$factory = $this->createMock( HttpRequestFactory::class );
		$factory->expects( $this->never() )->method( 'create' );
		$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
		$tokenProvider->method( 'getToken' )->willThrowException( new WikifunctionCallException(
			'apierror-abstractwiki_run_fragment-service-unavailable',
			HttpStatus::SERVICE_UNAVAILABLE
		) );
		$request = $this->buildAbstractWikiRequest( $factory, null, $tokenProvider );

		$this->expectException( WikifunctionCallException::class );
		$request->callRenderFunctionCall( [ 'Z1K1' => 'Z7' ], true );
	}

	// fetchRenderedAWFragment
	// =======================

	public function testFetchRenderedAWFragment_passesFreshResult() {
		// (T442987) A request for a fresh render reaches Wikifunctions
		$postData = null;
		$factory = $this->getMockHttpFactoryCapturingPostData( $postData );
		$request = $this->buildAbstractWikiRequest( $factory );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
			/* freshResult= */ true
		);

		$this->assertTrue( $result[ 'success' ] );
		$this->assertSame( '1', $postData[ 'wikilambda_function_call_fresh-result' ] );
	}

	public function testFetchRenderedAWFragment_success() {
		$htmlContent = '<b>Hello World</b>';

		// Mock the httpRequestFactory for a successful response
		$factory = $this->getMockHttpFactoryForSuccess( $htmlContent );

		// Mock the fragmentStore for the expected setter call
		$fragmentStore = $this->getMockFragmentStoreForSetter( [
			'topicQid' => 'Q42',
			'languageZid' => 'Z1002',
			'datetime' => '20260514040500',
			'fragmentKey' => 'hashed-fragment',
			'value' => [ 'success' => true, 'value' => $htmlContent, 'renderDate' => '20260514040500' ]
		] );

		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		// Assert returned structure
		$this->assertTrue( $result[ 'success' ] );
		$this->assertArrayHasKey( 'value', $result );
		// (T441561) The returned value has the render date, as the stored one does
		$this->assertSame( '20260514040500', $result[ 'renderDate' ] );
		// No freshness metadata in the response, so no 'metadata' key stored
		$this->assertArrayNotHasKey( 'metadata', $result );
	}

	public function testFetchRenderedAWFragment_successStoresFreshnessMetadata() {
		// (T441561) The render's freshness metadata is stored with the fragment
		$htmlContent = '<b>Hello World</b>';
		$freshnessMetadata = [
			'functionCallCachedOn' => '2026-10-23T10:00:00Z',
			'cachedWikidataEntities' => [ 'Z6', 'Q42' ],
		];
		$factory = $this->getMockHttpFactoryForSuccess( $htmlContent, $freshnessMetadata );

		$expectedValue = [
			'success' => true,
			'value' => $htmlContent,
			'metadata' => $freshnessMetadata,
			'renderDate' => '20260514040500'
		];
		$fragmentStore = $this->getMockFragmentStoreForSetter( [
			'topicQid' => 'Q42',
			'languageZid' => 'Z1002',
			'datetime' => '20260514040500',
			'fragmentKey' => 'hashed-fragment',
			'value' => $expectedValue
		] );

		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		$this->assertSame( $expectedValue, $result );
	}

	public function testFetchRenderedAWFragment_userErrorWithoutZError() {
		// API-level 400: the remote API rejected the request before execution.
		// No ZError is present — just an HTTP error code.
		$responseBody = json_encode( [
			'error' => [ 'code' => 'bad-input', 'info' => 'Bad input' ]
		] );
		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			HttpStatus::BAD_REQUEST
		);

		// Mock the fragmentStore to be called with the failed fragment
		$fragmentStore = $this->getMockFragmentStoreForSetter( [
			'topicQid' => 'Q42',
			'languageZid' => 'Z1002',
			'datetime' => '20260514040500',
			'fragmentKey' => 'hashed-fragment',
			'value' => [
				'success' => false,
				'value' => [
					'msg' => 'apierror-abstractwiki_run_fragment-bad-fragment',
					'httpStatusCode' => 400,
					'zerror' => null,
					'params' => []
				],
				'renderDate' => '20260514040500'
			]
		] );

		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		// Assert failure result without a ZError
		$this->assertFalse( $result[ 'success' ] );
		$this->assertNull( $result[ 'value' ][ 'zerror' ] );
	}

	public function testFetchRenderedAWFragment_userErrorWithZError() {
		// Z579: Reached concurrent evaluator call limit in orchestrator
		// http 429: Too many requests
		$zerrorType = 'Z579';
		$httpStatusCode = 429;
		$factory = $this->getMockHttpFactoryForVoidZError( $zerrorType, $httpStatusCode );

		// Mock the fragmentStore to be called with the failed fragment
		$zerror = $this->mockZErrorFromZErrorType( $zerrorType );
		$fragmentStore = $this->getMockFragmentStoreForSetter( [
			'topicQid' => 'Q42',
			'languageZid' => 'Z1002',
			'datetime' => '20260514040500',
			'fragmentKey' => 'hashed-fragment',
			'value' => [
				'success' => false,
				'value' => [
					'msg' => 'apierror-abstractwiki_run_fragment-returned-zerror',
					'httpStatusCode' => $httpStatusCode,
					'zerror' => $zerror,
					'params' => [ $zerrorType ]
				],
				'renderDate' => '20260514040500'
			]
		] );

		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		// Assert failure result with a ZError present
		$this->assertFalse( $result[ 'success' ] );
		$this->assertNotNull( $result[ 'value' ][ 'zerror' ] );
		$this->assertSame( $zerrorType, $result[ 'value' ][ 'zerror' ]->Z5K1 );
	}

	public function testFetchRenderedAWFragment_userErrorStoresFreshnessMetadata() {
		// (T441561) A failure caused by the content is stored for a month; its provenance
		// can explain it, e.g. an outdated cached Wikidata entity
		$zerrorType = 'Z507';
		$httpStatusCode = 400;
		$freshnessMetadata = [
			'functionCallCachedOn' => '2026-10-23T10:00:00Z',
			'cachedWikidataEntities' => [ 'Z6', 'L1-F2' ]
		];
		$factory = $this->getMockHttpFactoryForVoidZError( $zerrorType, $httpStatusCode, $freshnessMetadata );

		$expectedValue = [
			'success' => false,
			'value' => [
				'msg' => 'apierror-abstractwiki_run_fragment-returned-zerror',
				'httpStatusCode' => $httpStatusCode,
				'zerror' => $this->mockZErrorFromZErrorType( $zerrorType ),
				'params' => [ $zerrorType ]
			],
			'metadata' => $freshnessMetadata,
			'renderDate' => '20260514040500'
		];
		$fragmentStore = $this->getMockFragmentStoreForSetter( [
			'topicQid' => 'Q42',
			'languageZid' => 'Z1002',
			'datetime' => '20260514040500',
			'fragmentKey' => 'hashed-fragment',
			'value' => $expectedValue
		] );

		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		$this->assertFalse( $result[ 'success' ] );
		$this->assertSame( $freshnessMetadata, $result[ 'metadata' ] );
	}

	/**
	 * (T444403) A failed render that Wikifunctions answered with an API error logs that error's
	 * code, so that e.g. a blocked service account can be told from a refused token, but the
	 * stored failure keeps its usual shape.
	 */
	public function testFetchRenderedAWFragment_logsApiErrorCode() {
		$logger = new TestLogger( true, null, true );
		$this->setLogger( 'WikiLambdaAbstract', $logger );

		$headers = [];
		$factory = $this->getMockHttpFactoryWithResponses( [ json_encode( [
			'error' => [ 'code' => 'mwoauth-invalid-authorization-blocked-user' ]
		] ) ], $headers );
		$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
		$tokenProvider->method( 'getToken' )->willReturn( 'service-token' );
		$storedValue = null;
		$fragmentStore = $this->createMock( AWFragmentStore::class );
		$fragmentStore->method( 'setRenderedAWFragment' )
			->willReturnCallback( static function ( $qid, $language, $datetime, $key, $value ) use ( &$storedValue ) {
				$storedValue = $value;
				return true;
			} );
		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore, $tokenProvider );

		$request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
			/* freshResult= */ true
		);

		$warnings = array_values( array_filter(
			$logger->getBuffer(),
			static fn ( $entry ) => $entry[ 0 ] === LogLevel::WARNING
		) );
		$this->assertCount( 1, $warnings );
		$this->assertSame( 'mwoauth-invalid-authorization-blocked-user', $warnings[ 0 ][ 2 ][ 'apiErrorCode' ] );
		$this->assertSame( 'apierror-abstractwiki_run_fragment-forbidden', $storedValue[ 'value' ][ 'msg' ] );
		$this->assertArrayNotHasKey( 'apiErrorCode', $storedValue[ 'value' ] );
	}

	/**
	 * The log level of a failed render depends on who is at fault: the fragment (quiet),
	 * our services (noisy), or nobody we know of (an error, so that we triage it).
	 *
	 * @dataProvider provideErrorLogLevels
	 */
	public function testFetchRenderedAWFragment_errorLogLevel(
		string $zerrorType,
		int $httpStatusCode,
		string $expectedLogLevel
	) {
		$logger = new TestLogger( true );
		$this->setLogger( 'WikiLambdaAbstract', $logger );

		$factory = $this->getMockHttpFactoryForVoidZError( $zerrorType, $httpStatusCode );
		$request = $this->buildAbstractWikiRequest( $factory );

		$request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		$this->assertSame(
			[ $expectedLogLevel ],
			array_column( $logger->getBuffer(), 0 ),
			"An http $httpStatusCode failure must be logged as '$expectedLogLevel'"
		);
	}

	public static function provideErrorLogLevels(): array {
		return [
			// Errors that the fragment caused: quiet
			'error_in_evaluation (Z507) -> http 400' => [ 'Z507', 400, LogLevel::INFO ],
			// (T434117) A missing ZID is the fragment's fault, not ours
			'id_not_found (Z504) -> http 404' => [ 'Z504', 404, LogLevel::INFO ],
			'resolved_object_without_z2k2 (Z513) -> http 409' => [ 'Z513', 409, LogLevel::INFO ],
			'unknown_error (Z500) -> http 422' => [ 'Z500', 422, LogLevel::INFO ],
			// The limit on the sub-calls of one call: the fragment caused it, so quiet
			'orchestrator_rate_limit (Z570) -> http 429' => [ 'Z570', 429, LogLevel::INFO ],
			// Rate limits: expected under load, and the job tries again, so quiet
			'evaluator_rate_limit (Z571) -> http 429' => [ 'Z571', 429, LogLevel::INFO ],
			// Errors that our services caused, or load problems: noisy
			'user_not_permitted_to_evaluate_function (Z559) -> http 401' => [ 'Z559', 401, LogLevel::WARNING ],
			'disallowed_root_object (Z553) -> http 403' => [ 'Z553', 403, LogLevel::WARNING ],
			'orchestrator_time_limit (Z574) -> http 408' => [ 'Z574', 408, LogLevel::WARNING ],
			'api_failure (Z530) -> http 500' => [ 'Z530', 500, LogLevel::WARNING ],
			'not configured -> http 501' => [ 'Z530', 501, LogLevel::WARNING ],
			'invalid_orchestrator_result (Z577) -> http 502' => [ 'Z577', 502, LogLevel::WARNING ],
			'service unavailable -> http 503' => [ 'Z530', 503, LogLevel::WARNING ],
			'evaluator_wasm_limit (Z576) -> http 504' => [ 'Z576', 504, LogLevel::WARNING ],
			// A status code that no mapping emits: we must notice it
			'unmapped http 418' => [ 'Z500', 418, LogLevel::ERROR ],
		];
	}

	/**
	 * @dataProvider provideServerErrors
	 */
	public function testFetchRenderedAWFragment_serverError(
		string $responseBody,
		int $responseHttpStatus,
		int $expectedHttpStatus,
		string $expectedErrorMsg
	) {
		// Mock http factory to return the server error
		$factory = $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			$responseHttpStatus
		);

		$fragmentStore = $this->getMockFragmentStoreForSetter( [
			'topicQid' => 'Q42',
			'languageZid' => 'Z1002',
			'datetime' => '20260514040500',
			'fragmentKey' => 'hashed-fragment',
			'value' => [
				'success' => false,
				'value' => [
					'msg' => $expectedErrorMsg,
					'httpStatusCode' => $expectedHttpStatus,
					'zerror' => null,
					'params' => []
				],
				'renderDate' => '20260514040500'
			]
		] );

		$request = $this->buildAbstractWikiRequest( $factory, $fragmentStore );

		$result = $request->fetchRenderedAWFragment(
			/* fragment= */ [ 'Z1K1' => 'Z7' ],
			/* topicQid= */ 'Q42',
			/* languageZid= */ 'Z1002',
			/* datetime= */ '20260514040500',
			/* fragmentKey= */ 'hashed-fragment',
		);

		// Assert failure result
		$this->assertFalse( $result[ 'success' ] );
	}

	public static function provideServerErrors(): array {
		return [
			'500 internal server error' => [
				json_encode( [ 'error' => [ 'code' => 'internal', 'info' => 'Error' ] ] ),
				HttpStatus::INTERNAL_SERVER_ERROR,
				HttpStatus::INTERNAL_SERVER_ERROR,
				'apierror-abstractwiki_run_fragment-unknown-error'
			],
			'503 service unavailable' => [
				json_encode( [ 'error' => [ 'code' => 'timeout', 'info' => 'Timeout' ] ] ),
				HttpStatus::SERVICE_UNAVAILABLE,
				HttpStatus::SERVICE_UNAVAILABLE,
				'apierror-abstractwiki_run_fragment-service-unavailable'
			],
			'429 too many requests' => [
				json_encode( [ 'error' => [ 'code' => 'ratelimited', 'info' => 'Rate limited' ] ] ),
				HttpStatus::TOO_MANY_REQUESTS,
				HttpStatus::TOO_MANY_REQUESTS,
				'apierror-abstractwiki_run_fragment-rate-limited'
			],
			'non-JSON response causes unknown error' => [
				'this is not JSON at all',
				HttpStatus::OK,
				HttpStatus::INTERNAL_SERVER_ERROR,
				'apierror-abstractwiki_run_fragment-unknown-error'
			],
		];
	}

	// Helpers
	// =======

	/**
	 * Create an AbstractWikiRequest instance with an optional mock HttpRequestFactory.
	 *
	 * @param HttpRequestFactory|null $factory
	 * @param AWFragmentStore|null $fragmentStore
	 * @param OAuthClientTokenProvider|null $tokenProvider Default: no OAuth client
	 * @return AbstractWikiRequest
	 */
	private function buildAbstractWikiRequest(
		?HttpRequestFactory $factory = null,
		?AWFragmentStore $fragmentStore = null,
		?OAuthClientTokenProvider $tokenProvider = null
	): AbstractWikiRequest {
		// If no input, Create a basic mock for HttpRequestFactory
		if ( $factory === null ) {
			$factory = $this->createMock( HttpRequestFactory::class );
		}
		// If no input, create a basic mock for AWFragmentStore
		if ( $fragmentStore === null ) {
			$fragmentStore = $this->createMock( AWFragmentStore::class );
		}

		// If no input, this wiki has no OAuth client, so its requests stay anonymous
		if ( $tokenProvider === null ) {
			$tokenProvider = $this->createMock( OAuthClientTokenProvider::class );
			$tokenProvider->method( 'getToken' )->willReturn( null );
		}

		$config = $this->getServiceContainer()->getMainConfig();
		$fragmentRenderer = WikiLambdaServices::getPFragmentRenderer();
		$statsFactory = $this->getServiceContainer()->getStatsFactory();

		return new AbstractWikiRequest(
			$config,
			$factory,
			$fragmentStore,
			$fragmentRenderer,
			$tokenProvider,
			$statsFactory
		);
	}

	/**
	 * Build a mock HttpRequestFactory that returns a preconfigured MWHttpRequest.
	 *
	 * @param StatusValue $status Return value for execute()
	 * @param string $content Return value for getContent()
	 * @param int $httpStatusCode Return value for getStatus()
	 * @return HttpRequestFactory
	 */
	private function getMockHttpFactory(
		StatusValue $status,
		string $content,
		int $httpStatusCode
	): HttpRequestFactory {
		$httpRequest = $this->createMock( MWHttpRequest::class );
		$httpRequest->method( 'execute' )->willReturn( $status );
		$httpRequest->method( 'getContent' )->willReturn( $content );
		$httpRequest->method( 'getStatus' )->willReturn( $httpStatusCode );
		$httpRequest
			->expects( $this->once() )
			->method( 'setHeader' )
			->with( 'X-WikiLambda-Request-Origin', 'aw-fragment' );

		$factory = $this->createMock( HttpRequestFactory::class );
		$factory->method( 'create' )
			->willReturnCallback( function ( $url ) use ( $httpRequest ) {
				// The action must be present in the URL query string (not just the POST body)
				// so it shows up in HTTP-layer logs on the remote wiki.
				$this->assertStringContainsString(
					'action=wikilambda_function_call',
					$url,
					'API URL must include the action=wikilambda_function_call query parameter'
				);
				return $httpRequest;
			} );

		return $factory;
	}

	/**
	 * Build a mock HttpRequestFactory whose requests answer with the given contents, one per
	 * request, with HTTP status 200, and record the headers of each request.
	 *
	 * @param string[] $contents
	 * @param array &$headers Set to one array of header name => value per request
	 * @return HttpRequestFactory
	 */
	private function getMockHttpFactoryWithResponses( array $contents, array &$headers ): HttpRequestFactory {
		$factory = $this->createMock( HttpRequestFactory::class );
		$factory->expects( $this->exactly( count( $contents ) ) )
			->method( 'create' )
			->willReturnCallback( function () use ( &$contents, &$headers ) {
				$index = count( $headers );
				$headers[ $index ] = [];
				$httpRequest = $this->createMock( MWHttpRequest::class );
				$httpRequest->method( 'execute' )->willReturn( StatusValue::newGood() );
				$httpRequest->method( 'getContent' )->willReturn( array_shift( $contents ) );
				$httpRequest->method( 'getStatus' )->willReturn( 200 );
				$httpRequest->method( 'setHeader' )
					->willReturnCallback( static function ( $name, $value ) use ( &$headers, $index ) {
						$headers[ $index ][ $name ] = $value;
					} );
				return $httpRequest;
			} );
		return $factory;
	}

	private static function getSuccessResponse(): string {
		return json_encode( [
			'wikilambda_function_call' => [
				'data' => json_encode( [
					'Z22K1' => (object)[ 'Z1K1' => 'Z89', 'Z89K1' => '<b>Hello World</b>' ],
					'Z22K2' => (object)[]
				] )
			]
		] );
	}

	/**
	 * The answer of the OAuth extension to a token that it does not accept
	 *
	 * @return string
	 */
	private static function getRefusedTokenResponse(): string {
		return json_encode( [ 'error' => [ 'code' => 'mwoauth-invalid-authorization' ] ] );
	}

	/**
	 * Build a mock HttpRequestFactory that returns a successful Z89 HTML fragment response,
	 * and captures the POST parameters of the request.
	 *
	 * @param array|null &$postData Set to the request's POST parameters
	 * @return HttpRequestFactory
	 */
	private function getMockHttpFactoryCapturingPostData( ?array &$postData ): HttpRequestFactory {
		$httpRequest = $this->createMock( MWHttpRequest::class );
		$httpRequest->method( 'execute' )->willReturn( StatusValue::newGood() );
		$httpRequest->method( 'getContent' )->willReturn( json_encode( [
			'wikilambda_function_call' => [
				'data' => json_encode( [
					'Z22K1' => (object)[ 'Z1K1' => 'Z89', 'Z89K1' => '<b>Hello World</b>' ],
					'Z22K2' => (object)[]
				] )
			]
		] ) );
		$httpRequest->method( 'getStatus' )->willReturn( 200 );
		// No credentials yet: only the origin header is set (see getServiceAuthHeaders())
		$httpRequest->expects( $this->once() )
			->method( 'setHeader' )
			->with( 'X-WikiLambda-Request-Origin', 'aw-fragment' );

		$factory = $this->createMock( HttpRequestFactory::class );
		$factory->method( 'create' )
			->willReturnCallback( static function ( $url, $options ) use ( $httpRequest, &$postData ) {
				$postData = $options[ 'postData' ];
				return $httpRequest;
			} );
		return $factory;
	}

	/**
	 * Build a mock HttpRequestFactory that returns a successful Z89 HTML fragment response.
	 *
	 * @param string $htmlContent The HTML string to place in Z89K1
	 * @param array $metadataItems Key-value pairs to place in the Z22K2 metadata map
	 * @return HttpRequestFactory
	 */
	private function getMockHttpFactoryForSuccess(
		string $htmlContent,
		array $metadataItems = []
	): HttpRequestFactory {
		$metadata = (object)[];
		if ( $metadataItems ) {
			$mapItems = [];
			foreach ( $metadataItems as $key => $value ) {
				$mapItems[] = (object)[ 'K1' => $key, 'K2' => $value ];
			}
			$metadata = (object)[ 'K1' => [ 'Z882', ...$mapItems ] ];
		}

		$responseBody = json_encode( [
			'wikilambda_function_call' => [
				'data' => json_encode( [
					'Z22K1' => (object)[
						'Z1K1' => 'Z89',
						'Z89K1' => $htmlContent
					],
					'Z22K2' => $metadata
				] )
			]
		] );

		return $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);
	}

	/**
	 * Mock the returned zerror; even if the keys might not be accurate, this is not
	 * important for this mock, we hardcode one K1 for the given error type.
	 *
	 * @param string $zerrorType
	 * @return \stdClass
	 */
	private function mockZErrorFromZErrorType( $zerrorType ): \stdClass {
		$zerrorKey = $zerrorType . 'K1';
		$zerror = (object)[
			'Z1K1' => 'Z5',
			'Z5K1' => $zerrorType,
			'Z5K2' => (object)[
				'Z1K1' => (object)[
					'Z1K1' => 'Z7',
					'Z7K1' => 'Z825',
					'Z825K1' => $zerrorType
				],
				$zerrorKey => 'err msg'
			]
		];
		return $zerror;
	}

	/**
	 * Build a mock HttpRequestFactory that returns a Void (Z24) response with a
	 * ZError in the response metadata. The Http request returns OK/200, and the
	 * response body contains:
	 * * success: true for orchestrator responses < 500, false for orchestrator responses >= 500
	 * * body: with void value (Z22K1) and the zerror inside the metadata (Z22K2)
	 * * orchestratorHttpStatusCode: with the http status code returned by the orchestrator endpoint
	 *
	 * @param string $zerrorType
	 * @param int $httpStatus
	 * @param array $metadataItems Other key-value pairs to place in the Z22K2 metadata map
	 * @return HttpRequestFactory
	 */
	private function getMockHttpFactoryForVoidZError(
		$zerrorType,
		$httpStatus,
		array $metadataItems = []
	): HttpRequestFactory {
		$zerror = $this->mockZErrorFromZErrorType( $zerrorType );
		$mapItems = [ (object)[ 'K1' => 'errors', 'K2' => $zerror ] ];
		foreach ( $metadataItems as $key => $value ) {
			$mapItems[] = (object)[ 'K1' => $key, 'K2' => $value ];
		}
		$metadata = (object)[
			'K1' => [ 'Z882', ...$mapItems ]
		];

		$responseBody = json_encode( [
			'wikilambda_function_call' => [
				// success comes false for all errors > 500
				'success' => ( $httpStatus < 500 ),
				// data contains void and the error metadata
				'data' => json_encode( [
					'Z22K1' => 'Z24',
					'Z22K2' => $metadata
				] ),
				'orchestratorHttpStatusCode' => $httpStatus
			]
		] );

		// In this case, the API returns http 200, and the error
		// details, are inside the response body.
		return $this->getMockHttpFactory(
			StatusValue::newGood(),
			$responseBody,
			200
		);
	}

	/**
	 * Build a mock AWFragmentStore that captures the setter arguments and
	 * asserts they are the expected values.
	 *
	 * @param array $expected
	 * @return AWFragmentStore
	 */
	private function getMockFragmentStoreForSetter( $expected ): AWFragmentStore {
		$fragmentStore = $this->createMock( AWFragmentStore::class );

		$fragmentStore->expects( $this->once() )
			->method( 'setRenderedAWFragment' )
			->with(
				$expected[ 'topicQid' ],
				$expected[ 'languageZid' ],
				$expected[ 'datetime' ],
				$expected[ 'fragmentKey' ],
				$expected[ 'value' ]
			)
			->willReturn( true );

		return $fragmentStore;
	}
}
