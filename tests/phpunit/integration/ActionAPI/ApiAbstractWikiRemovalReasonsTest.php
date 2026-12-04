<?php

/**
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\ActionAPI;

use MediaWiki\Api\ApiUsageException;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRemovalReasonStore;
use MediaWiki\Tests\Api\ApiTestCase;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \MediaWiki\Extension\WikiLambda\ActionAPI\ApiAbstractWikiRemovalReasons
 * @group Database
 */
class ApiAbstractWikiRemovalReasonsTest extends ApiTestCase {

	private const REQUEST = [
		'action' => 'abstractwiki_removal_reasons',
		'titles' => 'Douglas Adams|Douglas Noël Adams',
		'reasons' => 'inaccurate|other',
		'other' => 'Wrong birth date',
	];

	private AbstractWikiRemovalReasonStore $removalReasonStore;

	protected function setUp(): void {
		parent::setUp();
		$this->overrideConfigValue( 'WikiLambdaEnableAbstractClientMode', true );
		$this->removalReasonStore = new AbstractWikiRemovalReasonStore( new HashBagOStuff() );
		$this->setService( 'AbstractWikiRemovalReasonStore', $this->removalReasonStore );
	}

	public function testExecute_keepsTheReasons(): void {
		$sysop = $this->getTestSysop()->getUser();

		$result = $this->doApiRequestWithToken( self::REQUEST, null, $sysop );

		$this->assertTrue( $result[0]['abstractwiki_removal_reasons']['success'] );
		$removal = [ 'reasons' => [ 'inaccurate', 'other' ], 'other' => 'Wrong birth date' ];
		$this->assertSame(
			[ 'Douglas Adams' => $removal, 'Douglas Noël Adams' => $removal ],
			$this->removalReasonStore->takeReasons( $sysop )
		);
	}

	public function testExecute_diesWithoutTheRightToEditTheList(): void {
		$this->expectException( ApiUsageException::class );

		$this->doApiRequestWithToken( self::REQUEST, null, $this->getTestUser()->getUser() );
	}

	public function testExecute_diesOutsideAbstractClientMode(): void {
		$this->overrideConfigValue( 'WikiLambdaEnableAbstractClientMode', false );

		$this->expectApiErrorCode( 'abstractwiki_removal_reasons-not-enabled' );

		$this->doApiRequestWithToken( self::REQUEST, null, $this->getTestSysop()->getUser() );
	}
}
