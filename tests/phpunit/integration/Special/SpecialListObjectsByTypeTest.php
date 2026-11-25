<?php

/**
 * WikiLambda integration test suite for Special:ListObjectsByType
 * (and the BasicZObjectPager that powers it).
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\Special;

use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Extension\WikiLambda\Pagers\BasicZObjectPager;
use MediaWiki\Extension\WikiLambda\Special\SpecialListObjectsByType;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\Specials\SpecialPageTestBase;

/**
 * @covers \MediaWiki\Extension\WikiLambda\Pagers\AbstractZObjectPager
 * @covers \MediaWiki\Extension\WikiLambda\Pagers\BasicZObjectPager
 * @covers \MediaWiki\Extension\WikiLambda\Special\SpecialListObjectsByType
 * @group Database
 */
class SpecialListObjectsByTypeTest extends SpecialPageTestBase {

	private ZObjectStore $zObjectStore;

	protected function setUp(): void {
		parent::setUp();
		$this->zObjectStore = WikiLambdaServices::getZObjectStore();
	}

	/**
	 * Insert three Z8 functions in a fixed order. Names are deliberately staggered
	 * so that alphabetical, oldest-first (page_id asc) and latest-first (page_id desc)
	 * each produce a different sequence — otherwise an orderby test could pass
	 * even if the orderby branch were broken.
	 *
	 *   Edit order   ZID      Label              Return type
	 *   1st          Z10001   Charlie function   Z6
	 *   2nd          Z10002   Alpha function     Z40
	 *   3rd          Z10003   Bravo function     Z6
	 *
	 * Z10004 is a regression fixture for T430847: its only labels are in French
	 * (a name plus two aliases), so a viewer whose fallback chain lacks French
	 * has no preferred label for it. It exists to prove that such an object is
	 * still listed exactly once rather than once per stored label.
	 *
	 * Z10005 ("Echo string") is not a function but a plain Z6/String object,
	 * so that the type filter is exercised against mixed-type data (T430853).
	 */
	public function addDBDataOnce() {
		$this->zObjectStore = WikiLambdaServices::getZObjectStore();
		$dataFile = dirname( __DIR__, 2 ) . '/test_data/special/objectsbytype.json';
		$data = json_decode( file_get_contents( $dataFile ) );
		$this->editPage( 'Z10001', json_encode( $data->Z10001 ), 'function Z10001', NS_MAIN );
		$this->editPage( 'Z10002', json_encode( $data->Z10002 ), 'function Z10002', NS_MAIN );
		$this->editPage( 'Z10003', json_encode( $data->Z10003 ), 'function Z10003', NS_MAIN );
		$this->editPage( 'Z10004', json_encode( $data->Z10004 ), 'function Z10004', NS_MAIN );
		$this->editPage( 'Z10005', json_encode( $data->Z10005 ), 'string Z10005', NS_MAIN );
		DeferredUpdates::doUpdates();
	}

	protected function newSpecialPage(): SpecialListObjectsByType {
		$languageFallback = $this->getServiceContainer()->getLanguageFallback();
		return new SpecialListObjectsByType( $this->zObjectStore, $languageFallback );
	}

	// ---------------------------------------------------------------
	// Execution and parameter handling
	// ---------------------------------------------------------------

	public function testExecute_default_listsAllFunctionsAlphabetically() {
		[ $html ] = $this->executeSpecialPage();
		$this->assertStringContainsString( 'Alpha function', $html );
		$this->assertStringContainsString( 'Bravo function', $html );
		$this->assertStringContainsString( 'Charlie function', $html );
		$this->assertMatchesRegularExpression(
			'/Alpha function(.|\n)*Bravo function(.|\n)*Charlie function/',
			$html
		);
	}

	public function testExecute_objectWithoutPreferredLabel_isListedExactlyOnce() {
		// T430847: a function whose only labels fall outside the viewer's
		// language fallback chain (here Z10004, labelled only in French — a name
		// plus two aliases) used to be listed once per stored label, i.e. three
		// times with different names. It must appear exactly once, showing its
		// (non-preferred) name rather than an alias.
		[ $html ] = $this->executeSpecialPage();
		$this->assertSame(
			1,
			substr_count( $html, '(Z10004)' ),
			'Z10004 should be listed exactly once despite lacking a preferred-language label'
		);
		$this->assertStringContainsString( 'Delta fonction', $html );
	}

	public function testExecute_filterByReturnType_Z6_listsOnlyMatchingFunctions() {
		$request = new FauxRequest( [ 'return_type' => 'Z6' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringContainsString( 'Bravo function', $html );
		$this->assertStringContainsString( 'Charlie function', $html );
		$this->assertStringNotContainsString( 'Alpha function', $html );
	}

	public function testExecute_filterByReturnType_Z40_listsOnlyMatchingFunctions() {
		$request = new FauxRequest( [ 'return_type' => 'Z40' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringContainsString( 'Alpha function', $html );
		$this->assertStringNotContainsString( 'Bravo function', $html );
		$this->assertStringNotContainsString( 'Charlie function', $html );
	}

	public function testExecute_filterByReturnType_Z1_isNoOp() {
		// Z1 is the universal supertype — the pager intentionally skips the
		// wlzl_return_type cond when asked for Z1, so all functions appear.
		$request = new FauxRequest( [ 'return_type' => 'Z1' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringContainsString( 'Alpha function', $html );
		$this->assertStringContainsString( 'Bravo function', $html );
		$this->assertStringContainsString( 'Charlie function', $html );
	}

	public function testExecute_invalidReturnType_fallsBackToZ1() {
		$request = new FauxRequest( [ 'return_type' => 'banana' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringContainsString( 'Alpha function', $html );
		$this->assertStringContainsString( 'Bravo function', $html );
		$this->assertStringContainsString( 'Charlie function', $html );
	}

	public function testExecute_filterByReturnTypeWithNoMatches_showsEmptyBody() {
		// No fixture function returns a Z14 (Implementation) — the listing
		// should be empty and show the type-specific empty message.
		// Tests run under language qqx, which renders messages as their raw key.
		$request = new FauxRequest( [ 'return_type' => 'Z14' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringNotContainsString( 'Alpha function', $html );
		$this->assertStringNotContainsString( 'Bravo function', $html );
		$this->assertStringNotContainsString( 'Charlie function', $html );
		$this->assertStringContainsString(
			'wikilambda-special-objectsbytype-empty', $html
		);
	}

	public function testExecute_typeFilter_excludesOtherTypes() {
		// T430853: the type filter is pushed down into the preferred-labels
		// ranking subquery; with mixed-type fixtures, each type's listing
		// must still contain only its own objects.
		[ $html ] = $this->executeSpecialPage();
		$this->assertStringNotContainsString( 'Echo string', $html );

		[ $html ] = $this->executeSpecialPage( 'Z6' );
		$this->assertStringContainsString( 'Echo string', $html );
		$this->assertStringNotContainsString( 'Alpha function', $html );
		$this->assertStringNotContainsString( 'Bravo function', $html );
		$this->assertStringNotContainsString( 'Charlie function', $html );
	}

	public function testExecute_typeFromSubpage_isUsed() {
		// No fixture object is of type Z4 — listing is empty.
		[ $html ] = $this->executeSpecialPage( 'Z4' );
		$this->assertStringNotContainsString( 'Alpha function', $html );
		$this->assertStringContainsString(
			'wikilambda-special-objectsbytype-empty', $html
		);
	}

	public function testExecute_typeIntro_linksToTypeAndShowsItsDescription() {
		$status = $this->editPage( 'Z10006', json_encode( [
			'Z1K1' => 'Z2',
			'Z2K1' => [ 'Z1K1' => 'Z6', 'Z6K1' => 'Z10006' ],
			'Z2K2' => [ 'Z1K1' => 'Z4', 'Z4K1' => 'Z10006', 'Z4K2' => [ 'Z3' ], 'Z4K3' => 'Z101' ],
			'Z2K3' => [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11',
				[ 'Z1K1' => 'Z11', 'Z11K1' => 'Z1002', 'Z11K2' => 'Test type' ]
			] ],
			'Z2K4' => [ 'Z1K1' => 'Z32', 'Z32K1' => [ 'Z31' ] ],
			'Z2K5' => [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11',
				[ 'Z1K1' => 'Z11', 'Z11K1' => 'Z1002', 'Z11K2' => 'A <b>type</b> for testing' ]
			] ],
		] ), 'type Z10006', NS_MAIN, $this->getTestUser( [ 'functioneer' ] )->getAuthority() );
		$this->assertStatusGood( $status );

		[ $html ] = $this->executeSpecialPage( 'Z10006' );
		$this->assertMatchesRegularExpression( '/<a [^>]*title="Z10006"[^>]*>Test type<\/a>/', $html );
		// The description is user content, so it is escaped
		$this->assertStringContainsString( 'A &lt;b>type&lt;/b> for testing', $html );
	}

	public function testExecute_typeIntro_isLeftOutForATypeThatIsNotStored() {
		// The test database has no Z4 page
		[ $html ] = $this->executeSpecialPage( 'Z4' );
		$this->assertStringNotContainsString( 'ext-wikilambda-special-objectsbytype-type', $html );
	}

	public function testExecute_typeRequestParam_overridesSubpage() {
		$request = new FauxRequest( [ 'type' => 'Z8' ] );
		[ $html ] = $this->executeSpecialPage( 'Z4', $request );
		$this->assertStringContainsString( 'Alpha function', $html );
	}

	public function testExecute_invalidType_fallsBackToFunction() {
		$request = new FauxRequest( [ 'type' => 'banana' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringContainsString( 'Alpha function', $html );
		$this->assertStringContainsString( 'Bravo function', $html );
	}

	public function testExecute_invalidOrderby_fallsBackToName() {
		$request = new FauxRequest( [ 'orderby' => 'banana' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertMatchesRegularExpression(
			'/Alpha function(.|\n)*Bravo function(.|\n)*Charlie function/',
			$html
		);
	}

	public function testExecute_orderByOldest_isPageIdAscending() {
		$request = new FauxRequest( [ 'orderby' => 'oldest' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		// Edit order: Z10001 (Charlie) → Z10002 (Alpha) → Z10003 (Bravo).
		$this->assertMatchesRegularExpression(
			'/Charlie function(.|\n)*Alpha function(.|\n)*Bravo function/',
			$html
		);
	}

	public function testExecute_orderByLatest_isPageIdDescending() {
		$request = new FauxRequest( [ 'orderby' => 'latest' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertMatchesRegularExpression(
			'/Bravo function(.|\n)*Alpha function(.|\n)*Charlie function/',
			$html
		);
	}

	public function testExecute_pagination_respectsLimit() {
		$request = new FauxRequest( [ 'limit' => '1' ] );
		[ $html ] = $this->executeSpecialPage( '', $request );
		$this->assertStringContainsString( 'mw-pager-navigation-bar', $html );
		// Default orderby=name ⇒ Alpha is the first (and only) row at limit=1.
		$this->assertStringContainsString( 'Alpha function', $html );
		$this->assertStringNotContainsString( 'Bravo function', $html );
		$this->assertStringNotContainsString( 'Charlie function', $html );
	}

	public function testExecute_headerForm_hasActionAndAllFilterFields() {
		[ $html ] = $this->executeSpecialPage();

		$xpath = $this->htmlXPath( $html );

		$forms = $xpath->query( '//form' );
		$this->assertGreaterThan( 0, $forms->length, 'Expected a <form> element to be rendered' );
		$this->assertStringContainsString(
			'Special:ListObjectsByType',
			$forms->item( 0 )->getAttribute( 'action' )
		);

		foreach ( [ 'type', 'return_type', 'orderby', 'excludePreDefined' ] as $field ) {
			$matches = $xpath->query( "//*[@name='" . $field . "']" );
			$this->assertGreaterThan(
				0,
				$matches->length,
				"Expected the form to contain an element with name='$field'"
			);
		}
	}

	/**
	 * Build a DOMXPath over an HTML fragment, suppressing libxml's HTML5 parser
	 * warnings so assertions can target the structure rather than its serialised
	 * representation (quote style, attribute order, ID scheme).
	 */
	private function htmlXPath( string $html ): \DOMXPath {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR );
		libxml_clear_errors();
		return new \DOMXPath( $doc );
	}

	// ---------------------------------------------------------------
	// Repo / client mode gating
	// ---------------------------------------------------------------

	public function testIsListed_repoMode_true() {
		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', true );
		$page = $this->newSpecialPage();
		$page->setContext( RequestContext::getMain() );
		$this->assertTrue( $page->isListed() );
	}

	public function testIsListed_clientMode_false() {
		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', false );
		$page = $this->newSpecialPage();
		$page->setContext( RequestContext::getMain() );
		$this->assertFalse( $page->isListed() );
	}

	public function testUserCanExecute_clientMode_returnsFalse() {
		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', false );
		$page = $this->newSpecialPage();
		$page->setContext( RequestContext::getMain() );
		$this->assertFalse(
			$page->userCanExecute( $this->getTestUser()->getUser() )
		);
	}

	public function testUserCanExecute_repoMode_returnsTrueForRegularUser() {
		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', true );
		$page = $this->newSpecialPage();
		$page->setContext( RequestContext::getMain() );
		$this->assertTrue(
			$page->userCanExecute( $this->getTestUser()->getUser() )
		);
	}

	// ---------------------------------------------------------------
	// BasicZObjectPager — direct unit-style coverage of the conds branches
	// ---------------------------------------------------------------

	private function newPager(
		array $filters,
		string $orderby = BasicZObjectPager::ORDER_BY_NAME
	): BasicZObjectPager {
		return new BasicZObjectPager(
			RequestContext::getMain(),
			$this->zObjectStore,
			[ 'Z1002' ],
			$orderby,
			false,
			$filters
		);
	}

	public function testPager_typeFilter_isPushedIntoSubquery() {
		// T430853: the type filter lands inside the preferred-labels subquery,
		// where it can prune the ranking, rather than in the outer conds.
		$info = $this->newPager( [ 'type' => 'Z8' ] )->getQueryInfo();
		$this->assertArrayNotHasKey( 'wlzl_type', $info['conds'] );
		$subquery = (string)$info['tables']['preferred_labels'];
		$this->assertStringContainsString( 'wlzl_type', $subquery );
		$this->assertStringContainsString( 'Z8', $subquery );
	}

	public function testPager_returnTypeFilter_addsReturnTypeCondition() {
		$info = $this->newPager(
			[ 'type' => 'Z8', 'return_type' => 'Z6' ]
		)->getQueryInfo();
		$this->assertSame( 'Z6', $info['conds']['wlzl_return_type'] );
	}

	public function testPager_returnTypeZ1_isNotAddedAsCondition() {
		$info = $this->newPager(
			[ 'type' => 'Z8', 'return_type' => 'Z1' ]
		)->getQueryInfo();
		$this->assertArrayNotHasKey( 'wlzl_return_type', $info['conds'] );
	}

	public function testPager_missingLanguageFilter_addsPositionalExpression() {
		// missing_language is the branch used by Special:ListMissingLabels
		// (the pager's other consumer); it appends an IExpression rather than
		// a keyed equality cond.
		$info = $this->newPager(
			[ 'type' => 'Z8', 'missing_language' => 'Z1002' ]
		)->getQueryInfo();
		$hasPositionalCond = false;
		foreach ( $info['conds'] as $key => $_cond ) {
			if ( is_int( $key ) ) {
				$hasPositionalCond = true;
				break;
			}
		}
		$this->assertTrue(
			$hasPositionalCond,
			'missing_language filter should append a positional condition'
		);
	}

	public function testPager_noFilters_addsNoConditions() {
		$info = $this->newPager( [] )->getQueryInfo();
		$this->assertSame( [], $info['conds'] );
	}

	public function testPager_emptyBody_overridesAbstractMessage() {
		// BasicZObjectPager replaces AbstractZObjectPager's generic
		// "wikilambda-special-list-empty" with the type-specific message.
		$body = $this->newPager( [ 'type' => 'Z8' ] )->getEmptyBody();
		$this->assertStringContainsString(
			'No persistent Objects found for this type.',
			$body
		);
	}

	public function testPager_formatRow_labelWithWikitextPunctuation_isEscaped() {
		// Labels can legitimately contain characters that have wikitext
		// meaning (e.g. "Function [v2] | variant"). formatRow should
		// round-trip them through the pager output as literal text so the
		// surrounding wikilink syntax is preserved.
		$row = (object)[
			'wlzl_zobject_zid' => 'Z10001',
			'wlzl_label' => 'Function [v2] | variant',
		];

		$wikitext = $this->newPager( [] )->formatRow( $row );

		$this->assertStringStartsWith( '# [[Z10001|', $wikitext );
		$this->assertStringEndsWith( "]] (Z10001)\n", $wikitext );
		$this->assertStringContainsString(
			wfEscapeWikiText( 'Function [v2] | variant' ),
			$wikitext
		);
		// Sanity: the escape actually transforms the label.
		$this->assertNotSame(
			'Function [v2] | variant',
			wfEscapeWikiText( 'Function [v2] | variant' )
		);
	}
}
