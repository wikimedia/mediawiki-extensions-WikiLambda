<?php

/**
 * WikiLambda integration test suite for Special:IntegratedArticles.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\Special;

use MediaWiki\Exception\PermissionsError;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiIntegrationStore;
use MediaWiki\Extension\WikiLambda\Special\SpecialIntegratedArticles;
use MediaWiki\Extension\WikiLambda\Tests\Integration\AbstractModeTestConfigTrait;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use MediaWiki\WikiMap\WikiMap;

/**
 * @covers \MediaWiki\Extension\WikiLambda\Special\SpecialIntegratedArticles
 * @group Database
 */
class SpecialIntegratedArticlesTest extends SpecialPageTestBase {
	use AbstractModeTestConfigTrait;

	private AbstractWikiIntegrationStore $integrationStore;

	protected function setUp(): void {
		parent::setUp();
		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', false );
		$this->setUpAsAbstractMode();
		$this->integrationStore = WikiLambdaServices::getAbstractWikiIntegrationStore();
	}

	protected function newSpecialPage(): SpecialIntegratedArticles {
		return $this->getServiceContainer()->getSpecialPageFactory()->getPage( 'IntegratedArticles' );
	}

	public function testExecute_notAbstractMode_throws() {
		$this->overrideConfigValue( 'WikiLambdaEnableAbstractMode', false );

		$this->expectException( PermissionsError::class );
		$this->executeSpecialPage();
	}

	public function testExecute_noIntegrations_showsEmptyMessage() {
		[ $html ] = $this->executeSpecialPage();

		$this->assertStringContainsString( 'specialpage-empty', $html );
	}

	public function testExecute_listsMostUsedFirstWithClientPages() {
		$this->integrationStore->syncWiki( 'enwiki', [ 'Paris' => 'Q90', 'Rome' => 'Q220' ], '20260101000000' );
		$this->integrationStore->syncWiki( 'frwiki', [ 'Paris' => 'Q90' ], '20260101000000' );

		[ $html ] = $this->executeSpecialPage();

		$this->assertMatchesRegularExpression(
			'/title=Abstract_Wikipedia:Q90\b.*title=Abstract_Wikipedia:Q220\b/s',
			$html,
			'The most-used article is first'
		);
		// Tests run under language qqx, so messages render as their key and parameters.
		$this->assertStringContainsString( '(wikilambda-abstract-special-integratedarticles-pages: 2, ', $html );
		// WikiMap does not know these wikis, so it shows their ID as plain text.
		$this->assertStringContainsString( 'enwiki', $html );
		$this->assertStringContainsString( 'frwiki', $html );
	}

	public function testExecute_linksToClientPagesOnKnownWikis() {
		$this->integrationStore->syncWiki( WikiMap::getCurrentWikiId(), [ 'Paris' => 'Q90' ], '20260101000000' );

		[ $html ] = $this->executeSpecialPage();

		$this->assertMatchesRegularExpression( '/<a href="[^"]*Paris" title="Paris">/', $html );
	}
}
