<?php
/**
 * WikiLambda Service Wiring
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda;

use GuzzleHttp\Client;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiConfigProvider;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiIntegrationStore;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRemovalReasonStore;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRequest;
use MediaWiki\Extension\WikiLambda\AbstractContent\OAuthClientTokenProvider;
use MediaWiki\Extension\WikiLambda\Authorization\ZObjectAuthorization;
use MediaWiki\Extension\WikiLambda\AWStorage\AWArticleStore;
use MediaWiki\Extension\WikiLambda\AWStorage\AWFragmentStore;
use MediaWiki\Extension\WikiLambda\Cache\MemcachedWrapper;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsClientStore;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsFragmentStore;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsUsageStore;
use MediaWiki\Extension\WikiLambda\Language\WikifunctionsLanguageFactory;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Renderer\WikifunctionsFragmentImageRenderer;
use MediaWiki\Extension\WikiLambda\Renderer\WikifunctionsFragmentRenderer;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MediaWikiServices;

/**
 * @codeCoverageIgnore
 */
return [
	// For repo wikis

	'WikiLambdaZObjectStore' => static function ( MediaWikiServices $services ): ZObjectStore {
		return WikiLambdaServices::buildZObjectStore( $services );
	},

	'WikiLambdaZObjectAuthorization' => static function ( MediaWikiServices $services ): ZObjectAuthorization {
		return new ZObjectAuthorization(
			LoggerFactory::getInstance( 'WikiLambda' )
		);
	},

	'WikiLambdaOrchestratorRequest' => static function ( MediaWikiServices $services ): OrchestratorRequest {
			$config = $services->getConfigFactory()->makeConfig( 'WikiLambda' );
			$host = $config->get( 'WikiLambdaOrchestratorLocation' );
			$client = new Client( [ 'base_uri' => $host ] );
			return new OrchestratorRequest(
				$services->getTracer(),
				$client,
				WikiLambdaServices::getNlgFunctionDispatcher()
			);
	},

	'WikiLambdaNlgFunctionDispatcher' => static function ( MediaWikiServices $services ): NlgFunctionDispatcher {
		return new NlgFunctionDispatcher(
			WikiLambdaServices::getZObjectStore(),
			ZLangRegistry::singleton(),
			LoggerFactory::getInstance( 'WikiLambda' )
		);
	},

	// For both repo and client wikis

	'WikiLambdaMemcachedWrapper' => static function ( MediaWikiServices $services ): MemcachedWrapper {
		return WikiLambdaServices::buildMemcachedWrapper( $services );
	},

	'WikiLambdaFragmentImageRenderer' => static function (
		MediaWikiServices $services
	): WikifunctionsFragmentImageRenderer {
		return new WikifunctionsFragmentImageRenderer(
			LoggerFactory::getInstance( 'WikiLambda' ),
			$services->getHttpRequestFactory(),
			WikiLambdaServices::getMemcachedWrapper(),
			$services->getBadFileLookup()
		);
	},

	'WikiLambdaPFragmentRenderer' => static function ( MediaWikiServices $services ): WikifunctionsFragmentRenderer {
		return new WikifunctionsFragmentRenderer(
			LoggerFactory::getInstance( 'WikiLambda' ),
			$services->getUserFactory(),
			$services->getMainConfig(),
			WikiLambdaServices::getFragmentImageRenderer(),
			$services->getLinkRenderer()
		);
	},

	// For client wikis

	'WikifunctionsClientStore' => static function ( MediaWikiServices $services ): WikifunctionsClientStore {
		return new WikifunctionsClientStore();
	},

	'WikifunctionsFragmentStore' => static function ( MediaWikiServices $services ): WikifunctionsFragmentStore {
		return WikiLambdaServices::buildWikifunctionsFragmentStore( $services );
	},

	// For cross-wiki Function-usage tracking (written by client wikis, read by the repo);
	// lives on the shared x1 cluster via the 'virtual-wikifunctions-usage' virtual domain.

	'WikifunctionsUsageStore' => static function ( MediaWikiServices $services ): WikifunctionsUsageStore {
		return new WikifunctionsUsageStore(
			$services->getConnectionProvider(),
			$services->getMainWANObjectCache()
		);
	},

	// For abstract mode

	'AbstractWikiRequest' => static function ( MediaWikiServices $services ): AbstractWikiRequest {
		return new AbstractWikiRequest(
			$services->getMainConfig(),
			$services->getHttpRequestFactory(),
			WikiLambdaServices::getAWFragmentStore(),
			WikiLambdaServices::getPFragmentRenderer(),
			WikiLambdaServices::getAbstractWikiOAuthClientTokenProvider(),
			$services->getStatsFactory()
		);
	},

	'AbstractWikiOAuthClientTokenProvider' => static function (
		MediaWikiServices $services
	): OAuthClientTokenProvider {
		return new OAuthClientTokenProvider(
			$services->getMainConfig(),
			$services->getHttpRequestFactory(),
			$services->getMainWANObjectCache(),
			LoggerFactory::getInstance( 'WikiLambdaAbstract' )
		);
	},

	// For abstract and abstract client mode

	'AbstractWikiArticleStore' => static function ( MediaWikiServices $services ): AWArticleStore {
		return WikiLambdaServices::buildAWArticleStore( $services );
	},

	'AbstractWikiFragmentStore' => static function ( MediaWikiServices $services ): AWFragmentStore {
		return WikiLambdaServices::buildAWFragmentStore( $services );
	},

	'AbstractWikiConfigProvider' => static function ( MediaWikiServices $services ): AbstractWikiConfigProvider {
		return new AbstractWikiConfigProvider();
	},

	'AbstractWikiIntegrationStore' => static function ( MediaWikiServices $services ): AbstractWikiIntegrationStore {
		return new AbstractWikiIntegrationStore( $services->getConnectionProvider() );
	},

	'AbstractWikiRemovalReasonStore' => static function (
		MediaWikiServices $services
	): AbstractWikiRemovalReasonStore {
		return new AbstractWikiRemovalReasonStore( $services->getMainObjectStash() );
	},

	// For all environments

	'WikiLambdaMode' => static function ( MediaWikiServices $services ): WikiLambdaMode {
		return new WikiLambdaMode( $services->getMainConfig() );
	},

	'WikifunctionsLanguageFactory' => static function ( MediaWikiServices $services ): WikifunctionsLanguageFactory {
		return new WikifunctionsLanguageFactory(
			$services->getLanguageFactory()
		);
	},

	'WikiLambdaWikidataEntityLookup' => static function ( MediaWikiServices $services ): WikidataEntityLookup {
		return new WikidataEntityLookup( $services->getLanguageFallback() );
	}
];
