<?php

/**
 * WikiLambda integration test suite for the tag of Abstract Articles that are a copy of another one
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\HookHandler;

use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\HookHandler\AbstractCopyTagHooks;
use MediaWiki\Extension\WikiLambda\Tests\Integration\AbstractModeTestConfigTrait;
use MediaWiki\Extension\WikiLambda\Tests\Integration\MockWikidataEntityLookupTrait;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Tests\Api\ApiTestCase;
use MediaWiki\Title\Title;

/**
 * (T442013) The Abstract editor gives the copied article in the 'abstractwikiclonefrom'
 * parameter of action=edit, and the server tags the edit that creates the copy.
 *
 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\AbstractCopyTagHooks
 * @group API
 * @group Database
 */
class AbstractCopyTagHooksTest extends ApiTestCase {

	use AbstractModeTestConfigTrait;
	use MockWikidataEntityLookupTrait;

	private const TEST_ABSTRACT_NS = 2300;

	protected function setUp(): void {
		parent::setUp();
		$this->setUpAsAbstractMode();
		$this->mockWikidataEntityLookup( [ 'Q42' => [], 'Q319' => [] ] );
	}

	private function makeContentJson( string $qid ): string {
		return '{"qid":"' . $qid . '","sections":{"Q8776414":{"index":0,"fragments":["Z89"]}}}';
	}

	private function createSource(): Title {
		$source = Title::newFromText( 'Q42', self::TEST_ABSTRACT_NS );
		$this->editPage( $source, new AbstractWikiContent( $this->makeContentJson( 'Q42' ) ) );
		return $source;
	}

	private function saveArticle( array $extraParams = [] ): int {
		[ $result ] = $this->doApiRequestWithToken( $extraParams + [
			'action' => 'edit',
			'title' => Title::newFromText( 'Q319', self::TEST_ABSTRACT_NS )->getPrefixedText(),
			'text' => $this->makeContentJson( 'Q319' ),
			'summary' => 'Start Jupiter',
		], null, $this->getTestSysop()->getAuthority() );
		$this->runDeferredUpdates();
		$this->assertSame( 'Success', $result['edit']['result'] );
		return $result['edit']['newrevid'];
	}

	private function getRevisionTags( int $revId ): array {
		return $this->getServiceContainer()->getChangeTagsStore()->getTags( $this->getDb(), null, $revId );
	}

	private function getRecentChangeTags( int $revId ): array {
		$rcId = (int)$this->getDb()->newSelectQueryBuilder()
			->select( 'rc_id' )
			->from( 'recentchanges' )
			->where( [ 'rc_this_oldid' => $revId ] )
			->caller( __METHOD__ )
			->fetchField();
		return $this->getServiceContainer()->getChangeTagsStore()->getTags( $this->getDb(), $rcId );
	}

	public function testDefinesTheTagInAbstractMode() {
		$changeTagsStore = $this->getServiceContainer()->getChangeTagsStore();

		$this->assertContains( AbstractCopyTagHooks::TAG, $changeTagsStore->listSoftwareDefinedTags() );
		$this->assertContains( AbstractCopyTagHooks::TAG, $changeTagsStore->listSoftwareActivatedTags() );
	}

	public function testDoesNotDefineTheTagInOtherModes() {
		$hooks = new AbstractCopyTagHooks( new WikiLambdaMode( new HashConfig( [
			'WikiLambdaEnableRepoMode' => true,
			'WikiLambdaEnableClientMode' => true,
			'WikiLambdaEnableAbstractClientMode' => true,
		] ) ) );

		$definedTags = [];
		$hooks->onListDefinedTags( $definedTags );
		$activeTags = [];
		$hooks->onChangeTagsListActive( $activeTags );

		$this->assertSame( [], $definedTags );
		$this->assertSame( [], $activeTags );
	}

	public function testTagsTheCopy() {
		$source = $this->createSource();

		$revId = $this->saveArticle( [ 'abstractwikiclonefrom' => $source->getPrefixedText() ] );

		$this->assertSame( [ AbstractCopyTagHooks::TAG ], $this->getRevisionTags( $revId ) );
		$this->assertSame( [ AbstractCopyTagHooks::TAG ], $this->getRecentChangeTags( $revId ) );
	}

	public function testDoesNotTagWithoutTheParameter() {
		$this->createSource();

		$revId = $this->saveArticle();

		$this->assertSame( [], $this->getRevisionTags( $revId ) );
	}

	public function testDoesNotTagWhenTheCopiedArticleDoesNotExist() {
		$revId = $this->saveArticle( [ 'abstractwikiclonefrom' => 'Abstract Wikipedia:Q12345' ] );

		$this->assertSame( [], $this->getRevisionTags( $revId ) );
	}

	public function testDoesNotTagWhenThePageAlreadyExists() {
		$source = $this->createSource();
		$this->saveArticle();

		// A second save edits the existing page
		$revId = $this->saveArticle( [
			'text' => '{"qid":"Q319","sections":{"Q8776414":{"index":0,"fragments":["Z89","Z90"]}}}',
			'abstractwikiclonefrom' => $source->getPrefixedText(),
		] );

		$this->assertSame( [], $this->getRevisionTags( $revId ) );
	}

	public function testDoesNotTagACopyOfItself() {
		$revId = $this->saveArticle( [ 'abstractwikiclonefrom' => 'Abstract Wikipedia:Q319' ] );

		$this->assertSame( [], $this->getRevisionTags( $revId ) );
	}
}
