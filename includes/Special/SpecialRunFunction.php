<?php
/**
 * WikiLambda Special:RunFunction page
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Special;

use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectEditingPageTrait;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\User\User;

class SpecialRunFunction extends SpecialPage {
	use ZObjectEditingPageTrait;

	public function __construct() {
		parent::__construct( 'RunFunction' );
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return 'wikilambda-execute';
	}

	/**
	 * @inheritDoc
	 */
	protected function getGroupName() {
		// Triggers use of message specialpages-group-wikilambda
		return 'wikilambda';
	}

	/**
	 * @inheritDoc
	 */
	public function getDescription() {
		return $this->msg( 'wikilambda-special-runfunction' );
	}

	/** @inheritDoc */
	public function isListed() {
		// No usage allowed on client-mode wikis.
		return WikiLambdaServices::getMode()->isRepo();
	}

	/**
	 * @inheritDoc
	 *
	 * @param User $user
	 * @return bool
	 */
	public function userCanExecute( User $user ) {
		if ( !WikiLambdaServices::getMode()->isRepo() ) {
			// No usage allowed on client-mode wikis.
			return false;
		}

		$block = $user->getBlock();

		return (
			// Does the user have the relevant right (wikilambda-execute, as set above)?
			parent::userCanExecute( $user ) &&
			// If they're blocked in some way, is it site-wide?
			( !$block || !$block->isSitewide() )
		);
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $subPage ) {
		if ( !$this->userCanExecute( $this->getUser() ) ) {
			$this->displayRestrictionError();
		}

		// TODO (T359573): Use $subPage to extract and pre-fill target Z8?

		$this->setHeaders();
		$this->outputHeader( 'wikilambda-special-runfunction-summary' );

		$output = $this->getOutput();
		$output->addModules( [ 'ext.wikilambda.app', 'mediawiki.special' ] );
		$output->addModuleStyles( [ 'ext.wikilambda.special.styles' ] );

		$output->addWikiMsg(
			'wikilambda-special-runfunction-intro',
			'Special:MyLanguage/Wikifunctions:List_of_policies_and_guidelines'
		);

		$this->addHelpLink( 'Help:Wikifunctions/Run function' );

		$this->generateZObjectPayload( $this->getContext(), $output, [
			'createNewPage' => false,
			'runFunction' => true,
		] );
	}
}
