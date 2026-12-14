<?php

/**
 * WikiLambda handler for restoring the secondary data of objects that refer to an undeleted ZObject
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\HookHandler;

use MediaWiki\Cache\BacklinkCacheFactory;
use MediaWiki\Deferred\LinksUpdate\LinksUpdate;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Page\Hook\PageUndeleteCompleteHook;

class PageUndeleteHandler implements PageUndeleteCompleteHook {

	public function __construct(
		private readonly WikiLambdaMode $mode,
		private readonly BacklinkCacheFactory $backlinkCacheFactory
	) {
	}

	/**
	 * When a ZObject is deleted, ZObjectSecondaryDataRemoval also removes the
	 * wikilambda_zobject_join rows of other objects that point at it (a type's
	 * renderer, a function's input and output types, …). Undeleting it only
	 * rebuilds its own rows, so refresh the objects that link to it (T443478).
	 *
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/PageUndeleteComplete
	 * @inheritDoc
	 */
	public function onPageUndeleteComplete(
		$page, $restorer, $reason, $restoredRev, $logEntry, $restoredRevisionCount, $created, $restoredPageIds
	): void {
		if (
			!$this->mode->isRepo() ||
			$page->getNamespace() !== NS_MAIN ||
			$restoredRev->getMainContentModel() !== CONTENT_MODEL_ZOBJECT
		) {
			return;
		}

		LinksUpdate::queueRecursiveJobsForTable(
			$page,
			'pagelinks',
			'zobject-undelete',
			$restorer->getUser()->getName(),
			$this->backlinkCacheFactory->getBacklinkCache( $page )
		);
	}
}
