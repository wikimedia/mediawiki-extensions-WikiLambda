<?php
/**
 * WikiLambda OAuth client token provider
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\AbstractContent;

use MediaWiki\Config\Config;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\WikifunctionCallException;
use MediaWiki\Http\HttpRequestFactory;
use Psr\Log\LoggerInterface;
use Wikimedia\ObjectCache\WANObjectCache;

/**
 * Gets an OAuth 2 access token for this wiki's OAuth client, with which it calls Wikifunctions
 * for requests that need more rights than an anonymous caller has, such as fresh results.
 * (T444403)
 *
 * The client is a confidential one that uses the client credentials grant. The token is
 * issued to the client, and acts as the account that owns the client, the AW "service account"
 * (T420297). The token is cached until shortly before it expires.
 *
 * The client secret and the token are credentials: never log them.
 */
class OAuthClientTokenProvider {

	/** Seconds before its expiry at which a cached token is no longer used */
	private const EXPIRY_MARGIN = 60;

	public function __construct(
		private readonly Config $config,
		private readonly HttpRequestFactory $httpRequestFactory,
		private readonly WANObjectCache $cache,
		private readonly LoggerInterface $logger
	) {
	}

	/**
	 * Whether this wiki has an OAuth client for its service account.
	 *
	 * @return bool
	 */
	public function isConfigured(): bool {
		return $this->config->get( 'WikiLambdaAbstractServiceClientId' ) &&
			$this->config->get( 'WikiLambdaAbstractServiceClientSecret' );
	}

	/**
	 * Returns an access token for the OAuth client owned by the AW service account, or null if
	 * this wiki has no client, in which case requests to Wikifunctions stay anonymous.
	 *
	 * @return string|null
	 * @throws WikifunctionCallException if the token endpoint gives no token
	 */
	public function getToken(): ?string {
		if ( !$this->isConfigured() ) {
			return null;
		}

		$token = $this->cache->getWithSetCallback(
			$this->getCacheKey(),
			WANObjectCache::TTL_HOUR,
			function ( $oldValue, &$ttl ) {
				$response = $this->requestToken();
				if ( $response === null ) {
					// Do not cache a failure
					return false;
				}
				$ttl = max( 1, $response[ 'expires_in' ] - self::EXPIRY_MARGIN );
				return $response[ 'access_token' ];
			}
		);

		if ( !is_string( $token ) ) {
			throw new WikifunctionCallException(
				'apierror-abstractwiki_run_fragment-service-unavailable',
				HttpStatus::SERVICE_UNAVAILABLE
			);
		}
		return $token;
	}

	/**
	 * Forgets the cached token, e.g. after Wikifunctions refused it, so that the next
	 * getToken() asks the token endpoint for a new one.
	 */
	public function forgetToken(): void {
		$this->cache->delete( $this->getCacheKey() );
	}

	/**
	 * Asks the token endpoint for a new token.
	 *
	 * @return array{access_token:string,expires_in:int}|null Null on any failure
	 */
	private function requestToken(): ?array {
		$tokenUrl = $this->getTokenUrl();
		if ( !$tokenUrl ) {
			$this->logger->error( __METHOD__ . ': no token endpoint for the service account' );
			return null;
		}

		$request = $this->httpRequestFactory->create(
			$tokenUrl,
			[
				'method' => 'POST',
				'postData' => [
					'grant_type' => 'client_credentials',
					'client_id' => $this->config->get( 'WikiLambdaAbstractServiceClientId' ),
					'client_secret' => $this->config->get( 'WikiLambdaAbstractServiceClientSecret' ),
				],
			],
			__METHOD__
		);
		$status = $request->execute();
		$response = json_decode( $request->getContent(), true );

		if (
			!$status->isOK() ||
			!is_array( $response ) ||
			!is_string( $response[ 'access_token' ] ?? null ) ||
			!is_int( $response[ 'expires_in' ] ?? null )
		) {
			// Log only the error code of the response, never the response itself
			$this->logger->error(
				__METHOD__ . ': the token endpoint gave no token for the service account',
				[
					'tokenUrl' => $tokenUrl,
					'httpStatusCode' => $request->getStatus(),
					'error' => is_array( $response ) ? (string)( $response[ 'error' ] ?? '' ) : '',
				]
			);
			return null;
		}

		return [
			'access_token' => $response[ 'access_token' ],
			'expires_in' => $response[ 'expires_in' ],
		];
	}

	/**
	 * The OAuth 2 token endpoint: as configured, or else that of the Wikifunctions
	 * target API.
	 *
	 * @return string|null
	 */
	private function getTokenUrl(): ?string {
		$tokenUrl = $this->config->get( 'WikiLambdaAbstractServiceTokenUrl' );
		if ( $tokenUrl ) {
			return $tokenUrl;
		}
		$targetUrl = $this->config->get( 'WikiLambdaClientTargetAPI' );
		return $targetUrl ? $targetUrl . '/w/rest.php/oauth2/access_token' : null;
	}

	/**
	 * One token per client. The key does not contain the secret.
	 *
	 * @return string
	 */
	private function getCacheKey(): string {
		return $this->cache->makeGlobalKey(
			'WikiLambda-service-token',
			sha1( (string)$this->config->get( 'WikiLambdaAbstractServiceClientId' ) )
		);
	}
}
