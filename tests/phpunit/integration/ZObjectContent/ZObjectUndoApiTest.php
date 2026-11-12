<?php

/**
 * WikiLambda integration test suite for undo saves of ZObjects through action=edit
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\ZObjectContent;

use MediaWiki\Api\ApiUsageException;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Tests\Integration\ActionAPI\WikiLambdaApiTestCase;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Title\Title;

/**
 * Core's action=edit saves an undo without ZObjectStore, so the save hook must check the rights (T443036).
 *
 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\PageEditingHandler
 * @group API
 * @group Database
 */
class ZObjectUndoApiTest extends WikiLambdaApiTestCase {

	private const PREDEFINED_ZID = 'Z9990';

	protected function setUp(): void {
		parent::setUp();
		ZLangRegistry::singleton()->register( 'Z1002', 'en' );
	}

	/**
	 * Create two revisions of a predefined object, and return the ID of the latest one.
	 */
	private function createPredefinedObjectWithTwoRevisions(): int {
		$store = WikiLambdaServices::getZObjectStore();
		foreach ( [ 'First value' => EDIT_NEW, 'Second value' => EDIT_UPDATE ] as $value => $flags ) {
			$data = '{ "Z1K1": "Z2", "Z2K1": { "Z1K1": "Z6", "Z6K1": "' . self::PREDEFINED_ZID . '" },'
				. ' "Z2K2": "' . $value . '", "Z2K3":'
				. ' { "Z1K1": "Z12", "Z12K1": [ "Z11", { "Z1K1": "Z11", "Z11K1": "Z1002", "Z11K2": "label" } ] } }';
			$this->assertTrue(
				$store->updateZObjectAsSystemUser(
					RequestContext::getMain(), self::PREDEFINED_ZID, $data, $value, $flags
				)->isOK()
			);
		}
		return Title::newFromText( self::PREDEFINED_ZID, NS_MAIN )->getLatestRevID();
	}

	public function testUndo_withoutRights() {
		$undo = $this->createPredefinedObjectWithTwoRevisions();

		$this->expectException( ApiUsageException::class );
		$this->expectExceptionMessage( wfMessage( 'badaccess-group0' )->text() );

		$this->doApiRequestWithToken( [
			'action' => 'edit',
			'title' => self::PREDEFINED_ZID,
			'undo' => $undo,
		], null, $this->getTestUser()->getAuthority() );
	}

	public function testUndo_withRights() {
		$undo = $this->createPredefinedObjectWithTwoRevisions();

		[ $result ] = $this->doApiRequestWithToken( [
			'action' => 'edit',
			'title' => self::PREDEFINED_ZID,
			'undo' => $undo,
		], null, $this->getTestUser( [ 'functionmaintainer' ] )->getAuthority() );

		$this->assertSame( 'Success', $result['edit']['result'] );
	}
}
