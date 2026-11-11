<?php
/**
 * WikiLambda test suite for the OAuthClientTokenProvider class
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\WikiLambda\AbstractContent\OAuthClientTokenProvider;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\WikifunctionCallException;
use MediaWiki\Http\HttpRequestFactory;
use MediaWiki\Http\MWHttpRequest;
use MediaWikiIntegrationTestCase;
use Psr\Log\NullLogger;
use StatusValue;
use TestLogger;
use Wikimedia\ObjectCache\HashBagOStuff;
use Wikimedia\ObjectCache\WANObjectCache;

/**
 * @covers \MediaWiki\Extension\WikiLambda\AbstractContent\OAuthClientTokenProvider
 */
class OAuthClientTokenProviderTest extends MediaWikiIntegrationTestCase {

	private const CLIENT_ID = 'abstract-wiki-client';
	private const CLIENT_SECRET = 'very-secret';

	private const DEFAULT_CONFIG = [
		'WikiLambdaAbstractServiceClientId' => self::CLIENT_ID,
		'WikiLambdaAbstractServiceClientSecret' => self::CLIENT_SECRET,
		'WikiLambdaAbstractServiceTokenUrl' => null,
		'WikiLambdaClientTargetAPI' => 'https://wikifunctions.test',
	];

	public static function provideIncompleteClient(): array {
		return [
			'no client' => [ null, null ],
			'no secret' => [ self::CLIENT_ID, null ],
			'no client ID' => [ null, self::CLIENT_SECRET ],
		];
	}

	/**
	 * @dataProvider provideIncompleteClient
	 */
	public function testGetToken_noClient( ?string $clientId, ?string $clientSecret ): void {
		$factory = $this->createMock( HttpRequestFactory::class );
		$factory->expects( $this->never() )->method( 'create' );
		$provider = $this->makeProvider( $factory, [
			'WikiLambdaAbstractServiceClientId' => $clientId,
			'WikiLambdaAbstractServiceClientSecret' => $clientSecret,
		] );

		$this->assertFalse( $provider->isConfigured() );
		$this->assertNull( $provider->getToken() );
	}

	public function testGetToken_requestsWithClientCredentials(): void {
		$url = null;
		$options = null;
		$factory = $this->makeFactory( [ [ 'access_token' => 'token-1', 'expires_in' => 3600 ] ], $url, $options );
		$provider = $this->makeProvider( $factory );

		$this->assertTrue( $provider->isConfigured() );
		$this->assertSame( 'token-1', $provider->getToken() );
		$this->assertSame( 'https://wikifunctions.test/w/rest.php/oauth2/access_token', $url );
		$this->assertSame( 'POST', $options[ 'method' ] );
		$this->assertSame( [
			'grant_type' => 'client_credentials',
			'client_id' => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
		], $options[ 'postData' ] );
	}

	public function testGetToken_configuredTokenUrl(): void {
		$url = null;
		$factory = $this->makeFactory( [ [ 'access_token' => 'token-1', 'expires_in' => 3600 ] ], $url );
		$provider = $this->makeProvider( $factory, [
			'WikiLambdaAbstractServiceTokenUrl' => 'https://meta.wiki.test/w/rest.php/oauth2/access_token',
		] );

		$provider->getToken();

		$this->assertSame( 'https://meta.wiki.test/w/rest.php/oauth2/access_token', $url );
	}

	public function testGetToken_cachesTheToken(): void {
		$factory = $this->makeFactory( [ [ 'access_token' => 'token-1', 'expires_in' => 3600 ] ] );
		$provider = $this->makeProvider( $factory );

		$this->assertSame( 'token-1', $provider->getToken() );
		// The factory expects one request only
		$this->assertSame( 'token-1', $provider->getToken() );
	}

	public function testForgetToken_requestsANewToken(): void {
		$factory = $this->makeFactory( [
			[ 'access_token' => 'token-1', 'expires_in' => 3600 ],
			[ 'access_token' => 'token-2', 'expires_in' => 3600 ],
		] );
		$provider = $this->makeProvider( $factory );

		$this->assertSame( 'token-1', $provider->getToken() );
		$provider->forgetToken();
		$this->assertSame( 'token-2', $provider->getToken() );
	}

	public static function provideFailedTokenRequest(): array {
		return [
			'refused' => [ StatusValue::newFatal( 'http-bad-status' ), 401, [ 'error' => 'invalid_client' ] ],
			'unreachable' => [ StatusValue::newFatal( 'http-request-error' ), 0, null ],
			'no token' => [ StatusValue::newGood(), 200, [ 'expires_in' => 3600 ] ],
			'no expiry' => [ StatusValue::newGood(), 200, [ 'access_token' => 'token-1' ] ],
		];
	}

	/**
	 * @dataProvider provideFailedTokenRequest
	 */
	public function testGetToken_failure( StatusValue $status, int $httpStatus, ?array $response ): void {
		$factory = $this->makeFactory( [ $response, $response ], $url, $options, $status, $httpStatus );
		$logger = new TestLogger( true );
		$provider = $this->makeProvider( $factory, [], $logger );

		try {
			$provider->getToken();
			$this->fail( 'Expected WikifunctionCallException when the endpoint gives no token' );
		} catch ( WikifunctionCallException $e ) {
			$this->assertSame( 'apierror-abstractwiki_run_fragment-service-unavailable', $e->getMessageKey() );
			$this->assertSame( HttpStatus::SERVICE_UNAVAILABLE, $e->getHttpStatusCode() );
		}

		// The failure is logged, without the credentials
		$this->assertNotEmpty( $logger->getBuffer() );
		$this->assertStringNotContainsString( self::CLIENT_SECRET, serialize( $logger->getBuffer() ) );

		// A failure is not cached: the next call asks again
		$this->expectException( WikifunctionCallException::class );
		$provider->getToken();
	}

	/**
	 * @param HttpRequestFactory $factory
	 * @param array $config Overrides of DEFAULT_CONFIG
	 * @param TestLogger|null $logger
	 * @return OAuthClientTokenProvider
	 */
	private function makeProvider(
		HttpRequestFactory $factory,
		array $config = [],
		?TestLogger $logger = null
	): OAuthClientTokenProvider {
		return new OAuthClientTokenProvider(
			new HashConfig( $config + self::DEFAULT_CONFIG ),
			$factory,
			new WANObjectCache( [ 'cache' => new HashBagOStuff() ] ),
			$logger ?? new NullLogger()
		);
	}

	/**
	 * Build a mock HttpRequestFactory that expects one token request per response, and
	 * records the URL and options of the last one.
	 *
	 * @param array $responses Decoded response of each request, or null for no content
	 * @param string|null &$url
	 * @param array|null &$options
	 * @param StatusValue|null $status
	 * @param int $httpStatus
	 * @return HttpRequestFactory
	 */
	private function makeFactory(
		array $responses,
		?string &$url = null,
		?array &$options = null,
		?StatusValue $status = null,
		int $httpStatus = 200
	): HttpRequestFactory {
		$factory = $this->createMock( HttpRequestFactory::class );
		$factory->expects( $this->exactly( count( $responses ) ) )
			->method( 'create' )
			->willReturnCallback( function ( $requestUrl, $requestOptions ) use (
				&$responses, &$url, &$options, $status, $httpStatus
			) {
				$url = $requestUrl;
				$options = $requestOptions;
				$response = array_shift( $responses );
				$request = $this->createMock( MWHttpRequest::class );
				$request->method( 'execute' )->willReturn( $status ?? StatusValue::newGood() );
				$request->method( 'getContent' )->willReturn( $response === null ? '' : json_encode( $response ) );
				$request->method( 'getStatus' )->willReturn( $httpStatus );
				return $request;
			} );
		return $factory;
	}
}
