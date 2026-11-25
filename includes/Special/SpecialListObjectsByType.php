<?php
/**
 * WikiLambda Special:ListObjectsByType page
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Special;

use MediaWiki\Extension\WikiLambda\Fields\HTMLZTypeSelectField;
use MediaWiki\Extension\WikiLambda\Pagers\BasicZObjectPager;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\Language\LanguageFallback;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\TitleValue;
use MediaWiki\User\User;

class SpecialListObjectsByType extends SpecialPage {

	private ZLangRegistry $langRegistry;

	/**
	 * @param ZObjectStore $zObjectStore
	 * @param LanguageFallback $languageFallback
	 */
	public function __construct(
		private readonly ZObjectStore $zObjectStore,
		private readonly LanguageFallback $languageFallback
	) {
		parent::__construct( 'ListObjectsByType' );

		// Non-injected items
		$this->langRegistry = ZLangRegistry::singleton();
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
		return $this->msg( 'wikilambda-special-objectsbytype' );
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
		return parent::userCanExecute( $user );
	}

	/**
	 * Get and validate SpecialPage parameters from subpage and url
	 *
	 * @param string $subpage
	 * @return array - type ZID, returnType ZID, orderby, bool excludePreDefined
	 */
	private function getParameters( $subpage ) {
		// Get type from subpage; overwrite with value from Request.
		// * requestType can be empty string or valid/invalid string
		// * subpage can be empty string or NULL or valid/invalid string
		// Default: Z8/Function
		$requestType = $this->getRequest()->getText( 'type' );
		if ( $requestType && ZObjectUtils::isValidZObjectReference( $requestType ) ) {
			$type = $requestType;
		} else {
			$type = $subpage && ZObjectUtils::isValidZObjectReference( $subpage ) ?
				$subpage :
				ZTypeRegistry::Z_FUNCTION;
		}

		// Get return type from Request.
		// * user input can be empty string or valid/invalid string
		// Default: Z1/ZObject, i.e. any ZObject
		$requestReturnType = $this->getRequest()->getText( 'return_type' );
		if ( $requestReturnType && ZObjectUtils::isValidZObjectReference( $requestReturnType ) ) {
			$returnType = $requestReturnType;
		} else {
			$returnType = ZTypeRegistry::Z_OBJECT;
		}

		// Get orderby from Request.
		// * user input can be empty string or valid/invalid string (name, latest, oldest)
		// Default: 'name'
		$requestOrderby = $this->getRequest()->getText( 'orderby' );
		$orderby = in_array( $requestOrderby, BasicZObjectPager::ORDER_BY_OPTIONS ) ?
			$requestOrderby :
			BasicZObjectPager::ORDER_BY_NAME;

		$excludePreDefined = $this->getRequest()->getBool( 'excludePreDefined' );

		return [ $type, $returnType, $orderby, $excludePreDefined ];
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $subpage ) {
		if ( !$this->userCanExecute( $this->getUser() ) ) {
			$this->displayRestrictionError();
		}

		// Get and validate page parameters
		[ $type, $returnType, $orderby, $excludePreDefined ] = $this->getParameters( $subpage );

		// Set headers
		$this->setHeaders();
		$this->outputHeader( 'wikilambda-special-objectsbytype-summary' );

		// Set output
		$output = $this->getOutput();
		$output->enableOOUI();
		$output->addModuleStyles( [ 'mediawiki.special' ] );

		$this->addHelpLink( 'Help:Wikifunctions/Objects by type' );

		// Get list of fallback language Zids
		$languageZids = $this->langRegistry->getListOfFallbackLanguageZids(
			$this->languageFallback,
			$this->getLanguage()->getCode()
		);

		// Build BasicZObjectPager for the given filters
		$filters = [
			'type' => $type,
			'return_type' => $returnType
		];
		$pager = new BasicZObjectPager(
			$this->getContext(),
			$this->zObjectStore,
			$languageZids,
			$orderby,
			$excludePreDefined,
			$filters
		);

		// Add the header form, then say what the Type is
		$output->addHTML( $this->getHeaderForm( $type, $returnType, $orderby ) );
		$output->addHTML( $this->getTypeIntro( $type ) );

		// Add the top pagination controls
		$output->addHTML( $pager->getNavigationBar() );
		// Add the item list body
		$output->addWikiTextAsInterface( $pager->getBody() );
		// Add the bottom pagination controls
		$output->addHTML( $pager->getNavigationBar() );

		// Add bottom pagination controls
		$output->addWikiTextAsInterface( $pager->getBottomLinks() );
	}

	/**
	 * Link to the listed Type, followed by its description if it has one.
	 *
	 * @param string $typeZid
	 * @return string HTML, or an empty string if the Type can't be loaded
	 */
	private function getTypeIntro( string $typeZid ): string {
		$typeContent = $this->zObjectStore->fetchZObject( $typeZid );
		if ( !( $typeContent instanceof ZObjectContent ) ) {
			return '';
		}
		$typeObject = $typeContent->getZObject();
		if ( !$typeObject ) {
			return '';
		}
		$language = $this->getLanguage();

		$intro = $this->getLinkRenderer()->makeKnownLink(
			new TitleValue( NS_MAIN, $typeZid ),
			$typeObject->getLabel( $language, true ) ?? $typeZid
		);
		$description = $typeObject->getDescription( $language, true );
		if ( $description ) {
			$intro .= $this->msg( 'colon-separator' )->escaped() . Html::element( 'span', [], $description );
		}
		return Html::rawElement( 'p', [ 'class' => 'ext-wikilambda-special-objectsbytype-type' ], $intro );
	}

	/**
	 * Render the header for listing ZObjects by a specific type.
	 *
	 * @param string $typeZid - The type Zid of ZObjects being listed.
	 * @return string - The text for the header.
	 */
	private function getHeaderTitle( $typeZid ) {
		$typeLabel = $this->zObjectStore->fetchZObjectLabel( $typeZid, $this->getLanguage()->getCode() );
		return $this->msg( 'wikilambda-special-objectsbytype-listheader' )
			->plaintextParams( $typeLabel ?? $typeZid, $typeZid )
			->text();
	}

	/**
	 * Build the form to place at the head of the Special page,
	 * with a selector field for ZTypes and another for ZLanguages.
	 *
	 * @param string $typeZid
	 * @param string $returnType
	 * @param string $orderby
	 * @return string
	 */
	public function getHeaderForm( string $typeZid, string $returnType, string $orderby ) {
		$formHeader = $this->getHeaderTitle( $typeZid );
		$formDescriptor = [
			'type' => [
				'label' => $this->msg( 'wikilambda-special-objectsbytype-form-type' )->text(),
				'class' => HTMLZTypeSelectField::class,
				'name' => 'type',
				'default' => $typeZid
			],
			'return_type' => [
				'label' => $this->msg( 'wikilambda-special-objectsbytype-form-returntype' )->text(),
				'class' => HTMLZTypeSelectField::class,
				'name' => 'return_type',
				'allowsZ1' => true,
				'default' => $returnType,
				'hide-if' => [ '!==', 'type', ZTypeRegistry::Z_FUNCTION ],
			],
			'orderby' => [
				'label' => $this->msg( 'wikilambda-special-objectsbytype-form-orderby' )->text(),
				'type' => 'select',
				'name' => 'orderby',
				'options' => [
					$this->msg( 'wikilambda-special-objectsbytype-form-orderby-name' )
						->escaped() => BasicZObjectPager::ORDER_BY_NAME,
					$this->msg( 'wikilambda-special-objectsbytype-form-orderby-latest' )
						->escaped() => BasicZObjectPager::ORDER_BY_LATEST,
					$this->msg( 'wikilambda-special-objectsbytype-form-orderby-oldest' )
						->escaped() => BasicZObjectPager::ORDER_BY_OLDEST
				],
				'default' => $orderby
			],
			'excludePreDefined' => [
				'type' => 'check',
				'label' => $this->msg( 'wikilambda-special-objectsbytype-form-excludepredefined' )->text(),
				'name' => 'excludePreDefined',
				'default' => false
			]
		];

		$htmlForm = HTMLForm::factory( 'ooui', $formDescriptor, $this->getContext() )
			->setWrapperLegend( $formHeader )
			->setCollapsibleOptions( false )
			->setMethod( 'get' );
		return $htmlForm->prepareForm()->getHTML( false );
	}
}
