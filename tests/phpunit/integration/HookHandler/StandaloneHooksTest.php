<?php

/**
 * WikiLambda integration test suite for hooks which runs "standalone" (i.e. this only runs on our
 * own patches, not others', and so should only be used for tests of our own code that can't be
 * altered by patches in MediaWiki itself or other extensions or skins).
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\HookHandler;

use MediaWiki\Extension\WikiLambda\Tests\HooksDataPathMock;
use MediaWiki\Extension\WikiLambda\Tests\HooksInsertMock;
use MediaWiki\Extension\WikiLambda\Tests\Integration\WikiLambdaRepoModeIntegrationTestCase;
use MediaWiki\Installer\DatabaseUpdater;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\RepoHooks
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContentHandler
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectSecondaryDataUpdate
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectStore
 * @covers \MediaWiki\Extension\WikiLambda\ZObjects\ZObject
 * @covers \MediaWiki\Extension\WikiLambda\Cache\MemcachedWrapper
 * @group Database
 * @group Standalone
 */
class StandaloneHooksTest extends WikiLambdaRepoModeIntegrationTestCase {
	protected function setUp(): void {
		parent::setUp();
	}

	public function testCreateInitialContent_called() {
		$dataPath = dirname( __DIR__, 4 ) . '/function-schemata/data/definitions/';
		$zidsToLoad = array_filter(
			scandir( $dataPath ),
			static function ( $key ) {
				return (bool)preg_match( '/^Z\d+\.json$/', $key );
			}
		);

		$updater = DatabaseUpdater::newForDB( $this->db );
		HooksInsertMock::createInitialContent( $updater );
		$loadedZids = HooksInsertMock::getFilenames();

		$this->assertSame( sort( $zidsToLoad ), sort( $loadedZids ) );
	}

	/**
	 * @coversNothing
	 */
	public function testAllMediaWikiLanguagesRepresented() {
		$languagesFromMediaWiki = \MediaWiki\Languages\Data\Names::$names;

		$dataPath = dirname( __DIR__, 4 ) . '/function-schemata/data/definitions/naturalLanguages.json';
		$languagesFromWikiLambda = json_decode( file_get_contents( $dataPath ) );

		// This is slightly hacky, but it means that we get a nice print-out of what languages are missing.
		$missingLanguages = [];
		foreach ( $languagesFromMediaWiki as $code => $autonym ) {
			if ( !property_exists( $languagesFromWikiLambda, $code ) ) {
				$missingLanguages[ $code ] = $autonym;
			}
		}
		$this->assertSame( [], $missingLanguages, 'WikiLambda has a ZObject for each language MediaWiki supports' );
	}

	public function testCreateInitialContent_inserted() {
		$updater = DatabaseUpdater::newForDB( $this->db );
		HooksDataPathMock::createInitialContent( $updater );

		// Assert that all ZIDs available in the data directory are loaded in the database
		$res = $this->getDb()->newSelectQueryBuilder()
			 ->select( [ 'page_title' ] )
			 ->from( 'page' )
			 ->where( [ 'page_namespace' => NS_MAIN ] )
			 ->orderBy( 'page_id', SelectQueryBuilder::SORT_DESC )
			 ->caller( __METHOD__ )
			 ->fetchResultSet();

		$loadedZids = [];
		foreach ( $res as $row ) {
			$loadedZids[] = $row->page_title;
		}

		$dataPath = dirname( __DIR__, 2 ) . '/test_data/test_definitions/';
		$zidsToLoad = array_filter(
			scandir( $dataPath ),
			static function ( $key ) {
				return (bool)preg_match( '/^Z\d+\.json$/', $key );
			}
		);

		$zidsToLoad = array_map(
			static function ( $value ) {
				return explode( '.', $value )[0];
			},
			$zidsToLoad
		);

		sort( $zidsToLoad );
		sort( $loadedZids );

		$this->assertSameSize( $zidsToLoad, $loadedZids );
		$this->assertSame( json_encode( $zidsToLoad ), json_encode( $loadedZids ) );
	}

	public function testUpdateSecondaryTables_inserted() {
		$updater = DatabaseUpdater::newForDB( $this->db );
		HooksDataPathMock::createInitialContent( $updater );

		// The secondary tables have now been populated for all the ZObjects in the mock data path.
		// Count how many distinct Z8s were loaded.
		$res = $this->getDb()->newSelectQueryBuilder()
			->select( [ 'wlzl_zobject_zid' ] )
			->from( 'wikilambda_zobject_labels' )
			->where( [
				'wlzl_type' => 'Z8'
			] )
			->orderBy( 'wlzl_zobject_zid', SelectQueryBuilder::SORT_ASC )
			->distinct()
			->caller( __METHOD__ )
			->fetchResultSet();
		$numFunctions = $res->numRows();
		$this->assertSame( 6, $numFunctions );

		// Clear the wikilambda_zobject_join table
		$this->getDb()->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_zobject_join' )
			->where( [ true ] )
			->caller( __METHOD__ )->execute();

		// Call updateSecondaryTables to re-populate wikilambda_zobject_join.
		HooksDataPathMock::updateSecondaryTables( $updater, 'Z8' );

		// Confirm that updateSecondaryTables has populated wikilambda_zobject_join with
		// at least one input-type row for each of the functions
		$res = $this->getDb()->newSelectQueryBuilder()
			->select( [ 'wlzo_main_zid' ] )
			->distinct()
			->from( 'wikilambda_zobject_join' )
			->where( [ 'wlzo_key' => 'Z8K1' ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$size = $res->numRows();
		$this->assertSame( $size, $numFunctions );

		// Confirm that updateSecondaryTables has populated wikilambda_zobject_join with
		// one output-type row for each of the functions
		$res = $this->getDb()->newSelectQueryBuilder()
			->select( [ 'wlzo_main_zid' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [ 'wlzo_key' => 'Z8K2' ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$size = $res->numRows();
		$this->assertSame( $size, $numFunctions );
	}
}
