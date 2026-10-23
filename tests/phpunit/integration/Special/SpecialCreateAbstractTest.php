<?php

/**
 * WikiLambda integration test suite for the ViewAbstract special page
 *
 * @copyright 2020– WikiLambda team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\Special;

use MediaWiki\Context\RequestContext;
use MediaWiki\Exception\ErrorPageError;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\Special\SpecialCreateAbstract;
use MediaWiki\Extension\WikiLambda\Tests\Integration\AbstractModeTestConfigTrait;
use MediaWiki\Extension\WikiLambda\Tests\Integration\MockWikidataEntityLookupTrait;
use MediaWiki\Permissions\Authority;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use MediaWiki\Title\Title;

/**
 * @covers \MediaWiki\Extension\WikiLambda\Special\SpecialCreateAbstract
 * @group Database
 */
class SpecialCreateAbstractTest extends SpecialPageTestBase {
	use AbstractModeTestConfigTrait;
	use MockWikidataEntityLookupTrait;

	private const TEST_ABSTRACT_NS = 2300;

	private Authority $performer;

	protected function setUp(): void {
		parent::setUp();

		$this->performer = $this->getTestUser()->getAuthority();

		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', false );
		$this->overrideConfigValue( 'WikiLambdaEnableClientMode', true );
		$this->setUpAsAbstractMode();

		// Mock for all test suite: Q42 and Q319 exist, Q999999 doesn't
		$this->mockWikidataEntityLookup( [
			'Q42' => [ 'en' => 'Douglas Adams' ],
			'Q319' => [ 'en' => 'Jupiter' ]
		] );
	}

	/**
	 * @inheritDoc
	 */
	protected function newSpecialPage(): SpecialCreateAbstract {
		return $this->getServiceContainer()->getSpecialPageFactory()->getPage( 'CreateAbstract' );
	}

	public function testExecuteThrowsIfAbstractModeDisabled(): void {
		$this->overrideConfigValue( 'WikiLambdaEnableAbstractMode', false );

		$this->expectException( ErrorPageError::class );

		$this->executeSpecialPage(
			/* subpage */ 'Q42',
			/* request */ null,
			/* language */ null,
			/* performer */ $this->performer
		);
	}

	public function testExecuteThrowsIfLoggedOut(): void {
		$this->expectException( PermissionsError::class );

		$this->executeSpecialPage(
			/* subpage */ 'Q42',
			/* request */ null,
			/* language */ null,
			/* performer */ null
		);
	}

	public function testRedirectToViewPage(): void {
		$qid = 'Q42';
		$title = Title::newFromText( $qid, self::TEST_ABSTRACT_NS );
		$content = new AbstractWikiContent( json_encode( [
			'qid' => $qid,
			'sections' => [
				'Q8776414' => [
					'index' => 0,
					'fragments' => [ 'Z89' ]
				]
			]
		] ) );

		$page = $this->editPage( $title, $content, 'creating', self::TEST_ABSTRACT_NS );
		$request = RequestContext::getMain()->getRequest();

		[ $html, $response ] = $this->executeSpecialPage(
			/* subpage */ 'Q42',
			/* request */ $request,
			/* language */ 'en',
			/* performer */ $this->performer
		);

		$location = $response->getHeader( 'Location' );

		$expectedUrl = 'Special:ViewAbstract/en/Abstract_Wikipedia:Q42';
		$expectedParam = 'created=1';

		$this->assertStringContainsString( $expectedUrl, $location );
		$this->assertStringContainsString( $expectedParam, $location );
	}

	public function testCreateAbstractContent(): void {
		// Ensure page does not exist
		$title = Title::newFromText( 'Q319', self::TEST_ABSTRACT_NS );
		$this->assertFalse( $title->exists() );

		$context = RequestContext::getMain();
		$context->setUser( $this->performer );
		$context->setLanguage( 'en' );

		[ $html, $response ] = $this->executeSpecialPage(
			/* subpage */ 'Q319',
			/* request */ $context->getRequest(),
			/* language */ null,
			/* performer */ null,
			/* fullHtml */ false,
			/* context */ $context
		);

		// No redirect expected
		$this->assertNull( $response->getHeader( 'Location' ) );

		// Ensure output has the appropriate config vars
		$output = $context->getOutput();
		$jsVars = $output->getJsConfigVars();

		$this->assertArrayHasKey( 'wgWikiLambda', $jsVars );

		$wikiLambdaVars = $jsVars['wgWikiLambda'];

		$this->assertTrue( $wikiLambdaVars['abstractContent'] );
		$this->assertTrue( $wikiLambdaVars['createNewPage'] );
		$this->assertSame( 'Q319', $wikiLambdaVars['title'] );
		$this->assertSame( 'en', $wikiLambdaVars['zlang'] );
		$this->assertFalse( $wikiLambdaVars['viewmode'] );
		$this->assertArrayHasKey( 'content', $wikiLambdaVars );

		$pageTitle = (string)$output->getPageTitle();
		$this->assertStringContainsString( 'ext-wikilambda-editpage-header', $pageTitle );
		$this->assertStringContainsString( 'ext-wikilambda-editpage-header__qid', $pageTitle );
		$this->assertStringContainsString( '>Q319<', $pageTitle );
		$this->assertStringContainsString(
			'Create a New Abstract Article for Q319',
			$pageTitle
		);
	}

	public function testCreateAbstractContent_failsWithNonExistingItemId(): void {
		// Ensure page does not exist
		$title = Title::newFromText( 'Q999999', self::TEST_ABSTRACT_NS );
		$this->assertFalse( $title->exists() );

		$context = RequestContext::getMain();
		$context->setUser( $this->performer );
		$context->setLanguage( 'en' );

		[ $html, $response ] = $this->executeSpecialPage(
			/* subpage */ 'Q999999',
			/* request */ $context->getRequest(),
			/* language */ null,
			/* performer */ null,
			/* fullHtml */ false,
			/* context */ $context
		);

		// Redirects to main CreateAbstract page
		$location = $response->getHeader( 'Location' );
		$expectedUrl = 'Special:CreateAbstract';

		$this->assertStringContainsString( $expectedUrl, $location );
		$this->assertStringNotContainsString( 'Q999999', $location );
	}

	public function testCreateAbstractSetsPageTitleWithoutQid(): void {
		$context = RequestContext::getMain();
		$context->setUser( $this->performer );
		$context->setLanguage( 'en' );

		[ $html, $response ] = $this->executeSpecialPage(
			/* subpage */ '',
			/* request */ $context->getRequest(),
			/* language */ null,
			/* performer */ null,
			/* fullHtml */ false,
			/* context */ $context
		);

		$this->assertNull( $response->getHeader( 'Location' ) );

		$pageTitle = (string)$context->getOutput()->getPageTitle();
		$this->assertStringContainsString( 'ext-wikilambda-editpage-header', $pageTitle );
		$this->assertStringNotContainsString( 'ext-wikilambda-editpage-header__qid', $pageTitle );
		$this->assertStringContainsString(
			'Create a New Abstract Article',
			$pageTitle
		);
	}

	/**
	 * Create an existing Abstract Article for Q42, to copy into new articles
	 *
	 * @return AbstractWikiContent
	 */
	private function createCloneSource(): AbstractWikiContent {
		$content = new AbstractWikiContent( json_encode( [
			'qid' => 'Q42',
			'sections' => [
				'Q8776414' => [
					'index' => 0,
					'fragments' => [ 'Z89' ]
				]
			]
		] ) );
		$this->editPage( Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS ), $content, 'creating' );
		return $content;
	}

	public function testCreateAbstractContent_clonesExistingArticle(): void {
		$sourceContent = $this->createCloneSource();

		$context = RequestContext::getMain();
		$context->setUser( $this->performer );
		// An interface language that is not the content language
		$context->setLanguage( 'qqx' );
		$context->setRequest( new FauxRequest( [ 'clonefrom' => 'Q42' ] ) );

		[ $html, $response ] = $this->executeSpecialPage(
			/* subpage */ 'Q319',
			/* request */ $context->getRequest(),
			/* language */ null,
			/* performer */ null,
			/* fullHtml */ false,
			/* context */ $context
		);

		$this->assertNull( $response->getHeader( 'Location' ) );

		// The new page starts with the content of the copied article,
		// and the app knows the topic of that article
		$wikiLambdaVars = $context->getOutput()->getJsConfigVars()['wgWikiLambda'];
		$this->assertTrue( $wikiLambdaVars['createNewPage'] );
		$this->assertSame( 'Q319', $wikiLambdaVars['title'] );
		$this->assertSame( $sourceContent->getText(), $wikiLambdaVars['content'] );
		$this->assertSame( 'Q42', $wikiLambdaVars['cloneFrom'] );
		$this->assertStringNotContainsString( 'cdx-message--warning', $html );

		// The edit summary of the copy links to the copied article, in the content language
		$this->assertSame( 'Copied from [[Abstract Wikipedia:Q42]]', $wikiLambdaVars['cloneSummary'] );
		$this->assertSame(
			'$2; copied from [[Abstract Wikipedia:Q42]]',
			$wikiLambdaVars['cloneSummaryWithComment']
		);
	}

	public function testCreateAbstractContent_warnsIfCloneSourceIsMissing(): void {
		$context = RequestContext::getMain();
		$context->setUser( $this->performer );
		$context->setLanguage( 'en' );
		$context->setRequest( new FauxRequest( [ 'clonefrom' => 'Q12345' ] ) );

		[ $html, $response ] = $this->executeSpecialPage(
			/* subpage */ '',
			/* request */ $context->getRequest(),
			/* language */ null,
			/* performer */ null,
			/* fullHtml */ false,
			/* context */ $context
		);

		$this->assertNull( $response->getHeader( 'Location' ) );

		// The user sees a warning, and the new page starts empty
		$this->assertStringContainsString( 'cdx-message--warning', $html );
		$this->assertStringContainsString( 'ext-wikilambda-special-create-clone-missing', $html );
		$this->assertStringContainsString( 'Q12345', $html );

		$wikiLambdaVars = $context->getOutput()->getJsConfigVars()['wgWikiLambda'];
		$this->assertSame( AbstractWikiContent::makeEmptyContent()->getText(), $wikiLambdaVars['content'] );
		$this->assertArrayNotHasKey( 'cloneFrom', $wikiLambdaVars );
		$this->assertArrayNotHasKey( 'cloneSummary', $wikiLambdaVars );
	}

	public function testRedirectsWhenQidNotOnWikidata_keepsCloneSource(): void {
		[ , $response ] = $this->executeSpecialPage(
			/* subpage */ 'Q999999',
			/* request */ new FauxRequest( [ 'clonefrom' => 'Q42' ] ),
			/* language */ null,
			/* performer */ $this->performer
		);

		$location = $response->getHeader( 'Location' );
		$this->assertNotNull( $location );
		$this->assertStringContainsString( 'Special:CreateAbstract', $location );
		$this->assertStringContainsString( 'clonefrom=Q42', $location );
		$this->assertStringNotContainsString( 'Q999999', $location );
	}

	public function testRedirectsWhenQidNotOnWikidata(): void {
		$qid = 'Q999999';

		[ , $response ] = $this->executeSpecialPage(
			/* subpage */ $qid,
			/* request */ null,
			/* language */ null,
			/* performer */ $this->performer
		);

		$location = $response->getHeader( 'Location' );
		$this->assertNotNull( $location );
		$this->assertStringContainsString( 'Special:CreateAbstract', $location );
		$this->assertStringNotContainsString( $qid, $location );
	}
}
