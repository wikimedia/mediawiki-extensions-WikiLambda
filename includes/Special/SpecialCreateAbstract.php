<?php
/**
 * WikiLambda Special:CreateAbstract page
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Special;

use MediaWiki\Content\ContentHandlerFactory;
use MediaWiki\Exception\ErrorPageError;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentEditPageTrait;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContentHandler;
use MediaWiki\Extension\WikiLambda\PageTitle\PageTitleBuilder;
use MediaWiki\Extension\WikiLambda\WikidataEntityLookup;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Html\Html;
use MediaWiki\Revision\RevisionStore;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

class SpecialCreateAbstract extends SpecialPage {
	use AbstractContentEditPageTrait;

	public function __construct(
		private readonly RevisionStore $revisionStore,
		private readonly ContentHandlerFactory $contentHandlerFactory,
		private readonly WikidataEntityLookup $entityLookup
	) {
		parent::__construct( 'CreateAbstract' );
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return 'wikilambda-abstract-create';
	}

	/**
	 * @inheritDoc
	 */
	protected function getGroupName() {
		// Triggers use of message specialpages-group-abstractwiki
		return 'abstractwiki';
	}

	/**
	 * @inheritDoc
	 */
	public function getDescription() {
		return $this->msg( 'wikilambda-abstract-special-create' );
	}

	/**
	 * @inheritDoc
	 */
	public function isListed() {
		return WikiLambdaServices::getMode()->isAbstract();
	}

	/**
	 * @inheritDoc
	 */
	public function userCanExecute( User $user ) {
		$block = $user->getBlock();

		return (
			// Does the user have the relevant right (wikilambda-abstract-create, as set above)?
			parent::userCanExecute( $user ) &&
			// If they're blocked in some way, is it 'site-wide' and so prohibits all editing?
			( !$block || !$block->isSitewide() )
		);
	}

	/**
	 * Output an error message telling the user that the Abstract Mode is not enabled
	 *
	 * @throws ErrorPageError
	 */
	private function displayNotAvailableError(): never {
		$titleMessage = $this->msg( 'wikilambda-abstract-special-create-not-enabled-title' );
		$errorMessage = $this->msg( 'wikilambda-abstract-special-create-not-enabled' );
		throw new ErrorPageError( $titleMessage, $errorMessage );
	}

	/**
	 * Get target title from subpage and parameters:
	 * 1. If there is subpage, that will contain namespace:qid, or just qid for main ns
	 * 	  * Special:CreateAbstract/Abstract_Wikipedia:Q42
	 * 	  * Special:CreateAbstract/Q42
	 * 2. Else, look into request parameters qid, which might contain title or ns:qid
	 *    * Special:CreateAbstract?qid=Q42
	 *    * Special:CreateAbstract?qid=Abstract_Wikipedia:Q42
	 * We ignore oldid= parameter in Special:CreateAbstract page
	 *
	 * @param string|null $subpage
	 * @return Title
	 */
	private function getTargetTitle( $subpage ): Title {
		$request = $this->getRequest();

		// Get qid, if any, either in subpage or as the url parameter 'qid'
		$rawTitle = $subpage ?: $request->getVal( 'qid' ) ?: '';

		return $this->newAbstractTitleFromText( $rawTitle );
	}

	/**
	 * Make an Abstract Article title from a qid or a namespace:qid string.
	 * If the namespace is not an Abstract namespace, use the primary Abstract namespace.
	 *
	 * @param string $rawTitle
	 * @return Title The title, or an empty title in the primary namespace if $rawTitle is not valid
	 */
	private function newAbstractTitleFromText( string $rawTitle ): Title {
		// Get primary namespace: first of WikiLambdaAbstractNamespaces or NS_MAIN
		$namespaces = $this->getContext()->getConfig()->get( 'WikiLambdaAbstractNamespaces' );
		$namespaceIds = is_array( $namespaces ) && ( count( $namespaces ) > 0 )
			? array_map( 'intval', array_keys( $namespaces ) )
			: [ NS_MAIN ];
		$primaryNamespace = $namespaceIds[0];

		// Parse as full title
		$title = Title::newFromText( $rawTitle );

		// Invalid or empty raw title; return empty title in primary NS
		if ( !$title ) {
			return Title::makeTitle( $primaryNamespace, '' );
		}

		// If namespace is not a configured abstract namespace, overwrite it with primary AW ns
		$ns = $title->getNamespace();
		if ( !in_array( $ns, $namespaceIds, true ) ) {
			return Title::makeTitle( $primaryNamespace, $title->getText() );
		}

		return $title;
	}

	/**
	 * (T442013) Get the content of the Abstract Article that the user wants to copy
	 * into the new article. The request parameter 'clonefrom' has a qid or namespace:qid,
	 * as the target title does:
	 *    * Special:CreateAbstract?clonefrom=Q42
	 *    * Special:CreateAbstract/Q319?clonefrom=Abstract_Wikipedia:Q42
	 *
	 * @param Title $sourceTitle
	 * @return AbstractWikiContent|null The content of the latest revision, or null if
	 *   there is no valid Abstract Article that the user can read for that title
	 */
	private function getCloneSource( Title $sourceTitle ): ?AbstractWikiContent {
		if (
			!$sourceTitle->exists() ||
			!$this->getAuthority()->probablyCan( 'read', $sourceTitle )
		) {
			return null;
		}

		$contentHandler = $this->contentHandlerFactory->getContentHandler( CONTENT_MODEL_ABSTRACT );
		'@phan-var AbstractWikiContentHandler $contentHandler';
		$content = $contentHandler->getAbstractContentForTitle(
			$this->revisionStore,
			$sourceTitle,
			null,
			$this->getAuthority()
		);

		return ( $content && $content->isValidForTitle( $sourceTitle ) ) ? $content : null;
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $subpage ) {
		// Throw ErrorPageError if Abtract Mode is not enabled
		if ( !WikiLambdaServices::getMode()->isAbstract() ) {
			$this->displayNotAvailableError();
		}

		// Throw PermissionsError if user doesn't have the necessary rights
		if ( !$this->userCanExecute( $this->getUser() ) ) {
			$this->displayRestrictionError();
		}

		$output = $this->getOutput();
		$context = $this->getContext();

		$userLangCode = $context->getLanguage()->getCode();

		$title = $this->getTargetTitle( $subpage );

		// If title exists, we redirect to Special:ViewAbstract/<lang>/<title>
		if ( $title->exists() ) {
			$redirectSubpage = $userLangCode . '/' . $title->getPrefixedText();
			$redirectTitle = SpecialPage::getTitleFor( 'ViewAbstract', $redirectSubpage );
			$redirectParams = [ 'created' => 1 ];
			$redirectURL = $redirectTitle->getFullURL( $redirectParams );
			$output->redirect( $redirectURL );
			return;
		}

		// (T442013) The new article can start as a copy of an existing one
		$rawCloneSource = $this->getRequest()->getText( 'clonefrom' );

		// If a QID was supplied but it doesn't exist on Wikidata, redirect to a clean create page,
		// but keep the article to copy, if any.
		// If WikibaseClient is not loaded, we skip this check and let the create page proceed.
		$qid = $title->getText();
		if ( $qid !== '' && $this->entityLookup->wikidataItemExists( $qid ) === false ) {
			$redirectParams = $rawCloneSource !== '' ? [ 'clonefrom' => $rawCloneSource ] : [];
			$output->redirect( SpecialPage::getTitleFor( 'CreateAbstract' )->getFullURL( $redirectParams ) );
			return;
		}

		// If title doesn't exist, start building the page:
		$this->setHeaders();

		// If the article to copy is not available, tell the user and start with an empty article
		$cloneSource = null;
		$cloneSourceTitle = null;
		if ( $rawCloneSource !== '' ) {
			$cloneSourceTitle = $this->newAbstractTitleFromText( $rawCloneSource );
			$cloneSource = $this->getCloneSource( $cloneSourceTitle );
			if ( !$cloneSource ) {
				$output->addHTML( Html::warningBox(
					$this->msg( 'wikilambda-abstract-special-create-clone-missing' )
						->plaintextParams( $rawCloneSource )
						->parse(),
					'ext-wikilambda-special-create-clone-missing'
				) );
			}
		}

		// Generate Abstract Content payload and pass data through JS config vars.
		// At this point we know we are creating a new Abstract Content object,
		// so no need to check for revision deletion returned flag.
		$this->generateAbstractContentPayload(
			$context,
			$this->revisionStore,
			$this->contentHandlerFactory,
			$output,
			$title,
			$cloneSource,
			$cloneSourceTitle
		);

		// Always set the editpage-header wrapper structure so JS can later update
		// the title span and add the copyable QID chip once a Wikidata entity is chosen.
		$lang = $context->getLanguage();
		$qid = $qid !== '' ? $qid : null;
		$titleMsg = $qid
			? $this->msg( 'wikilambda-abstract-special-create-qid' )->params( $qid )->text()
			: $this->msg( 'wikilambda-abstract-special-create' )->text();
		$output->setPageTitle(
			PageTitleBuilder::createAbstractEditPageTitle(
				$titleMsg,
				$lang->getCode(),
				$lang->getDir(),
				$qid
			)
		);

		$output->addModules( [ 'ext.wikilambda.app', 'mediawiki.special' ] );
		$output->addModuleStyles( [ 'ext.wikilambda.special.styles' ] );
		// Load edit page header styles so the heading matches edit mode
		$output->addModuleStyles( [ 'ext.wikilambda.editpage.styles' ] );

		$output->addWikiMsg(
			'wikilambda-abstract-special-create-intro',
			'Special:MyLanguage/Abstract Wikipedia:List_of_policies_and_guidelines'
		);

		$this->addHelpLink( 'Help:How_to_create_an_article' );
	}
}
