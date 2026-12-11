<?php

/**
 * WikiLambda extension Parsoid handler for our parser function
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ParserFunction;

use MediaWiki\Config\Config;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentUtils;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsClientStore;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsFragmentStore;
use MediaWiki\Extension\WikiLambda\Jobs\WikifunctionsClientRequestJob;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\Renderer\WikifunctionsFragmentRenderer;
use MediaWiki\Extension\WikiLambda\UIUtils;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Html\Html;
use MediaWiki\Http\HttpRequestFactory;
use MediaWiki\JobQueue\JobQueueGroup;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\WikiMap\WikiMap;
use Psr\Log\LoggerInterface;
use Wikimedia\Parsoid\Ext\Arguments;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Ext\PFragmentHandler;
use Wikimedia\Parsoid\Fragments\HtmlPFragment;
use Wikimedia\Parsoid\Fragments\PFragment;
use Wikimedia\Stats\Metrics\NullMetric;
use Wikimedia\Stats\Metrics\TimingMetric;
use Wikimedia\Stats\StatsFactory;

class WikifunctionsPFragmentHandler extends PFragmentHandler {

	/** Timeout in milliseconds to fetch a Function from Wikifunctions, to find default values. */
	private const FETCH_FUNCTION_TIMEOUT_MS = 1000;

	private LoggerInterface $logger;
	/**
	 * @var TimingMetric|NullMetric (might be a NullMetric in some circumstances)
	 */
	private $statsFactoryTimer;
	private StatsFactory $statsFactory;

	public function __construct(
		StatsFactory $statsFactory,
		private readonly Config $config,
		private readonly JobQueueGroup $jobQueueGroup,
		private readonly HttpRequestFactory $httpRequestFactory,
		private readonly WikifunctionsFragmentRenderer $renderer,
		private readonly WikifunctionsClientStore $clientObjectStore,
		private readonly WikifunctionsFragmentStore $clientFragmentStore,
	) {
		// Non-injected items
		$this->logger = LoggerFactory::getInstance( 'WikiLambdaClient' );

		$this->statsFactory = $statsFactory->withComponent( 'WikiLambdaClient' );
		$this->statsFactoryTimer = $this->statsFactory
			// Will end up as 'mediawiki.WikiLambdaClient.parsoid_to_fragment_handler_seconds{response=…}'
			->getTiming( 'parsoid_to_fragment_handler_seconds' )
			->setLabel( 'wiki', WikiMap::getCurrentWikiId() );
	}

	/**
	 * @inheritDoc
	 */
	public function sourceToFragment( ParsoidExtensionAPI $extApi, Arguments $callArgs, bool $tagSyntax ) {
		// Use the returned RunningTimer, not the shared metric, for start/stop: this method can
		// re-enter itself when a `{{#function:…}}` is nested inside another call's argument (Parsoid
		// expands the argument, executing the inner parser function), and the metric object is
		// process-global. A per-invocation RunningTimer keeps each call's timing and labels isolated.
		$timer = $this->statsFactoryTimer->start();

		// Note: We can't hint this as `: PFragment|AsyncResult` as we're still in PHP 7.4-land
		// If client mode isn't enabled on this wiki, there's nothing to do, just show an error message
		if ( !WikiLambdaServices::getMode()->isClient() ) {
			// TODO: Make this a proper error box or inline error.
			$errorMsgString = wfMessage(
				'wikilambda-functioncall-error-message',
				[
					wfMessage( 'wikilambda-functioncall-error-disabled' )->text()
				]
			)->text();

			$timer->setLabel( 'response', 'disabled' )->stop();
			return WikifunctionsPFragment::newFromLiteral( $errorMsgString );
		}

		// Extract arguments:
		$expansion = $this->extractWikifunctionCallArguments( $extApi, $callArgs );

		// Fill empty arguments with default values:
		$expansion = $this->fillEmptyArgsWithDefaultValues( $extApi, $expansion );

		// On Wikibase client wikis, loop over each argument, in case it's a Wikidata item reference,
		// and mark us as a user of said item if so. Doing this after default value filling, in case
		// the default value ends up being a Wikidata item reference (e.g. item for current page).
		if ( ExtensionRegistry::getInstance()->isLoaded( 'WikibaseClient' ) ) {
			// Note: An absolute reference to avoid CI issues with references to unknown classes.
			$wikibaseEntityParser = \Wikibase\Client\WikibaseClient::getEntityIdParser();

			$parserOutputProvider = new ParsoidWrappingParserOutputProvider( $extApi->getMetadata() );
			$usageAccumulator = \Wikibase\Client\WikibaseClient::getUsageAccumulatorFactory()
				->newFromParserOutputProvider( $parserOutputProvider );

			foreach ( $expansion['arguments'] as $key => $value ) {
				if ( AbstractContentUtils::isValidWikidataItemReference( $value ) ) {
					try {
						// Convert the string into a Wikidata `EntityId`
						$itemId = $wikibaseEntityParser->parse( $value );

						// TODO (T385631): Only track some usage, somehow?
						$usageAccumulator->addAllUsage( $itemId );

					} catch ( \Wikibase\DataModel\Entity\EntityIdParsingException ) {
						// Not a valid Wikidata reference (e.g. "X123"), so treat as a string.
					}
				}
			}
		}

		// Record the call as a page property. These properties are the only record of which Functions
		// a page uses: the legacy parser does not run this handler, so nothing else sees the call.
		// ClientHooks::onParserCacheSaveComplete (which requires ParserCache to be enabled on the wiki,
		// always true for Wikimedia production) reads them back when the render is cached and writes
		// the cross-wiki usage table from them, which iswhy they are set before the call is made and
		// whatever its result.

		// (T434194) Don't track for invalid ZIDs, `{{#function:foo}}` doesn't trigger orchestrator load
		if ( ZObjectUtils::isValidZObjectReference( $expansion['target'] ) ) {
			// (T414848) Set a special flag on the page, so that we can track usage of pages with function calls, and
			// find pages that use a lot of them.

			// Note: Page properties must be strings for Parsoid's StubMetadataCollector to be happy; this also works
			$newWikifunctionsUseCount = strval( intval(
				// @phan-suppress-next-line PhanUndeclaredMethod — not in ContentMetadataCollector interface, but exists
				$extApi->getMetadata()->getPageProperty( 'wikilambda' ) ?? 0
			) + 1 );
			$extApi->getMetadata()->setNumericPageProperty( 'wikilambda', $newWikifunctionsUseCount );

			// (T414848) Also track specifically usage of our target ZID
			$targetFunctionPageProp = 'wikilambda-' . $expansion['target'];
			$newTargetUseCount = strval( intval(
				// @phan-suppress-next-line PhanUndeclaredMethod — not in ContentMetadataCollector interface, but exists
				$extApi->getMetadata()->getPageProperty( $targetFunctionPageProp ) ?? 0
			 ) + 1 );
			$extApi->getMetadata()->setNumericPageProperty( $targetFunctionPageProp, $newTargetUseCount );
		}

		// Generalize log context
		$logContext = [
			'targetFunction' => $expansion['target'],
			'params' => json_encode( $expansion ),
			'page' => $extApi->getPageConfig()->getLinkTarget()->__toString(),
		];

		$this->logger->debug( 'WikiLambda client call made for {targetFunction} on {page}', $logContext );

		// Add content and style modules to the page, we know they're likely to be used somewhere
		$extApi->getMetadata()->addModules( [ 'ext.wikilambda.content' ] );
		$extApi->getMetadata()->addModuleStyles( [ 'ext.wikilambda.content.styles' ] );

		$cachedValue = $this->clientFragmentStore->getRenderedFragment( $expansion );

		if ( $cachedValue ) {
			// Good news, this request has already been cached; examine what it is

			// If the stored value is outdated, queue a rerender job
			if ( $this->clientFragmentStore->isStaleFragment( $expansion, $cachedValue ) ) {
				$this->queueRevalidateJob( $expansion );
			}

			if ( $cachedValue['success'] === true ) {
				// It was a successful run!
				// If output type is Z89, return as HTML fragment;
				if (
					isset( $cachedValue['type'] )
					&& $cachedValue['type'] === ZTypeRegistry::Z_HTML_FRAGMENT
				) {
					$html = $this->getSanitisedHtmlFragment( $cachedValue['value'] ?? '', [
						'function' => $expansion['target'],
						'page' => $extApi->getPageConfig()->getLinkTarget()->__toString(),
					] );
					$this->addToLimitReport( $extApi, 'cached' );
					$timer->setLabel( 'response', 'cached' )->stop();
					return HtmlPFragment::newFromHtmlString( $html, null );
				}
				// Otherwise, return as literal
				$this->addToLimitReport( $extApi, 'cached' );
				$timer->setLabel( 'response', 'cached' )->stop();
				return WikifunctionsPFragment::newFromLiteral( $cachedValue['value'] );
			}

			// It failed for some reason; show the error message instead
			$errorMessageKey = $cachedValue['errorMessageKey'];

			$extApi->addTrackingCategory( $errorMessageKey . '-category' );

			$this->logger->info(
				'WikiLambda client request failed, returned {error} for request to {targetFunction} on {page}',
				$logContext + [ 'error' => $errorMessageKey ]
			);

			// Load ext.wikilambda.inlineerrors css. We pass the enum's string value because
			// Parsoid's StubMetadataCollector::appendOutputStrings() only accepts a string
			// (unlike ParserOutput which accepts string|ParserOutputStringSets).
			$extApi->getMetadata()->appendOutputStrings(
				\MediaWiki\Parser\ParserOutputStringSets::MODULE->value,
				[ 'ext.wikilambda.inlineerrors' ]
			);

			$this->addToLimitReport( $extApi, 'cachedError' );
			$timer->setLabel( 'response', 'cachedError' )->stop();

			return $this->createErrorfulFragment( $extApi, $errorMessageKey );
		}

		// At this point, we know our request hasn't yet been stored in the cache, so we need to trigger it,
		// and return a placeholder for now

		$this->logger->info(
			'WikiLambda client request was uncached for request to {targetFunction} on {page}',
			$logContext
		);

		// Check if SRE have set this wiki (probably all wikis) temporarily to not try to use Wikifunctions.
		if ( WikiLambdaServices::getMode()->isClientOffline() ) {
			$this->addToLimitReport( $extApi, 'offline' );
			$timer->setLabel( 'response', 'offline' )->stop();
			return HtmlPFragment::newFromHtmlString( Html::errorBox(
				wfMessage( 'wikilambda-fragment-disabled' )->text()
			), null );
		}

		// This job triggers the request, will store the result in the cache. We don't pass in the location of
		// the usage, as that's the responsibility of this class (to add tracking categories etc.) or of Parsoid
		// (to purge the page once our fragment is available etc.).
		$this->queueRevalidateJob( $expansion );

		// As we're async, return a "sorry, no content yet" fragment
		$this->addToLimitReport( $extApi, 'pending' );
		$timer->setLabel( 'response', 'pending' )->stop();
		return new WikifunctionsPendingFragment(
			$extApi->getPageConfig()->getPageLanguageBcp47(), null
		);
	}

	/**
	 * @param array $fragment
	 */
	private function queueRevalidateJob( array $fragment ): void {
		$revalidateJob = new WikifunctionsClientRequestJob( [
			'request' => $fragment
		] );

		$this->jobQueueGroup->lazyPush( $revalidateJob );
	}

	/**
	 * Sets empty arguments with their default value (if available)
	 *
	 * @param ParsoidExtensionAPI $extApi
	 * @param array $functionCall
	 * @return array
	 */
	private function fillEmptyArgsWithDefaultValues( ParsoidExtensionAPI $extApi, array $functionCall ): array {
		// 1. See if there's an empty string arg
		// 2. If there's any:
		//  2.1. fetch Function Zid from Memcached
		//  2.2. fetch Function Zid from Wikifunctions
		//  2.3. look into the argument key
		//  2.4. check if it has a default value callback
		//  2.5. generate default value
		//  2.6. keep record of temporal arguments
		// 3. Then proceed, with new arg set for cache key, etc.

		// Initialize record of arguments that will always contain today's date
		$functionCall[ 'temporalArgs' ] = [];

		// Fetch the Function only once, and only if an arg is empty and the target can be a Function
		$firstEmptyArgKey = array_search( '', $functionCall[ 'arguments' ], true );
		if ( $firstEmptyArgKey === false || !ZObjectUtils::isValidZObjectReference( $functionCall[ 'target' ] ) ) {
			return $functionCall;
		}

		// 2.1. Fetch Function Zid from Memcached
		$zobject = $this->clientObjectStore->fetchFromZObjectCache( $functionCall[ 'target' ] );
		if ( !$zobject ) {
			// 2.2. Fetch Function Zid from Wikifunctions
			$this->logger->info(
				__METHOD__ . ' cache miss while fetching {zid} for empty argument {arg}, falling back to API',
				[
					'zid' => $functionCall[ 'target' ],
					'arg' => $firstEmptyArgKey
				]
			);
			$zobject = $this->fetchFunctionFromWikifunctionsApi( $functionCall[ 'target' ], $firstEmptyArgKey );
		}

		// If function is not found, return:
		if ( !$zobject ) {
			return $functionCall;
		}

		// If object is not a function, return:
		$function = $zobject[ ZTypeRegistry::Z_PERSISTENTOBJECT_VALUE ];
		$argumentsKey = ZTypeRegistry::getCallableTypeKeys( $function[ ZTypeRegistry::Z_OBJECT_TYPE ] )['arguments']
			?? null;
		if ( $argumentsKey === null ) {
			return $functionCall;
		}
		$args = array_slice( $function[ $argumentsKey ], 1 );

		foreach ( $functionCall[ 'arguments' ] as $argKey => $argValue ) {
			// If argValue is not empty, continue
			if ( $argValue !== '' ) {
				continue;
			}

			// 2.3. Get argument type zid
			$matches = array_filter( $args, static function ( $item ) use ( $argKey ) {
				return isset( $item[ ZTypeRegistry::Z_ARGUMENTDECLARATION_ID ] ) &&
					$item[ ZTypeRegistry::Z_ARGUMENTDECLARATION_ID ] === $argKey;
			} );
			$arg = reset( $matches ) ?: null;

			// If argKey is not found, continue
			if ( !$arg ) {
				continue;
			}

			$argType = $arg[ ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE ];

			// 2.4. Check if the argument type has a default value callback defined
			if ( is_string( $argType ) && WikifunctionsCallDefaultValues::hasDefaultValueCallback( $argType ) ) {
				$defaultValueCallback = WikifunctionsCallDefaultValues::getDefaultValueForType( $argType );
				$defaultValueContext = [
					'contentMetadataCollector' => $extApi->getMetadata(),
					'linkTarget' => $extApi->getPageConfig()->getLinkTarget(),
					'pageLanguage' => $extApi->getPageConfig()->getPageLanguageBcp47()->toBcp47Code(),
				];
				// 2.5. Generate the default value
				$functionCall[ 'arguments' ][ $argKey ] = $defaultValueCallback( $defaultValueContext );
				// 2.6. Keep a record of those arguments with default values that change over time
				if ( WikifunctionsCallDefaultValues::isTemporalType( $argType ) ) {
					$functionCall[ 'temporalArgs' ][] = $argKey;
				}
			}
		}

		return $functionCall;
	}

	/**
	 * Count this call in the parser limit report, and record when the page goes over a threshold.
	 *
	 * @param ParsoidExtensionAPI $extApi
	 * @param string $response One of 'cached', 'cachedError', 'offline' or 'pending'
	 */
	private function addToLimitReport( ParsoidExtensionAPI $extApi, string $response ): void {
		$metadata = $extApi->getMetadata();
		// Parsoid's StubMetadataCollector (e.g. in tests) cannot read back limit report data.
		if ( !( $metadata instanceof ParserOutput ) ) {
			return;
		}

		$increments = [
			'total' => 1,
			'failed' => $response === 'cachedError' ? 1 : 0,
			'uncached' => $response === 'offline' || $response === 'pending' ? 1 : 0,
		];
		$existingData = $metadata->getLimitReportData();
		$thresholds = $this->config->get( 'WikiLambdaClientCallThresholds' );

		foreach ( $increments as $type => $increment ) {
			// The following messages are used here:
			// * wikilambda-limitreport-totalcalls
			// * wikilambda-limitreport-failedcalls
			// * wikilambda-limitreport-uncachedcalls
			$key = "wikilambda-limitreport-{$type}calls";
			$count = ( $existingData[$key] ?? 0 ) + $increment;
			$metadata->setLimitReportData( $key, $count );

			// Record only the call that crosses the threshold, so each parse counts once.
			if ( $increment && isset( $thresholds[$type] ) && $count === $thresholds[$type] + 1 ) {
				$this->statsFactory->getCounter( 'parse_over_call_threshold_total' )
					->setLabel( 'wiki', WikiMap::getCurrentWikiId() )
					->setLabel( 'calls', $type )
					->increment();
			}
		}
	}

	/**
	 * Requests the given function Zid from the Wikifunctions ActionAPI.
	 * Returns null if the function Zid is not found.
	 *
	 * @param string $zid
	 * @param string $argKey
	 * @return ?array
	 */
	private function fetchFunctionFromWikifunctionsApi( $zid, $argKey ): ?array {
		$requestParams = [
			'action' => 'wikilambda_fetch',
			'format' => 'json',
			'zids' => $zid,
			'formatversion' => 2,
		];
		$baseUrl = WikifunctionsClientRequestJob::getClientTargetUrl( $this->config, $this->logger );
		$apiUrl = wfAppendQuery( $baseUrl . wfScript( 'api' ), $requestParams );
		$request = $this->httpRequestFactory->create(
			$apiUrl,
			// The parse waits for this request, so do not use the longer default timeout.
			[ 'method' => 'GET', 'timeout' => self::FETCH_FUNCTION_TIMEOUT_MS / 1000 ],
			__METHOD__
		);

		if ( !$request ) {
			$this->logger->error(
				__METHOD__ . ' failed to create a request to {url}',
				[
					'url' => $apiUrl
				]
			);
			return null;
		}

		// Execute request:
		$status = $request->execute();
		$response = json_decode( $request->getContent() );

		// Failed request:
		if ( !$response || !$status->isOK() ) {
			$httpStatusCode = $request->getStatus();
			$this->logger->warning(
				__METHOD__ . ' received error {status} while fetching {zid} for empty argument {arg}: {request}',
				[
					'status' => $httpStatusCode,
					'zid' => $zid,
					'arg' => $argKey,
					'request' => $request->getFinalUrl()
				]
			);
			return null;
		}

		// Successful request:
		$json = json_decode( $response->{ $zid }->wikilambda_fetch, true );
		if ( !$json ) {
			$this->logger->warning(
				__METHOD__ . ' failed parsing the Json response to fetching	{zid} for empty argument {arg}: {request}',
				[
					'zid' => $zid,
					'arg' => $argKey,
					'request' => $request->getFinalUrl()
				]
			);
		}

		// Return successfully parsed Json or null
		return $json;
	}

	/**
	 * Extracts the arguments from the wikitext and turn it into the request we'll need
	 *
	 * @param ParsoidExtensionAPI $extApi
	 * @param Arguments $arguments
	 */
	private function extractWikifunctionCallArguments( $extApi, $arguments ): array {
		// Get the arguments from the wikitext with the HTML entities decoded and with whitespace trimmed.
		// E.g.:
		// * unnamed arguments:
		//   given an input of `{{#function:Z802 | Z41 | h&eacute;llõ |   1234}}`
		//   $cleanedArgs will be: [ 'Z802', 'héllõ', '1234' ]
		// * named arguments (renderlang and parselang):
		//   given an input of `{{#function:Z802|Z41|hello|1234|renderlang=es}}`
		//   $cleanedArgs will be: [ 'Z802', 'hello', '1234', 'renderlang=es' ]
		// * trim all arguments except when arg is all whitespaces:
		//   given an input of ``{{#function:Z15175| hello |world | }}
		//   $cleanedArgs will be [ 'Z15175', 'hello', 'world', ' ' ]

		// First call to getOrderedArgs with trim=false to find the only-whitespace arguments:
		$rawArgs = $arguments->getOrderedArgs( $extApi, false );
		$isOnlyWhitespace = array_map( static function ( $v ) use ( $extApi ) {
			return trim( $v->toRawText( $extApi ) ) !== '';
		}, array_values( $rawArgs ) );

		// TODO (T390344): Switch to getNamedArgs() once Parsoid supports that
		// All arguments are expanded and trimmed, except for those which are just a whitespace
		$cleanedArgs = $arguments->getOrderedArgs( $extApi, $isOnlyWhitespace );

		// Parse and render languages are set to Parsoid's page target language by default.
		$parseLang = $extApi->getPageConfig()->getPageLanguageBcp47()->toBcp47Code();
		$renderLang = $parseLang;

		// We allow users to specify language in-line, e.g. if you want something copy-pastable
		// or to demonstrate content in different languages. This is expected to be primarily useful for
		// multi-lingual wikis.
		// TODO (T390344): This won't work for now, we we only have ordered arguments, not named ones.
		// if ( array_key_exists( 'parselang', $cleanedArgs ) && $cleanedArgs['parselang'] instanceof PFragment ) {
		// 	$parseLang = $cleanedArgs['parselang']->killMarkers();
		// }
		// if ( array_key_exists( 'renderlang', $cleanedArgs ) && $cleanedArgs['renderlang'] instanceof PFragment ) {
		// 	$renderLang = $cleanedArgs['renderlang']->killMarkers();
		// }

		// Get the target function from the first argument.
		// e.g. given an input of `{{#function:Z802|Z41|héllõ|1234}}`, $cleanedArgs[0] will be: 'Z802'
		$targetFunction = $cleanedArgs[0]->killMarkers();

		// Convert the raw unnamed arguments into the keys for the function call.
		// e.g. given an input of `{{#function:Z802|Z41|hello|1234}}`, $arguments will be:
		// [ 'Z802K1' => 'Z41', 'Z802K2' => 'hello', 'Z802K3' => '1234' ]
		$unkeyedArguments = array_slice( $cleanedArgs, 1 );
		$arguments = [];
		foreach ( $unkeyedArguments as $key => $value ) {
			if ( !( $value instanceof PFragment ) ) {
				// Ignore any non-PFragment arguments that have somehow snuck in (probably nulls?)
				continue;
			}

			$valueText = $this->convertPFragmentToZFunctionCallParameter( $value, $extApi );
			$argKey = $targetFunction . 'K' . ( $key + 1 );

			// named argument (e.g. 1=hello, foo=bar, renderlang=en)
			if ( strpos( $valueText, '=' ) !== false ) {
				$argKeyParts = explode( '=', $valueText, 2 );
				// key is not numeric:
				// * renderlang=es (save as $renderLang)
				// * parselang=es (save as $parseLang)
				// * any=other (ignore)
				if ( !is_numeric( $argKeyParts[0] ) ) {
					if ( $argKeyParts[0] === 'parselang' ) {
						$parseLang = $argKeyParts[1];
					} elseif ( $argKeyParts[0] === 'renderlang' ) {
						$renderLang = $argKeyParts[1];
					}
					continue;
				}
				// key is numeric:
				// * trust the key, keep the value
				$argKey = $targetFunction . 'K' . $argKeyParts[0];
				$valueText = $argKeyParts[1];
			}

			$arguments[$argKey] = $valueText;
		}

		return [
			'target' => $targetFunction,
			'arguments' => $arguments,
			'parseLang' => $parseLang,
			'renderLang' => $renderLang
		];
	}

	/**
	 * Coerce an PFragment into a string to be used as a parameter in the ZObject function call.
	 *
	 * For now this is a trivial conversion, but in the future we may want to do smarter things (e.g. for
	 * whitespace handling, see T362251).
	 *
	 * @param PFragment $value
	 * @param ParsoidExtensionAPI $extApi
	 * @return string
	 */
	private function convertPFragmentToZFunctionCallParameter( PFragment $value, ParsoidExtensionAPI $extApi ): string {
		return $value->toRawText( $extApi );
	}

	/**
	 * Decode and sanitise a possibly JSON-encoded HTML fragment string.
	 *
	 * @param string $value
	 * @param array $logContext Log context identifying the function and page, so that elements
	 *   the sanitiser rejects can be traced back to what produced them
	 * @return string
	 */
	private function getSanitisedHtmlFragment( string $value, array $logContext = [] ): string {
		$html = $this->decodeHtmlFragmentValue( $value );
		return $this->renderer->render( $html, $logContext );
	}

	/**
	 * Decode a possibly JSON-encoded HTML fragment string.
	 *
	 * @param string $value
	 * @return string
	 */
	private function decodeHtmlFragmentValue( string $value ): string {
		if ( $value === '' ) {
			return '';
		}
		// Try to decode as JSON, but only use the result if it's a string
		$decoded = json_decode( $value, true );
		if ( is_string( $decoded ) ) {
			return $decoded;
		}
		// If not JSON or not a string, return as-is
		return $value;
	}

	/**
	 * Helper to create an error fragment for failed function calls.
	 */
	private function createErrorfulFragment( ParsoidExtensionAPI $extApi, ?string $errorMessageKey ): HtmlPFragment {
		$cmc = $extApi->getMetadata();
		if ( $cmc instanceof ParserOutput ) {
			// Make sure our fragment's cache expiry is set to at most 1 hour, as we're adding an errorful piece of
			// content that is likely to be fixed next time around, but we don't want to slam the server.
			$cmc->updateRuntimeAdaptiveExpiry( 60 * 60 );
		}

		return HtmlPFragment::newFromHtmlString(
			UIUtils::createErrorChip(
				'wikilambda-visualeditor-wikifunctionscall-error',
				$errorMessageKey ?? ''
			),
			null
		);
	}
}
