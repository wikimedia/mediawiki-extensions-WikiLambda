<?php
/**
 * WikiLambda ZObjects helper for the query API
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ActionAPI;

use MediaWiki\Api\ApiQuery;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZErrorFactory;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Language\LanguageFallback;
use MediaWiki\Language\LanguageNameUtils;
use MediaWiki\Title\TitleFactory;
use Psr\Log\LoggerInterface;
use stdClass;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\Telemetry\SpanInterface;
use Wikimedia\Telemetry\TracerInterface;

class ApiQueryZObjects extends WikiLambdaApiQueryGeneratorBase {

	protected ZTypeRegistry $typeRegistry;
	protected LoggerInterface $logger;

	/**
	 * @codeCoverageIgnore
	 */
	public function __construct(
		ApiQuery $query,
		string $moduleName,
		protected readonly LanguageFallback $languageFallback,
		protected readonly LanguageNameUtils $languageNameUtils,
		protected readonly TitleFactory $titleFactory,
		private readonly TracerInterface $tracer,
	) {
		parent::__construct( $query, $moduleName, 'wikilambdaload_' );

		// Non-injected items
		$this->typeRegistry = ZTypeRegistry::singleton();
	}

	/**
	 * @param string $zid
	 * @param array|null $languages
	 * @param bool $getDependencies
	 * @param int|null $revision
	 * @return array
	 * @throws ZErrorException
	 */
	private function fetchContent( $zid, $languages, $getDependencies, $revision = null ) {
		// Check for invalid ZID and throw INVALID_TITLE exception
		if ( !ZObjectUtils::isValidZObjectReference( $zid ) ) {
			throw new ZErrorException(
				ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_INVALID_TITLE,
					[ 'title' => $zid ]
				)
			);
		}

		// Check for unavailable ZObject and throw ID_NOT_FOUND exception
		$title = $this->titleFactory->newFromText( $zid, NS_MAIN );
		if ( !$title || !$title->exists() ) {
			throw new ZErrorException(
				ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_ID_NOT_FOUND,
					[ "data" => $zid ]
				)
			);
		}

		// Fetch ZObject and die if there are unmanageable errors
		$zObjectStore = WikiLambdaServices::getZObjectStore();
		$page = $zObjectStore->fetchZObjectByTitle( $title, $revision, $this->getAuthority() );

		if ( !$page ) {
			$this->dieWithError(
				[ 'apierror-query+wikilambdaload_zobjects-unloadable', $zid ],
				null,
				null,
				HttpStatus::INTERNAL_SERVER_ERROR
			);
		}
		if ( !( $page instanceof ZObjectContent ) ) {
			$this->dieWithError(
				[ 'apierror-query+wikilambdaload_zobjects-notzobject', $zid ],
				null,
				null,
				HttpStatus::BAD_REQUEST
			);
		}

		// The object was successfully retrieved
		$zobject = $page->getObject();
		$dependencies = [];

		// 1. Get the dependency types of type keys and function arguments
		if ( $getDependencies ) {
			$dependencies = $this->getTypeDependencies( $zobject );
		}

		// 2. Select only the requested language from all ZMultiLingualStrings
		if ( is_array( $languages ) ) {
			$langRegistry = ZLangRegistry::singleton();
			$languageZids = $langRegistry->getLanguageZids( $languages );
			$zobject = ZObjectUtils::filterZMultilingualStringsToLanguage( $zobject, $languageZids );
		}

		return [ $zobject, $dependencies ];
	}

	/**
	 * Whether the given type is a string, a reference to a type but not builtin
	 *
	 * @param mixed $value
	 * @return bool
	 */
	private function isUnknownTypeReference( $value ): bool {
		return is_string( $value ) &&
			ZObjectUtils::isValidZObjectReference( $value ) &&
			!$this->typeRegistry->isZTypeBuiltIn( $value );
	}

	/**
	 * Extract possible type dependency references from a given
	 * type: When input type is string, return itself. When input type
	 * is an object, it might have interesting types in its generic
	 * declaration (typed list, pair or map)
	 *
	 * @param mixed $value
	 * @return array
	 */
	private function extractTypeReferences( $value ): array {
		if ( $this->isUnknownTypeReference( $value ) ) {
			return [ $value ];
		}

		if ( !$value || !is_object( $value ) ) {
			return [];
		}

		$types = [];

		$checkTypeKeys = [
			ZTypeRegistry::Z_FUNCTION_TYPED_LIST_TYPE,
			ZTypeRegistry::Z_FUNCTION_TYPED_FIRST_TYPE,
			ZTypeRegistry::Z_FUNCTION_TYPED_SECOND_TYPE,
			ZTypeRegistry::Z_FUNCTION_TYPED_MAP_KEY_TYPE,
			ZTypeRegistry::Z_FUNCTION_TYPED_MAP_VALUE_TYPE
		];

		foreach ( $checkTypeKeys as $key ) {
			if ( property_exists( $value, $key ) && $this->isUnknownTypeReference( $value->{ $key } ) ) {
				$types[] = $value->{ $key };
			}
		}
		return $types;
	}

	/**
	 * Returns the types of type keys and function arguments
	 *
	 * @param stdClass $zobject
	 * @return array
	 */
	private function getTypeDependencies( $zobject ) {
		$dependencies = [];

		// We need to return dependencies of those objects that build arguments of keys:
		// Types: return the types of its keys
		// Functions: return the types of its arguments
		$content = $zobject->{ ZTypeRegistry::Z_PERSISTENTOBJECT_VALUE };
		if (
			is_array( $content ) ||
			is_string( $content ) ||
			!property_exists( $content, ZTypeRegistry::Z_OBJECT_TYPE )
		) {
			return $dependencies;
		}

		$type = $content->{ ZTypeRegistry::Z_OBJECT_TYPE };
		$callableKeys = ZTypeRegistry::getCallableTypeKeys( $type );

		if ( $type === ZTypeRegistry::Z_TYPE ) {
			// Extract type references from a types' array of keys
			$keys = $content->{ ZTypeRegistry::Z_TYPE_KEYS };
			foreach ( is_array( $keys ) ? array_slice( $keys, 1 ) : [] as $key ) {
				// Old revisions can hold malformed keys (T446366)
				if ( !is_object( $key ) ) {
					continue;
				}
				$keyType = $key->{ ZTypeRegistry::Z_KEY_TYPE };
				$dependencies = array_merge( $dependencies, $this->extractTypeReferences( $keyType ) );
			}
		} elseif ( $callableKeys !== null ) {
			// Extract type references from a function's array of arguments
			$args = $content->{ $callableKeys['arguments'] };
			foreach ( is_array( $args ) ? array_slice( $args, 1 ) : [] as $arg ) {
				if ( !is_object( $arg ) ) {
					continue;
				}
				$argType = $arg->{ ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE };
				$dependencies = array_merge( $dependencies, $this->extractTypeReferences( $argType ) );
			}
		}

		return array_unique( $dependencies );
	}

	/**
	 * @inheritDoc
	 */
	protected function run( $resultPageSet = null ) {
		$params = $this->extractRequestParams();

		$languages = null;
		$pageResult = null;

		$zids = $params[ 'zids' ];
		$revisions = $params[ 'revisions' ];
		$language = $params[ 'language' ];
		$getDependencies = $params[ 'get_dependencies' ];
		$revisionMap = [];

		$span = $this->tracer->createSpan( 'WikiLambda ApiQueryZObjects' )
			->setSpanKind( SpanInterface::SPAN_KIND_CLIENT )
			->start();
		$span->activate();

		// Check that if we request revision, we request one per zid
		if ( $revisions ) {
			if ( count( $revisions ) !== count( $zids ) ) {
				$errorMessage = "You must specify a revision for each ZID, or none at all.";
				$zErrorObject = ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $errorMessage ]
				);
				WikiLambdaApiBase::dieWithZError( $zErrorObject, HttpStatus::BAD_REQUEST );
			}
			foreach ( $zids as $index => $zid ) {
				$revisionMap[ $zid ] = (int)$revisions[ $index ];
			}
		}

		// Get language fallback chain if language is set
		if ( $language ) {
			$languages = [ $language ];
			$languages = array_merge(
				$languages,
				$this->languageFallback->getAll( $language, LanguageFallback::MESSAGES )
			);
		}

		if ( !$resultPageSet ) {
			$pageResult = $this->getResult();
		}

		$fetchedZids = [];
		while ( count( $zids ) > 0 ) {
			$zid = array_shift( $zids );
			$fetchedZids[] = $zid;

			try {
				// We try to fetch the content and transform it according to params
				[ $fetchedContent, $dependencies ] = $this->fetchContent(
					$zid,
					$languages,
					$getDependencies,
					$revisions ? ( $revisionMap[ $zid ] ?? null ) : null
				);

				// We queue the type dependencies
				foreach ( $dependencies as $dep ) {
					if ( !in_array( $dep, $fetchedZids ) && !in_array( $dep, $zids ) ) {
						$zids[] = $dep;
					}
				}

				// We add the fetchedContent to the pageResult
				// TODO (T338249): How to work out the result when using the generator?
				$pageResult->addValue( [ 'query', $this->getModuleName() ], $zid, [
					'success' => true,
					'data' => $fetchedContent
				] );

				$span->setSpanStatus( SpanInterface::SPAN_STATUS_OK );
			} catch ( ZErrorException $e ) {
				// If an error was thrown while fetching, we add the value to the response
				// with success=false and the error object as data
				$pageResult->addValue( [ 'query', $this->getModuleName() ], $zid, [
					'success' => false,
					'data' => $e->getZError()->getErrorData()
				] );
				$span->setSpanStatus( SpanInterface::SPAN_STATUS_ERROR )
					->setAttributes( [
						'error.message' => $e->getZError()->getErrorData()
					] );
			} finally {
				$span->end();
			}
		}
	}

	/**
	 * @inheritDoc
	 * @codeCoverageIgnore
	 */
	protected function getAllowedParams(): array {
		// Don't try to read the supported languages from the DB on client wikis, we can't.
		$supportedLanguageCodes =
			( WikiLambdaServices::getMode()->isRepo() ) ?
			WikiLambdaServices::getZObjectStore()->fetchAllZLanguageCodes() :
			[];

		return [
			'zids' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => true,
				ParamValidator::PARAM_ISMULTI => true,
			],
			'revisions' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_ISMULTI => true,
			],
			'language' => [
				ParamValidator::PARAM_TYPE => $supportedLanguageCodes,
				ParamValidator::PARAM_REQUIRED => false,
			],
			'get_dependencies' => [
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_REQUIRED => false,
				ParamValidator::PARAM_DEFAULT => false,
			],
		];
	}

	/**
	 * @inheritDoc
	 * @codeCoverageIgnore
	 */
	protected function getExamplesMessages() {
		return [
			'action=query&format=json&list=wikilambdaload_zobjects&wikilambdaload_zids=Z12%7CZ4'
				=> 'apihelp-query+wikilambdaload_zobjects-example-full',
			'action=query&format=json&list=wikilambdaload_zobjects&wikilambdaload_zids=Z12%7CZ4'
				. '&wikilambdaload_language=es'
				=> 'apihelp-query+wikilambdaload_zobjects-example-language',
			'action=query&format=json&list=wikilambdaload_zobjects&wikilambdaload_zids=Z0123456789%7CZ1'
				=> 'apihelp-query+wikilambdaload_zobjects-example-error',
		];
	}
}
