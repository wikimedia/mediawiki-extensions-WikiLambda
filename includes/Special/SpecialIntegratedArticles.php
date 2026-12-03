<?php
/**
 * WikiLambda Special:IntegratedArticles page
 *
 * Lists the Abstract Articles that client wikis show now, with the most-used first, and links
 * to the client pages that show each one. The data comes from the shared
 * abstractwiki_integrations table on x1, so this page is abstract-mode only.
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Special;

use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiIntegrationStore;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use MediaWiki\Page\LinkBatchFactory;
use MediaWiki\Page\PageReferenceValue;
use MediaWiki\SpecialPage\QueryPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWiki\WikiMap\WikiMap;
use Wikimedia\Rdbms\IConnectionProvider;

class SpecialIntegratedArticles extends QueryPage {

	/** @var array<string,PageReferenceValue[]> Item ID => client pages, for the shown results */
	private array $pagesByQid = [];

	public function __construct(
		IConnectionProvider $dbProvider,
		LinkBatchFactory $linkBatchFactory,
		private readonly WikiLambdaMode $mode,
		private readonly AbstractWikiIntegrationStore $integrationStore
	) {
		parent::__construct( 'IntegratedArticles' );
		$this->setDatabaseProvider( $dbProvider );
		$this->setLinkBatchFactory( $linkBatchFactory );
	}

	/** @inheritDoc */
	protected function getGroupName() {
		// Triggers use of message specialpages-group-abstractwiki
		return 'abstractwiki';
	}

	/** @inheritDoc */
	public function getDescription() {
		return $this->msg( 'wikilambda-abstract-special-integratedarticles' );
	}

	/** @inheritDoc */
	public function isListed() {
		return $this->mode->isAbstract();
	}

	/** @inheritDoc */
	public function userCanExecute( User $user ) {
		return $this->mode->isAbstract() && parent::userCanExecute( $user );
	}

	/** @inheritDoc */
	public function isExpensive() {
		// TODO: Serve cached results in miser mode once the list grows.
		return false;
	}

	/** @inheritDoc */
	public function isSyndicated() {
		return false;
	}

	/** @inheritDoc */
	protected function getPageHeader() {
		return $this->msg( 'wikilambda-abstract-special-integratedarticles-summary' )->parseAsBlock();
	}

	/** @inheritDoc */
	public function getQueryInfo() {
		$queryInfo = $this->integrationStore->getIntegrationCountsQueryInfo();
		$queryInfo['fields']['namespace'] = $this->getAbstractNamespace();
		return $queryInfo;
	}

	/** @inheritDoc */
	protected function getOrderFields() {
		// Order ties by item ID, so that paging is stable.
		return [ 'value', 'title' ];
	}

	/** @inheritDoc */
	protected function getRecacheDB() {
		return $this->integrationStore->getReplicaDB();
	}

	/** @inheritDoc */
	protected function preprocessResults( $db, $res ) {
		$this->executeLBFromResultWrapper( $res );

		$qids = [];
		foreach ( $res as $row ) {
			$qids[] = $row->title;
		}
		$res->seek( 0 );
		$this->pagesByQid = $this->integrationStore->getLiveIntegrations( $qids );
	}

	/** @inheritDoc */
	public function formatResult( $skin, $result ) {
		$title = Title::makeTitleSafe( $result->namespace, $result->title );
		if ( !$title ) {
			return Html::element(
				'span',
				[ 'class' => 'mw-invalidtitle' ],
				Linker::getInvalidTitleDescription( $this->getContext(), $result->namespace, $result->title )
			);
		}

		$clientLinks = array_map(
			[ $this, 'makeClientPageLink' ],
			$this->pagesByQid[ $result->title ] ?? []
		);

		return $this->getLanguage()->specialList(
			$this->getLinkRenderer()->makeLink( $title ),
			$this->msg( 'wikilambda-abstract-special-integratedarticles-pages' )
				->numParams( $result->value )
				->rawParams( $this->getLanguage()->commaList( $clientLinks ) )
				->escaped()
		);
	}

	private function makeClientPageLink( PageReferenceValue $page ): string {
		$wiki = $page->getWikiId();
		$wikiName = WikiMap::getWikiName( $wiki ) ?: $wiki;
		$url = WikiMap::getForeignURL( $wiki, $page->getDBkey() );
		return $url === false ?
			htmlspecialchars( $wikiName ) :
			Html::element( 'a', [ 'href' => $url, 'title' => strtr( $page->getDBkey(), '_', ' ' ) ], $wikiName );
	}

	private function getAbstractNamespace(): int {
		return (int)( array_key_first( $this->getConfig()->get( 'WikiLambdaAbstractNamespaces' ) ) ?? NS_MAIN );
	}
}
