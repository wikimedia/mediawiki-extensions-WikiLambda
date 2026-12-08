<?php

/**
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\ParserFunction;

use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsClientStore;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsFragmentStore;
use MediaWiki\Extension\WikiLambda\Jobs\WikifunctionsClientRequestJob;
use MediaWiki\Extension\WikiLambda\ParserFunction\WikifunctionsPendingFragment;
use MediaWiki\Extension\WikiLambda\ParserFunction\WikifunctionsPFragmentHandler;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\Tests\Integration\WikiLambdaClientIntegrationTestCase;
use MediaWiki\Extension\WikiLambda\WikidataEntityLookup;
use MediaWiki\Http\HttpRequestFactory;
use MediaWiki\Http\MWHttpRequest;
use MediaWiki\JobQueue\JobQueueGroup;
use MediaWiki\MainConfigNames;
use MediaWiki\Parser\ParserOutput;
use StatusValue;
use Wikimedia\Parsoid\Core\ContentMetadataCollector;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Fragments\HtmlPFragment;
use Wikimedia\Parsoid\Fragments\LiteralStringPFragment;
use Wikimedia\Parsoid\Fragments\WikitextPFragment;
use Wikimedia\Parsoid\Mocks\MockEnv;
use Wikimedia\Parsoid\Wt2Html\TT\TemplateHandlerArguments;
use Wikimedia\Stats\StatsFactory;

/**
 * @covers \MediaWiki\Extension\WikiLambda\ParserFunction\WikifunctionsPFragmentHandler
 * @covers \MediaWiki\Extension\WikiLambda\Renderer\WikifunctionsSanitiserTokenHandler
 * @covers \MediaWiki\Extension\WikiLambda\ParserFunction\WikifunctionsCallDefaultValues
 * @covers \MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsClientStore
 * @covers \MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsFragmentStore
 * @group API
 * @group Database
 */
class WikifunctionsPFragmentHandlerTest extends WikiLambdaClientIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->setUpAsClientMode();
	}

	/**
	 * @param array $values
	 */
	protected function getMockArguments( $values ): TemplateHandlerArguments {
		$mock = $this->createMock( TemplateHandlerArguments::class );
		$mock
			->method( 'getOrderedArgs' )
			->willReturnCallback( static function ( $extApi, $expandAndTrim = true ) use ( $values ) {
				$fragments = [];
				// Mock getOrderedArgs by conditionally trimming the argument depending on $expandAndTrim flag
				foreach ( $values as $i => $value ) {
					$shouldTrim = is_array( $expandAndTrim ) ? ( $expandAndTrim[$i] ?? true ) : $expandAndTrim;
					$fragments[] = WikitextPFragment::newFromWt( ( $shouldTrim ? trim( $value ) : $value ), null );
				}
				return $fragments;
			} );
		return $mock;
	}

	/**
	 * @param ?string $itemQid
	 */
	protected function mockWikidataSiteLinkLookup( $itemQid = null ) {
		$mockLookup = $this->createMock( WikidataEntityLookup::class );
		$mockLookup
			->method( 'getWikidataItemForTitle' )
			->willReturn( $itemQid );

		$this->setService( 'WikiLambdaWikidataEntityLookup', $mockLookup );
	}

	/**
	 * @dataProvider provideWikifunctionsFragments
	 */
	public function testWikifunctionsFragments(
		$inputArguments,
		$expectedRequest,
		$cachedFunction = null,
		$linkedItem = null
	) {
		// Build mock dependencies for Fragment Handler constructor:
		$mainConfig = $this->getServiceContainer()->getMainConfig();
		$mockHttpRequestFactory = $this->createMock( HttpRequestFactory::class );

		$mockClientObjectStore = $this->createMock( WikifunctionsClientStore::class );
		$mockClientObjectStore
			->method( 'fetchFromZObjectCache' )
			->with( 'Z10000' )
			->willReturn( $cachedFunction );

		$mockClientFragmentStore = $this->createMock( WikifunctionsFragmentStore::class );

		$this->mockWikidataSiteLinkLookup( $linkedItem );

		$pushedJobs = [];
		$mockJobQueueGroup = $this->createMock( JobQueueGroup::class );
		$mockJobQueueGroup
			->method( 'lazyPush' )
			->willReturnCallback( static function ( $job ) use ( &$pushedJobs ) {
				$pushedJobs[] = $job;
				return true;
			} );

		// Build Fragment Handler:
		$fragmentHandler = new WikifunctionsPFragmentHandler(
			$this->getServiceContainer()->getStatsFactory(),
			$mainConfig,
			$mockJobQueueGroup,
			$mockHttpRequestFactory,
			$this->getServiceContainer()->get( 'WikiLambdaPFragmentRenderer' ),
			$mockClientObjectStore,
			$mockClientFragmentStore
		);

		// Build mock arguments for sourceToFragment:
		$extApi = new ParsoidExtensionAPI( new MockEnv( [] ), [] );
		$mockArguments = $this->getMockArguments( $inputArguments );

		// Call sourceToFragment:
		$fragment = $fragmentHandler->sourceToFragment(
			$extApi,
			$mockArguments,
			false
		);

		$this->assertInstanceOf( WikifunctionsPendingFragment::class, $fragment );

		// Assert one job was pushed: the render. Usage is recorded by the page properties
		// asserted below, which ClientHooks::onParserCacheSaveComplete reads back.
		$this->assertCount( 1, $pushedJobs );

		// Assert client request job
		$requestJob = $pushedJobs[0];
		$this->assertInstanceOf( WikifunctionsClientRequestJob::class, $requestJob );
		$this->assertSame( $expectedRequest, $requestJob->getParams()['request'] );

		// Assert that the page properties are set on the page by the fragment handler
		$this->assertSame(
			1, $extApi->getMetadata()->getPageProperty( 'wikilambda' ),
			'Usage on the page should be tracked'
		);
		$this->assertSame(
			1, $extApi->getMetadata()->getPageProperty( 'wikilambda-' . $inputArguments[0] ),
			'Usage of the target function should be tracked'
		);

		// Assert that the content RL modules are set on the page by the fragment handler
		$this->assertArrayContains(
			[ 'ext.wikilambda.content' ], $extApi->getMetadata()->getModules(),
			'We register ext.wikilambda.content for pages with our fragment; make sure that\'s set'
		);
		$this->assertArrayContains(
			[ 'ext.wikilambda.content.styles' ], $extApi->getMetadata()->getModuleStyles(),
			'We register ext.wikilambda.content.styles for pages with our fragment; make sure that\'s set'
		);
	}

	public static function provideWikifunctionsFragments() {
		// Simple call to function Join with unnamed arguments:
		// {{#function:Z10000|foo|bar}}
		$simpleJoinArgs = [ 'Z10000', 'foo', 'bar' ];
		$simpleJoinRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => 'foo',
				'Z10000K2' => 'bar',
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		yield 'normal function call with string arguments' => [ $simpleJoinArgs, $simpleJoinRequest ];

		// Call to function Join with unnamed and named arguments:
		// {{#function:Z10000|foo|bar|parserlang=ext|renderlang=es|foo=bar|1=hello|2=world}}
		$namedArgs = [ 'Z10000', 'foo', 'bar', 'parselang=ext', 'renderlang=es', 'foo=bar', '1=hello', '2=world' ];
		$namedArgsRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => 'hello',
				'Z10000K2' => 'world',
			],
			'parseLang' => 'ext',
			'renderLang' => 'es',
			'temporalArgs' => []
		];
		yield 'function call with named arguments' => [ $namedArgs, $namedArgsRequest ];

		// Call to function Join with untrimmed and trimmed arguments:
		// {{#function:Z10000|foo|bar| |   }}
		$trimmedArgs = [ 'Z10000', ' foo ', '  bar', ' ', '   ' ];
		$trimmedArgsRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => 'foo',
				'Z10000K2' => 'bar',
				'Z10000K3' => ' ',
				'Z10000K4' => '   ',
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		yield 'function call with whitespaces' => [ $trimmedArgs, $trimmedArgsRequest ];

		// Call to function Join with empty arguments without default values:
		// {{#function:Z10000||}}
		$emptyArgs = [ 'Z10000', '', '' ];
		$emptyArgsRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => '',
				'Z10000K2' => '',
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		// Empty args: will request function Zid from cache:
		$emptyArgsFunction = [
			'Z2K2' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [
					'Z17',
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z40',
						'Z17K2' => 'Z10000K1'
					],
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z6',
						'Z17K2' => 'Z10000K2'
					]
				]
			]
		];
		yield 'function call with empty arguments' => [
			$emptyArgs,
			$emptyArgsRequest,
			$emptyArgsFunction
		];

		// Call to function Join with empty arguments that have default values:
		// {{#function:Z10000|15-01-2001|}}
		$defaultValuesArgs = [ 'Z10000', '15-01-2001', '' ];
		$today  = new \DateTime( 'now', new \DateTimeZone( 'UTC' ) );
		$defaultValuesRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => '15-01-2001',
				'Z10000K2' => $today->format( 'Y-m-d' )
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => [ 'Z10000K2' ]
		];
		// Empty args: will request function Zid from cache:
		$defaultValuesFunction = [
			'Z2K2' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [
					'Z17',
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z20420',
						'Z17K2' => 'Z10000K1'
					],
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z20420',
						'Z17K2' => 'Z10000K2'
					]
				]
			]
		];
		yield 'function call with empty arguments with default values' => [
			$defaultValuesArgs,
			$defaultValuesRequest,
			$defaultValuesFunction
		];

		// Function call with Wikidata item reference arguments:
		// {{#function:Z6801|Q1|Q2}}
		$itemRefArgs = [ 'Z6801', 'Q1', 'Q2' ];
		$itemRefRequest = [
			'target' => 'Z6801',
			'arguments' => [
				'Z6801K1' => 'Q1',
				'Z6801K2' => 'Q2'
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		yield 'Function call with Wikidata item reference arguments' => [ $itemRefArgs, $itemRefRequest ];

		// Function call with Wikidata lexeme reference arguments:
		// {{#function:Z6805|L1234|L5678}}
		$lexemeRefArgs = [ 'Z6805', 'L1234', 'L5678' ];
		$lexemeRefRequest = [
			'target' => 'Z6805',
			'arguments' => [
				'Z6805K1' => 'L1234',
				'Z6805K2' => 'L5678'
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		yield 'Function call with Wikidata lexeme reference arguments' => [ $lexemeRefArgs, $lexemeRefRequest ];

		// Function call with empty Wikidata item arguments:
		// {{#function:Z10000||}}
		$linkedItem = 'Q1';
		$defaultItemArgs = [ 'Z10000', '', '' ];
		$defaultItemRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => $linkedItem,
				'Z10000K2' => $linkedItem
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		// Empty args: will request function Zid from cache:
		$defaultItemFunction = [
			'Z2K2' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [
					'Z17',
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z6001',
						'Z17K2' => 'Z10000K1'
					],
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z6091',
						'Z17K2' => 'Z10000K2'
					]
				]
			]
		];
		yield 'Function call with empty Wikidata item arguments' => [
			$defaultItemArgs,
			$defaultItemRequest,
			$defaultItemFunction,
			$linkedItem
		];

		// Function call with empty Natural language argument:
		// {{#function:Z10000|}}
		$defaultLangArgs = [ 'Z10000', '' ];
		$defaultLangRequest = [
			'target' => 'Z10000',
			'arguments' => [
				'Z10000K1' => 'en'
			],
			'parseLang' => 'en',
			'renderLang' => 'en',
			'temporalArgs' => []
		];
		// Empty args: will request function Zid from cache:
		$defaultLangFunction = [
			'Z2K2' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [
					'Z17',
					[
						'Z1K1' => 'Z17',
						'Z17K1' => 'Z60',
						'Z17K2' => 'Z10000K1'
					]
				]
			]
		];
		yield 'function call with empty Natural Language arguments' => [
			$defaultLangArgs,
			$defaultLangRequest,
			$defaultLangFunction
		];
	}

	public function testReturnsHtmlFragmentWhenOutputTypeIsZ89() {
		$mainConfig = $this->getServiceContainer()->getMainConfig();
		$server = $mainConfig->get( MainConfigNames::Server );
		$mockHttpRequestFactory = $this->createMock( HttpRequestFactory::class );

		$mockClientFragmentStore = $this->createMock( WikifunctionsFragmentStore::class );
		$mockClientFragmentStore->method( 'getRenderedFragment' )->willReturn( [
			'success' => true,
			'type' => ZTypeRegistry::Z_HTML_FRAGMENT,
			'value' => '
				<b data-mw="This is a bad vector!" data-mw-foo="No, really!">HTML!</b><script>alert("x")</script>
				<a href="' . $server . '" target="_blank" title="This will be dropped"'
					. ' onmouseover="alert(\'XSS1\')">A local link</a>
				<a href="https://af.wikipedia.org/wiki/Eenhoring" data-mw="Corruption!">Wikipedia link</a>
				<a href="https://www.google.com" target="_blank">Not a local link</a>
				<span class="ext-wikilambda-reference">
					<a href="https://www.google.com/ref-span" target="_blank">Reference span link</a>
				</span>
				<sup class="ext-wikilambda-reference">
					<a href="https://www.google.com/ref-sup" target="_blank">Reference sup link</a>
				</sup>
				<div class="ext-wikilambda-reference">
					<a href="https://www.google.com/ref-div" target="_blank">Reference div link</a>
				</div>
				<script>setTimeout(function(){window.alert(\'I killed visual editor\')},10000);</script>
				<button type="button" data-ooui="Fiddles!">inject buttons</button><br/>
				<iframe
				  width="560"
				  height="315"
				  src="https://www.youtube.com/embed/dQw4w9WgXcQ"
				  title="YouTube video player"
				  frameborder="0"
				  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
				  allowfullscreen>
				</iframe><br/>
				<img src="x" onerror="alert(\'XSS1\')"><br/>
				<a href="javascript:alert(\'XSS2\')">Click me</a><br/>
				<div style="background-image: url(javascript:alert(\'XSS3\'))">Test</div><br/>
				<span style="background:#4caf50;color:white;padding:2px 6px;border-radius:4px;font-size:90%">'
				. 'inline style galore</span><br/>
				<img src="https://upload.wikimedia.org/wikipedia/commons/thumb/4/47/'
				. 'Dabin-Unicorn-Main-Product-Image.jpg/1200px-Dabin-Unicorn-Main-Product-Image.jpg" alt="unicorns"/>
			'
		] );

		$mockJobQueueGroup = $this->createMock( JobQueueGroup::class );
		$fragmentHandler = new WikifunctionsPFragmentHandler(
			$this->getServiceContainer()->getStatsFactory(),
			$mainConfig,
			$mockJobQueueGroup,
			$mockHttpRequestFactory,
			$this->getServiceContainer()->get( 'WikiLambdaPFragmentRenderer' ),
			$this->getServiceContainer()->get( 'WikifunctionsClientStore' ),
			$mockClientFragmentStore
		);

		$extApi = new ParsoidExtensionAPI( new MockEnv( [] ), [] );
		$mockArguments = $this->getMockArguments( [ 'Z10000', 'foo' ] );

		$fragment = $fragmentHandler->sourceToFragment(
			$extApi,
			$mockArguments,
			false
		);

		$this->assertInstanceOf( HtmlPFragment::class, $fragment );
		$html = $fragment->asHtmlString( $extApi );
		// @phpcs:ignore Generic.Files.LineLength.TooLong
		$this->assertStringContainsString( '<b>HTML!</b>', $html );
		// @phpcs:ignore Generic.Files.LineLength.TooLong
		$this->assertStringContainsString(
			'&lt;script&gt;alert("x")&lt;/script&gt;',
			$html
		);
		$this->assertStringContainsString(
			'<a href="' . $mainConfig->get( MainConfigNames::Server ) . '" rel="nofollow">A local link</a>',
			$html
		);
		$this->assertStringContainsString(
			'&lt;a href="https://af.wikipedia.org/wiki/Eenhoring" data-mw="Corruption!"&gt;Wikipedia link',
			$html
		);
		$this->assertStringContainsString(
			'&lt;a href="https://www.google.com" target="_blank"&gt;Not a local link',
			$html
		);
		$normalisedTagSpacingHtml = preg_replace( '/>\s+</', '><', $html ) ?? $html;
		$this->assertStringContainsString(
			'<span class="ext-wikilambda-reference">' .
				'<a href="https://www.google.com/ref-span" rel="nofollow">Reference span link</a>' .
			'</span>',
			$normalisedTagSpacingHtml
		);
		$this->assertStringContainsString(
			'<sup class="ext-wikilambda-reference">' .
				'<a href="https://www.google.com/ref-sup" rel="nofollow">Reference sup link</a>' .
			'</sup>',
			$normalisedTagSpacingHtml
		);
		$this->assertStringContainsString(
			'<div class="ext-wikilambda-reference">' .
				'<a href="https://www.google.com/ref-div" rel="nofollow">Reference div link</a>' .
			'</div>',
			$normalisedTagSpacingHtml
		);
		// @phpcs:ignore Generic.Files.LineLength.TooLong
		$this->assertStringContainsString(
			'&lt;script&gt;setTimeout(function(){window.alert(\'I killed visual editor\')},10000);&lt;/script&gt;',
			$html
		);
		// @phpcs:ignore Generic.Files.LineLength.TooLong
		$this->assertStringContainsString(
			'&lt;button type="button" data-ooui="Fiddles!"&gt;inject buttons&lt;/button&gt;',
			$html
		);
		// @phpcs:ignore Generic.Files.LineLength.TooLong
		$this->assertStringContainsString( '&lt;iframe', $html );
		$this->assertStringContainsString( '&lt;img src="x" onerror="alert(\'XSS1\')"&gt;', $html );
		$this->assertStringContainsString( '&lt;a href="javascript:alert(\'XSS2\')"&gt;Click me', $html );
		$this->assertStringContainsString( '<div>Test</div>', $html );
		$this->assertStringContainsString(
			'<span style="background:#4caf50;color:white;padding:2px 6px;border-radius:4px;'
			. 'font-size:90%">inline style galore</span>',
			$html
		);
		$this->assertStringContainsString(
			'&lt;img src="https://upload.wikimedia.org/wikipedia/commons/thumb/4/47/'
			. 'Dabin-Unicorn-Main-Product-Image.jpg/1200px-Dabin-Unicorn-Main-Product-Image.jpg" alt="unicorns"/&gt;',
			$html
		);
	}

	// ------------------------------------------------------------------
	// Additional coverage: disabled/offline/cached-non-HTML/cached-failure branches.
	// These all short-circuit sourceToFragment() before it schedules a render job,
	// and each one is a distinct user-visible rendering mode on the client wiki.
	// ------------------------------------------------------------------

	/**
	 * Assemble a handler with a ClientStore whose cache-fetch returns $cacheValue, and
	 * capture any jobs that lazyPush receives.
	 *
	 * @param array|false|null $cacheValue value to return from fetchFromFunctionCallCache()
	 * @param array &$pushedJobs populated by the mock JobQueueGroup
	 * @param StatsFactory|null $statsFactory
	 * @return array{0: WikifunctionsPFragmentHandler, 1: ParsoidExtensionAPI}
	 */
	private function buildHandlerWithCachedValue(
		$cacheValue, array &$pushedJobs, ?StatsFactory $statsFactory = null
	): array {
		$mainConfig = $this->getServiceContainer()->getMainConfig();

		$mockClientFragmentStore = $this->createMock( WikifunctionsFragmentStore::class );
		$mockClientFragmentStore->method( 'getRenderedFragment' )->willReturn( $cacheValue );

		$mockJobQueueGroup = $this->createMock( JobQueueGroup::class );
		$mockJobQueueGroup
			->method( 'lazyPush' )
			->willReturnCallback( static function ( $job ) use ( &$pushedJobs ) {
				$pushedJobs[] = $job;
				return true;
			} );

		$handler = new WikifunctionsPFragmentHandler(
			$statsFactory ?? $this->getServiceContainer()->getStatsFactory(),
			$mainConfig,
			$mockJobQueueGroup,
			$this->createMock( HttpRequestFactory::class ),
			$this->getServiceContainer()->get( 'WikiLambdaPFragmentRenderer' ),
			$this->getServiceContainer()->get( 'WikifunctionsClientStore' ),
			$mockClientFragmentStore
		);

		$extApi = new ParsoidExtensionAPI( new MockEnv( [] ), [] );
		return [ $handler, $extApi ];
	}

	public function testSourceToFragment_returnsErrorLiteralWhenClientModeDisabled() {
		$this->overrideConfigValue( 'WikiLambdaEnableClientMode', false );

		$pushedJobs = [];
		[ $handler, $extApi ] = $this->buildHandlerWithCachedValue( null, $pushedJobs );

		$fragment = $handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'Z10000', 'foo' ] ), false );

		// WikifunctionsPFragment extends LiteralStringPFragment, but its inherited
		// newFromLiteral() doesn't use late static binding — so the actual returned
		// type is the parent LiteralStringPFragment. What we care about is that we
		// got a literal string fragment, not a pending/HTML one.
		$this->assertInstanceOf(
			LiteralStringPFragment::class,
			$fragment,
			'Disabled client mode returns an error literal, not a pending fragment or HTML'
		);
		$this->assertNotInstanceOf( HtmlPFragment::class, $fragment );
		$this->assertNotInstanceOf( WikifunctionsPendingFragment::class, $fragment );
		$this->assertSame(
			[], $pushedJobs,
			'Disabled client mode must not queue any jobs — nothing to render, nothing to track'
		);
	}

	public function testSourceToFragment_returnsErrorBoxWhenClientModeOffline() {
		$this->overrideConfigValue( 'WikiLambdaClientModeOffline', true );

		// Cache miss — we need to reach the offline check, which sits after the cache branch.
		$pushedJobs = [];
		[ $handler, $extApi ] = $this->buildHandlerWithCachedValue( null, $pushedJobs );

		$fragment = $handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'Z10000', 'foo' ] ), false );

		$this->assertInstanceOf( HtmlPFragment::class, $fragment );
		$this->assertStringContainsString(
			'cdx-message--error',
			$fragment->asHtmlString( $extApi ),
			'Offline mode renders Html::errorBox() — expect the Codex error-message class'
		);
		$this->assertSame(
			[], $pushedJobs,
			'Offline mode queues no render job'
		);
		$this->assertSame(
			1, $extApi->getMetadata()->getPageProperty( 'wikilambda' ),
			'Usage is still recorded, as the call is on the page whether or not it renders'
		);
	}

	public function testSourceToFragment_returnsLiteralForCachedNonHtmlSuccess() {
		$pushedJobs = [];
		[ $handler, $extApi ] = $this->buildHandlerWithCachedValue(
			[
				'success' => true,
				// No 'type' key → fall through the Z89 check, return as literal.
				'value' => 'cached answer',
			],
			$pushedJobs
		);

		$fragment = $handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'Z10000', 'foo' ] ), false );

		$this->assertInstanceOf(
			LiteralStringPFragment::class,
			$fragment,
			'Non-HtmlFragment cached success returns a literal fragment'
		);
		$this->assertNotInstanceOf( HtmlPFragment::class, $fragment );
		$this->assertNotInstanceOf( WikifunctionsPendingFragment::class, $fragment );
		// Cache hit → no render job; usage is recorded by the page property.
		$this->assertSame( [], $pushedJobs );
		$this->assertSame( 1, $extApi->getMetadata()->getPageProperty( 'wikilambda' ) );
	}

	public function testSourceToFragment_returnsErrorFragmentForCachedFailure() {
		// Parsoid's MockDataAccess only accepts a hard-coded allowlist of tracking
		// categories (broken-file-category, magiclink-tracking-*, hidden-category-category).
		// Extension-registered categories from extension.json are invisible to the mock,
		// so we use 'broken-file' here — not a real WikiLambda error key, but the handler
		// treats the key as opaque and this exercises the same branch.
		$pushedJobs = [];
		[ $handler, $extApi ] = $this->buildHandlerWithCachedValue(
			[
				'success' => false,
				'errorMessageKey' => 'broken-file',
			],
			$pushedJobs
		);

		$fragment = $handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'Z10000', 'foo' ] ), false );

		$this->assertInstanceOf(
			HtmlPFragment::class,
			$fragment,
			'Cached failure returns an HTML error chip, not a literal'
		);
		$html = $fragment->asHtmlString( $extApi );
		$this->assertStringContainsString(
			'cdx-info-chip--error', $html,
			'Error chip uses the Codex error-chip class'
		);
		$this->assertStringContainsString(
			'data-error-key="broken-file"', $html,
			'The cached error message key is preserved verbatim as a data attribute'
		);
		$this->assertSame(
			[], $pushedJobs,
			'The cached-failure path does not re-queue a render job'
		);
		$this->assertSame(
			1, $extApi->getMetadata()->getPageProperty( 'wikilambda' ),
			'Usage is still recorded, as the call is on the page whether or not it succeeds'
		);
	}

	/**
	 * @dataProvider provideTargetsThatAreNotZids
	 */
	public function testSourceToFragment_doesNotTrackUsageForTargetThatIsNotAZid( string $target ) {
		// (T434194) `{{#function:join}}` — the Function's name instead of its ZID — is a plausible
		// editor error, and `Z0` is the placeholder ZID of an unsaved Function. Both render an error
		// for the reader. Neither is a reference, so neither can key a usage row or a page property.
		$pushedJobs = [];
		[ $handler, $extApi ] = $this->buildHandlerWithCachedValue(
			[ 'success' => true, 'value' => 'cached answer' ],
			$pushedJobs
		);

		$handler->sourceToFragment( $extApi, $this->getMockArguments( [ $target, 'foo' ] ), false );

		$this->assertSame(
			[], $pushedJobs,
			'A target that is not a ZID must not queue any job'
		);
		$this->assertNull(
			$extApi->getMetadata()->getPageProperty( 'wikilambda-' . $target ),
			'A target that is not a ZID must not become the name of a page property'
		);
		$this->assertNull(
			$extApi->getMetadata()->getPageProperty( 'wikilambda' ),
			'The count of calls on the page does not count this call, as it does not trigger work'
		);
	}

	public static function provideTargetsThatAreNotZids() {
		return [
			'a Function name rather than its ZID' => [ 'join' ],
			'the placeholder ZID of an unsaved Function' => [ 'Z0' ],
			'a lowercase reference' => [ 'z802' ],
		];
	}

	/**
	 * Regression test for the "stop() called before start()" Stats warning.
	 *
	 * The timing metric is a process-global object; sourceToFragment() can re-enter itself when a
	 * `{{#function:…}}` is nested inside another call's argument, because Parsoid expands arguments
	 * (getOrderedArgs → PFragment::expand), which executes the inner parser function. Previously the
	 * handler drove start()/stop() on the shared metric, so the inner stop() nulled the shared
	 * startTime and the outer stop() then warned. Using the per-invocation RunningTimer isolates the
	 * two timings; this test simulates the nested call and asserts no warning is emitted.
	 */
	public function testSourceToFragment_nestedCallDoesNotUnbalanceTimer() {
		$pushedJobs = [];
		[ $handler, $extApi ] = $this->buildHandlerWithCachedValue( null, $pushedJobs );

		// The outer argument mock re-enters sourceToFragment() once (guarded so the recursion
		// terminates), standing in for a nested function call expanded while resolving the outer
		// arguments. Both the outer and the inner call take the async-pending path.
		$reentered = false;
		$innerArgs = $this->getMockArguments( [ 'Z20000', 'inner' ] );
		$outerArgs = $this->createMock( TemplateHandlerArguments::class );
		$outerArgs
			->method( 'getOrderedArgs' )
			->willReturnCallback(
				static function ( $api, $expandAndTrim = true ) use ( &$reentered, $handler, $innerArgs ) {
					if ( !$reentered ) {
						$reentered = true;
						$handler->sourceToFragment( $api, $innerArgs, false );
					}
					return [
						WikitextPFragment::newFromWt( 'Z10000', null ),
						WikitextPFragment::newFromWt( 'foo', null ),
					];
				}
			);

		$warnings = [];
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_USER_WARNING
		);
		try {
			$handler->sourceToFragment( $extApi, $outerArgs, false );
		} finally {
			restore_error_handler();
		}

		$this->assertSame(
			[],
			array_filter(
				$warnings,
				static fn ( $warning ) => str_contains( $warning, 'stop() called before start()' )
			),
			'Nested function-call expansion must not unbalance the shared timing metric'
		);
	}

	/**
	 * MockEnv uses a StubMetadataCollector, which cannot read back limit report data.
	 */
	private function newExtApiWithParserOutput( ParserOutput $parserOutput ): ParsoidExtensionAPI {
		$env = new class( [] ) extends MockEnv {
			public ParserOutput $parserOutput;

			public function getMetadata(): ContentMetadataCollector {
				return $this->parserOutput;
			}
		};
		$env->parserOutput = $parserOutput;
		return new ParsoidExtensionAPI( $env, [] );
	}

	/**
	 * @dataProvider provideLimitReportData
	 */
	public function testSourceToFragment_addsLimitReportData( ?array $cacheValue, array $expected ) {
		$pushedJobs = [];
		[ $handler ] = $this->buildHandlerWithCachedValue( $cacheValue, $pushedJobs );
		$parserOutput = new ParserOutput();
		$extApi = $this->newExtApiWithParserOutput( $parserOutput );

		// Call twice, to check that the counts add up over the page.
		$arguments = $this->getMockArguments( [ 'Z10000', 'foo' ] );
		$handler->sourceToFragment( $extApi, $arguments, false );
		$handler->sourceToFragment( $extApi, $arguments, false );

		$this->assertSame( $expected, $parserOutput->getLimitReportData() );
	}

	public static function provideLimitReportData() {
		yield 'cached success' => [
			[ 'success' => true, 'value' => 'foo', 'type' => 'Z6' ],
			[
				'wikilambda-limitreport-totalcalls' => 2,
				'wikilambda-limitreport-failedcalls' => 0,
				'wikilambda-limitreport-uncachedcalls' => 0,
			],
		];
		yield 'cached failure' => [
			// See testSourceToFragment_returnsErrorFragmentForCachedFailure for the choice of key.
			[ 'success' => false, 'errorMessageKey' => 'broken-file' ],
			[
				'wikilambda-limitreport-totalcalls' => 2,
				'wikilambda-limitreport-failedcalls' => 2,
				'wikilambda-limitreport-uncachedcalls' => 0,
			],
		];
		yield 'uncached' => [
			null,
			[
				'wikilambda-limitreport-totalcalls' => 2,
				'wikilambda-limitreport-failedcalls' => 0,
				'wikilambda-limitreport-uncachedcalls' => 2,
			],
		];
	}

	public function testSourceToFragment_countsParseOverCallThresholdOnce() {
		$this->overrideConfigValue( 'WikiLambdaClientCallThresholds', [ 'total' => 1, 'uncached' => 1 ] );
		$statsHelper = StatsFactory::newUnitTestingHelper()->withComponent( 'WikiLambdaClient' );

		$pushedJobs = [];
		[ $handler ] = $this->buildHandlerWithCachedValue( null, $pushedJobs, $statsHelper->getStatsFactory() );
		$extApi = $this->newExtApiWithParserOutput( new ParserOutput() );

		$arguments = $this->getMockArguments( [ 'Z10000', 'foo' ] );
		for ( $i = 0; $i < 3; $i++ ) {
			$handler->sourceToFragment( $extApi, $arguments, false );
		}

		foreach ( [ 'total', 'uncached' ] as $type ) {
			$this->assertSame(
				1.0,
				$statsHelper->sum( "parse_over_call_threshold_total{calls=\"$type\"}" ),
				"The parse counts once when it goes over the '$type' threshold"
			);
		}
	}

	/**
	 * Build a handler whose ZObject cache always misses, so that a default-value lookup goes to the API.
	 */
	private function buildHandlerWithZObjectCacheMiss(
		HttpRequestFactory $httpRequestFactory,
		int $expectedCacheReads
	): WikifunctionsPFragmentHandler {
		$mockClientObjectStore = $this->createMock( WikifunctionsClientStore::class );
		$mockClientObjectStore
			->expects( $this->exactly( $expectedCacheReads ) )
			->method( 'fetchFromZObjectCache' )
			->willReturn( null );

		return new WikifunctionsPFragmentHandler(
			$this->getServiceContainer()->getStatsFactory(),
			$this->getServiceContainer()->getMainConfig(),
			$this->createMock( JobQueueGroup::class ),
			$httpRequestFactory,
			$this->getServiceContainer()->get( 'WikiLambdaPFragmentRenderer' ),
			$mockClientObjectStore,
			$this->createMock( WikifunctionsFragmentStore::class )
		);
	}

	public function testSourceToFragment_fetchesFunctionOnceWithShortTimeoutForEmptyArgs() {
		$mockRequest = $this->createMock( MWHttpRequest::class );
		$mockRequest->method( 'execute' )->willReturn( StatusValue::newFatal( 'http-request-error' ) );
		$mockRequest->method( 'getContent' )->willReturn( '' );

		$mockHttpRequestFactory = $this->createMock( HttpRequestFactory::class );
		$mockHttpRequestFactory
			->expects( $this->once() )
			->method( 'create' )
			->with(
				$this->stringContains( 'zids=Z10000' ),
				$this->callback( static fn ( $options ) => $options['timeout'] === 1 )
			)
			->willReturn( $mockRequest );

		$handler = $this->buildHandlerWithZObjectCacheMiss( $mockHttpRequestFactory, 1 );
		$extApi = new ParsoidExtensionAPI( new MockEnv( [] ), [] );

		// {{#function:Z10000||}}
		$handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'Z10000', '', '' ] ), false );
	}

	public function testSourceToFragment_doesNotFetchFunctionForEmptyArgsOfTargetThatIsNotAZid() {
		$mockHttpRequestFactory = $this->createMock( HttpRequestFactory::class );
		$mockHttpRequestFactory->expects( $this->never() )->method( 'create' );

		$handler = $this->buildHandlerWithZObjectCacheMiss( $mockHttpRequestFactory, 0 );
		$extApi = new ParsoidExtensionAPI( new MockEnv( [] ), [] );

		// {{#function:foo||}}
		$handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'foo', '', '' ] ), false );
	}

	public function testSourceToFragment_queuesRenderJobWhenCachedValueIsStale() {
		$mainConfig = $this->getServiceContainer()->getMainConfig();
		$cachedValue = [
			'success' => true,
			'value' => 'cached fragment',
			'type' => 'Z6',
			'renderDate' => '20220827050200'
		];

		// Mock fragment store to return a valid but stale fragment
		$mockClientFragmentStore = $this->createMock( WikifunctionsFragmentStore::class );
		$mockClientFragmentStore->method( 'getRenderedFragment' )->willReturn( $cachedValue );
		$mockClientFragmentStore->method( 'isStaleFragment' )->willReturn( true );

		// Mock job queue group to capture lazyPush jobs
		$pushedJobs = [];
		$mockJobQueueGroup = $this->createMock( JobQueueGroup::class );
		$mockJobQueueGroup
			->method( 'lazyPush' )
			->willReturnCallback( static function ( $job ) use ( &$pushedJobs ) {
				$pushedJobs[] = $job;
				return true;
			} );

		// Build Fragment Handler:
		$handler = new WikifunctionsPFragmentHandler(
			$this->getServiceContainer()->getStatsFactory(),
			$mainConfig,
			$mockJobQueueGroup,
			$this->createMock( HttpRequestFactory::class ),
			$this->getServiceContainer()->get( 'WikiLambdaPFragmentRenderer' ),
			$this->getServiceContainer()->get( 'WikifunctionsClientStore' ),
			$mockClientFragmentStore
		);

		$extApi = new ParsoidExtensionAPI( new MockEnv( [] ), [] );
		$handler->sourceToFragment( $extApi, $this->getMockArguments( [ 'Z10000', 'foo' ] ), false );

		// One job: re-render the stale fragment.
		$this->assertCount( 1, $pushedJobs );
		$this->assertInstanceOf( WikifunctionsClientRequestJob::class, $pushedJobs[0] );
	}
}
