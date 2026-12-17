<?php

/**
 * WikiLambda integration test suite for hook handlers that affect page rendering
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\HookHandler;

use MediaWiki\Config\HashConfig;
use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\HookHandler\PageRenderingHandler;
use MediaWiki\Extension\WikiLambda\Tests\Integration\AbstractModeTestConfigTrait;
use MediaWiki\Extension\WikiLambda\Tests\Integration\MockWikidataEntityLookupTrait;
use MediaWiki\Extension\WikiLambda\Tests\Integration\WikiLambdaRepoModeIntegrationTestCase;
use MediaWiki\Extension\WikiLambda\Tests\ZTestType;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Language\LanguageFactory;
use MediaWiki\Language\LanguageNameUtils;
use MediaWiki\MainConfigNames;
use MediaWiki\Output\OutputPage;
use MediaWiki\Page\Article;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Permissions\Authority;
use MediaWiki\Request\FauxRequest;
use MediaWiki\ResourceLoader\Context as ResourceLoaderContext;
use MediaWiki\Skin\Skin;
use MediaWiki\Skin\SkinTemplate;
use MediaWiki\Specials\SpecialRecentChanges;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\PageRenderingHandler
 * @group Database
 */
class PageRenderingHandlerTest extends WikiLambdaRepoModeIntegrationTestCase {
	use AbstractModeTestConfigTrait;
	use MockWikidataEntityLookupTrait;

	private const TEST_ABSTRACT_NS = 2300;
	private PageRenderingHandler $pageRenderingHandler;
	private PageRenderingHandler $pageRenderingHandlerRepoModeOff;
	private PageRenderingHandler $pageRenderingHandlerAbstractMode;

	protected function setUp(): void {
		parent::setUp();
		$this->setTestDataPath( dirname( __DIR__, 3 ) . '/phpunit/test_data/test_definitions' );
		// The abstract-namespace data sets need ns 2300 registered, so that a title such as
		// 'Abstract_Wikipedia:Q1234' resolves into it rather than staying in NS_MAIN. The
		// trait's merges are additive, so NS_MAIN keeps the repo-mode ZObject content model.
		$this->setUpAsAbstractMode();

		$mockHashConfigRepoMode = $this->createMock( HashConfig::class );
		$mockHashConfigRepoMode->method( 'has' )->willReturn( true );
		$mockHashConfigRepoMode->method( 'get' )->willReturnMap( [
			[ 'WikiLambdaEnableRepoMode', true ],
			[ 'WikiLambdaEnableAbstractMode', false ],
		] );

		// The handler asks this service if the page language is supported, and falls back to 'en' if
		// it is not. Delegate to the real service, so that the tests use real language support.
		$realLanguageNameUtils = $this->getServiceContainer()->getLanguageNameUtils();
		$mockLanguageNameUtils = $this->createMock( LanguageNameUtils::class );
		$mockLanguageNameUtils->method( 'getLanguageName' )->willReturn( '' );
		$mockLanguageNameUtils->method( 'isSupportedLanguage' )->willReturnCallback(
			static fn ( string $code ): bool => $realLanguageNameUtils->isSupportedLanguage( $code )
		);

		$mockLanguageFactory = $this->createMock( LanguageFactory::class );
		$mockWikidataEntityLookup = $this->mockWikidataEntityLookup( [ 'Q1234' => [] ] );

		$this->pageRenderingHandler = new PageRenderingHandler(
			$mockHashConfigRepoMode,
			$this->getServiceContainer()->getContentLanguage(),
			$mockLanguageNameUtils,
			$mockLanguageFactory,
			$this->createNoOpMock( ZObjectStore::class ),
			$mockWikidataEntityLookup,
			new WikiLambdaMode( $mockHashConfigRepoMode ),
			$this->getServiceContainer()->getWikiPageFactory()
		);

		$mockHashConfigNotRepoMode = $this->createMock( HashConfig::class );
		$mockHashConfigNotRepoMode->method( 'has' )->willReturn( true );
		$mockHashConfigNotRepoMode->method( 'get' )->willReturnMap( [
			[ 'WikiLambdaEnableRepoMode', false ],
			[ 'WikiLambdaEnableAbstractMode', false ],
		] );

		$this->pageRenderingHandlerRepoModeOff = new PageRenderingHandler(
			$mockHashConfigNotRepoMode,
			$this->getServiceContainer()->getContentLanguage(),
			$mockLanguageNameUtils,
			$mockLanguageFactory,
			$this->createNoOpMock( ZObjectStore::class ),
			$mockWikidataEntityLookup,
			new WikiLambdaMode( $mockHashConfigNotRepoMode ),
			$this->getServiceContainer()->getWikiPageFactory()
		);

		$mockHashConfigAbstractMode = $this->createMock( HashConfig::class );
		$mockHashConfigAbstractMode->method( 'has' )->willReturn( true );
		$mockHashConfigAbstractMode->method( 'get' )->willReturnMap( [
			[ 'WikiLambdaEnableRepoMode', false ],
			[ 'WikiLambdaEnableAbstractMode', true ],
		] );

		$this->pageRenderingHandlerAbstractMode = new PageRenderingHandler(
			$mockHashConfigAbstractMode,
			$this->getServiceContainer()->getContentLanguage(),
			$mockLanguageNameUtils,
			$mockLanguageFactory,
			$this->createNoOpMock( ZObjectStore::class ),
			$mockWikidataEntityLookup,
			new WikiLambdaMode( $mockHashConfigAbstractMode ),
			$this->getServiceContainer()->getWikiPageFactory()
		);
	}

	public function testOnBeforeDisplayNoArticleText() {
		$title = Title::makeTitle( NS_MAIN, 'Z123456' );
		$context = new RequestContext();
		$context->setTitle( $title );
		$context->setLanguage( 'qqx' );

		$article = Article::newFromTitle( $title, $context );

		$this->pageRenderingHandler->onBeforeDisplayNoArticleText( $article );
		$this->assertStringContainsString(
			'(wikilambda-noobject)', $context->getOutput()->getHTML(),
			'Message for no article is changed when in repo mode'
		);

		$this->pageRenderingHandlerRepoModeOff->onBeforeDisplayNoArticleText( $article );
		$this->assertStringContainsString(
			'', $context->getOutput()->getHTML(),
			'Message for no article is not changed when in non-repo mode'
		);
	}

	public function testOnBeforeDisplayNoArticleText_skippedOutsideNS0() {
		$title = Title::makeTitle( NS_TALK, 'Z123456' );
		$context = new RequestContext();
		$context->setTitle( $title );
		$context->setLanguage( 'qqx' );

		$article = Article::newFromTitle( $title, $context );

		$this->pageRenderingHandler->onBeforeDisplayNoArticleText( $article );
		$this->assertStringContainsString(
			'', $context->getOutput()->getHTML(),
			'Message for no article is not changed when not a ZObject'
		);

		$this->pageRenderingHandlerRepoModeOff->onBeforeDisplayNoArticleText( $article );
		$this->assertStringContainsString(
			'', $context->getOutput()->getHTML(),
			'Message for no article is not changed when not a ZObject in non-repo mode'
		);
	}

	public function testOnBeforePageDisplay() {
		$title = Title::makeTitle( NS_MAIN, 'Z1' );

		$mockSkin = $this->createMock( Skin::class );

		$context = new RequestContext();
		$context->setTitle( $title );
		$context->setLanguage( 'qqx' );

		// Test repo mode: should load repo-specific modules (search is registered via SkinPageReadyConfig)
		$outputPage = new OutputPage( $context );
		$this->pageRenderingHandler->onBeforePageDisplay( $outputPage, $mockSkin );

		$this->assertArrayHasKey(
			'wgUserLanguageName', $outputPage->getJSVars(),
			'We set wgUserLanguageName to the language label; make sure that\'s present'
		);
		$this->assertSame(
			'', $outputPage->getJSVars()['wgUserLanguageName'],
			'We set wgUserLanguageName to the language label; make sure that\'s set to the expected value'
		);
		$this->assertArrayContains(
			[ 'ext.wikilambda.languageselector' ], $outputPage->getModules(),
			'We register ext.wikilambda.languageselector; make sure that\'s set'
		);
		$this->assertArrayContains(
			[ 'ext.wikilambda.content' ], $outputPage->getModules(),
			'We register ext.wikilambda.content; make sure that\'s set'
		);
		$this->assertArrayContains(
			[ 'ext.wikilambda.content.styles' ], $outputPage->getModuleStyles(),
			'We register ext.wikilambda.content.styles; make sure that\'s set'
		);

		$outputPage = new OutputPage( $context );
		$this->pageRenderingHandlerRepoModeOff->onBeforePageDisplay( $outputPage, $mockSkin );

		$this->assertArrayNotHasKey(
			'wgUserLanguageName', $outputPage->getJSVars(),
			'We should not set wgUserLanguageName in non-repo mode'
		);
		$this->assertArrayEquals(
			[], $outputPage->getModules(),
			'We should not register ext.wikilambda.languageselector in non-repo mode'
		);
		$this->assertArrayEquals(
			[], $outputPage->getModuleStyles(),
			'We should not register ext.wikilambda.content.styles in non-repo mode'
		);
	}

	public function testOnSkinPageReadyConfig() {
		$mockContext = $this->createNoOpMock( ResourceLoaderContext::class );

		// Repo mode: searchModule should be ext.wikilambda.search (client selected by init from config)
		$config = [];
		$this->pageRenderingHandler->onSkinPageReadyConfig( $mockContext, $config );
		$this->assertArrayHasKey( 'searchModule', $config );
		$this->assertSame( 'ext.wikilambda.search', $config['searchModule'] );

		// Abstract mode: searchModule should be ext.wikilambda.search (client selected by init from config)
		$config = [];
		$this->pageRenderingHandlerAbstractMode->onSkinPageReadyConfig( $mockContext, $config );
		$this->assertArrayHasKey( 'searchModule', $config );
		$this->assertSame( 'ext.wikilambda.search', $config['searchModule'] );

		// Neither mode: hook returns early, searchModule not set
		$config = [];
		$this->pageRenderingHandlerRepoModeOff->onSkinPageReadyConfig( $mockContext, $config );
		$this->assertArrayNotHasKey( 'searchModule', $config );
	}

	public static function provideTestOnSkinTemplateNavigation() {
		return [
			'Z1 wiki page, logged in user, English implicit view' => [
				/* titleText */ 'Z1',
				/* languageCode */ null,
				/* user */ 'WikiLambdaTestUser',
				/* params */ [],
				/* expectedView */ '/view/en/Z1',
				/* expectedEdit */ '/w/index.php?title=Z1&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=en',
				/* expectedMain */ '/view/en/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=en',
			],
			'Z1 view page, logged in user, English implicit view' => [
				/* titleText */ 'Z1',
				/* languageCode */ null,
				/* user */ 'WikiLambdaTestUser',
				/* params */ [],
				/* expectedView */ '/view/en/Z1',
				/* expectedEdit */ '/w/index.php?title=Z1&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=en',
				/* expectedMain */ '/view/en/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=en',
			],
			'Z1 view page, logged in user, English explicit view' => [
				/* titleText */ 'Z1',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [],
				/* expectedView */ '/view/en/Z1',
				/* expectedEdit */ '/w/index.php?title=Z1&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=en',
				/* expectedMain */ '/view/en/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=en',
			],
			'Z1 view page, logged in user, English explicit view, extra params are not passed on' => [
				/* titleText */ 'Z1',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'fish' => 'chips' ],
				/* expectedView */ '/view/en/Z1',
				/* expectedEdit */ '/w/index.php?title=Z1&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=en',
				/* expectedMain */ '/view/en/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=en',
			],
			'Z1 view page, logged in user, English explicit view, oldid set' => [
				/* titleText */ 'Z1',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'oldid' => '1234' ],
				/* expectedView */ '/view/en/Z1',
				/* expectedEdit */ '/w/index.php?title=Z1&action=edit&oldid=1234&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=en',
				/* expectedMain */ '/view/en/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=en',
			],
			'Z1 view page, logged in user, French explicit view' => [
				/* titleText */ 'Z1',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'uselang' => 'fr' ],
				/* expectedView */ '/view/fr/Z1',
				/* expectedEdit */ '/w/index.php?title=Z1&action=edit&uselang=fr',
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=fr',
				/* expectedMain */ '/view/fr/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=fr',
			],
			'Wikitext (not a talk page); we shouldn\'t be modifying anything' => [
				/* titleText */ 'User:WikiLambdaTestUser',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'uselang' => 'de' ],
				/* expectedView */ '/wiki/User:WikiLambdaTestUser',
				/* expectedEdit */ '/w/index.php?title=User:WikiLambdaTestUser&action=edit',
				/* expectedHistory */ '/w/index.php?title=User:WikiLambdaTestUser&action=history',
				/* expectedMain */ '/wiki/User:WikiLambdaTestUser',
				/* expectedTalk */ '/wiki/User_talk:WikiLambdaTestUser',
			],
			'Logged out user, no edit link, German explicit view' => [
				/* titleText */ 'Z1',
				/* languageCode */ 'en',
				/* user */ '127.0.0.1',
				/* params */ [ 'uselang' => 'de' ],
				/* expectedView */ '/view/de/Z1',
				/* expectedEdit */ null,
				/* expectedHistory */ '/w/index.php?title=Z1&action=history&uselang=de',
				/* expectedMain */ '/view/de/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1?uselang=de',
			],
			'Abstract_Wikipedia:Q1234 wiki page, logged in user, English implicit view' => [
				/* titleText */ 'Abstract_Wikipedia:Q1234',
				/* languageCode */ null,
				/* user */ 'WikiLambdaTestUser',
				/* params */ [],
				/* expectedView */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedEdit */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=history&uselang=en',
				/* expectedMain */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedTalk */ '/wiki/Abstract_Wikipedia_talk:Q1234?uselang=en'
			],
			'Abstract_Wikipedia:Q1234 view page, logged in user, English implicit view' => [
				/* titleText */ 'Abstract_Wikipedia:Q1234',
				/* languageCode */ null,
				/* user */ 'WikiLambdaTestUser',
				/* params */ [],
				/* expectedView */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedEdit */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=history&uselang=en',
				/* expectedMain */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedTalk */ '/wiki/Abstract_Wikipedia_talk:Q1234?uselang=en'
			],
			'Abstract_Wikipedia:Q1234 view page, logged in user, English explicit view' => [
				/* titleText */ 'Abstract_Wikipedia:Q1234',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [],
				/* expectedView */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedEdit */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=edit&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=history&uselang=en',
				/* expectedMain */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedTalk */ '/wiki/Abstract_Wikipedia_talk:Q1234?uselang=en'
			],
			'Abstract_Wikipedia:Q1234 view page, logged in user, English explicit view, oldid set' => [
				/* titleText */ 'Abstract_Wikipedia:Q1234',
				/* languageCode */ 'en',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'oldid' => '1234' ],
				/* expectedView */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedEdit */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=edit&oldid=1234&uselang=en',
				/* expectedHistory */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=history&uselang=en',
				/* expectedMain */ '/view/en/Abstract_Wikipedia:Q1234',
				/* expectedTalk */ '/wiki/Abstract_Wikipedia_talk:Q1234?uselang=en'
			],
			'Abstract_Wikipedia:Q1234 view page, logged in user, French explicit view' => [
				/* titleText */ 'Abstract_Wikipedia:Q1234',
				/* languageCode */ 'fr',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'uselang' => 'fr' ],
				/* expectedView */ '/view/fr/Abstract_Wikipedia:Q1234',
				/* expectedEdit */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=edit&uselang=fr',
				/* expectedHistory */ '/w/index.php?title=Abstract_Wikipedia:Q1234&action=history&uselang=fr',
				/* expectedMain */ '/view/fr/Abstract_Wikipedia:Q1234',
				/* expectedTalk */ '/wiki/Abstract_Wikipedia_talk:Q1234?uselang=fr',
			],
			'Talk:Z1, logged in user, French explicit view' => [
				/* titleText */ 'Talk:Z1',
				/* languageCode */ 'fr',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'uselang' => 'fr' ],
				/* expectedView */ '/wiki/Talk:Z1',
				/* expectedEdit */ '/w/index.php?title=Talk:Z1&action=edit',
				/* expectedHistory */ '/w/index.php?title=Talk:Z1&action=history',
				/* expectedMain */ '/view/fr/Z1',
				/* expectedTalk */ '/wiki/Talk:Z1',
			],
			'Abstract_Wikipedia_talk:Q1234, logged in user, French explicit view' => [
				/* titleText */ 'Abstract_Wikipedia_talk:Q1234',
				/* languageCode */ 'fr',
				/* user */ 'WikiLambdaTestUser',
				/* params */ [ 'uselang' => 'fr' ],
				/* expectedView */ '/wiki/Abstract_Wikipedia_talk:Q1234',
				/* expectedEdit */ '/w/index.php?title=Abstract_Wikipedia_talk:Q1234&action=edit',
				/* expectedHistory */ '/w/index.php?title=Abstract_Wikipedia_talk:Q1234&action=history',
				/* expectedMain */ '/view/fr/Abstract_Wikipedia:Q1234',
				/* expectedTalk */ '/wiki/Abstract_Wikipedia_talk:Q1234',
			]
		];
	}

	/**
	 * @dataProvider provideTestOnSkinTemplateNavigation
	 */
	public function testOnSkinTemplateNavigation(
		string $titleText,
		?string $skinLanguageCode,
		string $userName,
		array $params,
		?string $expectedView,
		?string $expectedEdit,
		?string $expectedHistory,
		?string $expectedMain,
		?string $expectedTalk
	) {
		// Fallback: content language is English
		$contentLanguage = 'en';

		$user = $this->getServiceContainer()->getUserFactory()->newFromNameOrIp( $userName );
		$title = Title::newFromText( $titleText );

		$isZObject = $title->hasContentModel( CONTENT_MODEL_ZOBJECT );
		if ( $isZObject ) {
			// Use insertZids to insert the title, as we are only using Z1 in
			// these test cases: this guarantees that $title->exists() is true:
			$this->insertZids( [ $titleText ] );
		}

		$isAbstract = $title->hasContentModel( CONTENT_MODEL_ABSTRACT );
		if ( $isAbstract ) {
			// Insert a sufficiently valid abstract wiki content
			// object so that the call $title->exists() is true:
			$content = new AbstractWikiContent(
				'{ "qid": "Q1234", "sections": { "Q8776414": { "index": 0, "fragments": [ "Z89" ] } } }' );
			$this->editPage( $title, $content, 'mock abstract', self::TEST_ABSTRACT_NS );
		}

		if ( isset( $params['uselang'] ) ) {
			$lang = $params['uselang'];
		} elseif ( $skinLanguageCode ) {
			$lang = $skinLanguageCode;
		} else {
			$lang = $contentLanguage;
		}

		// We mock SkinTemplate because it's a mess; we don't mock the others because they're worse,
		// but in different ways.
		$mockSkinTemplate = $this->createMock( SkinTemplate::class );
		$mockSkinTemplate->method( 'getRelevantTitle' )->willReturn( $title );
		$mockSkinTemplate->method( 'getLanguage' )->willReturn( $this->makeLanguage( $lang ) );

		// Determine the paths for the initial links object
		// Links for actions: view, edit and history
		// Default MW behavior: and index.php for action= urls
		$viewHref = '/wiki/' . $titleText;
		$baseHref = '/w/index.php?title=' . $titleText;
		$historyHref = $baseHref . '&action=history';
		// From current page parameters, only oldid param is inherited in the edit link
		$editHref = $baseHref . '&action=edit';
		if ( isset( $params['oldid'] ) ) {
			$editHref .= '&oldid=' . $params['oldid'];
		}

		// Determine the associated-links for the initial links object
		// Links for navigation: main page and talk page
		$isTalkPage = $title->isTalkPage();
		$subjectIsAbstract = $isTalkPage ? $title->getSubjectPage()->hasContentModel( CONTENT_MODEL_ABSTRACT ) : false;
		$mainKey = $isAbstract || ( $isTalkPage && $subjectIsAbstract ) ? 'abstract_wikipedia' : 'main';
		$mainTitle = $isTalkPage ? $title->getSubjectPage()->getPrefixedDBkey() : $titleText;
		$mainHref = '/wiki/' . $mainTitle;
		// Default MW behavior: /wiki/title for existing talk pages and index.php for new ones
		$talkKey = $isAbstract || ( $isTalkPage && $subjectIsAbstract ) ? 'abstract_wikipedia_talk' : 'talk';
		$talkTitle = $isTalkPage ? $titleText : $title->getTalkPage()->getPrefixedDBkey();
		$talkHref = '/wiki/' . $talkTitle;

		$links = [
			'user-interface-preferences' => [],
			'views' => [
				'view' => [ 'href' => $viewHref ],
				'history' => [ 'href' => $historyHref ]
			],
			'associated-pages' => [
				$mainKey => [ 'href' => $mainHref ],
				$talkKey => [ 'href' => $talkHref ]
			]
		];

		if ( $expectedEdit ) {
			$links['views']['edit'] = [ 'href' => $editHref ];
		}

		$linksOriginal = $links;

		// Trigger the behaviour we're testing
		$this->pageRenderingHandler->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );

		// Note: The $links array is modified in-place, so we check its new value for the changes we expect

		$this->assertArrayHasKey(
			'wikifunctions-language', $links['user-interface-preferences'],
			'Make sure our language button is registered on all pages'
		);

		if ( $expectedView ) {
			$this->assertEquals(
				$expectedView, $links['views']['view']['href'],
				'Check that we\'ve re-written the link to the view page correctly'
			);
		}

		if ( $expectedEdit ) {
			$this->assertEquals(
				urldecode( $expectedEdit ), urldecode( $links['views']['edit']['href'] ),
				'Check that we\'ve re-written the link to the edit page correctly'
			);
		} else {
			$this->assertArrayNotHasKey(
				'edit', $links['views'],
				'Check that we don\'t add an edit link if there\'s not one there, e.g. for logged-out users'
			);
			$this->assertArrayNotHasKey(
				'viewsource', $links['views'],
				'Check that we don\'t add a viewsource link, e.g. for logged-out users'
			);
		}

		if ( $expectedHistory ) {
			$this->assertEquals(
				urldecode( $expectedHistory ), urldecode( $links['views']['history']['href'] ),
				'Check that we\'ve re-written the link to the history page correctly'
			);
		}

		if ( $expectedMain ) {
			$this->assertEquals(
				urldecode( $expectedMain ), urldecode( $links['associated-pages'][$mainKey]['href'] ),
				'Check that we\'ve re-written the link to the main page correctly'
			);
		}

		if ( $expectedTalk ) {
			$this->assertEquals(
				urldecode( $expectedTalk ), urldecode( $links['associated-pages'][$talkKey]['href'] ),
				'Check that we\'ve re-written the link to the talk page correctly'
			);
		}

		// Re-set our fake 'links' to the original value, and test that we don't modify them in non-repo mode
		$links = $linksOriginal;
		$this->pageRenderingHandlerRepoModeOff->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );
		$this->assertEquals(
			$linksOriginal, $links,
			'Check that we\'ve not changed re-written the links in non-repo mode'
		);
	}

	/**
	 * T426241 / T426296 regression: another extension or skin may set a navigation
	 * entry (or its href) to null to disable a tab in place. We must not pass that
	 * null through to appendOrReplaceQueryParams() (which is typed string).
	 */
	public function testOnSkinTemplateNavigation_nullEntriesAreSkipped() {
		$this->insertZids( [ 'Z1' ] );
		$title = Title::newFromText( 'Z1' );

		$mockSkinTemplate = $this->createMock( SkinTemplate::class );
		$mockSkinTemplate->method( 'getRelevantTitle' )->willReturn( $title );
		$mockSkinTemplate->method( 'getLanguage' )->willReturn( $this->makeLanguage( 'en' ) );

		// Three independently-broken shapes that all used to crash:
		// * 'history' entry is null (some hooks disable a tab this way)
		// * 'edit' entry is an array but its href is null
		// * 'talk' associated-pages entry is null
		$links = [
			'user-interface-preferences' => [],
			'views' => [
				'view' => [ 'href' => '/wiki/Z1' ],
				'history' => null,
				'edit' => [ 'href' => null ],
			],
			'associated-pages' => [
				'main' => [ 'href' => '/wiki/Z1' ],
				'talk' => null,
			],
		];

		$linksBefore = $links;

		// Must not throw.
		$this->pageRenderingHandler->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );

		// The broken entries are passed through untouched.
		$this->assertNull(
			$links['views']['history'],
			'A null history entry must be left alone rather than rewritten or crashed on'
		);
		$this->assertSame(
			$linksBefore['views']['edit'], $links['views']['edit'],
			'An edit entry with a null href must be left alone'
		);
		$this->assertNull(
			$links['associated-pages']['talk'],
			'A null talk entry must be left alone'
		);

		// The good entries we do own should still be rewritten as normal.
		$this->assertSame(
			'/view/en/Z1', $links['views']['view']['href'],
			'A well-formed view entry should still be rewritten to the canonical /view/<lang>/<title> form'
		);
	}

	/**
	 * T430558 regression: core only emits a 'view' tab inside its $userCanRead branch, so an
	 * existing ZObject page can reach us with no 'view' entry at all. A bare nested assignment
	 * would auto-vivify a malformed entry (href but no text/html), which Vector rejects with
	 * "Menu item 'view' in menu 'views' is missing required `text` or `html` key." We must not
	 * fabricate the entry: if core didn't show a view tab, we leave it absent.
	 */
	public function testOnSkinTemplateNavigation_missingViewIsNotFabricated() {
		$this->insertZids( [ 'Z1' ] );
		$title = Title::newFromText( 'Z1' );

		$mockSkinTemplate = $this->createMock( SkinTemplate::class );
		$mockSkinTemplate->method( 'getRelevantTitle' )->willReturn( $title );
		$mockSkinTemplate->method( 'getLanguage' )->willReturn( $this->makeLanguage( 'en' ) );

		// No 'view' entry, as when core suppresses the tab (e.g. the user can't read the page).
		$links = [
			'user-interface-preferences' => [],
			'views' => [
				'history' => [ 'href' => '/w/index.php?title=Z1&action=history' ],
			],
			'associated-pages' => [
				'main' => [ 'href' => '/wiki/Z1' ],
			],
		];

		// Must not throw, and must not fabricate a 'view' entry.
		$this->pageRenderingHandler->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );

		$this->assertArrayNotHasKey(
			'view', $links['views'],
			'A missing view tab must stay missing rather than being auto-vivified into a malformed entry'
		);
	}

	public static function provideOnSkinTemplateNavigation_languageButton() {
		return [
			'language with a name' => [ 'fr', 'français', 'français' ],
			'language without a name' => [ 'qqx', '', 'qqx' ],
		];
	}

	/**
	 * The language button names the current language before the Vue language selector
	 * replaces it, and without JavaScript.
	 *
	 * @dataProvider provideOnSkinTemplateNavigation_languageButton
	 */
	public function testOnSkinTemplateNavigation_languageButton(
		string $langCode, string $languageName, string $expectedText
	) {
		$repoModeConfig = new HashConfig( [ 'WikiLambdaEnableRepoMode' => true ] );
		$mockLanguageNameUtils = $this->createMock( LanguageNameUtils::class );
		$mockLanguageNameUtils->method( 'getLanguageName' )->with( $langCode )->willReturn( $languageName );
		$handler = new PageRenderingHandler(
			$repoModeConfig,
			$this->getServiceContainer()->getContentLanguage(),
			$mockLanguageNameUtils,
			$this->createNoOpMock( LanguageFactory::class ),
			$this->createNoOpMock( ZObjectStore::class ),
			$this->mockWikidataEntityLookup( [] ),
			new WikiLambdaMode( $repoModeConfig ),
			$this->getServiceContainer()->getWikiPageFactory()
		);

		$mockSkinTemplate = $this->createMock( SkinTemplate::class );
		$mockSkinTemplate->method( 'getRelevantTitle' )->willReturn( null );
		$mockSkinTemplate->method( 'getLanguage' )->willReturn( $this->makeLanguage( $langCode ) );

		$links = [ 'user-interface-preferences' => [] ];
		$handler->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );

		$languageButton = $links['user-interface-preferences']['wikifunctions-language'];
		$this->assertSame( $expectedText, $languageButton['text'] );
		$this->assertSame( 'language', $languageButton['icon'] );
	}

	public function testOnSkinTemplateNavigation_noLanguageButtonWithoutRepoMode() {
		// The language selector module that makes the button work only loads in repo mode
		$mockSkinTemplate = $this->createMock( SkinTemplate::class );
		$mockSkinTemplate->method( 'getRelevantTitle' )->willReturn( null );
		$mockSkinTemplate->method( 'getLanguage' )->willReturn( $this->makeLanguage( 'en' ) );

		$links = [ 'user-interface-preferences' => [] ];
		$this->pageRenderingHandlerAbstractMode->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );

		$this->assertArrayNotHasKey( 'wikifunctions-language', $links['user-interface-preferences'] );
	}

	public static function provideOnSkinTemplateNavigation_cloneAction() {
		return [
			'user who can create Abstract Articles' => [ true ],
			'user who cannot create Abstract Articles' => [ false ],
		];
	}

	/**
	 * (T442013) Users who can create Abstract Articles get a page action to copy the article
	 * into a new one. Users who cannot create them do not see the action.
	 *
	 * @dataProvider provideOnSkinTemplateNavigation_cloneAction
	 */
	public function testOnSkinTemplateNavigation_cloneAction( bool $canCreate ) {
		$title = Title::newFromText( 'Abstract_Wikipedia:Q1234' );
		$content = new AbstractWikiContent(
			'{ "qid": "Q1234", "sections": { "Q8776414": { "index": 0, "fragments": [ "Z89" ] } } }' );
		$this->editPage( $title, $content, 'mock abstract', self::TEST_ABSTRACT_NS );

		$mockAuthority = $this->createMock( Authority::class );
		$mockAuthority->method( 'isAllowed' )->willReturnCallback(
			static fn ( string $right ) => $canCreate && $right === 'wikilambda-abstract-create'
		);

		$mockSkinTemplate = $this->createMock( SkinTemplate::class );
		$mockSkinTemplate->method( 'getRelevantTitle' )->willReturn( $title );
		$mockSkinTemplate->method( 'getLanguage' )->willReturn( $this->makeLanguage( 'fr' ) );
		$mockSkinTemplate->method( 'getAuthority' )->willReturn( $mockAuthority );
		$mockSkinTemplate->method( 'msg' )->willReturnCallback( static fn ( $key ) => wfMessage( $key ) );

		$links = [
			'user-interface-preferences' => [],
			'views' => [
				'view' => [ 'href' => '/wiki/Abstract_Wikipedia:Q1234' ],
			],
			'actions' => [],
		];

		$this->pageRenderingHandlerAbstractMode->onSkinTemplateNavigation__Universal( $mockSkinTemplate, $links );

		if ( !$canCreate ) {
			$this->assertArrayNotHasKey( 'wikilambda-abstract-clone', $links['actions'] );
			return;
		}

		$this->assertArrayHasKey( 'wikilambda-abstract-clone', $links['actions'] );
		$cloneAction = $links['actions']['wikilambda-abstract-clone'];
		$this->assertSame( wfMessage( 'wikilambda-abstract-action-clone' )->text(), $cloneAction['text'] );
		$this->assertStringContainsString( 'Special:CreateAbstract', urldecode( $cloneAction['href'] ) );
		$this->assertStringContainsString( 'clonefrom=Abstract_Wikipedia:Q1234', urldecode( $cloneAction['href'] ) );
		$this->assertStringContainsString( 'uselang=fr', $cloneAction['href'] );
	}

	public function testOnHtmlPageLinkRendererEnd_notOnAWikitextPage() {
		$linkRenderer = $this->getServiceContainer()->getLinkRenderer();

		$linkResultString = $linkRenderer->makeKnownLink( Title::makeTitle( NS_MAIN, 'Z1' )	);

		$this->assertStringContainsString(
			'>Z1</a>',
			$linkResultString,
			'A regular LinkRenderer call to [[Z1]] shouldn\'t be modified'
		);

		$linkResultString = $linkRenderer->makeLink( Title::makeTitle( NS_MAIN, 'Z2' ) );

		$this->assertStringContainsString(
			'>Z2</a>',
			$linkResultString,
			'A regular LinkRenderer call to [[Z2]] shouldn\'t be modified, even if it doesn\'t exist'
		);
	}

	public function testOnHtmlPageLinkRendererEnd_usedOnRecentChanges() {
		// Make a RecentChange entry for us to test
		$createdStatus = $this->editPage(
			ZTestType::TEST_ZID, ZTestType::TEST_ENCODING, 'Example RecentChanges entry', NS_MAIN
		);
		$this->assertStatusGood( $createdStatus );

		// Set up a RequestContext to simulate being on the RecentChanges page
		$context = RequestContext::getMain();
		$context->setLanguage( 'en' );
		$context->setTitle( Title::newFromText( 'TestRecentChangesPage', NS_SPECIAL ) );

		$request = new FauxRequest( [ 'title' => 'Special:RecentChanges', 'uselang' => 'en' ] );
		$context->setRequest( $request );

		$rc1 = $this->getRecentChangesPage();
		$rc1->setContext( $context );
		$rc1->execute( null );

		$this->assertStringContainsString(
			'title="Z111">Demonstration type (<span dir="ltr">Z111</span>)</a></bdi>',
			$rc1->getOutput()->getHTML(),
			'The test page edit is shown in RC, labelled in English (default language) with BiDi isolation of ZID'
		);

		// TESTME: Also test that the French label is displayed correctly when the language is set to French
		// … the below fails to get the language set consistently, with some bits in en and some in fr.

		// $rc2 = $this->getRecentChangesPage();
		// $request = new FauxRequest( [ 'title' => 'Special:RecentChanges', 'uselang' => 'fr' ] );
		// $context->setRequest( $request );
		// $rc2->setContext( $context );
		// $rc2->setContentLanguage( $this->makeLanguage( 'fr' ) );
		// $rc2->execute( null );

		// $this->assertStringContainsString(
		// 	'title="Z111">Type pour démonstration (<span dir="ltr">Z111</span>)</a></bdi>',
		// 	$rc2->getOutput()->getHTML(),
		// 	'The test page edit is shown in RC, labelled in French with BiDi isolation of ZID'
		// );
	}

	public function testOnHtmlPageLinkRendererEnd_noDoubleEscape() {
		$createdStatus = $this->editPage(
			ZTestType::TEST_ZID, ZTestType::TEST_HTML_ESCAPE, 'Test html escape', NS_MAIN
		);
		$this->assertStatusGood( $createdStatus );
		$context = RequestContext::getMain();
		$context->setTitle( Title::newFromText( __METHOD__ ) );
		$context->setRequest( new FauxRequest );
		// Confirm that the test page is in RC and the label was escaped exactly
		// once.
		$rc1 = $this->getRecentChangesPage();
		$rc1->setContext( $context );
		$rc1->execute( null );
		$this->assertStringContainsString( "&lt;&lt;&lt;&gt;&gt;&gt;", $rc1->getOutput()->getHTML() );
	}

	public function testOnHtmlPageLinkRendererEnd_actionLinkKeepsQueryEncoded() {
		$this->insertZids( [ 'Z1' ] );
		$context = RequestContext::getMain();
		$context->setLanguage( 'en' );
		$context->setTitle( Title::makeTitle( NS_MAIN, 'Z1' ) );

		$token = 'd41d8cd98f00b204e9800998ecf8427e+\\';
		$text = 'rollback';
		$attribs = [
			'href' => '/w/index.php?title=Z1&action=rollback&from=Some+user%26co&token=' . urlencode( $token )
		];
		$ret = '';

		$this->pageRenderingHandler->onHtmlPageLinkRendererEnd(
			$this->getServiceContainer()->getLinkRenderer(),
			Title::makeTitle( NS_MAIN, 'Z1' ),
			true, $text, $attribs, $ret
		);

		$this->assertSame(
			'/wiki/Z1?action=rollback&uselang=en&from=Some+user%26co&token=d41d8cd98f00b204e9800998ecf8427e%2B%5C',
			$attribs['href'],
			'Re-written action link keeps its query values URL-encoded (T395219)'
		);
	}

	protected function getRecentChangesPage(): SpecialRecentChanges {
		return new SpecialRecentChanges(
			$this->getServiceContainer()->getWatchedItemStore(),
			$this->getServiceContainer()->getMessageParser(),
			$this->getServiceContainer()->getUserOptionsLookup(),
			$this->getServiceContainer()->getUserIdentityUtils()
		);
	}

	/**
	 * @dataProvider provideChangedTargetToViewUrl
	 */
	public function testChangedTargetToViewUrl(
		$target, $expected, $create = true, $existing = true, $label = null, $attribs = [], $query = [], $lang = 'en'
	) {
		$this->overrideConfigValue( MainConfigNames::ArticlePath, '/wiki/$1' );
		$this->registerLangs( [ 'en', 'fr' ] );
		$linkRenderer = $this->getServiceContainer()->getLinkRenderer();

		$targetTitle = Title::newFromDBkey( $target );
		$this->setUserLang( $lang );
		// The hook does nothing without a context title.
		RequestContext::getMain()->setTitle( Title::makeTitle( NS_SPECIAL, 'RecentChanges' ) );

		if ( $create ) {
			$this->insertZids( [ $target ] );
		}

		if ( $existing ) {
			$renderedLink = $linkRenderer->makeKnownLink( $targetTitle, $label, $attribs, $query );
		} else {
			$renderedLink = $linkRenderer->makeBrokenLink( $targetTitle, $label, $attribs, $query );
		}

		$this->assertEquals(
			$expected,
			$renderedLink
		);
	}

	public static function provideChangedTargetToViewUrl() {
		// Note that URLs with '&'s in them have them encoded to '&amp;' by the hook to be HTML-safe.

		yield 'English, default label, ZID, /view link' => [
			'Z1',
			'<a href="/view/en/Z1" title="Z1">Object (<span dir="ltr">Z1</span>)</a>'
		];

		yield 'English, fallback redlink label, ZID, /view link' => [
			'Z2',
			'<a href="/wiki/Z2?action=edit&amp;uselang=en&amp;redlink=1" class="new" '
				. 'title="Z2 (page does not exist)"><span dir="ltr">Z2</span></a>',
			false,
			false
		];

		yield 'English, custom label, no ZID, /view link' => [
			'Z1',
			'<a href="/view/en/Z1" title="Z1">hello</a>',
			true,
			true,
			'hello'
		];

		yield 'English, default label, ZID, action=edit link' => [
			'Z1',
			'<a href="/wiki/Z1?action=edit&amp;uselang=en" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[ 'action' => 'edit' ]
		];

		yield 'English, default label, ZID, action=edit link on oldid' => [
			'Z1',
			'<a href="/wiki/Z1?action=edit&amp;uselang=en&amp;oldid=1234" title="Z1">Object '
				. '(<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[ 'action' => 'edit', 'oldid' => '1234' ]
		];

		yield 'English, default label, ZID, action=history link' => [
			'Z1',
			'<a href="/wiki/Z1?action=history&amp;uselang=en" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[ 'action' => 'history' ]
		];

		yield 'English, default label, ZID, diff=prev link' => [
			'Z1',
			'<a href="/wiki/Z1?uselang=en&amp;diff=prev" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[ 'diff' => 'prev' ]
		];

		yield 'English, default label, ZID, oldid link' => [
			'Z1',
			'<a href="/wiki/Z1?uselang=en&amp;oldid=1234" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[ 'oldid' => '1234' ]
		];

		yield 'English, default label, ZID, unknown GET param preserved' => [
			'Z1',
			'<a href="/view/en/Z1?foo=bar" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[ 'foo' => 'bar' ]
		];

		yield 'French, fallback no label, ZID, /view link' => [
			'Z1',
			'<a href="/view/fr/Z1" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[],
			'fr'
		];

		yield 'Nonsense language, fallback no label, ZID, /view link' => [
			'Z1',
			'<a href="/view/en/Z1" title="Z1">Object (<span dir="ltr">Z1</span>)</a>',
			true,
			true,
			null,
			[],
			[],
			'hellothisisnotalanguage'
		];

		yield 'Talk pages are not over-ridden' => [
			'Talk:Z1',
			'<a href="/wiki/Talk:Z1" title="Talk:Z1">Talk:Z1</a>',
			false
		];

		// …
	}

	/**
	 * @dataProvider provideLabelParserFunctions
	 */
	public function testLabelParserFunctions(
		string $zobject, ?string $languageCode, string $expectedLabel, string $expectedLabelDescription
	) {
		$this->insertZids( [ 'Z1', 'Z61' ] );

		$labelWikitext = '{{#wikifunctionlabel:' . $zobject
			. ( $languageCode ? '|' . $languageCode : '' ) . '}}';
		$result = $this->parseWikitextToHtml( $labelWikitext, $languageCode );
		$this->assertSame( $expectedLabel, $result->getContentHolderText() );

		$labelDescriptionWikitext = '{{#wikifunctionlabeldesc:' . $zobject
			. ( $languageCode ? '|' . $languageCode : '' ) . '}}';
		$result = $this->parseWikitextToHtml( $labelDescriptionWikitext, $languageCode );
		$this->assertSame( $expectedLabelDescription, $result->getContentHolderText() );
	}

	public static function provideLabelParserFunctions() {
		// Invalid / malformed calls
		yield 'Malformed request results in nothing' => [
			// {{#wikifunctionlabel:}}
			'',
			null,
			'',
			''
		];

		yield 'Empty request results in nothing' => [
			// {{#wikifunctionlabel:|en}}
			'',
			'en',
			'',
			''
		];

		yield 'Z0 is not a valid Object to reference' => [
			// {{#wikifunctionlabel:Z0|en}}
			'Z0',
			'en',
			"<p>Z0\n</p>",
			"<p>Z0\n</p>"
		];

		yield 'Z!0 is not a valid Object to reference' => [
			// {{#wikifunctionlabel:Z!0|en}}
			'Z!0',
			'en',
			"<p>Z!0\n</p>",
			"<p>Z!0\n</p>"
		];

		// Known ZObject calls

		$z1 = "<p><a href=\"/wiki/Z1\" title=\"Z1\">Object (<span dir=\"ltr\" class=\"ext-wikilambda-inline-zid\">"
			. "Z1</span>)";
		$z1EnglishLabel = $z1 . "</a>\n</p>";
		$z1EnglishLabelDesc = $z1 . ": <span class=\"ext-wikilambda-inline-description\">The root concept of an"
			. " item in the Wikifunctions system, from which all other objects descend.</span></a>\n</p>";

		yield 'Z1 use in English works' => [
			// {{#wikifunctionlabel:Z1|en}}
			'Z1',
			'en',
			$z1EnglishLabel,
			$z1EnglishLabelDesc
		];

		yield 'Z1 use in French falls back (undefined by default)' => [
			// {{#wikifunctionlabel:Z1|fr}}
			'Z1',
			'fr',
			$z1EnglishLabel,
			$z1EnglishLabelDesc
		];

		yield 'Z1 use in a made-up code falls back (undefined)' => [
			// {{#wikifunctionlabel:Z1|qqz}}
			'Z1',
			'qqz',
			$z1EnglishLabel,
			$z1EnglishLabelDesc
		];

		yield 'Z1 use without a language code falls back' => [
			// {{#wikifunctionlabel:Z1}}
			'Z1',
			null,
			$z1EnglishLabel,
			$z1EnglishLabelDesc
		];

		$z400 = "<p><a href=\"/index.php?title=Z400&amp;action=edit&amp;redlink=1\" class=\"new\""
			. " title=\"Z400 (page does not exist)\">Unlabelled (<span dir=\"ltr\" class=\"ext-wikilambda-inline-zid\">"
			. "Z400</span>)";
		$z400EnglishLabel = $z400 . "</a>\n</p>";
		$z400EnglishLabelDesc = $z400 . ": <span class=\"ext-wikilambda-inline-description\">Unknown</span></a>\n</p>";

		// Unknown ZObject calls
		yield 'Z400 use in English works' => [
			// {{#wikifunctionlabel:Z400|en}}
			'Z400',
			'en',
			$z400EnglishLabel,
			$z400EnglishLabelDesc
		];

		$z61 = "<p><a href=\"/wiki/Z61\" title=\"Z61\">Programming language ("
			. "<span dir=\"ltr\" class=\"ext-wikilambda-inline-zid\">Z61</span>)";
		$z61EnglishLabel = $z61 . "</a>\n</p>";
		$z61EnglishLabelDesc = $z61 . ": <span class=\"ext-wikilambda-inline-description\">"
			. "Description with wikitext phab:T1234</span></a>\n</p>";

		// Description with wikitext
		yield 'Z61 use with wikitext in description' => [
			// {{#wikifunctionlabel:Z61}}
			'Z61',
			null,
			$z61EnglishLabel,
			$z61EnglishLabelDesc,
		];
	}

	public function testLabelParserFunction_labelWithWikitextPunctuation_isEscaped() {
		// Labels can contain characters that have wikitext meaning, such as
		// brackets or pipes. The {{#wikifunctionlabel:…}} parser function
		// should render them as literal text inside the link, not as
		// wikitext markup.
		$customZid = 'Z99001';
		$content = json_encode( (object)[
			'Z1K1' => 'Z2',
			'Z2K1' => (object)[ 'Z1K1' => 'Z6', 'Z6K1' => $customZid ],
			'Z2K2' => (object)[ 'Z1K1' => 'Z6', 'Z6K1' => 'placeholder' ],
			'Z2K3' => (object)[
				'Z1K1' => 'Z12',
				'Z12K1' => [
					'Z11',
					(object)[
						'Z1K1' => 'Z11',
						'Z11K1' => 'Z1002',
						'Z11K2' => 'Function [v2] | variant',
					],
				],
			],
			'Z2K4' => (object)[
				'Z1K1' => 'Z32',
				'Z32K1' => [ 'Z31' ],
			],
			'Z2K5' => (object)[
				'Z1K1' => 'Z12',
				'Z12K1' => [ 'Z11' ],
			],
		] );
		$this->editPage( $customZid, $content, 'fixture', NS_MAIN );
		DeferredUpdates::doUpdates();

		$result = $this->parseWikitextToHtml(
			'{{#wikifunctionlabel:' . $customZid . '|en}}',
			'en'
		);
		$html = $result->getContentHolderText();

		// The label is escaped into the rendered link …
		$this->assertStringContainsString( 'Function &#91;v2&#93; &#124; variant', $html );
		// …and the wikilink target is preserved as $customZid.
		$this->assertMatchesRegularExpression(
			'#<a href="[^"]*' . $customZid . '"#',
			$html
		);
	}

	private function parseWikitextToHtml( string $wikiText, ?string $language ): ParserOutput {
		$language ??= 'en';

		if (
			!$this->getServiceContainer()->getLanguageNameUtils()->isSupportedLanguage( $language )
		) {
			$language = 'en';
		}

		$language = $this->getServiceContainer()->getLanguageFactory()->getRawLanguage( $language );

		$parserOptions = new ParserOptions( User::newFromId( 0 ), $language );
		$parser = $this->getServiceContainer()->getParserFactory()->create();

		$title = Title::newFromTextThrow( 'PageRenderingHandlerTestPage', $this->getDefaultWikitextNS() );

		return $parser->parse( $wikiText, $title, $parserOptions );
	}

}
