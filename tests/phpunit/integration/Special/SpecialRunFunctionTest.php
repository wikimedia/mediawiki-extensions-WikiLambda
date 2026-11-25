<?php

/**
 * WikiLambda integration test suite for the RunFunction special page
 *
 * @copyright 2020– WikiLambda team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\Special;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\Special\SpecialRunFunction;
use MediaWiki\Tests\Specials\SpecialPageTestBase;

/**
 * @covers \MediaWiki\Extension\WikiLambda\Special\SpecialRunFunction
 * @group Database
 */
class SpecialRunFunctionTest extends SpecialPageTestBase {

	protected function setUp(): void {
		parent::setUp();

		$this->overrideConfigValue( 'WikiLambdaEnableRepoMode', true );
	}

	/**
	 * @inheritDoc
	 */
	protected function newSpecialPage(): SpecialRunFunction {
		return $this->getServiceContainer()->getSpecialPageFactory()->getPage( 'RunFunction' );
	}

	public function testExecute_outputsAppAndConfig(): void {
		$context = RequestContext::getMain();
		$context->setUser( $this->getTestUser()->getUser() );
		$context->setLanguage( 'en' );

		[ $html ] = $this->executeSpecialPage(
			/* subpage */ '',
			/* request */ $context->getRequest(),
			/* language */ null,
			/* performer */ null,
			/* fullHtml */ false,
			/* context */ $context
		);

		$this->assertStringContainsString( '<noscript>', $html );
		$this->assertStringContainsString( 'id="ext-wikilambda-app"', $html );

		$this->assertEquals(
			[
				'zlang' => 'en',
				'zlangZid' => 'Z1002',
				'viewmode' => false,
				'createNewPage' => false,
				'runFunction' => true,
			],
			$context->getOutput()->getJsConfigVars()['wgWikiLambda']
		);
	}
}
