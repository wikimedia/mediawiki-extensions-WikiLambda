<?php
/**
 * WikiLambda ZObjectContent
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ZObjectContent;

use MediaWiki\Content\AbstractContent;
use MediaWiki\Content\TextContent;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZErrorFactory;
use MediaWiki\Extension\WikiLambda\ZObjectFactory;
use MediaWiki\Extension\WikiLambda\ZObjects\ZError;
use MediaWiki\Extension\WikiLambda\ZObjects\ZMultiLingualString;
use MediaWiki\Extension\WikiLambda\ZObjects\ZMultiLingualStringSet;
use MediaWiki\Extension\WikiLambda\ZObjects\ZObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZPersistentObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZReference;
use MediaWiki\Extension\WikiLambda\ZObjects\ZTypedList;
use MediaWiki\Json\FormatJson;
use MediaWiki\Language\Language;
use MediaWiki\Language\MessageLocalizer;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use StatusValue;

/**
 * This class represents the wrapper for a ZObject, as stored in MediaWiki. Though its form is
 * intentionally similar to that of a ZObject, representing a Z2/Persistent ZObject, it has several
 * differences to account for the Content hierarchy and how it serves as the bridge between
 * MediaWiki 'real' content and the functional model.
 */
class ZObjectContent extends AbstractContent {

	// Define the constant for the description and label length limit
	// TODO (T371882) Set these constants to their final values: 200 and 50
	private const DESCRIPTION_LENGTH_LIMIT = 500;
	private const LABEL_LENGTH_LIMIT = 500;

	/**
	 * Object representation of the content, as specified in the Functional Model.
	 *
	 * @var \stdClass
	 */
	private $object;

	/**
	 * ZPersistentObject that wraps the ZObject represented in this content object.
	 *
	 * @var ZPersistentObject|null
	 */
	private $zobject = null;

	private ?StatusValue $status = null;

	/**
	 * @var ZError
	 */
	private $error = null;

	/**
	 * Builds the Content object that can be saved in the Wiki
	 * Doesn't validate the ZObject, but checks for syntactical validity
	 *
	 * @param string $text
	 * @throws ZErrorException
	 */
	public function __construct( private readonly string $text ) {
		// Some unit tests somehow don't load our constant by this point, so defensively provide it as needed.
		$ourModel = defined( 'CONTENT_MODEL_ZOBJECT' ) ? CONTENT_MODEL_ZOBJECT : 'zobject';
		parent::__construct( $ourModel );

		// Check that the input is a valid JSON
		$parseStatus = FormatJson::parse( $text );
		if ( !$parseStatus->isGood() ) {
			$errorMessage = wfMessage( $parseStatus->getErrors()[0]['message'] )->inContentLanguage()->text();
			throw new ZErrorException(
				ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_INVALID_JSON, [
						'message' => $errorMessage,
						'data' => $text
					] )
			);
		}

		// Save the parsed object. The constructor also saves the raw text, through
		// property promotion.
		//
		// Keep both. MediaWiki writes the text to the revision store, and
		// ZObjectContentHandler::preSaveTransform() compares the text with the
		// canonical form, to find content that it must rewrite. The parsed object
		// does not keep the original spacing, so it cannot replace the text.
		$this->object = $parseStatus->getValue();
	}

	/**
	 * Validate fields and throws a ZErrorException if any of the following validations
	 * don't pass successfully:
	 * - ZPersistentObject description: validate the length of the description field
	 * - ZPersistentObject name: validate the length of the name field
	 * - ZPersistentObject description and name: no language may have an empty value
	 * - Z82/NLG Option languages: at least one, and each one a Z60/Natural language
	 *
	 * @param MessageLocalizer $context The context of the action operation, for localisation of messages
	 * @throws ZErrorException
	 */
	public function validateFields( $context ) {
		$invalidDescriptionLanguages = $this
			->getZObject()
			->validateDescriptionLength( self::DESCRIPTION_LENGTH_LIMIT, $context );
		$invalidLabelLanguages = $this
			->getZObject()
			->validateLabelLength( self::LABEL_LENGTH_LIMIT, $context );

		$errors = [];
		if ( count( $invalidDescriptionLanguages ) > 0 ) {
			foreach ( $invalidDescriptionLanguages as $invalidLang ) {
				// Create message for language and limit
				$message = wfMessage( 'wikilambda-validation-error-description-toolong',
					$invalidLang, self::DESCRIPTION_LENGTH_LIMIT )->text();
				// Create Z500 and add to list
				$errors[] = ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $message ]
				);
			}
		}

		if ( count( $invalidLabelLanguages ) > 0 ) {
			foreach ( $invalidLabelLanguages as $invalidLang ) {
				// Create message for language and limit
				$message = wfMessage( 'wikilambda-validation-error-name-toolong',
					$invalidLang, self::LABEL_LENGTH_LIMIT )->text();
				// Create Z500 and add to list
				$errors[] = ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $message ]
				);
			}
		}

		// (T342780) The editor drops empty names and descriptions; reject them from other clients too.
		$emptyValueChecks = [
			'wikilambda-validation-error-description-empty' => $this->getZObject()
				->validateDescriptionNotEmpty( $context ),
			'wikilambda-validation-error-name-empty' => $this->getZObject()
				->validateLabelNotEmpty( $context ),
		];
		foreach ( $emptyValueChecks as $messageKey => $emptyLanguages ) {
			foreach ( $emptyLanguages as $emptyLang ) {
				$errors[] = ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $context->msg( $messageKey, $emptyLang )->text() ]
				);
			}
		}

		array_push( $errors, ...$this->validateNlgOptionLanguages( $context ) );

		if ( count( $errors ) > 0 ) {
			// Return Z500 if there's only one error
			// Return Z509 if there are more than one
			$error = ( count( $errors ) > 1 ) ? ZErrorFactory::createZErrorList( $errors ) : $errors[ 0 ];
			throw new ZErrorException( $error );
		}
	}

	/**
	 * Z82K3 is the only way to turn off an option, so an option must have a language.
	 * This fetches stored lists and languages, so run it only on save.
	 *
	 * @param MessageLocalizer $context
	 * @return ZError[]
	 */
	private function validateNlgOptionLanguages( $context ): array {
		$nlgFunction = $this->getZObject()->getInnerZObject();
		if ( $nlgFunction->getZType() !== ZTypeRegistry::Z_NLG_FUNCTION ) {
			return [];
		}
		$langRegistry = ZLangRegistry::singleton();
		$errors = [];
		$options = $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_OPTIONS );
		'@phan-var ZTypedList $options';
		foreach ( $options->getAsArray() as $index => $option ) {
			$optionNumber = $index + 1;
			$languages = $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_LANGUAGES );
			if ( $languages instanceof ZReference ) {
				$listContent = WikiLambdaServices::getZObjectStore()->fetchZObject( $languages->getZValue() );
				$languages = $listContent ? $listContent->getInnerZObject() : null;
			}
			if ( !( $languages instanceof ZTypedList ) || $languages->isEmpty() ) {
				$errors[] = ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $context->msg(
						'wikilambda-validation-error-nlg-option-no-languages', $optionNumber
					)->text() ]
				);
				continue;
			}
			foreach ( $languages->getAsArray() as $language ) {
				$languageZid = $language instanceof ZReference ? $language->getZValue() : '';
				if ( !$langRegistry->isValidLanguageZid( $languageZid ) ) {
					$errors[] = ZErrorFactory::createZErrorInstance(
						ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
						[ 'message' => $context->msg(
							'wikilambda-validation-error-nlg-option-not-language',
							$optionNumber,
							$languageZid ?: $language->getZType()
						)->text() ]
					);
				}
			}
		}
		return $errors;
	}

	/**
	 * Tries to build the wrapped ZObject by calling ZObjectFactory::createPersistentContent()
	 * and sets the resulting validation status on $this->status
	 */
	private function validateContent() {
		$this->status = new StatusValue();
		try {
			$this->zobject = ZObjectFactory::createPersistentContent( $this->getObject() );
		} catch ( ZErrorException $e ) {
			// TODO (T362236): Add the rendering language as a parameter, don't default to English
			$errorMessage = $e->getZError()->getMessage( 'en' );
			$this->status->fatal( $errorMessage );
			$this->error = $e->getZError();
		}
	}

	/**
	 * @inheritDoc
	 */
	public function isValid() {
		if ( !$this->status ) {
			$this->validateContent();
		}
		return $this->status->isOK();
	}

	public function getStatus(): ?StatusValue {
		return $this->status;
	}

	/**
	 * @return ZError
	 */
	public function getErrors() {
		return $this->error;
	}

	/**
	 * @return string
	 */
	public function getText() {
		return $this->text;
	}

	/**
	 * @return \stdClass
	 */
	public function getObject() {
		return $this->object;
	}

	/**
	 * @return ZPersistentObject|null
	 */
	public function getZObject() {
		return $this->zobject;
	}

	/**
	 * Wrapper for ZPersistentObject getInnerZObject method. Returns the inner ZObject.
	 *
	 * @return ZObject
	 * @throws ZErrorException
	 */
	public function getInnerZObject(): ZObject {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getInnerZObject();
	}

	/**
	 * Wrapper for ZPersistentObject getZid method. Returns the Zid of the persistent object
	 *
	 * @return string The persisted (or null) Zid
	 * @throws ZErrorException
	 */
	public function getZid() {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getZid();
	}

	/**
	 * String representation of the type of this ZObject
	 *
	 * @param Language $language Language in which to provide the string.
	 * @return string
	 * @throws ZErrorException
	 */
	public function getTypeString( $language ): string {
		return $this->getTypeStringAndLanguage( $language )[ 'type' ];
	}

	/**
	 * Two string representations (and the language code of that representation) of this ZObject
	 *
	 *  Note: This method is specific to ZObjects and should not be used for Abstract Wikipedia
	 *  content, where entities are identified by Wikidata QIDs and labels are fetched via Wikibase.
	 *
	 * @param Language $language Language in which to provide the string.
	 * @return array An array containing the following keys (all in string form):
	 * 		title => the label of the type
	 * 		type => which is the label of the type and the zCode of the type
	 * 		languageCode
	 * @throws ZErrorException
	 */
	public function getTypeStringAndLanguage( $language ) {
		$type = $this->getZType();
		$typeTitle = Title::newFromText( $type, NS_MAIN );
		$zObjectStore = WikiLambdaServices::getZObjectStore();
		$typeObject = $zObjectStore->fetchZObjectByTitle( $typeTitle );

		$chosenLang = $language;

		if ( $typeObject ) {
			$labelAndLang = $typeObject->getLabels()->buildStringForLanguage( $language )
				->fallbackWithEnglish()
				->placeholderNoFallback()
				->getStringAndLanguageCode();
			$label = $labelAndLang[ 'title' ];
			$chosenLang = $labelAndLang[ 'languageCode' ];
		} else {
			$label = wfMessage( 'wikilambda-typeunavailable' )->inContentLanguage()->text();
		}

		return [
			'title' => $label,
			'type' => $label
				// (T356731) The language for word-separator and parentheses interface messages
				// must be consistent, otherwise the word-separator would add unneeded whitespace
				// when the parentheses is the full-width form for languages including zh-hans,
				// zh-hant, etc.
				. wfMessage( 'word-separator' )->text()
				. wfMessage( 'parentheses' )->plaintextParams( $this->getZType() )->text(),
			'languageCode' => $chosenLang
		];
	}

	/**
	 * Wrapper for ZPersistentObject getInternalZType method. Returns the ZType of the internal ZObject.
	 *
	 * @return string
	 * @throws ZErrorException
	 */
	public function getZType(): string {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getInternalZType();
	}

	/**
	 * Wrapper for ZPersistentObject getZValue method. Returns the value of the internal ZObject.
	 *
	 * @return mixed
	 * @throws ZErrorException
	 */
	public function getZValue() {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getZValue();
	}

	/**
	 * Wrapper for ZPersistentObject getLabels method. Returns the labels of the ZPersistentObject.
	 *
	 * @return ZMultiLingualString
	 * @throws ZErrorException
	 */
	public function getLabels(): ZMultiLingualString {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getLabels();
	}

	/**
	 * Wrapper for ZPersistentObject getLabel method. Returns the label for a given Language (or its fallback).
	 *
	 * @param Language $language Language in which to provide the label.
	 * @return ?string
	 * @throws ZErrorException
	 */
	public function getLabel( $language ): ?string {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getLabel( $language );
	}

	/**
	 * Wrapper for ZPersistentObject getAliases method. Returns the aliases of the ZPersistentObject.
	 *
	 * @return ZMultiLingualStringSet
	 * @throws ZErrorException
	 */
	public function getAliases(): ZMultiLingualStringSet {
		if ( !$this->isValid() ) {
			throw new ZErrorException( $this->error );
		}
		return $this->zobject->getAliases();
	}

	/**
	 * @inheritDoc
	 */
	public function getTextForSearchIndex() {
		// TODO (T271963): We'll probably want to inject something special for search with facets/etc.
		return $this->getText();
	}

	/**
	 * @inheritDoc
	 */
	public function getWikitextForTransclusion() {
		// ZObject pages are not transcludable.
		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function getTextForSummary( $maxLength = 250 ) {
		// TODO (T362246): Dependency-inject
		$contentLanguage = MediaWikiServices::getInstance()->getContentLanguage();
		// Splice out newlines from content.
		$textWithoutNewlines = preg_replace( "/[\n\r]/", ' ', $this->getText() );
		$trimLength = max( 0, $maxLength );
		return $contentLanguage->truncateForDatabase( $textWithoutNewlines, $trimLength );
	}

	/**
	 * @inheritDoc
	 */
	public function getSize() {
		return strlen( $this->getText() );
	}

	/**
	 * @inheritDoc
	 */
	public function copy() {
		// We're immutable.
		return $this;
	}

	/**
	 * @inheritDoc
	 */
	public function convert( $toModel, $lossy = '' ) {
		if ( $toModel === CONTENT_MODEL_ZOBJECT ) {
			return $this;
		}

		if ( $toModel === CONTENT_MODEL_TEXT ) {
			return new TextContent( $this->text );
		}

		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function isCountable( $hasLinks = null ) {
		// TODO (T362246): Dependency-inject
		$config = MediaWikiServices::getInstance()->getMainConfig();

		return (
			!$this->isRedirect()
			&& ( $config->get( MainConfigNames::ArticleCountMethod ) === 'any' )
		);
	}
}
