<?php
/**
 * WikiLambda FunctionUsagePager, for Special:FunctionUsage
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Pagers;

use MediaWiki\Context\IContextSource;
use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsUsageStore;
use MediaWiki\Html\Html;
use MediaWiki\Pager\AlphabeticPager;
use MediaWiki\WikiMap\WikiMap;

/**
 * Lists the pages, across all wikis, on which a Function is used, grouped by wiki.
 *
 * The pager continues from the (wiki, page id) key of a row, not from an offset. Client
 * wikis write to the usage table all the time, and an offset moves when they do.
 */
class FunctionUsagePager extends AlphabeticPager {

	/** The wiki of the last row shown, to know when to start a new group. */
	private ?string $lastWiki = null;

	/**
	 * @param IContextSource $context
	 * @param WikifunctionsUsageStore $usageStore
	 * @param string $function The target Function's ZID
	 */
	public function __construct(
		IContextSource $context,
		private readonly WikifunctionsUsageStore $usageStore,
		private readonly string $function
	) {
		// The usage table is not on the local wiki's database.
		$this->mDb = $usageStore->getReplicaDB();
		parent::__construct( $context );
		// The usage table is on a shared cluster, so cap a page at the largest size offered.
		$this->setLimit( min( $this->mLimit, max( $this->mLimitsShown ) ) );
	}

	/** @inheritDoc */
	public function getQueryInfo() {
		return $this->usageStore->getUsageQueryInfo( $this->function );
	}

	/** @inheritDoc */
	public function getIndexField() {
		return [ [ 'wfuw_wiki', 'wfu_page_id' ] ];
	}

	/** @inheritDoc */
	protected function adjustQueryStringOffsets( array &$offsets ): void {
		// A non-numeric page id in a mangled link must not reach the database as a string.
		if ( isset( $offsets['wfu_page_id'] ) ) {
			$offsets['wfu_page_id'] = (int)$offsets['wfu_page_id'];
		}
	}

	/** @inheritDoc */
	protected function getStartBody() {
		return Html::openElement( 'div', [ 'class' => 'ext-wikilambda-functionusage-list' ] );
	}

	/** @inheritDoc */
	public function formatRow( $row ) {
		$html = '';
		if ( $row->wfuw_wiki !== $this->lastWiki ) {
			if ( $this->lastWiki !== null ) {
				$html .= Html::closeElement( 'ul' );
			}
			$this->lastWiki = $row->wfuw_wiki;
			$wikiName = WikiMap::getWikiName( $row->wfuw_wiki );
			$html .= Html::element( 'h3', [], $wikiName !== false ? $wikiName : $row->wfuw_wiki );
			$html .= Html::openElement( 'ul' );
		}

		$prefixedDbKey = ( $row->wfuw_namespace_text !== null && $row->wfuw_namespace_text !== '' )
			? $row->wfuw_namespace_text . ':' . $row->wfu_title
			: $row->wfu_title;
		// Titles are stored as DBkeys; show spaces, not underscores.
		$displayText = strtr( $prefixedDbKey, '_', ' ' );

		$url = WikiMap::getForeignURL( $row->wfuw_wiki, $prefixedDbKey );
		$link = ( $url === false )
			? htmlspecialchars( $displayText )
			: Html::element( 'a', [ 'href' => $url ], $displayText );

		return $html . Html::rawElement( 'li', [], $link );
	}

	/** @inheritDoc */
	protected function getEndBody() {
		return ( $this->lastWiki !== null ? Html::closeElement( 'ul' ) : '' )
			. Html::closeElement( 'div' );
	}

	/** @inheritDoc */
	public function getDefaultQuery() {
		$query = parent::getDefaultQuery();
		$query['function'] = $this->function;
		return $query;
	}
}
