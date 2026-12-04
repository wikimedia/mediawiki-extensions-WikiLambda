<?php

/**
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Unit\AbstractContent;

use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRemovalReasonStore;
use MediaWiki\User\UserIdentityValue;
use MediaWikiUnitTestCase;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRemovalReasonStore
 */
class AbstractWikiRemovalReasonStoreTest extends MediaWikiUnitTestCase {

	private AbstractWikiRemovalReasonStore $store;
	private UserIdentityValue $sysop;

	protected function setUp(): void {
		parent::setUp();
		$this->store = new AbstractWikiRemovalReasonStore( new HashBagOStuff() );
		$this->sysop = new UserIdentityValue( 1, 'Sysop' );
	}

	public function testTakeReasons_eachTitleOfEachRemoval(): void {
		$this->store->setReasons( $this->sysop, [ 'Douglas Adams', 'Douglas Noël Adams' ], [ 'inaccurate' ], '' );
		$this->store->setReasons( $this->sysop, [ 'Paris' ], [ 'display', 'other' ], 'Broken table' );

		$this->assertSame( [
			'Douglas Adams' => [ 'reasons' => [ 'inaccurate' ], 'other' => '' ],
			'Douglas Noël Adams' => [ 'reasons' => [ 'inaccurate' ], 'other' => '' ],
			'Paris' => [ 'reasons' => [ 'display', 'other' ], 'other' => 'Broken table' ],
		], $this->store->takeReasons( $this->sysop ) );
	}

	public function testTakeReasons_latestReasonsForATitle(): void {
		$this->store->setReasons( $this->sysop, [ 'Paris' ], [ 'inaccurate' ], '' );
		$this->store->setReasons( $this->sysop, [ 'Paris' ], [ 'references' ], '' );

		$this->assertSame(
			[ 'Paris' => [ 'reasons' => [ 'references' ], 'other' => '' ] ],
			$this->store->takeReasons( $this->sysop )
		);
	}

	public function testTakeReasons_onlyOnce(): void {
		$this->store->setReasons( $this->sysop, [ 'Paris' ], [ 'inaccurate' ], '' );
		$this->store->takeReasons( $this->sysop );

		$this->assertSame( [], $this->store->takeReasons( $this->sysop ) );
	}

	public function testTakeReasons_onlyOfTheUser(): void {
		$this->store->setReasons( $this->sysop, [ 'Paris' ], [ 'inaccurate' ], '' );

		$this->assertSame( [], $this->store->takeReasons( new UserIdentityValue( 2, 'Other sysop' ) ) );
	}
}
