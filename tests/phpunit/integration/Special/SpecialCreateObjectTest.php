<?php

/**
 * WikiLambda integration test suite for the CreateObject special page
 *
 * @copyright 2020– WikiLambda team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\Special;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\Special\SpecialCreateObject;
use MediaWiki\Request\FauxRequest;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\WikiLambda\Special\SpecialCreateObject
 */
class SpecialCreateObjectTest extends MediaWikiIntegrationTestCase {

	public static function provideGetDescription(): array {
		return [
			'function' => [ 'Z8', 'wikilambda-special-create-function' ],
			'lowercase function' => [ 'z8', 'wikilambda-special-create-function' ],
			'lowercase test' => [ 'z20', 'wikilambda-special-create-test' ],
			'no zid' => [ '', 'wikilambda-special-createobject' ],
		];
	}

	/**
	 * @dataProvider provideGetDescription
	 */
	public function testGetDescription( string $zid, string $expectedKey ): void {
		$context = new RequestContext();
		$context->setRequest( new FauxRequest( [ 'zid' => $zid ] ) );
		$specialPage = new SpecialCreateObject();
		$specialPage->setContext( $context );

		$this->assertSame( $expectedKey, $specialPage->getDescription()->getKey() );
	}
}
