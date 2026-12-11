<?php

/**
 * WikiLambda unit test suite for the ZObjectStore file
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectPage;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectSecondaryDataUpdate;
use MediaWiki\Extension\WikiLambda\ZObjects\ZPersistentObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZResponseEnvelope;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\RevisionDelete\RevisionDeleter;
use MediaWiki\Tests\Unit\Permissions\MockAuthorityTrait;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use stdClass;
use Wikimedia\Rdbms\IDBAccessObject;
use Wikimedia\Rdbms\IResultWrapper;

/**
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectStore
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectPage
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectSecondaryDataUpdate
 * @covers \MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectSecondaryDataRemoval
 * @covers \MediaWiki\Extension\WikiLambda\ZObjects\ZPersistentObject
 * @group Database
 */
class ZObjectStoreTest extends WikiLambdaRepoModeIntegrationTestCase {

	use MockAuthorityTrait;

	private static string $testResponse = '{ "Z1K1": "Z22", "Z22K1": "Z24", "Z22K2": "Z24" }';
	private ZObjectStore $zobjectStore;

	protected function setUp(): void {
		parent::setUp();
		$this->zobjectStore = WikiLambdaServices::getZObjectStore();
	}

	private function addPageData( $pages ) {
		$rows = [];
		foreach ( $pages as $page ) {
			$rows[] = [
				'page_id' => $page[0],
				'page_namespace' => $page[1],
				'page_title' => $page[2],
				'page_random' => mt_rand() / mt_getrandmax(),
				'page_touched' => '20251123214400',
				'page_latest' => $page[3] ?? 1,
				'page_len' => 0,
			];
		}
		$this->getDb()->newInsertQueryBuilder()
			->insertInto( 'page' )
			->rows( $rows )
			->caller( __METHOD__ )
			->execute();
	}

	public function testGetNextAvailableZid_first() {
		$zid = $this->zobjectStore->getNextAvailableZid();
		$this->assertEquals( 'Z10000', $zid );
	}

	public function testGetNextAvailableZid_latest() {
		$this->addPageData( [
			[ 100, 0, 'Z10011' ],
			[ 101, 0, 'Z10012' ],
			[ 102, 0, 'Z10013' ],
		] );
		$zid = $this->zobjectStore->getNextAvailableZid();
		$this->assertEquals( 'Z10014', $zid );
	}

	public function testGetNextAvailableZid_scrambled() {
		$this->addPageData( [
			[ 103, 0, 'Z10014' ],
			[ 104, 0, 'Z10024' ],
			[ 105, 0, 'Z10025' ],
			[ 106, 0, 'Z10015' ],
		] );
		$zid = $this->zobjectStore->getNextAvailableZid();
		$this->assertEquals( 'Z10016', $zid );
	}

	public function testGetNextAvailableZid_highest() {
		$this->addPageData( [
			[ 103, 0, 'Z10014' ],
			[ 104, 0, 'Z10017' ],
			[ 105, 0, 'Z10018' ],
			[ 106, 0, 'Z10015' ],
			[ 107, 0, 'Z10016' ],
			// Next in line would be Z10017
			// But next available slot is Z10019
		] );
		$zid = $this->zobjectStore->getNextAvailableZid();
		$this->assertEquals( 'Z10019', $zid );
	}

	public function testfetchZObject_valid() {
		$zid = $this->zobjectStore->getNextAvailableZid();
		$sysopUser = $this->getTestSysop()->getUser();

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$page = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Create summary',
			$sysopUser
		);
		$this->assertTrue( $page instanceof ZObjectPage );
		$this->assertTrue( $page->isOK() );

		$zObject = $this->zobjectStore->fetchZObject( $zid );
		$this->assertTrue( $zObject instanceof ZObjectContent );
	}

	public function testfetchZObject_missing() {
		$zObject = $this->zobjectStore->fetchZObject( 'Z400' );
		$this->assertFalse( $zObject );
	}

	public function testfetchZObject_invalid() {
		$zObject = $this->zobjectStore->fetchZObject( 'Z0' );
		$this->assertFalse( $zObject );
	}

	public function testFetchZObjectByTitle_valid() {
		$zid = $this->zobjectStore->getNextAvailableZid();
		$sysopUser = $this->getTestSysop()->getUser();

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$page = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $input, 'Create summary', $sysopUser
		);
		$this->assertTrue( $page instanceof ZObjectPage );
		$this->assertTrue( $page->isOK() );

		$title = Title::newFromText( $zid, NS_MAIN );
		$zObjectContent = $this->zobjectStore->fetchZObjectByTitle( $title );
		$this->assertTrue( $zObjectContent instanceof ZObjectContent );

		$this->assertEquals( $zid, $zObjectContent->getZid() );

		$zObject = $zObjectContent->getZObject();
		$this->assertTrue( $zObject instanceof ZPersistentObject );

		$zObjectInnerValue = $zObject->getZValue();
		$this->assertTrue( is_string( $zObjectInnerValue ) );
		$this->assertEquals( 'hello', $zObjectInnerValue );

		$zids = $this->zobjectStore->fetchAllZids();
		$this->assertSame( [ $zid ], $zids );
	}

	public function testFetchZObjectByTitle_revision() {
		$revisionStore = $this->getServiceContainer()->getRevisionStore();
		$sysopUser = $this->getTestSysop()->getUser();

		$zid = $this->zobjectStore->getNextAvailableZid();
		$title = Title::newFromText( $zid, NS_MAIN );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		// First revision:
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $input, 'Create summary', $sysopUser
		);
		$zobject = $this->zobjectStore->fetchZObjectByTitle( $title );

		// We change the text representation of the ZObject to update it in the DB
		$firstObjectText = $zobject->getText();
		$secondObjectText = str_replace( "hello", "bye", $zobject->getText() );

		// Second revision:
		$page = $this->zobjectStore->updateZObject(
			RequestContext::getMain(), $zid, $secondObjectText, 'Update summary', $sysopUser
		);

		// Get revision numbers:
		$revisions = $revisionStore->getRevisionIdsBetween( $page->getWikiPage()->getId() );

		// We fetch by title and revision number
		$firstRevision = $this->zobjectStore->fetchZObjectByTitle( $title, $revisions[0] );
		$secondRevision = $this->zobjectStore->fetchZObjectByTitle( $title, $revisions[1] );

		$this->assertEquals( $firstRevision->getText(), $firstObjectText );
		$this->assertEquals( $secondRevision->getText(), $secondObjectText );
	}

	/**
	 * fetchZObjectByTitle() must honour RevisionDelete/suppression when a
	 * performer is supplied, and read raw (unchanged legacy behaviour) when no
	 * performer is given.
	 */
	public function testFetchZObjectByTitle_deletedRevision() {
		$revisionStore = $this->getServiceContainer()->getRevisionStore();
		$sysopUser = $this->getTestSysop()->getUser();

		$zid = $this->zobjectStore->getNextAvailableZid();
		$title = Title::newFromText( $zid, NS_MAIN );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		// First revision:
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $input, 'Create summary', $sysopUser
		);
		$zobject = $this->zobjectStore->fetchZObjectByTitle( $title );

		// We change the text representation of the ZObject to update it in the DB
		$firstObjectText = $zobject->getText();
		$secondObjectText = str_replace( "hello", "bye", $zobject->getText() );

		// Second revision:
		$page = $this->zobjectStore->updateZObject(
			RequestContext::getMain(), $zid, $secondObjectText, 'Update summary', $sysopUser
		);

		// Get revision numbers:
		$revisions = $revisionStore->getRevisionIdsBetween( $page->getWikiPage()->getId() );
		$deletedRevId = $revisions[0];
		$currentRevId = $revisions[1];

		// RevisionDelete the text of the FIRST (non-current) revision. Using
		// RevisionDeleter::createList()->setVisibility() rather than a bare
		// `revision` table UPDATE is deliberate: setVisibility() both writes
		// rev_deleted and purges/refreshes the RevisionStore + page caches, so
		// the subsequent getRevisionByTitle() below sees the new visibility
		// rather than a stale, still-viewable cached RevisionRecord.
		$context = RequestContext::getMain();
		$context->setUser( $sysopUser );
		$deleter = RevisionDeleter::createList(
			'revision', $context, $title, [ $deletedRevId ]
		);
		$status = $deleter->setVisibility( [
			'value' => [ RevisionRecord::DELETED_TEXT => 1 ],
			'comment' => 'Testing revision deletion',
		] );
		$this->assertStatusOK( $status );
		$this->runDeferredUpdates();

		// Unprivileged user cannot see the deleted revision's content.
		$this->assertFalse(
			$this->zobjectStore->fetchZObjectByTitle(
				$title, $deletedRevId, $this->mockRegisteredNullAuthority()
			),
			'Unprivileged performer must not see a RevisionDelete\'d revision'
		);

		// Privileged (ultimate) user CAN see the deleted revision's content.
		$privileged = $this->zobjectStore->fetchZObjectByTitle(
			$title, $deletedRevId, $this->mockRegisteredUltimateAuthority()
		);
		$this->assertInstanceOf(
			ZObjectContent::class, $privileged,
			'Privileged performer must see a RevisionDelete\'d revision'
		);
		$this->assertEquals( $firstObjectText, $privileged->getText() );

		// No performer: RAW read, unchanged legacy behaviour, still returns content.
		$raw = $this->zobjectStore->fetchZObjectByTitle( $title, $deletedRevId );
		$this->assertInstanceOf(
			ZObjectContent::class, $raw,
			'A null performer must read raw and still return the content'
		);
		$this->assertEquals( $firstObjectText, $raw->getText() );

		// The current (second) revision is not deleted, so is visible to everyone.
		$currentForNull = $this->zobjectStore->fetchZObjectByTitle(
			$title, $currentRevId, $this->mockRegisteredNullAuthority()
		);
		$this->assertInstanceOf( ZObjectContent::class, $currentForNull );
		$this->assertEquals( $secondObjectText, $currentForNull->getText() );

		$currentForUltimate = $this->zobjectStore->fetchZObjectByTitle(
			$title, $currentRevId, $this->mockRegisteredUltimateAuthority()
		);
		$this->assertInstanceOf( ZObjectContent::class, $currentForUltimate );
		$this->assertEquals( $secondObjectText, $currentForUltimate->getText() );

		$currentForRaw = $this->zobjectStore->fetchZObjectByTitle( $title, $currentRevId );
		$this->assertInstanceOf( ZObjectContent::class, $currentForRaw );
		$this->assertEquals( $secondObjectText, $currentForRaw->getText() );
	}

	public function testFetchZObjectByTitle_invalid() {
		$invalidZid = 'Z0999';
		$title = Title::newFromText( $invalidZid, NS_MAIN );
		$zobject = $this->zobjectStore->fetchZObjectByTitle( $title );

		$this->assertFalse( $zobject instanceof ZObjectContent );
		$this->assertFalse( $zobject );

		$zids = $this->zobjectStore->fetchAllZids();
		$this->assertNotContains( $invalidZid, $zids );
	}

	public function testFetchBatchZObjects() {
		$sysopUser = $this->getTestSysop()->getUser();
		$this->insertZids( [ 'Z6' ] );

		$firstZid = $this->zobjectStore->getNextAvailableZid();
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$page = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $input, 'Create summary', $sysopUser
		);
		$this->assertTrue( $page instanceof ZObjectPage );
		$this->assertTrue( $page->isOK() );

		$secondZid = $this->zobjectStore->getNextAvailableZid();
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "world",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$page = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $input, 'Create summary', $sysopUser
		);
		$this->assertTrue( $page instanceof ZObjectPage );
		$this->assertTrue( $page->isOK() );

		$response = $this->zobjectStore->fetchBatchZObjects( [ $firstZid, $secondZid ] );

		$this->assertIsArray( $response );
		$this->assertCount( 2, $response );
		$this->assertArrayHasKey( $firstZid, $response );
		$this->assertArrayHasKey( $secondZid, $response );

		$firstZObject = $response[ $firstZid ];
		$this->assertTrue( $firstZObject instanceof ZPersistentObject );
		$this->assertEquals( $firstZid, $firstZObject->getZid() );
		$firstZObjectInnerValue = $firstZObject->getZValue();
		$this->assertTrue( is_string( $firstZObjectInnerValue ) );
		$this->assertEquals( 'hello', $firstZObjectInnerValue );

		$secondZObject = $response[ $secondZid ];
		$this->assertTrue( $secondZObject instanceof ZPersistentObject );
		$this->assertEquals( $secondZid, $secondZObject->getZid() );
		$secondZObjectInnerValue = $secondZObject->getZValue();
		$this->assertTrue( is_string( $secondZObjectInnerValue ) );
		$this->assertEquals( 'world', $secondZObjectInnerValue );

		$zids = $this->zobjectStore->fetchAllZids();
		$this->assertSame( [ $firstZid, $secondZid, 'Z6' ], $zids );
	}

	/**
	 * @dataProvider provideCreateNewZObject
	 */
	public function testCreateNewZObject( $input, $expected ) {
		$this->insertZids( [ 'Z6' ] );

		$sysopUser = $this->getTestSysop()->getUser();
		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $input, 'Create summary', $sysopUser
		);

		$this->assertTrue( $status instanceof ZObjectPage );
		if ( $expected === true ) {
			$this->assertTrue( $status->isOK() );
		} else {
			$this->assertFalse( $status->isOK() );
			$this->assertStringContainsString( $expected, $status->getErrors() );
		}
	}

	public static function provideCreateNewZObject() {
		return [
			'incorrect JSON' => [
				'{ "Z1K1"; Z2 ]',
				ZErrorTypeRegistry::Z_ERROR_INVALID_JSON
			],
			'incorrect ZObject, no id' => [
				'{ "Z1K1": "Z2", "Z2K2": "hello", "Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }',
				ZErrorTypeRegistry::Z_ERROR_NOT_WELLFORMED
			],
			'incorrect ZObject, no value' => [
				'{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
					. ' "Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }',
				ZErrorTypeRegistry::Z_ERROR_NOT_WELLFORMED
			],
			'incorrect ZObject, no label' => [
				'{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" }, "Z2K2": "hello" }',
				ZErrorTypeRegistry::Z_ERROR_NOT_WELLFORMED
			],
			'correct ZObject' => [
				'{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
					. ' "Z2K2": "hello",'
					. ' "Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }',
				true
			],
		];
	}

	public function testCreateNewZObject_canonicalized() {
		$sysopUser = $this->getTestSysop()->getUser();
		$this->insertZids( [ 'Z6' ] );

		$zid = $this->zobjectStore->getNextAvailableZid();
		$title = Title::newFromText( $zid, NS_MAIN );
		$zObject = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. ' "Z2K2": "hello",'
			. ' "Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$savedZObject = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $zid . '" },'
			. ' "Z2K2": "hello",'
			. ' "Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$page = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $zObject, 'Create ZObject', $sysopUser
		);
		$this->assertTrue( $page instanceof ZObjectPage );
		$this->assertTrue( $page->isOK() );

		$zobject = $this->zobjectStore->fetchZObjectByTitle( $title );
		$this->assertTrue( $zobject instanceof ZObjectContent );
		// We compare the JSONs after decoding because it's saved prettified
		$this->assertEquals( json_decode( $zobject->getText() ), json_decode( $savedZObject ) );
	}

	public function testUpdateZObjectAsSystemUser() {
		$basicUser = $this->getTestUser()->getUser();
		$this->insertZids( [ 'Z6' ] );

		$zid = 'Z401';
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z401" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		// We try to create a new ZObject of a banned ZID (Z401), per DISALLOWED_ROOT_ZOBJECTS
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			$zid,
			$input,
			'Creation summary',
			$basicUser,
			EDIT_NEW
		);
		$this->assertFalse( $status->isOK() );

		// We try to create a new but invalid ZObject, this time as the system
		$status = $this->zobjectStore->updateZObjectAsSystemUser(
			RequestContext::getMain(),
			$zid,
			$input,
			'Creation summary',
			EDIT_NEW
		);
		$this->assertTrue( $status->isOK() );
	}

	public function testUpdateZObject() {
		$sysopUser = $this->getTestSysop()->getUser();
		$this->insertZids( [ 'Z6' ] );

		$zid = $this->zobjectStore->getNextAvailableZid();
		$title = Title::newFromText( $zid, NS_MAIN );
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		// We create a new ZObject
		$this->zobjectStore->createNewZObject( RequestContext::getMain(), $input, 'Create summary', $sysopUser );
		$zobject = $this->zobjectStore->fetchZObjectByTitle( $title );

		$revisionStore = $this->getServiceContainer()->getRevisionStore();
		$initialRevision = $revisionStore->getKnownLatestRevision( $title )->getId();

		// We change the text representation of the ZObject to update it in the DB
		$zobjectNewText = str_replace( "hello", "bye", $zobject->getText() );

		// Update the ZObject
		$this->zobjectStore->updateZObject(
			RequestContext::getMain(), $zid, $zobjectNewText, 'Update summary', $sysopUser
		);

		// HACK (T343717): Re-get the Title so it's not cached on what the latest revision is
		$title = Title::newFromText( $zid, NS_MAIN );

		// Fetch it again and check whether the changes were saved
		$updatedZObject = $this->zobjectStore->fetchZObjectByTitle( $title );
		$updatedRevision = $revisionStore->getKnownLatestRevision( $title )->getId();
		$this->assertTrue( $updatedZObject instanceof ZObjectContent );
		$this->assertEquals( $updatedZObject->getText(), $zobjectNewText );
		$this->assertNotEquals( $updatedRevision, $initialRevision );

		$refetchedZObject = $this->zobjectStore->fetchZObjectByTitle( $title, $initialRevision );
		$this->assertEquals( $zobject->getText(), $refetchedZObject->getText() );
	}

	public function testUpdateZObject_editConflict() {
		$sysopUser = $this->getTestSysop()->getUser();
		$this->insertZids( [ 'Z6' ] );

		$zid = $this->zobjectStore->getNextAvailableZid();
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		// Create the ZObject, and keep its first revision
		$this->zobjectStore->createNewZObject( RequestContext::getMain(), $input, 'Create summary', $sysopUser );
		$title = Title::newFromText( $zid, NS_MAIN );
		$initialText = $this->zobjectStore->fetchZObjectByTitle( $title )->getText();
		$revisionStore = $this->getServiceContainer()->getRevisionStore();
		$initialRevision = $revisionStore->getKnownLatestRevision( $title )->getId();

		// An edit based on the latest revision succeeds
		$secondText = str_replace( "hello", "bye", $initialText );
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(), $zid, $secondText, 'Second summary', $sysopUser, EDIT_UPDATE, $initialRevision
		);
		$this->assertTrue( $status->isOK() );

		// An edit based on the outdated first revision fails, and does not revert the second edit
		$staleText = str_replace( "hello", "stale", $initialText );
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(), $zid, $staleText, 'Stale summary', $sysopUser, EDIT_UPDATE, $initialRevision
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, $status->getErrors() );
		$this->assertStringContainsString(
			wfMessage( 'wikilambda-edit-conflict-error-message' )->text(),
			(string)$status->getErrors()
		);

		// HACK (T343717): Re-get the Title so it's not cached on what the latest revision is
		$title = Title::newFromText( $zid, NS_MAIN );
		$this->assertEquals( $secondText, $this->zobjectStore->fetchZObjectByTitle( $title )->getText() );
	}

	/**
	 * Creates a function with one String input and a String output.
	 *
	 * @param User $user
	 * @param string[] $testers The connected testers
	 * @param string[] $implementations The connected implementations
	 * @return string The ZID of the new function
	 */
	private function createFunction( User $user, array $testers, array $implementations ): string {
		$this->insertZids( [ 'Z6', 'Z8', 'Z14', 'Z17', 'Z20', 'Z40' ] );
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": { "Z1K1": "Z8",'
			. '"Z8K1": [ "Z17", { "Z1K1": "Z17", "Z17K1": "Z6", "Z17K2": "Z0K1",'
			. ' "Z17K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } } ],'
			. '"Z8K2": "Z6",'
			. '"Z8K3": ' . json_encode( [ 'Z20', ...$testers ] ) . ','
			. '"Z8K4": ' . json_encode( [ 'Z14', ...$implementations ] ) . ','
			. '"Z8K5": "Z0" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$page = $this->zobjectStore->createNewZObject( RequestContext::getMain(), $input, 'Create function', $user );
		$this->assertTrue( $page->isOK() );
		return $page->getTitle()->getBaseText();
	}

	/**
	 * @param string $zid
	 * @return stdClass The latest revision of the object, decoded from JSON
	 */
	private function fetchObject( string $zid ): stdClass {
		// HACK (T343717): Re-get the Title so it's not cached on what the latest revision is
		$title = Title::newFromText( $zid, NS_MAIN );
		return json_decode( $this->zobjectStore->fetchZObjectByTitle( $title )->getText() );
	}

	public static function provideUpdateZObject_functionSignature() {
		$changeKey = static function ( stdClass $input ) {
			$input->Z17K2 = str_replace( 'K1', 'K2', $input->Z17K2 );
		};
		return [
			'change the output type' => [
				static function ( stdClass $function ) {
					$function->Z8K2 = 'Z40';
				},
				true
			],
			'change the type of an input' => [
				static function ( stdClass $function ) {
					$function->Z8K1[1]->Z17K1 = 'Z40';
				},
				true
			],
			'add an input' => [
				static function ( stdClass $function ) use ( $changeKey ) {
					$input = clone $function->Z8K1[1];
					$changeKey( $input );
					$function->Z8K1[] = $input;
				},
				true
			],
			'remove the input' => [
				static function ( stdClass $function ) {
					array_pop( $function->Z8K1 );
				},
				true
			],
			'change the key of an input' => [
				static function ( stdClass $function ) use ( $changeKey ) {
					$changeKey( $function->Z8K1[1] );
				},
				true
			],
			'add a label to an input' => [
				static function ( stdClass $function ) {
					$function->Z8K1[1]->Z17K3->Z12K1[] = (object)[
						'Z1K1' => 'Z11',
						'Z11K1' => 'Z1002',
						'Z11K2' => 'Text'
					];
				},
				false
			],
			'write the same output type in normal form' => [
				static function ( stdClass $function ) {
					$function->Z8K2 = (object)[ 'Z1K1' => 'Z9', 'Z9K1' => 'Z6' ];
				},
				false
			],
		];
	}

	/**
	 * @dataProvider provideUpdateZObject_functionSignature
	 */
	public function testUpdateZObject_functionSignature( callable $edit, bool $expectDisconnected ) {
		$this->registerLangs( [ 'en' ] );
		$maintainer = $this->getTestUser( [ 'functioneer', 'functionmaintainer' ] )->getUser();
		$zid = $this->createFunction( $maintainer, [ 'Z10022' ], [ 'Z10021' ] );

		$object = $this->fetchObject( $zid );
		$edit( $object->Z2K2 );
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(), $zid, json_encode( $object ), 'Edit summary', $maintainer
		);
		$this->assertTrue( $status->isOK() );

		$saved = $this->fetchObject( $zid )->Z2K2;
		$this->assertSame( $expectDisconnected ? [ 'Z20' ] : [ 'Z20', 'Z10022' ], $saved->Z8K3 );
		$this->assertSame( $expectDisconnected ? [ 'Z14' ] : [ 'Z14', 'Z10021' ], $saved->Z8K4 );
	}

	public function testUpdateZObject_functionSignatureNeedsDisconnectRights() {
		// The function has no implementations, thus any user can change its signature.
		// But the change disconnects its tester, which needs the right to disconnect testers.
		$user = $this->getTestUser()->getUser();
		$functioneer = $this->getTestUser( [ 'functioneer' ] )->getUser();
		$zid = $this->createFunction( $functioneer, [ 'Z10022' ], [] );

		$object = $this->fetchObject( $zid );
		$object->Z2K2->Z8K2 = 'Z40';
		$data = json_encode( $object );

		$status = $this->zobjectStore->updateZObject( RequestContext::getMain(), $zid, $data, 'Edit', $user );
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
		$this->assertSame( [ 'Z20', 'Z10022' ], $this->fetchObject( $zid )->Z2K2->Z8K3 );

		$status = $this->zobjectStore->updateZObject( RequestContext::getMain(), $zid, $data, 'Edit', $functioneer );
		$this->assertTrue( $status->isOK() );
		$this->assertSame( [ 'Z20' ], $this->fetchObject( $zid )->Z2K2->Z8K3 );
	}

	public function testUpdateZObject_nonTitle() {
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			'',
			'',
			'Update summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_INVALID_TITLE, $status->getErrors() );
	}

	public function testUpdateZObject_nonContent() {
		$zid = $this->zobjectStore->getNextAvailableZid();
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			$zid,
			'',
			'Update summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_INVALID_JSON, $status->getErrors() );
	}

	public function testUpdateZObject_badContent() {
		// TODO (T375065): This issue is only detectable with structural validatioon
		$this->markTestSkipped( 'Only detectable with structural validation' );
		$zid = $this->zobjectStore->getNextAvailableZid();
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			$zid,
			'{"Z1K1":"Z6"}',
			'Update summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_SCHEMA_TYPE_MISMATCH, $status->getErrors() );
	}

	public function testUpdateZObject_badZ2K2() {
		// TODO (T375065): This issue is only detectable with structural validatioon
		$this->markTestSkipped( 'Only detectable with structural validation' );
		$zid = $this->zobjectStore->getNextAvailableZid();
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $zid . '" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			$zid,
			$input,
			'Update summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_UNMATCHING_ZID, $status->getErrors() );
	}

	public function testUpdateZObject_badLabelLength() {
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11", { "Z1K1":"Z11","Z11K1":"Z1002","Z11K2":"The quick brown fox'
			. ' jumps over the lazy dog while the sun sets behind the mountains and the sky turns shades of orange,'
			. ' and pink painting a picturesque scene that makes everyone pause and appreciate the beauty of nature,'
			. ' feeling a sense of calm and serenity in the midst of a hectic day. Meanwhile, an inspired writer'
			. ' practices his craft by exploring a library of functions and give them the longest titles that nobody'
			. ' has ever dared to imagine. His intentions are pure; he believes functions are poetry, the most'
			. ' valuable jewels of language." } ] },'
			. '"Z2K4": {"Z1K1": "Z32", "Z32K1": [ "Z31" ] },'
			. '"Z2K5": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Create summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, $status->getErrors() );
		$this->assertStringContainsString( "Name in English", $status->getErrors() );
	}

	public function testUpdateZObject_badDescriptionLength() {
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] },'
			. '"Z2K4": {"Z1K1": "Z32", "Z32K1": [ "Z31" ] },'
			. '"Z2K5": {"Z1K1": "Z12", "Z12K1": [ "Z11", { "Z1K1":"Z11","Z11K1":"Z1002","Z11K2":"The quick brown fox'
			. ' jumps over the lazy dog while the sun sets behind the mountains and the sky turns shades of orange,'
			. ' and pink painting a picturesque scene that makes everyone pause and appreciate the beauty of nature,'
			. ' feeling a sense of calm and serenity in the midst of a hectic day. Meanwhile, an inspired writer'
			. ' practices his craft by exploring a library of functions and give them the longest titles that nobody'
			. ' has ever dared to imagine. His intentions are pure; he believes functions are poetry, the most'
			. ' valuable jewels of language." } ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Create summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, $status->getErrors() );
		$this->assertStringContainsString( "Description in English", $status->getErrors() );
	}

	public function testUpdateZObject_emptyLabel() {
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11", { "Z1K1":"Z11","Z11K1":"Z1002","Z11K2":"" } ] },'
			. '"Z2K4": {"Z1K1": "Z32", "Z32K1": [ "Z31" ] },'
			. '"Z2K5": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Create summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, $status->getErrors() );
		$this->assertStringContainsString( "Name in English must not be empty", $status->getErrors() );
	}

	public function testUpdateZObject_emptyDescription() {
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] },'
			. '"Z2K4": {"Z1K1": "Z32", "Z32K1": [ "Z31" ] },'
			. '"Z2K5": {"Z1K1": "Z12", "Z12K1": [ "Z11", { "Z1K1":"Z11","Z11K1":"Z1002","Z11K2":"" } ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Create summary',
			$this->getTestSysop()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_UNKNOWN, $status->getErrors() );
		$this->assertStringContainsString( "Description in English must not be empty", $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_loggedOut() {
		$loggedOutUser = $this->getServiceContainer()->getUserFactory()->newAnonymous( '127.0.0.1' );

		$zid = $this->zobjectStore->getNextAvailableZid();
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $zid . '" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			$zid,
			$input,
			'Update summary',
			$loggedOutUser,
			EDIT_NEW
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_basicUserMakingPreDefined() {
		$zid = 'Z400';
		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $zid . '" },'
			. '"Z2K2": "hello",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->updateZObject(
			RequestContext::getMain(),
			$zid,
			$input,
			'Update summary',
			$this->getTestUser()->getUser(),
			EDIT_NEW
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_unauthedUserMakingType() {
		// For the purpose of this test, deny logged-in users the ability to create a Z4/Type
		$this->setGroupPermissions( 'user', 'wikilambda-create-type', false );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": {'
				. ' "Z1K1": "Z4",'
				. ' "Z4K1": "Z0",'
				. ' "Z4K2": [ "Z3", {'
					. ' "Z1K1": "Z3",'
					. ' "Z3K1": "Z6",'
					. ' "Z3K2": "Z0K1",'
					. ' "Z3K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } '
				. '} ],'
				. ' "Z4K3": "Z101" },'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Creation summary',
			$this->getTestUser()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_unauthedUserMakingFunction() {
		// For the purpose of this test, deny logged-in users the ability to create a Z8/Function
		$this->setGroupPermissions( 'user', 'wikilambda-create-function', false );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": {'
				. ' "Z1K1": "Z8",'
				. ' "Z8K1": ["Z17"],'
				. ' "Z8K2": "Z1",'
				. ' "Z8K3": ["Z20"],'
				. ' "Z8K4": ["Z14"],'
				. ' "Z8K5": "Z101"'
				. '},'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Creation summary',
			$this->getTestUser()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_unauthedUserMakingImplementation() {
		// For the purpose of this test, deny logged-in users the ability to create a Z14/Implementation
		$this->setGroupPermissions( 'user', 'wikilambda-create-implementation', false );

		// Implementation isn't a guaranteed type by our testing system, so inject it just for this test.
		$this->insertZids( [ 'Z14' ] );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": {'
				. ' "Z1K1": "Z14",'
				. ' "Z14K1": "Z1",'
				. ' "Z14K4": "Z0"'
				. '},'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Creation summary',
			$this->getTestUser()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_unauthedUserMakingTester() {
		// For the purpose of this test, deny logged-in users the ability to create a Z20/Tester
		$this->setGroupPermissions( 'user', 'wikilambda-create-tester', false );

		// Tester isn't a guaranteed type by our testing system, so inject it just for this test.
		$this->insertZids( [ 'Z20' ] );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": {'
				. ' "Z1K1": "Z20",'
				. ' "Z20K1": "Z1",'
				. ' "Z20K2": "Z0",'
				. ' "Z20K3": "Z0"'
				. '},'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Creation summary',
			$this->getTestUser()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_unauthedUserMakingLanguage() {
		// Language isn't a guaranteed type by our testing system, so inject it just for this test.
		$this->insertZids( [ 'Z60' ] );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": {'
				. ' "Z1K1": "Z60",'
				. ' "Z60K1": "qqq",'
				. ' "Z60K2": [ "Z6" ]'
				. '},'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Creation summary',
			$this->getTestUser()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testUpdateZObject_editProhibited_unauthedUserMakingProgramming() {
		// Programming language isn't a guaranteed type by our testing system, so inject it just for this test.
		$this->insertZids( [ 'Z61' ] );

		$input = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": {'
				. ' "Z1K1": "Z61",'
				. ' "Z61K1": "test-programming-language"'
				. '},'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$status = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(),
			$input,
			'Creation summary',
			$this->getTestUser()->getUser()
		);
		$this->assertFalse( $status->isOK() );
		$this->assertStringContainsString( ZErrorTypeRegistry::Z_ERROR_USER_CANNOT_EDIT, $status->getErrors() );
	}

	public function testInsertZObjectLabels() {
		$labels = [
			self::ZLANG['en'] => 'label',
			self::ZLANG['es'] => 'etiqueta',
			self::ZLANG['fr'] => 'marque'
		];

		$this->zobjectStore->insertZObjectLabels( 'Z222', 'Z4', $labels );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			 ->select( [ 'wlzl_language', 'wlzl_label' ] )
			 ->from( 'wikilambda_zobject_labels' )
			 ->where( [
				 'wlzl_zobject_zid' => 'Z222',
				 'wlzl_type' => 'Z4'
			 ] )
			 ->fetchResultSet();
		$this->assertEquals( 3, $res->numRows() );

		$conflicts = $this->zobjectStore->findZObjectLabelConflicts( 'Z333', 'Z4', $labels );
		$this->assertCount( 3, $conflicts );
	}

	public function testFindZObjectLabelConflicts() {
		$labels = [
			self::ZLANG['en'] => 'label',
			self::ZLANG['es'] => 'etiqueta',
			self::ZLANG['fr'] => 'marque'
		];

		$this->zobjectStore->insertZObjectLabels( 'Z222', 'Z4', $labels );

		$conflicts = $this->zobjectStore->findZObjectLabelConflicts( 'Z333', 'Z4', $labels );
		$this->assertCount( 3, $conflicts );

		$conflicts = $this->zobjectStore->findZObjectLabelConflicts( 'Z333', 'Z4', [ self::ZLANG['de'] => 'label' ] );
		$this->assertCount( 0, $conflicts );
	}

	public function testInsertZObjectLabelConflicts() {
		$conflicts = [
			self::ZLANG['en'] => 'Z222',
			self::ZLANG['es'] => 'Z222',
			self::ZLANG['fr'] => 'Z222'
		];

		$this->zobjectStore->insertZObjectLabelConflicts( 'Z333', $conflicts );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			 ->select( [ 'wlzlc_language' ] )
			 ->from( 'wikilambda_zobject_label_conflicts' )
			 ->where( [
				 'wlzlc_existing_zid' => 'Z222',
				 'wlzlc_conflicting_zid' => 'Z333',
			 ] )
			 ->fetchResultSet();
		$this->assertEquals( 3, $res->numRows() );
	}

	public function testDeleteZObjectLabelsByZid() {
		$labels = [
			self::ZLANG['en'] => 'label',
			self::ZLANG['es'] => 'etiqueta',
			self::ZLANG['fr'] => 'marque'
		];

		$this->zobjectStore->insertZObjectLabels( 'Z222', 'Z4', $labels );

		$this->zobjectStore->deleteZObjectLabelsByZid( 'Z222' );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			 ->select( [ 'wlzl_language', 'wlzl_label' ] )
			 ->from( 'wikilambda_zobject_labels' )
			 ->where( [
				 'wlzl_zobject_zid' => 'Z222',
				 'wlzl_type' => 'Z4'
			 ] )
			 ->fetchResultSet();
		$this->assertSame( 0, $res->numRows() );
	}

	public function testDeleteZObjectLabelConflictsByZid() {
		$this->zobjectStore->insertZObjectLabelConflicts( 'Z222', [ self::ZLANG['en'] => 'Z333' ] );
		$this->zobjectStore->insertZObjectLabelConflicts( 'Z333', [ self::ZLANG['es'] => 'Z444' ] );

		$this->zobjectStore->deleteZObjectLabelConflictsByZid( 'Z333' );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			 ->select( [ 'wlzlc_language' ] )
			 ->from( 'wikilambda_zobject_label_conflicts' )
			 ->where( $dbr->orExpr( [
				 'wlzlc_existing_zid' => 'Z333',
				 'wlzlc_conflicting_zid' => 'Z333',
			 ] ) )
			 ->fetchResultSet();
		$this->assertSame( 0, $res->numRows() );
	}

	/**
	 * Fetch label rows for a ZID indexed by (language, label_primary, label) so
	 * tests can assert which rows kept their wlzl_id across a synchronise call.
	 */
	private function fetchLabelRowIdsByContent( string $zid ): array {
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_id', 'wlzl_language', 'wlzl_label', 'wlzl_label_primary' ] )
			->from( 'wikilambda_zobject_labels' )
			->where( [ 'wlzl_zobject_zid' => $zid ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$byContent = [];
		foreach ( $res as $row ) {
			$key = $row->wlzl_language . '|' . $row->wlzl_label_primary . '|' . $row->wlzl_label;
			$byContent[$key] = (int)$row->wlzl_id;
		}
		return $byContent;
	}

	public function testSynchroniseZObjectLabels_noopPreservesIds() {
		$labels = [
			self::ZLANG['en'] => 'label',
			self::ZLANG['es'] => 'etiqueta',
			self::ZLANG['fr'] => 'marque'
		];
		$aliases = [
			self::ZLANG['en'] => [ 'tag', 'name' ],
			self::ZLANG['de'] => [ 'Marke' ],
		];

		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', $labels, $aliases );
		$idsBefore = $this->fetchLabelRowIdsByContent( 'Z222' );
		$this->assertCount( 6, $idsBefore );

		// Identical sync — every wlzl_id must survive.
		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', $labels, $aliases );
		$idsAfter = $this->fetchLabelRowIdsByContent( 'Z222' );
		$this->assertSame( $idsBefore, $idsAfter );
	}

	public function testSynchroniseZObjectLabels_changeOneLabelOnly() {
		$labels = [
			self::ZLANG['en'] => 'label',
			self::ZLANG['es'] => 'etiqueta',
			self::ZLANG['fr'] => 'marque'
		];

		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', $labels, [] );
		$idsBefore = $this->fetchLabelRowIdsByContent( 'Z222' );

		// Change just the French label; English and Spanish rows must keep their wlzl_id.
		$labels[ self::ZLANG['fr'] ] = 'étiquette';
		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', $labels, [] );
		$idsAfter = $this->fetchLabelRowIdsByContent( 'Z222' );

		$this->assertCount( 3, $idsAfter );
		$this->assertSame(
			$idsBefore[ self::ZLANG['en'] . '|1|label' ],
			$idsAfter[ self::ZLANG['en'] . '|1|label' ]
		);
		$this->assertSame(
			$idsBefore[ self::ZLANG['es'] . '|1|etiqueta' ],
			$idsAfter[ self::ZLANG['es'] . '|1|etiqueta' ]
		);
		// The old French row is gone and a new one exists; their ids differ.
		$this->assertArrayHasKey( self::ZLANG['fr'] . '|1|étiquette', $idsAfter );
		$this->assertArrayNotHasKey( self::ZLANG['fr'] . '|1|marque', $idsAfter );
	}

	public function testSynchroniseZObjectLabels_addAndRemove() {
		$this->zobjectStore->synchroniseZObjectLabels(
			'Z222', 'Z4',
			[ self::ZLANG['en'] => 'one', self::ZLANG['es'] => 'two' ],
			[]
		);
		$idsBefore = $this->fetchLabelRowIdsByContent( 'Z222' );

		// Drop 'es', add 'fr'; 'en' should keep its wlzl_id.
		$this->zobjectStore->synchroniseZObjectLabels(
			'Z222', 'Z4',
			[ self::ZLANG['en'] => 'one', self::ZLANG['fr'] => 'three' ],
			[]
		);
		$idsAfter = $this->fetchLabelRowIdsByContent( 'Z222' );

		$this->assertCount( 2, $idsAfter );
		$this->assertSame(
			$idsBefore[ self::ZLANG['en'] . '|1|one' ],
			$idsAfter[ self::ZLANG['en'] . '|1|one' ]
		);
		$this->assertArrayNotHasKey( self::ZLANG['es'] . '|1|two', $idsAfter );
		$this->assertArrayHasKey( self::ZLANG['fr'] . '|1|three', $idsAfter );
	}

	public function testSynchroniseZObjectLabels_aliasesPreserveIdsOnNoop() {
		$labels = [ self::ZLANG['en'] => 'label' ];
		$aliases = [
			self::ZLANG['en'] => [ 'alpha', 'beta', 'gamma' ],
		];

		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', $labels, $aliases );
		$idsBefore = $this->fetchLabelRowIdsByContent( 'Z222' );
		$this->assertCount( 4, $idsBefore );

		// Same primary label, drop one alias, keep the others — only the dropped one churns.
		$this->zobjectStore->synchroniseZObjectLabels(
			'Z222', 'Z4', $labels,
			[ self::ZLANG['en'] => [ 'alpha', 'gamma' ] ]
		);
		$idsAfter = $this->fetchLabelRowIdsByContent( 'Z222' );
		$this->assertCount( 3, $idsAfter );
		$this->assertSame(
			$idsBefore[ self::ZLANG['en'] . '|1|label' ],
			$idsAfter[ self::ZLANG['en'] . '|1|label' ]
		);
		$this->assertSame(
			$idsBefore[ self::ZLANG['en'] . '|0|alpha' ],
			$idsAfter[ self::ZLANG['en'] . '|0|alpha' ]
		);
		$this->assertSame(
			$idsBefore[ self::ZLANG['en'] . '|0|gamma' ],
			$idsAfter[ self::ZLANG['en'] . '|0|gamma' ]
		);
		$this->assertArrayNotHasKey( self::ZLANG['en'] . '|0|beta', $idsAfter );
	}

	public function testSynchroniseZObjectLabels_emptyToEmptyDoesNothing() {
		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', [], [] );
		$this->assertSame( [], $this->fetchLabelRowIdsByContent( 'Z222' ) );
	}

	public function testSynchroniseZObjectLabels_clearsAllWhenDesiredEmpty() {
		$this->zobjectStore->synchroniseZObjectLabels(
			'Z222', 'Z4', [ self::ZLANG['en'] => 'label' ], []
		);
		$this->assertCount( 1, $this->fetchLabelRowIdsByContent( 'Z222' ) );

		$this->zobjectStore->synchroniseZObjectLabels( 'Z222', 'Z4', [], [] );
		$this->assertSame( [], $this->fetchLabelRowIdsByContent( 'Z222' ) );
	}

	public function testSynchroniseZObjectLabelConflicts_noopPreservesIds() {
		$conflicts = [
			self::ZLANG['en'] => 'Z222',
			self::ZLANG['es'] => 'Z222',
		];
		$this->zobjectStore->synchroniseZObjectLabelConflicts( 'Z333', $conflicts );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$readIds = static function () use ( $dbr ) {
			$res = $dbr->newSelectQueryBuilder()
				->select( [ 'wlzlc_id', 'wlzlc_language' ] )
				->from( 'wikilambda_zobject_label_conflicts' )
				->where( [ 'wlzlc_conflicting_zid' => 'Z333' ] )
				->fetchResultSet();
			$ids = [];
			foreach ( $res as $row ) {
				$ids[ $row->wlzlc_language ] = (int)$row->wlzlc_id;
			}
			return $ids;
		};

		$idsBefore = $readIds();
		$this->assertCount( 2, $idsBefore );

		// Identical sync — wlzlc_id values must survive.
		$this->zobjectStore->synchroniseZObjectLabelConflicts( 'Z333', $conflicts );
		$this->assertSame( $idsBefore, $readIds() );
	}

	public function testSynchroniseZObjectLabelConflicts_replaceOne() {
		$this->zobjectStore->synchroniseZObjectLabelConflicts( 'Z333', [
			self::ZLANG['en'] => 'Z222',
			self::ZLANG['es'] => 'Z222',
		] );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$readIds = static function () use ( $dbr ) {
			$res = $dbr->newSelectQueryBuilder()
				->select( [ 'wlzlc_id', 'wlzlc_language', 'wlzlc_existing_zid' ] )
				->from( 'wikilambda_zobject_label_conflicts' )
				->where( [ 'wlzlc_conflicting_zid' => 'Z333' ] )
				->fetchResultSet();
			$ids = [];
			foreach ( $res as $row ) {
				$ids[ $row->wlzlc_language . '|' . $row->wlzlc_existing_zid ] = (int)$row->wlzlc_id;
			}
			return $ids;
		};
		$idsBefore = $readIds();

		// Drop the 'es' conflict, add a 'fr' conflict; 'en' row must keep its id.
		$this->zobjectStore->synchroniseZObjectLabelConflicts( 'Z333', [
			self::ZLANG['en'] => 'Z222',
			self::ZLANG['fr'] => 'Z444',
		] );
		$idsAfter = $readIds();

		$this->assertCount( 2, $idsAfter );
		$this->assertSame(
			$idsBefore[ self::ZLANG['en'] . '|Z222' ],
			$idsAfter[ self::ZLANG['en'] . '|Z222' ]
		);
		$this->assertArrayHasKey( self::ZLANG['fr'] . '|Z444', $idsAfter );
		$this->assertArrayNotHasKey( self::ZLANG['es'] . '|Z222', $idsAfter );
	}

	public function testFetchZidsOfType() {
		$this->zobjectStore->insertZObjectLabels(
			'Z444', 'Z7', [ self::ZLANG['en'] => 'label for Z7' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z445', 'Z7', [ self::ZLANG['en'] => 'other label for Z7' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z446', 'Z7', [ self::ZLANG['en'] => 'one more label for Z7' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z447', 'Z8', [ self::ZLANG['en'] => 'label for Z8' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z449', 'Z9', [ self::ZLANG['en'] => 'label for Z9' ]
		);

		$zids = $this->zobjectStore->fetchZidsOfType( 'Z7' );
		sort( $zids );

		$this->assertSame( [ 'Z444', 'Z445', 'Z446' ], $zids );
		$this->assertSame( [ 'Z447' ], $this->zobjectStore->fetchZidsOfType( 'Z8' ) );
		$this->assertSame( [], $this->zobjectStore->fetchZidsOfType( 'Z888' ) );
	}

	public function testFetchNlgFunctionZids() {
		$this->zobjectStore->insertZObjectLabels(
			'Z10001', 'Z81', [ self::ZLANG['en'] => 'first NLG Function' ]
		);
		$this->assertSame( [ 'Z10001' ], $this->zobjectStore->fetchNlgFunctionZids() );

		$this->zobjectStore->insertZObjectLabels(
			'Z10002', 'Z81', [ self::ZLANG['en'] => 'second NLG Function' ]
		);
		$this->assertSame(
			[ 'Z10001' ], $this->zobjectStore->fetchNlgFunctionZids(),
			'The list comes from the cache'
		);

		$this->zobjectStore->refreshNlgFunctionZids();
		$this->assertSame( [ 'Z10001', 'Z10002' ], $this->zobjectStore->fetchNlgFunctionZids() );
	}

	public function testSearchZObjectLabels_exactMatch() {
		$this->zobjectStore->insertZObjectLabels(
			'Z450', 'Z7', [ self::ZLANG['en'] => 'example' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z451', 'Z7', [ self::ZLANG['en'] => 'Example label' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z452', 'Z7', [ self::ZLANG['en'] => 'Some more examples' ]
		);

		$res = $this->zobjectStore->searchZObjectLabels(
			'Example', true, [ self::ZLANG['en'] ], [], [], null, 5000
		);
		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 1, $res->numRows() );

		$res = $this->zobjectStore->searchZObjectLabels(
			'Example', false, [ self::ZLANG['en'] ], [], [], null, 5000
		);
		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 3, $res->numRows() );
	}

	public function testSearchZObjectLabels_type() {
		$this->zobjectStore->insertZObjectLabels(
			'Z453', 'Z7', [ self::ZLANG['en'] => 'example' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z454', 'Z7', [ self::ZLANG['en'] => 'Example label' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z455', 'Z6', [ self::ZLANG['en'] => 'Some more examples' ]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z455', 'Z8', [ self::ZLANG['en'] => 'Some more examples 2' ], 'Z6'
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z455', 'Z8', [ self::ZLANG['en'] => 'Some more examples 3' ], 'Z4'
		);

		$res = $this->zobjectStore->searchZObjectLabels(
			'example', false, [ self::ZLANG['en'] ], [ 'Z7' ], [], null, 5000
		);
		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 2, $res->numRows() );

		$res = $this->zobjectStore->searchZObjectLabels(
			'example', false, [ self::ZLANG['en'] ], [ 'Z6' ], [], null, 5000
		);
		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 1, $res->numRows() );

		$res = $this->zobjectStore->searchZObjectLabels(
			'example', false, [ self::ZLANG['en'] ], [], [ 'Z6' ], null, 5000
		);
		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 1, $res->numRows() );
	}

	public function testSearchZObjectLabels_compoundReturnType() {
		// Insert functions with return type Z881(Z1)
		$this->insertZids( [ 'Z8', 'Z14', 'Z17', 'Z873', 'Z812' ] );
		// Insert a function/Z8 with a return type Z881
		$this->zobjectStore->insertZObjectLabels(
			'Z873', 'Z8', [ self::ZLANG['en'] => 'map function' ], 'Z881'
		);
		// Insert a function/Z8 with a return type Z881
		$this->zobjectStore->insertZObjectLabels(
			'Z812', 'Z8', [ self::ZLANG['en'] => 'list without first element' ], 'Z881'
		);

		// Search for return_type=Z881 (should match Z881(Z1))
		$res = $this->zobjectStore->searchZObjectLabels(
			'',
			false,
			[ self::ZLANG['en'] ],
			[ 'Z8' ],
			[ 'Z881' ],
			null,
			10
		);
		$this->assertInstanceOf( IResultWrapper::class, $res );
		$foundZids = [];
		foreach ( $res as $row ) {
			$foundZids[] = $row->wlzl_zobject_zid;
		}
		$this->assertContains( 'Z873', $foundZids );
		$this->assertContains( 'Z812', $foundZids );
	}

	public function testSearchZObjectLabels_languages() {
		$this->zobjectStore->insertZObjectLabels( 'Z456', 'Z6', [ self::ZLANG['en'] => 'txt' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z457', 'Z6', [ self::ZLANG['es'] => 'txt' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z458', 'Z6', [ self::ZLANG['fr'] => 'txt' ] );

		$res = $this->zobjectStore->searchZObjectLabels(
			'txt', false, [ self::ZLANG['en'], self::ZLANG['fr'] ], [], [], null, 5000
		);

		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 2, $res->numRows() );
		$this->assertSame( self::ZLANG['en'], $res->fetchRow()[ 'wlzl_language' ] );
		$this->assertSame( self::ZLANG['fr'], $res->fetchRow()[ 'wlzl_language' ] );
	}

	public function testSearchZObjectLabels_pagination() {
		$this->zobjectStore->insertZObjectLabels( 'Z459', 'Z6', [ self::ZLANG['en'] => 'label one' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z460', 'Z6', [ self::ZLANG['en'] => 'label two' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z461', 'Z6', [ self::ZLANG['en'] => 'label three' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z462', 'Z6', [ self::ZLANG['en'] => 'label four' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z463', 'Z6', [ self::ZLANG['en'] => 'label five' ] );

		// First page
		$res = $this->zobjectStore->searchZObjectLabels(
			'label',
			false,
			[ self::ZLANG['en'] ],
			[],
			[],
			null,
			2
		);

		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 2, $res->numRows() );
		$first = $res->fetchRow();
		$second = $res->fetchRow();
		$this->assertSame( 'label one', $first[ 'wlzl_label' ] );
		$this->assertSame( 'label two', $second[ 'wlzl_label' ] );

		$continue = strval( $second[ 'wlzl_id' ] + 1 );

		// Second page
		$res = $this->zobjectStore->searchZObjectLabels(
			'label',
			false,
			[ self::ZLANG['en'] ],
			[],
			[],
			$continue,
			2
		);

		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 2, $res->numRows() );
		$first = $res->fetchRow();
		$second = $res->fetchRow();
		$this->assertSame( 'label three', $first[ 'wlzl_label' ] );
		$this->assertSame( 'label four', $second[ 'wlzl_label' ] );

		$continue = strval( $second[ 'wlzl_id' ] + 1 );

		// Third page
		$res = $this->zobjectStore->searchZObjectLabels(
			'label',
			false,
			[ self::ZLANG['en'] ],
			[],
			[],
			$continue,
			2
		);

		$this->assertInstanceOf( IResultWrapper::class, $res );
		$this->assertSame( 1, $res->numRows() );
		$this->assertSame( 'label five', $res->fetchRow()[ 'wlzl_label' ] );
	}

	public function testFetchZObjectLabel() {
		$this->zobjectStore->insertZObjectLabels(
			'Z464',
			'Z6',
			[
				self::ZLANG['en'] => 'txt-en',
				self::ZLANG['es'] => 'txt-es',
				self::ZLANG['fr'] => 'txt-fr'
			]
		);

		// Register the languages we'll use
		$this->registerLangs( [ 'en', 'es', 'fr', 'de' ] );

		$this->assertSame(
			'txt-en',
			$this->zobjectStore->fetchZObjectLabel( 'Z464', 'en' ),
			'Basic fetch works'
		);

		$this->assertSame(
			'txt-fr',
			$this->zobjectStore->fetchZObjectLabel( 'Z464', 'fr' ),
			'Fetch from language with defined label works'
		);

		$this->assertSame(
			'txt-es',
			$this->zobjectStore->fetchZObjectLabel( 'Z464', 'es' ),
			'Fetch from another language with defined label works'
		);

		$this->assertSame(
			'txt-en',
			$this->zobjectStore->fetchZObjectLabel( 'Z464', 'de' ),
			'Fallback from language with no defined label works'
		);

		$this->assertSame(
			null,
			$this->zobjectStore->fetchZObjectLabel( 'Z464', 'de', false ),
			'Fallback from language with no defined label works when rejecting fallbacks'
		);
	}

	public function testFetchZObjectLabels() {
		$this->zobjectStore->insertZObjectLabels(
			'Z464',
			'Z6',
			[
				self::ZLANG['en'] => 'txt-en',
				self::ZLANG['es'] => 'txt-es'
			]
		);
		$this->zobjectStore->insertZObjectLabels(
			'Z465',
			'Z6',
			[
				self::ZLANG['en'] => 'other-en'
			]
		);

		$this->registerLangs( [ 'en', 'es', 'de' ] );

		$this->assertSame(
			[
				'Z464' => 'txt-es',
				'Z465' => 'other-en',
				'Z999' => null
			],
			$this->zobjectStore->fetchZObjectLabels( [ 'Z464', 'Z465', 'Z999' ], 'es' ),
			'Batch label fetch should honor fallback order and preserve nulls for missing labels'
		);

		$this->assertSame(
			[
				'Z464' => null,
				'Z465' => null
			],
			$this->zobjectStore->fetchZObjectLabels( [ 'Z464', 'Z465' ], 'de', false ),
			'Batch label fetch should return null without fallback for languages without labels'
		);
	}

	public function testInsertZFunctionReference() {
		$this->zobjectStore->insertZFunctionReference( 'Z10030', 'Z10029', 'Z14' );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			 ->select( [ 'wlzf_ref_zid' ] )
			 ->from( 'wikilambda_zobject_function_join' )
			 ->where( [
				 'wlzf_zfunction_zid' => 'Z10029',
				 'wlzf_type' => 'Z14'
			 ] )
			 ->caller( __METHOD__ )
			 ->fetchResultSet();

		$this->assertSame( 1, $res->numRows() );
	}

	public function testFindFirstZImplementationFunction() {
		$this->zobjectStore->insertZFunctionReference( 'Z10030', 'Z10029', 'Z14' );

		$zid = $this->zobjectStore->findFirstZImplementationFunction();

		$this->assertEquals( 'Z10029', $zid );
	}

	public function testFindReferencedZObjectsByZFunctionId() {
		$this->zobjectStore->insertZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$this->zobjectStore->insertZFunctionReference( 'Z10031', 'Z10029', 'Z14' );

		$res = $this->zobjectStore->findReferencedZObjectsByZFunctionIdAsList( 'Z10029', 'Z14' );
		$this->assertCount( 2, $res );

		// On postgres the result may not in order
		sort( $res );

		$this->assertEquals( [ 'Z10030', 'Z10031' ], $res );
	}

	public function testDeleteZFunctionReference() {
		$this->zobjectStore->insertZFunctionReference( 'Z10030', 'Z10029', 'Z14' );

		$res = $this->zobjectStore->findReferencedZObjectsByZFunctionIdAsList( 'Z10029', 'Z14' );
		$this->assertCount( 1, $res );

		$this->zobjectStore->deleteZFunctionReference( 'Z10030' );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			 ->select( [ 'wlzf_ref_zid' ] )
			 ->from( 'wikilambda_zobject_function_join' )
			 ->where( [
				 'wlzf_zfunction_zid' => 'Z10029',
				 'wlzf_type' => 'Z14'
			 ] )
			 ->caller( __METHOD__ )
			 ->fetchResultSet();

		$this->assertSame( 0, $res->numRows() );
	}

	/**
	 * Fetch the (single) wikilambda_zobject_function_join row for a refId, or
	 * null if absent. Used by the synchronise tests to assert wlzf_id stability.
	 */
	private function fetchFunctionReferenceRow( string $refId ): ?array {
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$row = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzf_id', 'wlzf_zfunction_zid', 'wlzf_type' ] )
			->from( 'wikilambda_zobject_function_join' )
			->where( [ 'wlzf_ref_zid' => $refId ] )
			->caller( __METHOD__ )
			->fetchRow();
		if ( $row === false ) {
			return null;
		}
		return [
			'wlzf_id' => (int)$row->wlzf_id,
			'wlzf_zfunction_zid' => $row->wlzf_zfunction_zid,
			'wlzf_type' => $row->wlzf_type,
		];
	}

	public function testSynchroniseZFunctionReference_insertWhenMissing() {
		$this->assertNull( $this->fetchFunctionReferenceRow( 'Z10030' ) );

		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$row = $this->fetchFunctionReferenceRow( 'Z10030' );
		$this->assertNotNull( $row );
		$this->assertSame( 'Z10029', $row['wlzf_zfunction_zid'] );
		$this->assertSame( 'Z14', $row['wlzf_type'] );
	}

	public function testSynchroniseZFunctionReference_noopPreservesId() {
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$before = $this->fetchFunctionReferenceRow( 'Z10030' );

		// Identical reconcile — wlzf_id must survive.
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$after = $this->fetchFunctionReferenceRow( 'Z10030' );

		$this->assertSame( $before, $after );
	}

	public function testSynchroniseZFunctionReference_changeFunctionUpdatesInPlace() {
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$before = $this->fetchFunctionReferenceRow( 'Z10030' );

		// Point at a different parent function; the row must be UPDATEd, not delete-then-insert,
		// so wlzf_id stays put.
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10040', 'Z14' );
		$after = $this->fetchFunctionReferenceRow( 'Z10030' );

		$this->assertNotNull( $after );
		$this->assertSame( $before['wlzf_id'], $after['wlzf_id'] );
		$this->assertSame( 'Z10040', $after['wlzf_zfunction_zid'] );
		$this->assertSame( 'Z14', $after['wlzf_type'] );
	}

	public function testSynchroniseZFunctionReference_changeTypeUpdatesInPlace() {
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$before = $this->fetchFunctionReferenceRow( 'Z10030' );

		// Same parent function, different role (Implementation → Tester) — still an UPDATE.
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z20' );
		$after = $this->fetchFunctionReferenceRow( 'Z10030' );

		$this->assertNotNull( $after );
		$this->assertSame( $before['wlzf_id'], $after['wlzf_id'] );
		$this->assertSame( 'Z20', $after['wlzf_type'] );
	}

	public function testSynchroniseZFunctionReference_dropWhenNoLongerWanted() {
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$this->assertNotNull( $this->fetchFunctionReferenceRow( 'Z10030' ) );

		// ZObject type changed away from Impl/Tester — row should be removed.
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', null, null );
		$this->assertNull( $this->fetchFunctionReferenceRow( 'Z10030' ) );
	}

	public function testSynchroniseZFunctionReference_emptyToEmptyDoesNothing() {
		$this->assertNull( $this->fetchFunctionReferenceRow( 'Z10030' ) );
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', null, null );
		$this->assertNull( $this->fetchFunctionReferenceRow( 'Z10030' ) );
	}

	public function testSynchroniseZFunctionReference_recoversFromDuplicateRows() {
		// Manually create the broken state: two rows for the same refId.
		$this->zobjectStore->insertZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$this->zobjectStore->insertZFunctionReference( 'Z10030', 'Z10041', 'Z20' );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$count = $dbr->newSelectQueryBuilder()
			->select( '*' )
			->from( 'wikilambda_zobject_function_join' )
			->where( [ 'wlzf_ref_zid' => 'Z10030' ] )
			->fetchResultSet()->numRows();
		$this->assertSame( 2, $count );

		// Reconcile to a single desired row: defensive path deletes all and re-inserts one.
		$this->zobjectStore->synchroniseZFunctionReference( 'Z10030', 'Z10029', 'Z14' );
		$row = $this->fetchFunctionReferenceRow( 'Z10030' );
		$this->assertNotNull( $row );
		$this->assertSame( 'Z10029', $row['wlzf_zfunction_zid'] );
		$this->assertSame( 'Z14', $row['wlzf_type'] );

		$count = $dbr->newSelectQueryBuilder()
			->select( '*' )
			->from( 'wikilambda_zobject_function_join' )
			->where( [ 'wlzf_ref_zid' => 'Z10030' ] )
			->fetchResultSet()->numRows();
		$this->assertSame( 1, $count );
	}

	private function injectZ401RelatedZObjects(): void {
		// Function Z401:
		// * has 3 arguments of types Z6, Z40, Z6
		// * returns typed list of Z6
		// * has 2 connected tests
		// * has 1 connected implementation
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z40',
				'related_type' => 'Z4'
			],
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z881(Z6)',
				'related_type' => 'Z4'
			],
			// Connected tests
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K3',
				'related_zid' => 'Z10001',
				'related_type' => 'Z20'
			],
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K3',
				'related_zid' => 'Z10002',
				'related_type' => 'Z20'
			],
			// Connected implementation
			(object)[
				'zid' => 'Z401',
				'type' => 'Z8',
				'key' => 'Z8K4',
				'related_zid' => 'Z10003',
				'related_type' => 'Z14'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ402RelatedZObjects(): void {
		// Function Z402 has 3 arguments of types Z6, Z6, Z6, and returns typed list of Z6.
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z402',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			(object)[
				'zid' => 'Z402',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			(object)[
				'zid' => 'Z402',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z402',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z881(Z6)',
				'related_type' => 'Z4'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ403RelatedZObjects(): void {
		// Function Z403 has 1 argument of type Z6, and returns typed list of Z5.
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z403',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z403',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z881(Z5)',
				'related_type' => 'Z4'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ404RelatedZObjects(): void {
		// Function Z404:
		// * has 1 argument of types Z6
		// * returns Z6
		// * has 1 connected implementation
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z404',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z404',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Connected implementation
			(object)[
				'zid' => 'Z404',
				'type' => 'Z8',
				'key' => 'Z8K4',
				'related_zid' => 'Z10003',
				'related_type' => 'Z14'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ405RelatedZObjects(): void {
		// Function Z405:
		// * has 1 argument of types Z6
		// * returns HTML Fragment/Z89
		// * has 1 connected implementation
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z405',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z405',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z89',
				'related_type' => 'Z4'
			],
			// Connected implementation
			(object)[
				'zid' => 'Z405',
				'type' => 'Z8',
				'key' => 'Z8K4',
				'related_zid' => 'Z10003',
				'related_type' => 'Z14'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ406RelatedZObjects(): void {
		// Function Z406:
		// * has 1 argument of type Z6001 (Wikidata Item)
		// * returns Z6 (String)
		// * has 1 connected implementation
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z406',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6001',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z406',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Connected implementation
			(object)[
				'zid' => 'Z406',
				'type' => 'Z8',
				'key' => 'Z8K4',
				'related_zid' => 'Z10003',
				'related_type' => 'Z14'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ407RelatedZObjects(): void {
		// Function Z407:
		// * has 1 argument of type Z6005 (Wikidata Lexeme)
		// * returns Z6 (String)
		// * has 1 connected implementation
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z407',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z6005',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z407',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Connected implementation
			(object)[
				'zid' => 'Z407',
				'type' => 'Z8',
				'key' => 'Z8K4',
				'related_zid' => 'Z10003',
				'related_type' => 'Z14'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	private function injectZ408RelatedZObjects(): void {
		// Function Z408:
		// * has 1 argument of type Z60 (Natural Language)
		// * returns Z6 (String)
		// * has 1 connected implementation
		$relatedZObjects = [
			// Input types
			(object)[
				'zid' => 'Z408',
				'type' => 'Z8',
				'key' => 'Z8K1',
				'related_zid' => 'Z60',
				'related_type' => 'Z4'
			],
			// Output type
			(object)[
				'zid' => 'Z408',
				'type' => 'Z8',
				'key' => 'Z8K2',
				'related_zid' => 'Z6',
				'related_type' => 'Z4'
			],
			// Connected implementation
			(object)[
				'zid' => 'Z408',
				'type' => 'Z8',
				'key' => 'Z8K4',
				'related_zid' => 'Z10003',
				'related_type' => 'Z14'
			]
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );
	}

	public function testInsertRelatedZObjects() {
		$this->injectZ401RelatedZObjects();
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [
				'wlzo_main_zid' => 'Z401',
				'wlzo_key' => 'Z8K1'
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$this->assertSame( 3, $res->numRows() );
		$this->assertEquals( 'Z6', $res->current()->wlzo_related_zobject );
		$res->next();
		$this->assertEquals( 'Z40', $res->current()->wlzo_related_zobject );
		$res->next();
		$this->assertEquals( 'Z6', $res->current()->wlzo_related_zobject );

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [
				'wlzo_main_zid' => 'Z401',
				'wlzo_key' => 'Z8K2'
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$this->assertSame( 1, $res->numRows() );
		$this->assertEquals( 'Z881(Z6)', $res->current()->wlzo_related_zobject );

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [
				'wlzo_main_zid' => 'Z401',
				'wlzo_key' => 'Z8K3'
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$this->assertSame( 2, $res->numRows() );
		$this->assertEquals( 'Z10001', $res->current()->wlzo_related_zobject );
		$res->next();
		$this->assertEquals( 'Z10002', $res->current()->wlzo_related_zobject );

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [
				'wlzo_main_zid' => 'Z401',
				'wlzo_key' => 'Z8K4'
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$this->assertSame( 1, $res->numRows() );
		$this->assertEquals( 'Z10003', $res->current()->wlzo_related_zobject );
	}

	public function testDeleteRelatedZObjects() {
		$this->injectZ401RelatedZObjects();

		$this->zobjectStore->deleteRelatedZObjects( 'Z401', 'Z8', 'Z8K1' );
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [
				'wlzo_main_zid' => 'Z401',
				'wlzo_key' => 'Z8K1'
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$this->assertSame( 0, $res->numRows() );

		$this->zobjectStore->deleteRelatedZObjects( 'Z401', 'Z8', 'Z8K2' );
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [
				'wlzo_main_zid' => 'Z401',
				'wlzo_key' => 'Z8K2'
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$this->assertSame( 0, $res->numRows() );
	}

	/**
	 * Build the canonical Z401 desired-row set (matches injectZ401RelatedZObjects)
	 * so sync tests can pass it directly to synchroniseRelatedZObjects.
	 */
	private function makeZ401DesiredRows(): array {
		return [
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K1',
				'related_zid' => 'Z6', 'related_type' => 'Z4',
			],
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K1',
				'related_zid' => 'Z40', 'related_type' => 'Z4',
			],
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K1',
				'related_zid' => 'Z6', 'related_type' => 'Z4',
			],
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K2',
				'related_zid' => 'Z881(Z6)', 'related_type' => 'Z4',
			],
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K3',
				'related_zid' => 'Z10001', 'related_type' => 'Z20',
			],
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K3',
				'related_zid' => 'Z10002', 'related_type' => 'Z20',
			],
			(object)[
				'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K4',
				'related_zid' => 'Z10003', 'related_type' => 'Z14',
			],
		];
	}

	/**
	 * Fetch related-object rows for a main_zid indexed by content tuple, so
	 * tests can assert wlzo_id stability across a synchronise.
	 */
	private function fetchRelatedRowIdsByContent( string $mainZid ): array {
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [
				'wlzo_id', 'wlzo_main_zid', 'wlzo_main_type', 'wlzo_key',
				'wlzo_related_zobject', 'wlzo_related_type',
			] )
			->from( 'wikilambda_zobject_join' )
			->where( [ 'wlzo_main_zid' => $mainZid ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$byContent = [];
		foreach ( $res as $row ) {
			$key = implode( '|', [
				$row->wlzo_main_zid, $row->wlzo_main_type, $row->wlzo_key,
				$row->wlzo_related_zobject, $row->wlzo_related_type,
			] );
			$byContent[$key][] = (int)$row->wlzo_id;
		}
		return $byContent;
	}

	public function testSynchroniseRelatedZObjects_noopPreservesIds() {
		$this->injectZ401RelatedZObjects();
		$idsBefore = $this->fetchRelatedRowIdsByContent( 'Z401' );
		$this->assertNotEmpty( $idsBefore );

		// Identical sync — every wlzo_id must survive.
		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_zid' => 'Z401' ],
			$this->makeZ401DesiredRows()
		);
		$this->assertSame( $idsBefore, $this->fetchRelatedRowIdsByContent( 'Z401' ) );
	}

	public function testSynchroniseRelatedZObjects_addRelationKeepsOthers() {
		$this->injectZ401RelatedZObjects();
		$idsBefore = $this->fetchRelatedRowIdsByContent( 'Z401' );

		// Add one extra implementation; pre-existing rows must keep their wlzo_id.
		$desired = $this->makeZ401DesiredRows();
		$desired[] = (object)[
			'zid' => 'Z401', 'type' => 'Z8', 'key' => 'Z8K4',
			'related_zid' => 'Z10004', 'related_type' => 'Z14',
		];
		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_zid' => 'Z401' ],
			$desired
		);
		$idsAfter = $this->fetchRelatedRowIdsByContent( 'Z401' );

		foreach ( $idsBefore as $contentKey => $ids ) {
			$this->assertArrayHasKey( $contentKey, $idsAfter );
			$this->assertSame( $ids, $idsAfter[$contentKey] );
		}
		$this->assertArrayHasKey( 'Z401|Z8|Z8K4|Z10004|Z14', $idsAfter );
	}

	public function testSynchroniseRelatedZObjects_removeRelationKeepsOthers() {
		$this->injectZ401RelatedZObjects();
		$idsBefore = $this->fetchRelatedRowIdsByContent( 'Z401' );

		// Drop the output-type row (Z8K2); other rows must keep their wlzo_id.
		$desired = array_filter(
			$this->makeZ401DesiredRows(),
			static fn ( $row ) => $row->key !== 'Z8K2'
		);
		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_zid' => 'Z401' ],
			$desired
		);
		$idsAfter = $this->fetchRelatedRowIdsByContent( 'Z401' );

		$this->assertArrayNotHasKey( 'Z401|Z8|Z8K2|Z881(Z6)|Z4', $idsAfter );
		foreach ( $idsBefore as $contentKey => $ids ) {
			if ( $contentKey === 'Z401|Z8|Z8K2|Z881(Z6)|Z4' ) {
				continue;
			}
			$this->assertArrayHasKey( $contentKey, $idsAfter );
			$this->assertSame( $ids, $idsAfter[$contentKey] );
		}
	}

	public function testSynchroniseRelatedZObjects_emptyDesiredClearsScope() {
		$this->injectZ401RelatedZObjects();
		$this->assertNotEmpty( $this->fetchRelatedRowIdsByContent( 'Z401' ) );

		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_zid' => 'Z401' ],
			[]
		);
		$this->assertSame( [], $this->fetchRelatedRowIdsByContent( 'Z401' ) );
	}

	public function testSynchroniseRelatedZObjects_scopeIsolatesOtherZids() {
		$this->injectZ401RelatedZObjects();
		$this->injectZ402RelatedZObjects();
		$z402IdsBefore = $this->fetchRelatedRowIdsByContent( 'Z402' );

		// Wipe Z401's scope; Z402 rows are out of scope and must be untouched.
		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_zid' => 'Z401' ],
			[]
		);
		$this->assertSame( [], $this->fetchRelatedRowIdsByContent( 'Z401' ) );
		$this->assertSame( $z402IdsBefore, $this->fetchRelatedRowIdsByContent( 'Z402' ) );
	}

	public function testSynchroniseRelatedZObjects_keyScopeForInstanceOfEnum() {
		// Simulate an enum type Z40000 with two instances (Z10001, Z10002), each
		// of which has an instanceofenum row keyed by main_type+key.
		$this->zobjectStore->insertRelatedZObjects( [
			(object)[
				'zid' => 'Z10001', 'type' => 'Z40000', 'key' => 'instanceofenum',
				'related_zid' => 'Z40000', 'related_type' => 'Z4',
			],
			(object)[
				'zid' => 'Z10002', 'type' => 'Z40000', 'key' => 'instanceofenum',
				'related_zid' => 'Z40000', 'related_type' => 'Z4',
			],
		] );

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		// Capture __METHOD__ outside the closure: inside, it would resolve to the closure's
		// own scope rather than to the calling test method (MediaWiki.Usage.MagicConstantClosure).
		$caller = __METHOD__;
		$readIds = static function () use ( $dbr, $caller ) {
			$res = $dbr->newSelectQueryBuilder()
				->select( [ 'wlzo_id', 'wlzo_main_zid' ] )
				->from( 'wikilambda_zobject_join' )
				->where( [ 'wlzo_main_type' => 'Z40000', 'wlzo_key' => 'instanceofenum' ] )
				->caller( $caller )
				->fetchResultSet();
			$ids = [];
			foreach ( $res as $row ) {
				$ids[ $row->wlzo_main_zid ] = (int)$row->wlzo_id;
			}
			return $ids;
		};
		$idsBefore = $readIds();
		$this->assertCount( 2, $idsBefore );

		// Re-sync with the same desired set (e.g. the type was re-saved unchanged).
		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_type' => 'Z40000', 'wlzo_key' => 'instanceofenum' ],
			[
				(object)[
					'zid' => 'Z10001', 'type' => 'Z40000', 'key' => 'instanceofenum',
					'related_zid' => 'Z40000', 'related_type' => 'Z4',
				],
				(object)[
					'zid' => 'Z10002', 'type' => 'Z40000', 'key' => 'instanceofenum',
					'related_zid' => 'Z40000', 'related_type' => 'Z4',
				],
			]
		);
		$this->assertSame( $idsBefore, $readIds() );

		// And sync with empty desired set (e.g. the type stopped being an enum).
		$this->zobjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_type' => 'Z40000', 'wlzo_key' => 'instanceofenum' ],
			[]
		);
		$this->assertSame( [], $readIds() );
	}

	public function testSynchroniseRelatedZObjects_rejectsEmptyFilter() {
		$this->expectException( \InvalidArgumentException::class );
		$this->zobjectStore->synchroniseRelatedZObjects( [], [] );
	}

	public function testFindRelatedZObjectsByKey() {
		$this->injectZ401RelatedZObjects();

		$res = $this->zobjectStore->findRelatedZObjectsByKeyAsList( 'Z401', 'Z8K1' );
		$this->assertCount( 3, $res );
		// On postgres the result may not in order
		sort( $res );
		$this->assertEquals( [ 'Z40', 'Z6', 'Z6' ], $res );

		$res = $this->zobjectStore->findRelatedZObjectsByKeyAsList( 'Z401', 'Z8K2' );
		$this->assertCount( 1, $res );
		sort( $res );
		$this->assertEquals( [ 'Z881(Z6)' ], $res );
	}

	public function testFindFunctionsReferencingZObjectByKey() {
		$this->injectZ401RelatedZObjects();

		// Test for implementation Z10003 (should be referenced by Z401)
		$functionsForImplementation = $this->zobjectStore->findFunctionsReferencingZObjectByKey(
			'Z10003',
			'Z8K4'
		);
		$this->assertEquals( [ 'Z401' ], $functionsForImplementation );

		// Test for tester Z10002 (should be referenced by Z401)
		$functionsForTester = $this->zobjectStore->findFunctionsReferencingZObjectByKey(
			'Z10002',
			'Z8K3'
		);
		$this->assertEquals( [ 'Z401' ], $functionsForTester );

		// Test for a ZID not referenced
		$functionsForNonexistent = $this->zobjectStore->findFunctionsReferencingZObjectByKey(
			'Z999',
			'Z8K4'
		);
		$this->assertEquals( [], $functionsForNonexistent );
	}

	public function testFindFunctionsByIOTypes() {
		$this->injectZ401RelatedZObjects();
		$this->injectZ402RelatedZObjects();
		$this->injectZ403RelatedZObjects();
		// Find functions having at least one input of type Z6
		$res = $this->zobjectStore->findFunctionsByIOTypes( [ 'Z6' => 1 ] );
		$this->assertCount( 3, $res );
		// On postgres the result may not in order
		sort( $res );
		$this->assertEquals( [ 'Z401', 'Z402', 'Z403' ], $res );

		// Find functions having at least 2 inputs of type Z6, and output of type Z881(Z6)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [ 'Z6' => 2 ], 'Z881(Z6)' );
		$this->assertCount( 2, $res );
		// On postgres the result may not in order
		sort( $res );
		$this->assertEquals( [ 'Z401', 'Z402' ], $res );

		// Find functions having at least 2 inputs of type Z6, at least 1 input of type Z40,
		// and output of type Z881(Z6)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [ 'Z6' => 2, 'Z40' => 1 ], 'Z881(Z6)' );
		$this->assertCount( 1, $res );
		// On postgres the result may not in order
		sort( $res );
		$this->assertEquals( [ 'Z401' ], $res );

		// Find functions having at least 3 inputs of type Z6, and output of type Z881(Z6)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [ 'Z6' => 3 ], 'Z881(Z6)' );
		$this->assertCount( 1, $res );
		$this->assertEquals( [ 'Z402' ], $res );

		// Find functions having at least 1 input of type Z6, and output of type Z881(Z5)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [ 'Z6' => 1 ], 'Z881(Z5)' );
		$this->assertCount( 1, $res );
		$this->assertEquals( [ 'Z403' ], $res );

		// Find functions having output of type Z881(Z5)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [], 'Z881(Z5)' );
		$this->assertCount( 1, $res );
		$this->assertEquals( [ 'Z403' ], $res );

		// Find functions having at least 2 inputs of type Z6, and output of type Z881(Z5)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [ 'Z6' => 2 ], 'Z881(Z5)' );
		$this->assertCount( 0, $res );
		$this->assertEquals( [], $res );

		// Find functions that have an output of type Z881(*)
		$res = $this->zobjectStore->findFunctionsByIOTypes( [], 'Z881' );
		$this->assertCount( 3, $res );
		$this->assertEqualsCanonicalizing( [ 'Z401', 'Z402', 'Z403' ], $res );
	}

	public function testFindFunctionsByRenderableIO() {
		// Insert functions with various renderable input/output types
		// Z6 (String) input, Z6 (String) output
		$this->injectZ404RelatedZObjects();
		// Z6 (String) input, Z89 (HTML Fragment) output
		$this->injectZ405RelatedZObjects();
		// Z6001 (Wikidata Item) input, Z6 (String) output
		$this->injectZ406RelatedZObjects();
		// Z6005 (Wikidata Lexeme) input, Z6 (String) output
		$this->injectZ407RelatedZObjects();
		// Z60 (Natural language) input, Z6 (String) output
		$this->injectZ408RelatedZObjects();

		$res = $this->zobjectStore->findFunctionsByRenderableIO();
		// On postgres the result may not be in order
		sort( $res );
		$this->assertCount( 5, $res, 'Should find Z404, Z405, Z406, Z407 and Z408 as renderable' );
		$this->assertEquals( [ 'Z404', 'Z405', 'Z406', 'Z407', 'Z408' ], $res );
	}

	public function testFetchZFunctionReturnType() {
		$this->insertZids( [ 'Z17', 'Z801', 'Z844' ] );

		$this->assertEquals(
			'Z1',
			$this->zobjectStore->fetchZFunctionReturnType( 'Z801' ),
			'Return type of function Echo is Z1 (Object)'
		);

		$this->assertEquals(
			'Z40',
			$this->zobjectStore->fetchZFunctionReturnType( 'Z844' ),
			'Return type of function Boolean equality is Z40 (Boolean)'
		);

		$this->assertNull(
			$this->zobjectStore->fetchZFunctionReturnType( 'Z8' ),
			'Return type of a non-function is null'
		);

		$this->zobjectStore->insertZObjectLabels(
			'Z10001', 'Z81', [ self::ZLANG['en'] => 'NLG Function' ], 'Z89'
		);
		$this->assertEquals(
			'Z89',
			$this->zobjectStore->fetchZFunctionReturnType( 'Z10001' ),
			'Return type of an NLG Function'
		);
	}

	// ------------------------------------------------------------------
	// Coverage-gap tests: simple query methods and edge cases
	// ------------------------------------------------------------------

	public function testGetRevisionById_returnsRevision() {
		$this->insertZids( [ 'Z17' ] );
		$title = Title::newFromText( 'Z17', NS_MAIN );
		$revId = $title->getLatestRevID();
		$revision = $this->zobjectStore->getRevisionById( $revId );
		$this->assertNotNull( $revision );
		$this->assertSame( $revId, $revision->getId() );
	}

	public function testGetRevisionById_returnsNullForBadId() {
		$this->assertNull( $this->zobjectStore->getRevisionById( 999999999 ) );
	}

	public function testFetchAllZLanguageCodes_returnsArrayOfStrings() {
		// Seed the languages cache table directly, since insertZids doesn't populate it.
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1002', 'en' );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1003', 'es' );

		$codes = $this->zobjectStore->fetchAllZLanguageCodes();
		$this->assertIsArray( $codes );
		$this->assertContains( 'en', $codes );
		$this->assertContains( 'es', $codes );
	}

	public function testGetCountOfTypeInstances_specificType() {
		$this->insertZids( [ 'Z17' ] );
		$count = $this->zobjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_KEY );
		$this->assertIsInt( $count );
		$this->assertGreaterThanOrEqual( 0, $count );
	}

	public function testGetCountOfTypeInstances_genericZ1CountsAllZids() {
		$this->insertZids( [ 'Z17' ] );
		$count = $this->zobjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_OBJECT );
		$this->assertGreaterThanOrEqual( 1, $count );
	}

	public function testPushZObject_createsPage() {
		$zid = 'Z40001';
		$data = '{"Z1K1":"Z2","Z2K1":{"Z1K1":"Z6","Z6K1":"' . $zid . '"},'
			. '"Z2K2":{"Z1K1":"Z6","Z6K1":"test push"},'
			. '"Z2K3":{"Z1K1":"Z12","Z12K1":["Z11"]},'
			. '"Z2K4":{"Z1K1":"Z32","Z32K1":["Z31"]},'
			. '"Z2K5":{"Z1K1":"Z12","Z12K1":["Z11"]}}';

		$result = $this->zobjectStore->pushZObject( $zid, $data, 'Test push' );
		$this->assertTrue( $result );

		$title = Title::newFromText( $zid, NS_MAIN );
		$this->assertTrue( $title->exists() );
	}

	public function testPushZObject_nullEditReturnsFalse() {
		$zid = 'Z40001';
		$data = '{"Z1K1":"Z2","Z2K1":{"Z1K1":"Z6","Z6K1":"' . $zid . '"},'
			. '"Z2K2":{"Z1K1":"Z6","Z6K1":"test push"},'
			. '"Z2K3":{"Z1K1":"Z12","Z12K1":["Z11"]},'
			. '"Z2K4":{"Z1K1":"Z32","Z32K1":["Z31"]},'
			. '"Z2K5":{"Z1K1":"Z12","Z12K1":["Z11"]}}';

		// First push creates a revision.
		$this->assertTrue( $this->zobjectStore->pushZObject( $zid, $data, 'Test push' ) );

		// Second push of identical data is a null edit; no revision is created.
		$this->assertFalse( $this->zobjectStore->pushZObject( $zid, $data, 'Test push again' ) );
	}

	public function testFetchZObject_returnsFalseForInvalidTitle() {
		$result = $this->zobjectStore->fetchZObject( '||||invalid||||' );
		$this->assertFalse( $result );
	}

	public function testFetchZObject_returnsFalseForNonexistentZid() {
		$result = $this->zobjectStore->fetchZObject( 'Z99999' );
		$this->assertFalse( $result );
	}

	// ------------------------------------------------------------------
	// updateZObject: disallowed root type
	// ------------------------------------------------------------------

	public function testUpdateZObject_disallowedRootType() {
		$context = RequestContext::getMain();
		$user = $this->getTestSysop()->getUser();
		// A bare ZReference is a disallowed root ZObject type
		$data = '{"Z1K1":"Z2","Z2K1":{"Z1K1":"Z6","Z6K1":"Z0"},'
			. '"Z2K2":{"Z1K1":"Z9","Z9K1":"Z6"},'
			. '"Z2K3":{"Z1K1":"Z12","Z12K1":["Z11"]},'
			. '"Z2K4":{"Z1K1":"Z32","Z32K1":["Z31"]},'
			. '"Z2K5":{"Z1K1":"Z12","Z12K1":["Z11"]}}';

		$result = $this->zobjectStore->createNewZObject( $context, $data, 'test', $user );
		$this->assertInstanceOf( ZObjectPage::class, $result );
		$this->assertNull( $result->getWikiPage(), 'A disallowed root type should produce a fatal ZObjectPage' );
	}

	// ------------------------------------------------------------------
	// findZTesterResult: edge cases
	// ------------------------------------------------------------------

	public function testFindZTesterResult_withRevisionConditions() {
		$this->zobjectStore->insertZTesterResult(
			'Z420', 10, 'Z421', 20, 'Z422', 30, true, self::$testResponse
		);

		// All conditions specified (including revisions) — should match
		$found = $this->zobjectStore->findZTesterResult( 'Z420', 10, 'Z421', 20, 'Z422', 30 );
		$this->assertInstanceOf( ZResponseEnvelope::class, $found );

		// Wrong revision — should miss
		$notFound = $this->zobjectStore->findZTesterResult( 'Z420', 99, 'Z421', 20, 'Z422', 30 );
		$this->assertNull( $notFound );
	}

	public function testFindZTesterResult_nonZResponseEnvelopeIsLoggedAndReturnsNull() {
		// Insert a valid ZObject that is NOT a ZResponseEnvelope (a plain ZString)
		$notAnEnvelope = '{"Z1K1":"Z6","Z6K1":"I am not a Z22"}';
		$this->zobjectStore->insertZTesterResult(
			'Z430', 1, 'Z431', 2, 'Z432', 3, true, $notAnEnvelope
		);

		$result = $this->zobjectStore->findZTesterResult( 'Z430', null, 'Z431', null, 'Z432', null );
		$this->assertNull( $result );
	}

	// ------------------------------------------------------------------
	// removeReferenceFromFunction: edge cases
	// ------------------------------------------------------------------

	public function testRemoveReferenceFromFunction_returnsEarlyForNonexistentFunction() {
		// Should not throw, just return silently
		$this->zobjectStore->removeReferenceFromFunction( 'Z999999', 'Z8K4', 'Z14', 'Z999998' );
		$this->addToAssertionCount( 1 );
	}

	public function testRemoveFunctionReferenceIfImplementationOrTester_returnsEarlyForInvalidContent() {
		// Non-existent ZID → no function references it → nothing to remove
		$this->zobjectStore->removeFunctionReferenceIfImplementationOrTester( 'Z999997' );
		$this->addToAssertionCount( 1 );
	}

	public function testRemoveFunctionReferenceIfImplementationOrTester_returnsEarlyForNonImplNonTester() {
		// Z17 is a Key (Z3), not an implementation or tester → no function references it
		$this->insertZids( [ 'Z17' ] );
		$this->zobjectStore->removeFunctionReferenceIfImplementationOrTester( 'Z17' );
		$this->addToAssertionCount( 1 );
	}

	public function testRemoveFunctionReferenceIfImplementationOrTester_afterTesterPageDeletion() {
		$this->insertZids( [ 'Z8', 'Z14', 'Z20', 'Z6' ] );
		$sysopUser = $this->getTestSysop()->getUser();

		// Create a tester, and a function that connects it
		$testerZid = $this->zobjectStore->getNextAvailableZid();
		$testerInput = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $testerZid . '" },'
			. '"Z2K2": { "Z1K1": "Z20", "Z20K1": "Z1", "Z20K2": "Z0", "Z20K3": "Z0" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $testerInput, 'Create tester', $sysopUser
		);
		$functionInput = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": { "Z1K1": "Z8",'
			. '"Z8K1": [ "Z17" ],'
			. '"Z8K2": "Z1",'
			. '"Z8K3": [ "Z20", "' . $testerZid . '" ],'
			. '"Z8K4": [ "Z14" ],'
			. '"Z8K5": "Z0" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$functionPage = $this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $functionInput, 'Create function', $sysopUser
		);
		$this->assertTrue( $functionPage->isOK() );
		$functionZid = $functionPage->getTitle()->getBaseText();

		// Remove the tester from the object cache, as for an old object
		$cache = WikiLambdaServices::getMemcachedWrapper();
		$cache->delete( $cache->makeKey( ZObjectStore::ZOBJECT_CACHE_KEY_PREFIX, $testerZid ) );

		// Delete the tester page; the deletion updates run after the page row is removed
		$this->deletePage(
			$this->getServiceContainer()->getWikiPageFactory()->newFromTitle( Title::newFromText( $testerZid ) ),
			'Test delete',
			$sysopUser
		);
		DeferredUpdates::doUpdates();

		$functionContent = $this->zobjectStore->fetchZObjectByTitle( Title::newFromText( $functionZid ) );
		$this->assertInstanceOf( ZObjectContent::class, $functionContent );
		$testerList = $functionContent->getInnerZObject()->getValueByKey( ZTypeRegistry::Z_FUNCTION_TESTERS );
		$testerZids = array_map(
			static function ( $ref ) { return $ref->getZValue();
			},
			$testerList->getAsArray()
		);
		$this->assertNotContains( $testerZid, $testerZids );
	}

	// ------------------------------------------------------------------
	// Existing helpers follow
	// ------------------------------------------------------------------

	private function injectZTesterResults(): void {
		$this->zobjectStore->insertZTesterResult(
			'Z410', 1, 'Z401', 2, 'Z402', 3, true, self::$testResponse
		);
		$this->zobjectStore->insertZTesterResult(
			'Z410', 1, 'Z401', 2, 'Z403', 4, false, self::$testResponse
		);
		$this->zobjectStore->insertZTesterResult(
			'Z410', 1, 'Z401', 2, 'Z404', 5, true, self::$testResponse
		);
	}

	private function getZTesterResultsFromDB( string $functionZid ): IResultWrapper {
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getReplicaDatabase();
		return $dbr->newSelectQueryBuilder()
			->select( [ 'wlztr_pass', 'wlztr_returnobject' ] )
			->from( 'wikilambda_ztester_results' )
			->where( [
				'wlztr_zfunction_zid' => $functionZid,
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
	}

	public function testInsertZTesterResult() {
		$this->injectZTesterResults();

		$dbr = $this->getServiceContainer()->getConnectionProvider()->getReplicaDatabase();
		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 3, $res->numRows() );

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlztr_pass', 'wlztr_returnobject' ] )
			->from( 'wikilambda_ztester_results' )
			->where( [
				'wlztr_zfunction_zid' => 'Z410',
				'wlztr_zimplementation_zid' => 'Z401',
				'wlztr_ztester_zid' => 'Z402',
			] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$this->assertSame( 1, $res->numRows() );

		$result = $res->fetchRow();

		$this->assertTrue( (bool)$result['wlztr_pass'] );

		$resultEnvelopeString = $result['wlztr_returnobject'];
		$this->assertStringContainsString( 'Z22', $resultEnvelopeString );

		$resultEnvelopeObject = json_decode( $resultEnvelopeString );
		$this->assertTrue( $resultEnvelopeObject instanceof stdClass );

		$findRes = $this->zobjectStore->findZTesterResult( 'Z410', null, 'Z401', null, 'Z402', null );
		$this->assertTrue( $findRes instanceof ZResponseEnvelope );
	}

	public function testInsertZTesterResult_invalidContent() {
		$this->zobjectStore->insertZTesterResult(
			'Z410', 1, 'Z401', 2, 'Z402', 3, true, 'Hello I am an erroneous input'
		);

		$findRes = $this->zobjectStore->findZTesterResult( 'Z410', null, 'Z401', null, 'Z402', null );
		$this->assertNull( $findRes );
	}

	public function testInsertZTesterResultWithStatus_skipsStaleWriteAfterImplementationRevisionChange() {
		$context = RequestContext::getMain();
		$user = $this->getTestSysop()->getUser();
		$baseObject = static fn ( string $label ) => '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "Z0" },'
			. '"Z2K2": "' . $label . '",'
			. '"Z2K3": {"Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';

		$functionZid = $this->zobjectStore->getNextAvailableZid();
		$this->zobjectStore->createNewZObject( $context, $baseObject( 'function-r1' ), 'Create function', $user );

		$implementationZid = $this->zobjectStore->getNextAvailableZid();
		$this->zobjectStore->createNewZObject(
			$context,
			$baseObject( 'implementation-r1' ),
			'Create implementation',
			$user
		);

		$testerZid = $this->zobjectStore->getNextAvailableZid();
		$this->zobjectStore->createNewZObject( $context, $baseObject( 'tester-r1' ), 'Create tester', $user );

		$functionTitle = Title::newFromText( $functionZid, NS_MAIN );
		$implementationTitle = Title::newFromText( $implementationZid, NS_MAIN );
		$testerTitle = Title::newFromText( $testerZid, NS_MAIN );

		$functionRevisionR1 = $functionTitle->getLatestRevID( IDBAccessObject::READ_LATEST );
		$implementationRevisionR1 = $implementationTitle->getLatestRevID( IDBAccessObject::READ_LATEST );
		$testerRevisionR1 = $testerTitle->getLatestRevID( IDBAccessObject::READ_LATEST );

		$insertOutcome = $this->zobjectStore->insertZTesterResult(
			$functionZid,
			$functionRevisionR1,
			$implementationZid,
			$implementationRevisionR1,
			$testerZid,
			$testerRevisionR1,
			true,
			self::$testResponse
		);
		$this->assertSame( ZObjectStore::TESTER_RESULT_CACHE_WRITE_INSERTED, $insertOutcome );

		// Simulate invalidation on edit and then a delayed stale async write from R1.
		$updatedImplementationText = str_replace(
			'implementation-r1',
			'implementation-r2',
			$this->zobjectStore->fetchZObjectByTitle( $implementationTitle )->getText()
		);
		$this->zobjectStore->updateZObject(
			$context,
			$implementationZid,
			$updatedImplementationText,
			'Update implementation',
			$user
		);
		$this->zobjectStore->deleteZImplementationFromZTesterResultsCache( $implementationZid );

		$staleOutcome = $this->zobjectStore->insertZTesterResult(
			$functionZid,
			$functionRevisionR1,
			$implementationZid,
			$implementationRevisionR1,
			$testerZid,
			$testerRevisionR1,
			false,
			self::$testResponse
		);
		$this->assertSame( ZObjectStore::TESTER_RESULT_CACHE_WRITE_STALE, $staleOutcome );

		$results = $this->getZTesterResultsFromDB( $functionZid );
		$this->assertSame( 0, $results->numRows(), 'Stale delayed write should not repopulate cache rows.' );
	}

	public function testInsertZLanguage() {
		// We start with empty
		$languages = $this->zobjectStore->fetchAllZLanguageObjects();
		$this->assertCount( 0, $languages );
		$foundCodes = $this->zobjectStore->findCodesFromZLanguage( 'Z1001' );
		$this->assertCount( 0, $foundCodes );
		$foundLanguage = $this->zobjectStore->findZLanguageFromCode( 'bar' );
		$this->assertNull( $foundLanguage );
		$foundLanguages = $this->zobjectStore->findZLanguagesFromCodes( [ 'bar', 'foo' ] );
		$this->assertSame( [], $foundLanguages );

		// Adding a single language is findable
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1001', 'bar' );

		$languages = $this->zobjectStore->fetchAllZLanguageObjects();
		$this->assertIsArray( $languages );
		$this->assertCount( 1, $languages );
		$this->assertArrayHasKey( 'bar', $languages );
		$this->assertSame( 'Z1001', $languages['bar'] );
		$foundCodes = $this->zobjectStore->findCodesFromZLanguage( 'Z1001' );
		$this->assertCount( 1, $foundCodes );
		$this->assertSame( 'bar', $foundCodes[0] );
		$foundLanguage = $this->zobjectStore->findZLanguageFromCode( 'bar' );
		$this->assertNotNull( $foundLanguage );
		$this->assertSame( 'Z1001', $foundLanguage );
		$foundLanguages = $this->zobjectStore->findZLanguagesFromCodes( [ 'bar', 'nope' ] );
		$this->assertCount( 1, $foundLanguages );
		$this->assertArrayHasKey( 'bar', $foundLanguages );
		$this->assertSame( 'Z1001', $foundLanguages['bar'] );

		// Adding a secondary code for a same zlanguage (Z60K2)
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1001', 'bar-old' );

		$languages = $this->zobjectStore->fetchAllZLanguageObjects();
		$this->assertIsArray( $languages );
		$this->assertCount( 2, $languages );
		$this->assertArrayHasKey( 'bar', $languages );
		$this->assertArrayHasKey( 'bar-old', $languages );
		$this->assertSame( 'Z1001', $languages['bar'] );
		$this->assertSame( 'Z1001', $languages['bar-old'] );
		$foundCodes = $this->zobjectStore->findCodesFromZLanguage( 'Z1001' );
		$this->assertCount( 2, $foundCodes );
		$this->assertSame( 'bar', $foundCodes[0] );
		$this->assertSame( 'bar-old', $foundCodes[1] );
		$foundLanguage = $this->zobjectStore->findZLanguageFromCode( 'bar-old' );
		$this->assertNotNull( $foundLanguage );
		$this->assertSame( 'Z1001', $foundLanguage );
		$foundLanguages = $this->zobjectStore->findZLanguagesFromCodes( [ 'bar', 'bar-old' ] );
		$this->assertCount( 2, $foundLanguages );
		$this->assertSame( 'Z1001', $foundLanguages['bar'] );
		$this->assertSame( 'Z1001', $foundLanguages['bar-old'] );

		// Adding a second language adds its value
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1002', 'foo' );

		$languages = $this->zobjectStore->fetchAllZLanguageObjects();
		$this->assertIsArray( $languages );
		$this->assertCount( 3, $languages );
		$this->assertArrayHasKey( 'foo', $languages );
		$this->assertSame( 'Z1002', $languages['foo'] );
		$foundCodes = $this->zobjectStore->findCodesFromZLanguage( 'Z1002' );
		$this->assertCount( 1, $foundCodes );
		$this->assertSame( 'foo', $foundCodes[0] );
		$foundLanguage = $this->zobjectStore->findZLanguageFromCode( 'foo' );
		$this->assertNotNull( $foundLanguage );
		$this->assertSame( 'Z1002', $foundLanguage );
		$foundLanguages = $this->zobjectStore->findZLanguagesFromCodes( [ 'bar', 'bar-old', 'foo', 'nope' ] );
		$this->assertCount( 3, $foundLanguages );
		$this->assertSame( 'Z1001', $foundLanguages['bar'] );
		$this->assertSame( 'Z1001', $foundLanguages['bar-old'] );
		$this->assertSame( 'Z1002', $foundLanguages['foo'] );

		// Deleting the first language removes its value
		$this->zobjectStore->deleteZLanguageFromLanguagesCache( 'Z1001' );

		$languages = $this->zobjectStore->fetchAllZLanguageObjects();
		$this->assertArrayNotHasKey( 'bar', $languages );
		$this->assertArrayNotHasKey( 'bar-old', $languages );
		$this->assertCount( 1, $languages );
		$foundCodes = $this->zobjectStore->findCodesFromZLanguage( 'Z1001' );
		$this->assertCount( 0, $foundCodes );
		$foundLanguage = $this->zobjectStore->findZLanguageFromCode( 'bar' );
		$this->assertNull( $foundLanguage );

		// Deleting the second language returns us to empty
		$this->zobjectStore->deleteZLanguageFromLanguagesCache( 'Z1002' );

		$languages = $this->zobjectStore->fetchAllZLanguageObjects();
		$this->assertArrayNotHasKey( 'foo', $languages );
		$this->assertCount( 0, $languages );
		$foundCodes = $this->zobjectStore->findCodesFromZLanguage( 'Z1002' );
		$this->assertCount( 0, $foundCodes );
		$foundLanguage = $this->zobjectStore->findZLanguageFromCode( 'foo' );
		$this->assertNull( $foundLanguage );
	}

	/**
	 * Fetch wikilambda_zlanguages rows for a ZID indexed by language code, so
	 * tests can assert wlzlangs_id stability across a synchronise.
	 */
	private function fetchLanguageRowIdsByCode( string $zid ): array {
		$dbr = $this->getServiceContainer()->getConnectionProvider()->getPrimaryDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzlangs_id', 'wlzlangs_language' ] )
			->from( 'wikilambda_zlanguages' )
			->where( [ 'wlzlangs_zid' => $zid ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$ids = [];
		foreach ( $res as $row ) {
			$ids[ $row->wlzlangs_language ] = (int)$row->wlzlangs_id;
		}
		return $ids;
	}

	public function testSynchroniseZLanguageCodes_insertWhenMissing() {
		$this->assertSame( [], $this->fetchLanguageRowIdsByCode( 'Z1001' ) );

		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar', 'bar-old' ] );
		$ids = $this->fetchLanguageRowIdsByCode( 'Z1001' );
		$this->assertCount( 2, $ids );
		$this->assertArrayHasKey( 'bar', $ids );
		$this->assertArrayHasKey( 'bar-old', $ids );
	}

	public function testSynchroniseZLanguageCodes_noopPreservesIds() {
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar', 'bar-old' ] );
		$idsBefore = $this->fetchLanguageRowIdsByCode( 'Z1001' );

		// Identical sync — every wlzlangs_id must survive.
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar', 'bar-old' ] );
		$this->assertSame( $idsBefore, $this->fetchLanguageRowIdsByCode( 'Z1001' ) );
	}

	public function testSynchroniseZLanguageCodes_addAndRemove() {
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar', 'bar-old' ] );
		$idsBefore = $this->fetchLanguageRowIdsByCode( 'Z1001' );

		// Drop 'bar-old', add 'bar-new'; 'bar' should keep its wlzlangs_id.
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar', 'bar-new' ] );
		$idsAfter = $this->fetchLanguageRowIdsByCode( 'Z1001' );

		$this->assertCount( 2, $idsAfter );
		$this->assertSame( $idsBefore['bar'], $idsAfter['bar'] );
		$this->assertArrayHasKey( 'bar-new', $idsAfter );
		$this->assertArrayNotHasKey( 'bar-old', $idsAfter );
	}

	public function testSynchroniseZLanguageCodes_emptyDesiredClearsScope() {
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar', 'bar-old' ] );
		$this->assertCount( 2, $this->fetchLanguageRowIdsByCode( 'Z1001' ) );

		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [] );
		$this->assertSame( [], $this->fetchLanguageRowIdsByCode( 'Z1001' ) );
	}

	public function testSynchroniseZLanguageCodes_emptyToEmptyDoesNothing() {
		$this->assertSame( [], $this->fetchLanguageRowIdsByCode( 'Z1001' ) );
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [] );
		$this->assertSame( [], $this->fetchLanguageRowIdsByCode( 'Z1001' ) );
	}

	public function testSynchroniseZLanguageCodes_scopeIsolatesOtherZids() {
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [ 'bar' ] );
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1002', [ 'foo' ] );
		$z1002IdsBefore = $this->fetchLanguageRowIdsByCode( 'Z1002' );

		// Wipe Z1001's scope; Z1002 rows are out of scope and must be untouched.
		$this->zobjectStore->synchroniseZLanguageCodes( 'Z1001', [] );
		$this->assertSame( [], $this->fetchLanguageRowIdsByCode( 'Z1001' ) );
		$this->assertSame( $z1002IdsBefore, $this->fetchLanguageRowIdsByCode( 'Z1002' ) );
	}

	public function testDeleteZFunctionFromZTesterResultsCache() {
		$this->injectZTesterResults();

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 3, $res->numRows() );

		$this->zobjectStore->deleteZFunctionFromZTesterResultsCache( 'Z410' );

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 0, $res->numRows() );
	}

	public function testDeleteZImplementationFromZTesterResultsCache() {
		$this->injectZTesterResults();

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 3, $res->numRows() );

		$this->zobjectStore->deleteZImplementationFromZTesterResultsCache( 'Z401' );

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 0, $res->numRows() );
	}

	public function testDeleteZTesterFromZTesterResultsCache() {
		$this->injectZTesterResults();

		$this->zobjectStore->deleteZTesterFromZTesterResultsCache( 'Z402' );

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 2, $res->numRows() );

		$this->zobjectStore->deleteZTesterFromZTesterResultsCache( 'Z403' );

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 1, $res->numRows() );

		$this->zobjectStore->deleteZTesterFromZTesterResultsCache( 'Z404' );

		$res = $this->getZTesterResultsFromDB( 'Z410' );

		$this->assertSame( 0, $res->numRows() );
	}

	/**
	 * @dataProvider provideDeleteFromZTesterResultsCache_keepRevision
	 */
	public function testDeleteFromZTesterResultsCache_keepRevision(
		string $method, string $refId, int $keepRevision, int $expectedRemaining
	) {
		// Function Z410 rev 1, Implementation Z401 rev 2, Testers Z402 rev 3, Z403 rev 4, Z404 rev 5
		$this->injectZTesterResults();

		$this->zobjectStore->$method( $refId, $keepRevision );

		$this->assertSame( $expectedRemaining, $this->getZTesterResultsFromDB( 'Z410' )->numRows() );
	}

	public static function provideDeleteFromZTesterResultsCache_keepRevision() {
		yield 'Function, keeping its revision' => [ 'deleteZFunctionFromZTesterResultsCache', 'Z410', 1, 3 ];
		yield 'Function, keeping another revision' => [ 'deleteZFunctionFromZTesterResultsCache', 'Z410', 2, 0 ];
		yield 'Implementation, keeping its revision' => [
			'deleteZImplementationFromZTesterResultsCache', 'Z401', 2, 3
		];
		yield 'Implementation, keeping another revision' => [
			'deleteZImplementationFromZTesterResultsCache', 'Z401', 3, 0
		];
		yield 'Tester, keeping its revision' => [ 'deleteZTesterFromZTesterResultsCache', 'Z402', 3, 3 ];
		yield 'Tester, keeping another revision' => [ 'deleteZTesterFromZTesterResultsCache', 'Z402', 4, 2 ];
	}

	public function testSecondaryDataUpdate_keepsTesterResultsOfTheLatestRevision() {
		$this->insertZids( [ 'Z1', 'Z4', 'Z6', 'Z8', 'Z17', 'Z801' ] );
		$title = Title::newFromText( 'Z801', NS_MAIN );
		$latestRevision = $title->getLatestRevID( IDBAccessObject::READ_LATEST );
		$this->assertGreaterThan( 0, $latestRevision, 'Z801 is stored' );

		$row = [
			'wlztr_zfunction_zid' => 'Z801',
			'wlztr_zimplementation_zid' => 'Z901',
			'wlztr_zimplementation_revision' => 1,
			'wlztr_ztester_zid' => 'Z8010',
			'wlztr_ztester_revision' => 1,
			'wlztr_pass' => 1,
			'wlztr_returnobject' => self::$testResponse,
		];
		$this->getDb()->newInsertQueryBuilder()
			->insertInto( 'wikilambda_ztester_results' )
			->rows( [
				[ 'wlztr_zfunction_revision' => $latestRevision ] + $row,
				[ 'wlztr_zfunction_revision' => $latestRevision + 1000 ] + $row,
			] )
			->caller( __METHOD__ )->execute();

		$content = $this->zobjectStore->fetchZObjectByTitle( $title );
		$update = new ZObjectSecondaryDataUpdate(
			$title, $content, $this->zobjectStore, WikiLambdaServices::getMemcachedWrapper()
		);
		$update->doUpdate();

		$this->assertSame( [ (string)$latestRevision ], $this->getDb()->newSelectQueryBuilder()
			->select( 'wlztr_zfunction_revision' )
			->from( 'wikilambda_ztester_results' )
			->where( [ 'wlztr_zfunction_zid' => 'Z801' ] )
			->caller( __METHOD__ )->fetchFieldValues()
		);
	}

	public function testSecondaryDataUpdate_nlgFunction() {
		$this->insertZids( [ 'Z17', 'Z60', 'Z81', 'Z82', 'Z96' ] );
		$emptyLabel = [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11' ] ];
		$makeArgument = static fn ( string $type, string $key ) =>
			[ 'Z1K1' => 'Z17', 'Z17K1' => $type, 'Z17K2' => $key, 'Z17K3' => $emptyLabel ];
		$content = new ZObjectContent( json_encode( [
			'Z1K1' => 'Z2',
			'Z2K1' => [ 'Z1K1' => 'Z6', 'Z6K1' => 'Z10001' ],
			'Z2K2' => [
				'Z1K1' => 'Z81',
				'Z81K1' => [ 'Z17', $makeArgument( 'Z6', 'Z10001K1' ), $makeArgument( 'Z60', 'Z10001K2' ) ],
				'Z81K2' => 'Z89',
				'Z81K3' => [
					'Z82',
					[ 'Z1K1' => 'Z82', 'Z82K1' => [ 'Z60', 'Z1002' ], 'Z82K2' => 'Z10011', 'Z82K3' => 'Z41' ],
				],
				'Z81K4' => 'Z10012',
				'Z81K5' => [ 'Z1K1' => 'Z96', 'Z96K1' => 'Z10001' ],
			],
			'Z2K3' => $emptyLabel,
		] ) );

		$update = new ZObjectSecondaryDataUpdate(
			Title::newFromText( 'Z10001', NS_MAIN ), $content, $this->zobjectStore,
			WikiLambdaServices::getMemcachedWrapper()
		);
		$update->doUpdate();

		$this->assertSame( [ 'Z89' ], $this->getDb()->newSelectQueryBuilder()
			->select( 'wlzl_return_type' )
			->distinct()
			->from( 'wikilambda_zobject_labels' )
			->where( [ 'wlzl_zobject_zid' => 'Z10001' ] )
			->caller( __METHOD__ )->fetchFieldValues()
		);
		$this->assertEqualsCanonicalizing(
			[
				[ 'Z81', 'Z8K1', 'Z6', 'Z4' ],
				[ 'Z81', 'Z8K1', 'Z60', 'Z4' ],
				[ 'Z81', 'Z8K2', 'Z89', 'Z4' ],
				[ 'Z81', 'Z81K3', 'Z10011', 'Z8' ],
				[ 'Z81', 'Z81K4', 'Z10012', 'Z8' ],
			],
			array_map(
				static fn ( $row ) => [
					$row->wlzo_main_type, $row->wlzo_key, $row->wlzo_related_zobject, $row->wlzo_related_type
				],
				iterator_to_array( $this->getDb()->newSelectQueryBuilder()
					->select( [ 'wlzo_main_type', 'wlzo_key', 'wlzo_related_zobject', 'wlzo_related_type' ] )
					->from( 'wikilambda_zobject_join' )
					->where( [ 'wlzo_main_zid' => 'Z10001' ] )
					->caller( __METHOD__ )->fetchResultSet() )
			)
		);
	}

	public function testFetchLanguageWithLabels() {
		// Insert one language and some labels
		$labels = [
			'Z1002' => 'spanish',
			'Z1003' => 'español',
			'Z1004' => 'spagnol'
		];
		$this->zobjectStore->insertZObjectLabels( 'Z1003', 'Z60', $labels );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1003', 'es' );

		// Insert one language and some labels
		$labels = [
			'Z1841' => 'estremeñu',
			'Z1002' => 'Extremaduran',
			'Z1003' => 'estremiano'
		];
		$this->zobjectStore->insertZObjectLabels( 'Z1841', 'Z60', $labels );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1841', 'ext' );

		// Insert one language and some labels
		$labels = [
			'Z1004' => 'anglais',
			'Z1002' => 'english'
		];
		$this->zobjectStore->insertZObjectLabels( 'Z1002', 'Z60', $labels );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1002', 'en' );

		// User language BCP47 code for returned labels
		$userLang = 'ext';
		$res = $this->zobjectStore->fetchAllZLanguagesWithLabels( $userLang );
		$this->assertSame( 3, $res->numRows() );

		// Ordered by label
		$this->assertEquals( 'Z1002', $res->current()->wlzl_zobject_zid );
		$this->assertEquals( 'english', $res->current()->wlzl_label );
		$this->assertEquals( 'en', $res->current()->wlzlangs_language );

		$res->next();
		$this->assertEquals( 'Z1003', $res->current()->wlzl_zobject_zid );
		$this->assertEquals( 'español', $res->current()->wlzl_label );
		$this->assertEquals( 'es', $res->current()->wlzlangs_language );

		$res->next();
		$this->assertEquals( 'Z1841', $res->current()->wlzl_zobject_zid );
		$this->assertEquals( 'estremeñu', $res->current()->wlzl_label );
		$this->assertEquals( 'ext', $res->current()->wlzlangs_language );
	}

	public function testFetchAllInstancedTypes() {
		// Insert types
		$this->zobjectStore->insertZObjectLabels( 'Z10001', 'Z4', [ 'Z1002' => 'Type 1' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z10002', 'Z4', [ 'Z1002' => 'Type 2' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z4', 'Z4', [ 'Z1002' => 'Type', 'Z1003' => 'Tipo' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z60', 'Z4', [ 'Z1002' => 'Language', 'Z1841' => 'Llingua' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z8', 'Z4', [ 'Z1002' => 'Function', 'Z1004' => 'Fonction' ] );
		// Insert instances
		$this->zobjectStore->insertZObjectLabels( 'Z1001', 'Z60', [ 'Z1002' => 'Language 1' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z1002', 'Z60', [ 'Z1002' => 'Language 2' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z801', 'Z8', [ 'Z1002' => 'Function 1' ] );

		$instancedTypes = $this->zobjectStore->fetchAllInstancedTypes();
		$this->assertEquals( [ 'Z4', 'Z60', 'Z8' ], $instancedTypes );
	}

	public function testFetchAllInstancedTypesWithLabels() {
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1002', 'en' );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1003', 'es' );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1004', 'fr' );
		$this->zobjectStore->insertZLanguageToLanguagesCache( 'Z1841', 'ext' );
		// Insert types
		$this->zobjectStore->insertZObjectLabels( 'Z10001', 'Z4', [ 'Z1002' => 'Type 1' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z10002', 'Z4', [ 'Z1002' => 'Type 2' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z1', 'Z4', [ 'Z1002' => 'Object' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z4', 'Z4', [ 'Z1002' => 'Type', 'Z1003' => 'Tipo' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z60', 'Z4', [ 'Z1002' => 'Language', 'Z1841' => 'Llingua' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z8', 'Z4', [ 'Z1002' => 'Function', 'Z1004' => 'Fonction' ] );
		// Insert instances
		$this->zobjectStore->insertZObjectLabels( 'Z1001', 'Z60', [ 'Z1002' => 'Language 1' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z1002', 'Z60', [ 'Z1002' => 'Language 2' ] );
		$this->zobjectStore->insertZObjectLabels( 'Z801', 'Z8', [ 'Z1002' => 'Function 1' ] );

		$userLang = 'ext';
		$res = $this->zobjectStore->fetchAllInstancedTypesWithLabels( $userLang, true );
		$this->assertSame( 4, $res->numRows() );

		$res = $this->zobjectStore->fetchAllInstancedTypesWithLabels( $userLang, false );
		$this->assertSame( 3, $res->numRows() );

		// Ordered by label
		$this->assertEquals( 'Z8', $res->current()->wlzl_zobject_zid );
		$this->assertEquals( 'Function', $res->current()->wlzl_label );

		$res->next();
		$this->assertEquals( 'Z60', $res->current()->wlzl_zobject_zid );
		$this->assertEquals( 'Llingua', $res->current()->wlzl_label );

		$res->next();
		$this->assertEquals( 'Z4', $res->current()->wlzl_zobject_zid );
		$this->assertEquals( 'Tipo', $res->current()->wlzl_label );
	}

	public function testRemoveFunctionReferenceIfImplementationOrTester_removesImplementationReference() {
		$this->insertZids( [ 'Z8', 'Z14', 'Z6' ] );
		$sysopUser = $this->getTestSysop()->getUser();

		// Create an implementation ZObject (Z14)
		$implZid = $this->zobjectStore->getNextAvailableZid();
		$implInput = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $implZid . '" },'
			. '"Z2K2": { "Z1K1": "Z14", "Z14K1": "Z1", "Z14K4": "Z0" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $implInput, 'Create implementation', $sysopUser
		);

		// Create a function ZObject (Z8) that references the implementation
		$funcZid = $this->zobjectStore->getNextAvailableZid();
		$funcInput = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $funcZid . '" },'
			. '"Z2K2": { "Z1K1": "Z8",'
			. '"Z8K1": [ "Z17" ],'
			. '"Z8K2": "Z6",'
			. '"Z8K3": [ "Z20" ],'
			. '"Z8K4": [ "Z14",  "' . $implZid . '" ],'
			. '"Z8K5": "Z0" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $funcInput, 'Create function', $sysopUser
		);

		// Confirm the function references the implementation
		$funcTitle = Title::newFromText( $funcZid, NS_MAIN );
		$funcContent = $this->zobjectStore->fetchZObjectByTitle( $funcTitle );
		$this->assertInstanceOf( ZObjectContent::class, $funcContent );
		$this->assertTrue( $funcContent->isValid() );
		$funcObj = $funcContent->getZObject()->getInnerZObject();
		$implList = $funcObj->getValueByKey( ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS );
		$this->assertContains( $implZid, array_map(
			static function ( $ref ) { return $ref->getZValue();
			},
			$implList->getAsArray()
		) );

		// Now remove the implementation reference
		$this->zobjectStore->removeFunctionReferenceIfImplementationOrTester( $implZid );

		// Refetch the function content after the update
		$funcContent = $this->zobjectStore->fetchZObjectByTitle( $funcTitle );
		$this->assertInstanceOf( ZObjectContent::class, $funcContent );
		$this->assertTrue( $funcContent->isValid() );
		$funcObj = $funcContent->getZObject() ? $funcContent->getZObject()->getInnerZObject() : null;
		$this->assertNotNull( $funcObj, 'Function ZObject should not be null after deletion' );
		$implList = $funcObj->getValueByKey( ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS );
		$implZids = array_map(
			static function ( $ref ) { return $ref->getZValue();
			},
			$implList->getAsArray()
		);
		$this->assertNotContains( $implZid, $implZids );
	}

	public function testRemoveFunctionReferenceIfImplementationOrTester_removesTesterReference() {
		$this->insertZids( [ 'Z8', 'Z20', 'Z6' ] );
		$store = $this->zobjectStore;
		$sysopUser = $this->getTestSysop()->getUser();

		// Create a tester ZObject (Z20)
		$testerZid = $this->zobjectStore->getNextAvailableZid();
		$testerInput = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $testerZid . '" },'
			. '"Z2K2": { "Z1K1": "Z20", "Z20K1": "Z1", "Z20K2": "Z0", "Z20K3": "Z0" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $testerInput, 'Create tester', $sysopUser
		);

		// Create a function ZObject (Z8) that references the tester
		$funcZid = $this->zobjectStore->getNextAvailableZid();
		$funcInput = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . $funcZid . '" },'
			. '"Z2K2": { "Z1K1": "Z8",'
			. '"Z8K1": [ "Z17" ],'
			. '"Z8K2": "Z1",'
			. '"Z8K3": [ "Z20", "' . $testerZid . '" ],'
			. '"Z8K4": [ "Z14" ],'
			. '"Z8K5": "Z101" },'
			. '"Z2K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }';
		$this->zobjectStore->createNewZObject(
			RequestContext::getMain(), $funcInput, 'Create function', $sysopUser
		);

		// Confirm the function references the tester
		$funcTitle = Title::newFromText( $funcZid, NS_MAIN );
		$funcContent = $this->zobjectStore->fetchZObjectByTitle( $funcTitle );
		$this->assertInstanceOf( ZObjectContent::class, $funcContent );
		$this->assertTrue( $funcContent->isValid() );
		$funcObj = $funcContent->getZObject()->getInnerZObject();
		$testerList = $funcObj->getValueByKey( ZTypeRegistry::Z_FUNCTION_TESTERS );
		$this->assertContains( $testerZid, array_map(
			static function ( $ref ) { return $ref->getZValue();
			},
			$testerList->getAsArray()
		) );

		// Now remove the tester reference
		$this->zobjectStore->removeFunctionReferenceIfImplementationOrTester( $testerZid );

		// Refetch the function content after the update
		$funcContent = $store->fetchZObjectByTitle( $funcTitle );
		$this->assertInstanceOf( ZObjectContent::class, $funcContent );
		$this->assertTrue( $funcContent->isValid() );
		$funcObj = $funcContent->getZObject()->getInnerZObject();
		$testerList = $funcObj->getValueByKey( ZTypeRegistry::Z_FUNCTION_TESTERS );
		$testerZids = array_map(
			static function ( $ref ) { return $ref->getZValue();
			},
			$testerList->getAsArray()
		);
		$this->assertNotContains( $testerZid, $testerZids );
	}

	public function testGetTestStatusForLatestRevisions_withResults() {
		// Insert page data: [ page_id, page_namespace, page_title, page_latest ]
		$this->addPageData( [
			[ 200, 0, 'Z10000', 1 ],
			[ 201, 0, 'Z10001', 11 ],
			[ 202, 0, 'Z10002', 12 ],
			[ 203, 0, 'Z10003', 13 ],
		] );

		// Insert relations between function-implementation and function-tester
		$relatedZObjects = [
			(object)[
				'zid' => 'Z10000',
				'type' => 'Z8',
				'key' => ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS,
				'related_zid' => 'Z10001',
				'related_type' => 'Z14'
			],
			(object)[
				'zid' => 'Z10000',
				'type' => 'Z8',
				'key' => ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS,
				'related_zid' => 'Z10002',
				'related_type' => 'Z14'
			],
			(object)[
				'zid' => 'Z10000',
				'type' => 'Z8',
				'key' => ZTypeRegistry::Z_FUNCTION_TESTERS,
				'related_zid' => 'Z10003',
				'related_type' => 'Z20'
			],
		];
		$this->zobjectStore->insertRelatedZObjects( $relatedZObjects );

		// Insert successful test results for latest revisions
		$this->zobjectStore->insertZTesterResult(
			'Z10000', 1, 'Z10001', 11, 'Z10003', 13, true, self::$testResponse
		);

		$results = $this->zobjectStore->getTestStatusForLatestRevisions( 'Z10000', 1 );

		// Assert that there are two results
		$this->assertCount( 2, $results );

		$byImpl = [];
		foreach ( $results as $row ) {
			$byImpl[ $row['implementationZid'] ] = $row;
		}

		// Assert that results for Z10001 are present
		$this->assertTrue( $byImpl['Z10001']['hasResult'] );
		$this->assertTrue( $byImpl['Z10001']['passed'] );

		// Assert that results for Z10002 are not present
		$this->assertFalse( $byImpl['Z10002']['hasResult'] );
		$this->assertFalse( $byImpl['Z10002']['passed'] );
	}
}
