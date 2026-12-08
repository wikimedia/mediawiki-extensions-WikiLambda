<?php

/**
 * WikiLambda integration test suite for the Abstract Wiki Content Handler class
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use InvalidArgumentException;
use MediaWiki\Content\ContentSerializationException;
use MediaWiki\Content\Renderer\ContentParseParams;
use MediaWiki\Content\Transform\PreSaveTransformParamsValue;
use MediaWiki\Content\ValidationParams;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Context\IContextSource;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentDataRemoval;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentDataUpdate;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentEditAction;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentHistoryAction;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContentHandler;
use MediaWiki\Extension\WikiLambda\AWStorage\AWArticleStore;
use MediaWiki\Extension\WikiLambda\Renderer\WikifunctionsFragmentImageRenderer;
use MediaWiki\Json\FormatJson;
use MediaWiki\Page\Article;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputLinkTypes;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Revision\SlotRenderingProvider;
use MediaWiki\RevisionDelete\RevisionDeleter;
use MediaWiki\Tests\Unit\Permissions\MockAuthorityTrait;
use MediaWiki\Title\Title;

/**
 * @covers \MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContentHandler
 * @covers \MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent
 * @group Database
 */
class AbstractWikiContentHandlerTest extends WikiLambdaAbstractModeIntegrationTestCase {

	use MockAuthorityTrait;

	private const TEST_ABSTRACT_NS = 2300;

	/**
	 * @param string|null $modelId
	 * @param WikifunctionsFragmentImageRenderer|null $imageRenderer When null, creates a
	 *   mock that finds no Commons files.
	 */
	private function buildAbstractWikiContentHandler(
		?string $modelId = null,
		?WikifunctionsFragmentImageRenderer $imageRenderer = null
	): AbstractWikiContentHandler {
		$mockWikidataEntityLookup = $this->mockWikidataEntityLookup( [
			'Q42' => [ 'en' => 'Douglas Adams' ],
		] );
		return new AbstractWikiContentHandler(
			$modelId ?? CONTENT_MODEL_ABSTRACT,
			$this->getServiceContainer()->getMainConfig(),
			$this->createNoOpMock( AWArticleStore::class ),
			$mockWikidataEntityLookup,
			$this->getServiceContainer()->getRevisionLookup(),
			$imageRenderer ?? $this->createMock( WikifunctionsFragmentImageRenderer::class )
		);
	}

	public function testWrongContentModel() {
		$this->expectException( InvalidArgumentException::class );
		$this->buildAbstractWikiContentHandler( CONTENT_MODEL_WIKITEXT );
	}

	/**
	 * @dataProvider provideCanBeUsedOn
	 */
	public function testCanBeUsedOn( $expected, $input, $overwriteNS = null, $overwriteEnabled = null ) {
		if ( $overwriteNS !== null ) {
			$this->overrideConfigValue( 'WikiLambdaAbstractNamespaces', $overwriteNS );
		}

		if ( $overwriteEnabled !== null ) {
			$this->overrideConfigValue( 'WikiLambdaEnableAbstractMode', $overwriteEnabled );
		}

		$handler = $this->buildAbstractWikiContentHandler();

		$this->assertSame( $expected, $handler->canBeUsedOn( Title::newFromText( $input ) ) );
	}

	public static function provideCanBeUsedOn() {
		return [
			'Main NS ZObject page' => [ false, 'Z1' ],
			'Main talk page' => [ false, 'Talk:Z1' ],
			'User NS page' => [ false, 'User:Foo' ],
			'User talk NS page' => [ false, 'User talk:Foo' ],
			'Abstract Wiki page with no NS' => [ false, 'Q319' ],
			'Abstract Wiki page with NS' => [ true, 'Abstract Wikipedia:Q319' ],
			'Abstract Wiki page in main NS' => [ true, 'Q319', [ 0 => [ 'Abstract_Wikipedia' ] ] ],
			'Abstract Wiki is disabled' => [ false, 'Abstract Wikipedia:Q319', null, false ]
		];
	}

	public function testMakeEmptyContent() {
		$handler = $this->buildAbstractWikiContentHandler();

		$testObject = $handler->makeEmptyContent();

		$this->assertInstanceOf( AbstractWikiContent::class, $testObject );
	}

	public function testSerializeContent() {
		$handler = $this->buildAbstractWikiContentHandler();

		$content = $handler->makeEmptyContent();

		$serialized = $handler->serializeContent( $content );

		$expected = '{"qid":"Q0","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}';

		$this->assertTrue( is_string( $serialized ) );
		$this->assertSame( $expected, FormatJson::encode( FormatJson::parse( $serialized )->value )
		);
	}

	public function testUnserializeContent() {
		$handler = $this->buildAbstractWikiContentHandler();

		$serialized = '{"qid":"Q0","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}';

		$testObject = $handler->unserializeContent( $serialized );

		$this->assertInstanceOf( AbstractWikiContent::class, $testObject );
	}

	public function testUnserializeContent_invalidJson() {
		$handler = $this->buildAbstractWikiContentHandler();

		$this->expectException( ContentSerializationException::class );
		$handler->unserializeContent( "{'invalid': JSON]" );
	}

	public function testSerializeContent_wrongContentType() {
		$handler = $this->buildAbstractWikiContentHandler();

		$wikitextContent = new WikitextContent( 'Hello world' );

		$this->assertSame( '', $handler->serializeContent( $wikitextContent ) );
	}

	public function testValidateSave_valid() {
		$handler = $this->buildAbstractWikiContentHandler();
		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$content = new AbstractWikiContent(
			'{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
		);

		$validationParams = new ValidationParams( $title->toPageIdentity(), 0 );
		$status = $handler->validateSave( $content, $validationParams );

		$this->assertTrue( $status->isGood() );
	}

	public function testValidateSave_wrongQid() {
		$handler = $this->buildAbstractWikiContentHandler();
		// Title says Q29 but content says Q42
		$title = Title::newFromText( 'Q29', self::TEST_ABSTRACT_NS );

		$content = new AbstractWikiContent(
			'{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
		);

		$validationParams = new ValidationParams( $title->toPageIdentity(), 0 );
		$status = $handler->validateSave( $content, $validationParams );

		$this->assertFalse( $status->isGood() );
	}

	public function testValidateSave_nullQid(): void {
		$handler = $this->buildAbstractWikiContentHandler();
		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$content = new AbstractWikiContent(
			'{"sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
		);

		$validationParams = new ValidationParams( $title->toPageIdentity(), 0 );
		$status = $handler->validateSave( $content, $validationParams );

		$this->assertFalse( $status->isGood() );
	}

	public function testValidateSave_nullPlaceholderQid(): void {
		$handler = $this->buildAbstractWikiContentHandler();
		$title = Title::newFromText( 'Q0', self::TEST_ABSTRACT_NS );

		$content = new AbstractWikiContent(
			'{"qid":"Q0","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
		);

		$validationParams = new ValidationParams( $title->toPageIdentity(), 0 );
		$status = $handler->validateSave( $content, $validationParams );

		$this->assertFalse( $status->isGood() );
	}

	public function testValidateSave_nonexistentQid(): void {
		$handler = $this->buildAbstractWikiContentHandler();
		$title = Title::newFromText( 'Q999999', self::TEST_ABSTRACT_NS );

		$content = new AbstractWikiContent(
			'{"qid":"Q999999","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
		);

		$validationParams = new ValidationParams( $title->toPageIdentity(), 0 );
		$status = $handler->validateSave( $content, $validationParams );

		$this->assertFalse( $status->isGood() );
	}

	private function makePreSaveTransformParams(): PreSaveTransformParamsValue {
		return new PreSaveTransformParamsValue(
			Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS ),
			$this->getTestUser()->getUser(),
			$this->createMock( ParserOptions::class )
		);
	}

	private static function makeArticleText( array $fragment ): string {
		return FormatJson::encode( [
			'qid' => 'Q42',
			'sections' => [ 'Q8776414' => [ 'index' => 0, 'fragments' => [ 'Z89', $fragment ] ] ],
		], true, FormatJson::ALL_OK );
	}

	public function testPreSaveTransform_canonicalizesFragments() {
		$handler = $this->buildAbstractWikiContentHandler();
		// Keys in alphabetical order, as some tools write them
		$content = new AbstractWikiContent( self::makeArticleText( [
			'Z1K1' => 'Z7',
			'Z12345K1' => [ 'Z18K1' => 'Z825K2', 'Z1K1' => 'Z18' ],
			'Z12345K2' => '<b>Douglas Adams</b>',
			'Z7K1' => 'Z12345',
		] ) );

		$transformed = $handler->preSaveTransform( $content, $this->makePreSaveTransformParams() );

		$this->assertSame( self::makeArticleText( [
			'Z1K1' => 'Z7',
			'Z7K1' => 'Z12345',
			'Z12345K1' => [ 'Z1K1' => 'Z18', 'Z18K1' => 'Z825K2' ],
			'Z12345K2' => '<b>Douglas Adams</b>',
		] ), $transformed->getText() );
	}

	public static function provideUnchangedContent() {
		return [
			'canonical content' => [
				self::makeArticleText( [ 'Z1K1' => 'Z7', 'Z7K1' => 'Z12345', 'Z12345K1' => 'Q42' ] )
			],
			'canonical content on one line' => [
				'{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
			],
			'invalid content' => [ '{"qid":"Q42"}' ],
		];
	}

	/**
	 * @dataProvider provideUnchangedContent
	 */
	public function testPreSaveTransform_unchanged( string $text ) {
		$handler = $this->buildAbstractWikiContentHandler();
		$content = new AbstractWikiContent( $text );

		$this->assertSame( $content, $handler->preSaveTransform( $content, $this->makePreSaveTransformParams() ) );
	}

	public function testSupportsDirectEditing() {
		$handler = $this->buildAbstractWikiContentHandler();

		$this->assertTrue( $handler->supportsDirectEditing() );
	}

	public function testGenerateHTMLOnEdit() {
		$handler = $this->buildAbstractWikiContentHandler();

		$this->assertFalse( $handler->generateHTMLOnEdit() );
	}

	public function testGetActionOverrides() {
		$handler = $this->buildAbstractWikiContentHandler();

		$overrides = $handler->getActionOverrides();

		// We should override edit and history actions
		$this->assertCount( 2, $overrides );

		$this->assertSame(
			AbstractContentEditAction::class,
			$this->resolveActionOverrideClass( $overrides[ 'edit' ] )
		);

		$this->assertSame(
			AbstractContentHistoryAction::class,
			$this->resolveActionOverrideClass( $overrides[ 'history' ] )
		);
	}

	public function testFillParserOutput_invalidContent() {
		$handler = $this->buildAbstractWikiContentHandler();

		// Content with no sections is invalid
		$content = new AbstractWikiContent( '{"qid":"Q42"}' );

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$params = $this->createMock( ContentParseParams::class );
		$params->method( 'getGenerateHtml' )->willReturn( true );
		$params->method( 'getPage' )->willReturn( $title->toPageReference() );
		$params->method( 'getParserOptions' )->willReturn( ParserOptions::newFromAnon() );

		$output = new ParserOutput();

		$this->runPrivateMethod( $handler, 'fillParserOutput', [ $content, $params, &$output ] );

		// Should show error message, not the Vue app
		$this->assertStringContainsString( 'ext-wikilambda-view-invalidcontent', $output->getContentHolderText() );
		$this->assertStringContainsString(
			wfMessage( 'wikilambda-abstract-error-invalid-content' )->text(),
			$output->getContentHolderText()
		);
		$this->assertStringNotContainsString( 'ext-wikilambda-app', $output->getContentHolderText() );
	}

	public function testFillParserOutput_noHtmlGeneration() {
		$handler = $this->buildAbstractWikiContentHandler();

		$jsonContent = '{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}';
		$content = $handler->makeContent( $jsonContent, null, CONTENT_MODEL_ABSTRACT );

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$params = $this->createMock( ContentParseParams::class );
		$params->method( 'getGenerateHtml' )->willReturn( false );
		$params->method( 'getPage' )->willReturn( $title->toPageReference() );
		$params->method( 'getParserOptions' )->willReturn( ParserOptions::newFromAnon() );

		$output = new ParserOutput();

		$this->runPrivateMethod( $handler, 'fillParserOutput', [ $content, $params, &$output ] );

		// Should produce empty output (no Vue app will load)
		$this->assertSame( '', $output->getContentHolderText() );
	}

	public function testFillParserOutput() {
		$handler = $this->buildAbstractWikiContentHandler();

		$jsonContent = '{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}';
		$content = $handler->makeContent( $jsonContent, null, CONTENT_MODEL_ABSTRACT );

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$params = $this->createMock( ContentParseParams::class );
		$params->method( 'getGenerateHtml' )->willReturn( true );
		$params->method( 'getPage' )->willReturn( $title->toPageReference() );
		$params->method( 'getParserOptions' )->willReturn( ParserOptions::newFromAnon() );

		$output = new ParserOutput();

		$this->runPrivateMethod( $handler, 'fillParserOutput', [ $content, $params, &$output ] );

		// Output contains div id="ext-wikilambda-app" (where the Vue app will load)
		$this->assertStringContainsString( 'id="ext-wikilambda-app"', $output->getContentHolderText() );

		// Output has the appropriate config vars
		$jsVars = $output->getJsConfigVars();

		$this->assertArrayHasKey( 'wgWikiLambda', $jsVars );

		$wikiLambdaVars = $jsVars['wgWikiLambda'];

		$this->assertTrue( $wikiLambdaVars['abstractContent'] );
		$this->assertFalse( $wikiLambdaVars['createNewPage'] );
		$this->assertSame( 'Q42', $wikiLambdaVars['title'] );
		$this->assertSame( 'en', $wikiLambdaVars['zlang'] );
		$this->assertTrue( $wikiLambdaVars['viewmode'] );
		$this->assertArrayHasKey( 'content', $wikiLambdaVars );
	}

	/**
	 * @dataProvider provideGenerateHtml
	 */
	public function testFillParserOutput_recordsCommonsImages( bool $generateHtml ) {
		$imageRenderer = $this->createMock( WikifunctionsFragmentImageRenderer::class );
		$imageRenderer->expects( $this->once() )
			->method( 'getFileNames' )
			->with( [ 'M132324317', 'M3', 'M2' ] )
			// M3 does not exist, or the Commons API request failed
			->willReturn( [ 'M132324317' => 'BracCroatia sentinel 2 (cropped).jpg', 'M2' => 'Brac-Hafen.jpg' ] );
		$handler = $this->buildAbstractWikiContentHandler( null, $imageRenderer );

		$imageCall = static fn ( $mid ) => [
			'Z1K1' => 'Z7',
			'Z7K1' => 'Z36038',
			'Z36038K1' => [ 'Z1K1' => 'Z310', 'Z310K1' => $mid ],
			'Z36038K2' => 'alt text',
		];
		$jsonContent = json_encode( [
			'qid' => 'Q42',
			'sections' => [
				'Q8776414' => [
					'index' => 0,
					'fragments' => [ 'Z89', $imageCall( 'M132324317' ), $imageCall( 'M3' ), $imageCall( 'M2' ) ],
				],
			],
		] );
		$content = $handler->makeContent( $jsonContent, null, CONTENT_MODEL_ABSTRACT );

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$params = $this->createMock( ContentParseParams::class );
		$params->method( 'getGenerateHtml' )->willReturn( $generateHtml );
		$params->method( 'getPage' )->willReturn( $title->toPageReference() );
		$params->method( 'getParserOptions' )->willReturn( ParserOptions::newFromAnon() );

		$output = new ParserOutput();

		$this->runPrivateMethod( $handler, 'fillParserOutput', [ $content, $params, &$output ] );

		// GlobalUsage reads the files from this list after the links update
		$this->assertSame(
			[ 'BracCroatia_sentinel_2_(cropped).jpg', 'Brac-Hafen.jpg' ],
			array_map(
				static fn ( $link ) => $link['link']->getDBkey(),
				$output->getLinkList( ParserOutputLinkTypes::MEDIA )
			)
		);
	}

	public static function provideGenerateHtml() {
		return [
			'With HTML (page view)' => [ true ],
			'Without HTML (links update)' => [ false ],
		];
	}

	public function testGetSecondaryDataUpdates() {
		$handler = $this->buildAbstractWikiContentHandler();

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );
		$jsonContent = '{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}';
		$content = $handler->makeContent( $jsonContent, null, CONTENT_MODEL_ABSTRACT );

		$slotOutput = $this->createMock( SlotRenderingProvider::class );

		$updates = $handler->getSecondaryDataUpdates( $title, $content, SlotRecord::MAIN, $slotOutput );
		$ownUpdates = array_filter( $updates, static function ( $u ) {
			return $u instanceof AbstractContentDataUpdate;
		} );

		$this->assertCount( 1, $ownUpdates );
	}

	public function testGetDeletionUpdates() {
		$handler = $this->buildAbstractWikiContentHandler();

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );

		$updates = $handler->getDeletionUpdates( $title, SlotRecord::MAIN );
		$ownUpdates = array_filter( $updates, static function ( $u ) {
			return $u instanceof AbstractContentDataRemoval;
		} );

		$this->assertCount( 1, $ownUpdates );
	}

	/**
	 * Create an Abstract-content page with two revisions and RevisionDelete the
	 * FIRST (non-current) revision's text.
	 *
	 * RevisionDeleter::createList()->setVisibility() is used rather than a bare
	 * `revision` table UPDATE because it both writes rev_deleted and purges the
	 * RevisionStore/page caches, so a subsequent getRevisionByTitle() sees the
	 * new visibility instead of a stale, still-viewable cached RevisionRecord.
	 *
	 * @return array{0:Title,1:int,2:int} [ $title, $deletedRevId, $currentRevId ]
	 */
	private function createAbstractPageWithDeletedFirstRevision(): array {
		$this->mockWikidataEntityLookup( [ 'Q42' => [ 'en' => 'Douglas Adams' ] ] );

		$title = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );
		$sysop = $this->getTestSysop()->getUser();

		// Q8776414 is the lede section QID, required by AbstractWikiContent validation.
		$firstContent = new AbstractWikiContent(
			'{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}'
		);
		$firstStatus = $this->editPage(
			$title, $firstContent, 'First abstract revision', self::TEST_ABSTRACT_NS, $sysop
		);
		$this->assertStatusOK( $firstStatus );
		$deletedRevId = $firstStatus->getNewRevision()->getId();

		$secondContent = new AbstractWikiContent(
			'{"qid":"Q42","sections":{"Q8776414":{"index":0,"fragments":["Z89","Z90"]}}}'
		);
		$secondStatus = $this->editPage(
			$title, $secondContent, 'Second abstract revision', self::TEST_ABSTRACT_NS, $sysop
		);
		$this->assertStatusOK( $secondStatus );
		$currentRevId = $secondStatus->getNewRevision()->getId();

		$context = RequestContext::getMain();
		$context->setUser( $sysop );
		$deleter = RevisionDeleter::createList(
			'revision', $context, $title, [ $deletedRevId ]
		);
		$status = $deleter->setVisibility( [
			'value' => [ RevisionRecord::DELETED_TEXT => 1 ],
			'comment' => 'Testing revision deletion',
		] );
		$this->assertStatusOK( $status );
		$this->runDeferredUpdates();

		return [ $title, $deletedRevId, $currentRevId ];
	}

	/**
	 * getAbstractContentForTitle() must honour RevisionDelete/suppression when a
	 * performer is supplied, and read raw (unchanged legacy behaviour) when no
	 * performer is given.
	 */
	public function testGetAbstractContentForTitleHonoursDeletionForPerformer() {
		[ $title, $deletedRevId ] = $this->createAbstractPageWithDeletedFirstRevision();

		$handler = $this->buildAbstractWikiContentHandler();
		$revisionStore = $this->getServiceContainer()->getRevisionStore();

		// Unprivileged performer must not see the RevisionDelete'd revision.
		$this->assertFalse(
			$handler->getAbstractContentForTitle(
				$revisionStore, $title, $deletedRevId, $this->mockRegisteredNullAuthority()
			),
			'Unprivileged performer must not see a RevisionDelete\'d revision'
		);

		// Privileged (ultimate) performer must see it.
		$privileged = $handler->getAbstractContentForTitle(
			$revisionStore, $title, $deletedRevId, $this->mockRegisteredUltimateAuthority()
		);
		$this->assertInstanceOf(
			AbstractWikiContent::class, $privileged,
			'Privileged performer must see a RevisionDelete\'d revision'
		);

		// No performer: public audience, so a deleted revision is excluded (the
		// public article-store rebuild must not bake in hidden content).
		$this->assertFalse(
			$handler->getAbstractContentForTitle( $revisionStore, $title, $deletedRevId ),
			'A null performer reads at the public audience and must not see a deleted revision'
		);
	}

	public function testGetAbstractContentForTitleCurrentRevisionUnaffected() {
		[ $title, , $currentRevId ] = $this->createAbstractPageWithDeletedFirstRevision();

		$handler = $this->buildAbstractWikiContentHandler();
		$revisionStore = $this->getServiceContainer()->getRevisionStore();

		// The current (second) revision is not deleted, so is visible to everyone.
		$this->assertInstanceOf(
			AbstractWikiContent::class,
			$handler->getAbstractContentForTitle(
				$revisionStore, $title, $currentRevId, $this->mockRegisteredNullAuthority()
			)
		);
		$this->assertInstanceOf(
			AbstractWikiContent::class,
			$handler->getAbstractContentForTitle(
				$revisionStore, $title, $currentRevId, $this->mockRegisteredUltimateAuthority()
			)
		);
		$this->assertInstanceOf(
			AbstractWikiContent::class,
			$handler->getAbstractContentForTitle( $revisionStore, $title, $currentRevId )
		);
	}

	/**
	 * Invoke a private or protected instance method on an object and return its result.
	 *
	 * Uses raw ReflectionMethod rather than TestingAccessWrapper because some callers
	 * (e.g. ContentHandler::fillParserOutput) declare their parameters with `&` and PHP's
	 * spread-through-__call path does not preserve reference semantics — invokeArgs would
	 * then fail with "must be passed by reference, value given". For property access and
	 * by-value method calls, prefer TestingAccessWrapper at the call site instead.
	 *
	 * TODO: Obviate the need for this and use TestingAccessWrapper like all other code.
	 *
	 * @phpcs:ignore MediaWiki.Commenting.FunctionComment.ObjectTypeHintParam
	 * @param object $object
	 * @param string $methodName
	 * @param array $args
	 * @return mixed The return value of the private method invoked
	 */
	protected function runPrivateMethod( $object, $methodName, $args ) {
		$reflector = new \ReflectionClass( get_class( $object ) );
		$method = $reflector->getMethod( $methodName );
		return $method->invokeArgs( $object, $args );
	}

	/**
	 * Resolve an action override definition into its resulting class name.
	 * Actions are defined according to the specs described in
	 * {@see ActionFactory::getActionSpec}:
	 * * A string: class name
	 * * A caller: taking Action and IContextSource as constructor parameters
	 * * An array: with an ObjectFactory specification, which can include
	 *   class, services, factory, etc.
	 *
	 * In our codebase, we use string and an ObjectFactory spec array,
	 * we don't use direct caller, so we don't need to support it in tests.
	 *
	 * @param mixed $override
	 * @return string|false
	 */
	private function resolveActionOverrideClass( $override ): string|false {
		// Direct class name
		if ( is_string( $override ) ) {
			return $override;
		}

		// If callable, constructor has Article and IContextSource (see MediaWiki/Actions/Action)
		$constructorArgs = [
			$this->createMock( Article::class ),
			$this->createMock( IContextSource::class )
		];

		// We don't really need to support callable, we don't use it yet
		if ( is_callable( $override ) ) {
			$instance = $override( ...$constructorArgs );
			return get_class( $instance );
		}

		// If not an ObjectFactory spec, let's force an error: this helper needs
		// to be adapted to allow for other valid ActionFactory values.
		if ( !is_array( $override ) ) {
			return false;
		}

		// If 'class' is set, it's a string with the class name, this is good enough
		if ( isset( $override['class'] ) ) {
			return $override['class'];
		}

		// Else, 'factory' must have the constructor, and additional services
		// will be defined in the 'services' key
		if ( isset( $override['factory'] ) ) {
			$factory = $override['factory'];
			if ( isset( $override['services'] ) ) {
				foreach ( $override['services'] as $serviceName ) {
					$service = $this->getServiceContainer()->getService( $serviceName );
					$constructorArgs[] = $service;
				}
			}

			if ( is_callable( $factory ) ) {
				$instance = $factory( ...$constructorArgs );
				return get_class( $instance );
			}
		}

		// Else, let's force an error
		return false;
	}
}
