<?php
/**
 * WikiLambda Special:FunctionUsage page
 *
 * Lists the local and cross-wiki pages on which a given Function is used, so that
 * Wikifunctions editors can see the impact of changing it (T390557). The data is read
 * from the shared cross-wiki wikifunctions_usage table on x1 via WikifunctionsUsageStore;
 * this page is therefore repo-mode only, as only the repo reads that table.
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Special;

use MediaWiki\Extension\WikiLambda\ClientStorage\WikifunctionsUsageStore;
use MediaWiki\Extension\WikiLambda\Pagers\FunctionUsagePager;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

class SpecialFunctionUsage extends SpecialPage {

	/**
	 * @param WikifunctionsUsageStore $usageStore
	 * @param ZObjectStore $zObjectStore
	 */
	public function __construct(
		private readonly WikifunctionsUsageStore $usageStore,
		private readonly ZObjectStore $zObjectStore
	) {
		parent::__construct( 'FunctionUsage' );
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
		return $this->msg( 'wikilambda-special-functionusage' );
	}

	/** @inheritDoc */
	public function isListed() {
		// Only the repo reads the shared usage table; no usage on client-mode wikis.
		return $this->getConfig()->get( 'WikiLambdaEnableRepoMode' );
	}

	/**
	 * @inheritDoc
	 *
	 * @param User $user
	 * @return bool
	 */
	public function userCanExecute( User $user ) {
		if ( !$this->getConfig()->get( 'WikiLambdaEnableRepoMode' ) ) {
			// Only the repo reads the shared usage table; no usage on client-mode wikis.
			return false;
		}
		return parent::userCanExecute( $user );
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $subpage ) {
		if ( !$this->userCanExecute( $this->getUser() ) ) {
			$this->displayRestrictionError();
		}

		$this->setHeaders();
		$this->outputHeader( 'wikilambda-special-functionusage-summary' );
		$this->addHelpLink( 'Help:Wikifunctions/Function usage' );

		$output = $this->getOutput();
		$output->enableOOUI();
		$output->addModuleStyles( [ 'mediawiki.special' ] );

		// Target Function ZID from the request, falling back to the subpage.
		$target = trim( $this->getRequest()->getText( 'function', $subpage ?? '' ) );

		// Always show the form so the target can be entered or changed.
		$output->addHTML( $this->getTargetForm( $target ) );

		if ( $target === '' ) {
			return;
		}

		if ( !ZObjectUtils::isValidZObjectReference( $target ) ) {
			$output->addHTML( Html::errorBox(
				$this->msg( 'wikilambda-special-functionusage-invalid' )->plaintextParams( $target )->parse()
			) );
			return;
		}

		$total = $this->usageStore->countUsage( $target );

		// Header naming the Function, linked to its page.
		$label = $this->zObjectStore->fetchZObjectLabel( $target, $this->getLanguage()->getCode() );
		$functionLink = $this->getLinkRenderer()->makeLink(
			Title::makeTitle( NS_MAIN, $target ),
			$label ?? $target
		);
		$output->addHTML( Html::rawElement(
			'p',
			[],
			$this->msg( 'wikilambda-special-functionusage-header' )->rawParams( $functionLink )->escaped()
		) );

		// Point at Special:WhatLinksHere for the complementary, repo-local kind of usage:
		// Objects (including other Functions) that reference this one within their own
		// definitions register normal page links there, and so are not tracked in the
		// cross-wiki embedding table this page reports on. Shown even when there is no
		// embedding usage, so an empty list does not read as "unused".
		$whatLinksHereLink = $this->getLinkRenderer()->makeLink(
			$this->getTitleFor( 'Whatlinkshere', $target ),
			$this->msg( 'wikilambda-special-functionusage-whatlinkshere-label' )->text()
		);
		$output->addHTML( Html::rawElement(
			'p',
			[],
			$this->msg( 'wikilambda-special-functionusage-whatlinkshere' )->rawParams( $whatLinksHereLink )->escaped()
		) );

		if ( $total === 0 ) {
			$output->addHTML( Html::noticeBox(
				$this->msg( 'wikilambda-special-functionusage-empty' )->escaped(),
				''
			) );
			return;
		}

		$output->addHTML( Html::rawElement(
			'p',
			[],
			$this->msg( 'wikilambda-special-functionusage-count' )->numParams( $total )->parse()
		) );

		$pager = new FunctionUsagePager( $this->getContext(), $this->usageStore, $target );
		$output->addHTML(
			$pager->getNavigationBar() . $pager->getBody() . $pager->getNavigationBar()
		);
	}

	/**
	 * Build the form for entering or changing the target Function.
	 *
	 * @param string $target The current target Function ZID, possibly empty.
	 * @return string HTML
	 */
	private function getTargetForm( string $target ): string {
		$formDescriptor = [
			'function' => [
				'type' => 'text',
				'name' => 'function',
				'label' => $this->msg( 'wikilambda-special-functionusage-form-function' )->text(),
				'default' => $target,
			],
		];
		$htmlForm = HTMLForm::factory( 'ooui', $formDescriptor, $this->getContext() )
			->setWrapperLegend( $this->msg( 'wikilambda-special-functionusage' )->text() )
			->setMethod( 'get' )
			->setSubmitTextMsg( 'wikilambda-special-functionusage-form-submit' );
		return $htmlForm->prepareForm()->getHTML( false );
	}
}
