<?php

/**
 * WikiLambda test trait to read the rows of the shared usage table
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use MediaWiki\Extension\WikiLambda\WikiLambdaServices;

trait FetchUsageTrait {

	/**
	 * List the pages, across all wikis, on which a Function is used, ordered by wiki then page.
	 *
	 * @param string $function The target Function's ZID, e.g. 'Z12345'
	 * @param ?int $namespaceId Restrict to this namespace ID, or null for all namespaces
	 * @return array<int,array{wiki:string,pageId:int,namespaceId:int,namespaceText:?string,title:string}>
	 */
	protected function fetchUsage( string $function, ?int $namespaceId = null ): array {
		$usageStore = WikiLambdaServices::getWikifunctionsUsageStore();

		$resultSet = $usageStore->getReplicaDB()->newSelectQueryBuilder()
			->queryInfo( $usageStore->getUsageQueryInfo( $function, $namespaceId ) )
			->orderBy( [ 'wfuw_wiki', 'wfu_page_id' ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$usage = [];
		foreach ( $resultSet as $row ) {
			$usage[] = [
				'wiki' => $row->wfuw_wiki,
				'pageId' => (int)$row->wfu_page_id,
				'namespaceId' => (int)$row->wfuw_namespace_id,
				'namespaceText' => $row->wfuw_namespace_text,
				'title' => $row->wfu_title,
			];
		}
		return $usage;
	}
}
