<?php
/**
 * WikiLambda ZObject secondary data updater for when ZObjects are edited
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ZObjectContent;

use MediaWiki\Deferred\DataUpdate;
use MediaWiki\Extension\WikiLambda\Cache\MemcachedWrapper;
use MediaWiki\Extension\WikiLambda\OrchestratorRequest;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZObjects\ZFunction;
use MediaWiki\Extension\WikiLambda\ZObjects\ZFunctionCall;
use MediaWiki\Extension\WikiLambda\ZObjects\ZObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZReference;
use MediaWiki\Extension\WikiLambda\ZObjects\ZType;
use MediaWiki\Extension\WikiLambda\ZObjects\ZTypedList;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Title\Title;
use Psr\Log\LoggerInterface;
use stdClass;
use Wikimedia\Rdbms\IDBAccessObject;

class ZObjectSecondaryDataUpdate extends DataUpdate {

	private LoggerInterface $logger;

	public const INSTANCEOFENUM_DB_KEY = 'instanceofenum';

	/**
	 * @param Title $title
	 * @param ZObjectContent $zObject
	 * @param ZObjectStore $zObjectStore
	 * @param MemcachedWrapper $zObjectCache
	 * @param OrchestratorRequest|null $orchestrator
	 */
	public function __construct(
		private readonly Title $title,
		private readonly ZObjectContent $zObject,
		private readonly ZObjectStore $zObjectStore,
		private readonly MemcachedWrapper $zObjectCache,
		private ?OrchestratorRequest $orchestrator = null
	) {
		// Non-injected items
		$this->logger = LoggerFactory::getInstance( 'WikiLambda' );
	}

	public function doUpdate() {
		// Given this title, gets ZID
		// Given this zObject, gets ZType
		// 1. Update as needed labels and aliases in wikilambda_zobject_labels for this ZID
		// 2. Update as needed conflicting labels in wikilambda_zobject_label_conflicts for this ZID
		// 3. If appropriate, clear wikilambda_ztester_results for this ZID
		// 4. Update as needed entries in wikilambda_zlanguages for this ZID
		// 5. Update as needed related zobjects in wikilambda_zobject_join for this ZID

		$zid = $this->title->getDBkey();

		// (T380446) If the object is not valid there's nothing useful to do, except log an error and exit.
		if ( !$this->zObject->isValid() ) {
			$zerror = $this->zObject->getErrors();
			$this->logger->error(
				'ZObjectSecondaryDataUpdate unable to process, error thrown',
				[
					'zid' => $zid,
					'message' => $zerror->getMessage()
				]
			);
			return;
		}

		// Object is valid, we go on!

		$labels = $this->zObject->getLabels()->getValueAsList();

		// TODO (T357552): This should write the shortform, encoded type (e.g. `Z881(Z6)`)
		$ztype = $this->zObject->getZType();

		// Store the ZObject in the object cache, for faster retrieval here and (in future) in the orchestrator
		$cacheKey = $this->zObjectCache->makeKey( ZObjectStore::ZOBJECT_CACHE_KEY_PREFIX, $zid );
		$this->logger->debug(
			__METHOD__ . ' writing new ZObject value to cache "{zid}": type "{type}"',
			[ 'zid' => $zid, 'type' => $ztype ]
		);
		$cacheResult = $this->zObjectCache->set(
			$cacheKey,
			$this->zObject->getText(),
			$this->zObjectCache::TTL_MONTH
		);
		if ( !$cacheResult ) {
			$this->logger->warning( __METHOD__ . ' failed to cache new ZObject "{zid}"', [ 'zid' => $zid ] );
		}
		if ( $this->orchestrator ) {
			$queryZ2 = $this->zObject->getObject();
			$this->orchestrator->persistToCache( $queryZ2 );
		}

		$innerZObject = $this->zObject->getInnerZObject();

		$returnType = null;
		// (T262089) Save output type in labels table for function and function call
		// Get the return type if the ZObject is a Z8 Function or a Z81 NLG Function
		$returnTypeKey = match ( $ztype ) {
			ZTypeRegistry::Z_FUNCTION => ZTypeRegistry::Z_FUNCTION_RETURN_TYPE,
			ZTypeRegistry::Z_NLG_FUNCTION => ZTypeRegistry::Z_NLG_FUNCTION_RETURN_TYPE,
			default => null,
		};
		if ( $returnTypeKey !== null ) {
			$returnRef = $innerZObject->getValueByKey( $returnTypeKey );
			// Fallback, save output type as Object/Z1 to avoid NULL returning functions
			$returnType = ZTypeRegistry::Z_OBJECT;
			if ( ( $returnRef instanceof ZReference ) || ( $returnRef instanceof ZFunctionCall ) ) {
				// ZReference->getZValue returns the reference Zid
				// ZFunctionCall->getZValue returns the function call function Zid
				$returnType = $returnRef->getZValue();
			}
		}

		// Compute language codes once for Z_LANGUAGE so they can be folded into the
		// MUL alias set up-front, and used by the wikilambda_zlanguages reconcile below.
		$languageCodes = [];
		if ( $ztype === ZTypeRegistry::Z_LANGUAGE ) {
			$languageCodes[] = $innerZObject
				->getValueByKey( ZTypeRegistry::Z_LANGUAGE_CODE )->getZValue();
			$secondaryLanguagesObject = $innerZObject
				->getValueByKey( ZTypeRegistry::Z_LANGUAGE_SECONDARYCODES );
			if ( $secondaryLanguagesObject !== null ) {
				'@phan-var ZTypedList $secondaryLanguagesObject';
				foreach ( $secondaryLanguagesObject->getAsArray() as $secondaryLanguage ) {
					// $secondaryLanguage is a ZString but we want the actual string
					$languageCodes[] = $secondaryLanguage->getZValue();
				}
			}
		}

		// Compute the desired wikilambda_zobject_function_join row, if any.
		// Implementations and testers each point to their parent function; other
		// types have no row in this table.
		$expectedFunctionZid = null;
		$expectedFunctionRefType = null;
		if ( $ztype === ZTypeRegistry::Z_IMPLEMENTATION ) {
			$expectedFunctionZid = $innerZObject
				->getValueByKey( ZTypeRegistry::Z_IMPLEMENTATION_FUNCTION )->getZValue();
			$expectedFunctionRefType = $ztype;
		} elseif ( $ztype === ZTypeRegistry::Z_TESTER ) {
			$expectedFunctionZid = $innerZObject
				->getValueByKey( ZTypeRegistry::Z_TESTER_FUNCTION )->getZValue();
			$expectedFunctionRefType = $ztype;
		}

		$conflicts = $this->zObjectStore->findZObjectLabelConflicts( $zid, $ztype, $labels );
		$newLabels = array_filter( $labels, static function ( $value, $lang ) use ( $conflicts ) {
			return !isset( $conflicts[$lang] );
		}, ARRAY_FILTER_USE_BOTH );

		// (T285368) Write aliases in the labels table.
		// (T358737) Add the zid as a fake alias under Z1360/MUL (multi-lingual value).
		// (T343465) For Z_LANGUAGE, also add the language codes as MUL aliases.
		$aliases = $this->zObject->getAliases()->getValueAsList();
		$aliases[ ZLangRegistry::MULTILINGUAL_VALUE ] = array_merge( [ $zid ], $languageCodes );

		// (T300522) Update as needed labels, aliases, and conflicts in place: preserve
		// wlzl_id / wlzlc_id across saves and write only the actual delta. The dominant
		// "no labels changed" case issues zero writes to these tables.
		$this->zObjectStore->synchroniseZObjectLabels( $zid, $ztype, $newLabels, $aliases, $returnType );
		$this->zObjectStore->synchroniseZObjectLabelConflicts( $zid, $conflicts );

		// ========================================================
		// General reconcile actions:
		// ========================================================
		// * (T362248) Reconcile function reference in wikilambda_zobject_function_join in place
		// * Reconcile related ZObjects in wikilambda_zobject_join in place
		// * Reconcile language-code rows in wikilambda_zlanguages in place
		$this->zObjectStore->synchroniseZFunctionReference(
			$zid, $expectedFunctionZid, $expectedFunctionRefType
		);
		// Pass [] for non-Z_LANGUAGE saves so any stale rows from a prior Z60 incarnation
		// (or test setup) get cleared; the no-row case is a cheap SELECT and zero writes.
		$this->zObjectStore->synchroniseZLanguageCodes( $zid, $languageCodes );

		// Compute the desired related-ZObject rows up front; split into two
		// ownership scopes that the synchronise calls below honour separately:
		//  - "own" rows where wlzo_main_zid = $zid (the usual case)
		//  - "instance-of-enum" rows where wlzo_main_zid is *another* ZID but
		//    wlzo_main_type = $zid and wlzo_key = instanceofenum (only Z_TYPE
		//    saves on an enum type produce these, via getRelatedZObjectsOfType)
		$relatedZObjects = $this->getRelatedZObjects( $zid, $ztype, $innerZObject );
		$ownRelatedRows = [];
		$instanceOfEnumRelatedRows = [];
		foreach ( $relatedZObjects as $rel ) {
			if ( $rel->zid === $zid ) {
				$ownRelatedRows[] = $rel;
			} else {
				$instanceOfEnumRelatedRows[] = $rel;
			}
		}

		$this->zObjectStore->synchroniseRelatedZObjects(
			[ 'wlzo_main_zid' => $zid ],
			$ownRelatedRows
		);

		// ========================================================
		// Type specific actions:
		// ========================================================
		// * Function / Implementation / Tester:
		//   - clear the test results of older revisions; those of the latest one stay valid
		// * Type:
		//   - reconcile instanceofenum rows in wikilambda_zobject_join in place
		// * NLG Function:
		//   - re-cache the list of NLG Function ZIDs, which function calls read
		switch ( $ztype ) {
			case ZTypeRegistry::Z_FUNCTION:
				$this->zObjectStore->deleteZFunctionFromZTesterResultsCache( $zid, $this->getLatestRevisionId() );
				break;

			case ZTypeRegistry::Z_IMPLEMENTATION:
				$this->zObjectStore->deleteZImplementationFromZTesterResultsCache(
					$zid, $this->getLatestRevisionId()
				);
				break;

			case ZTypeRegistry::Z_TESTER:
				$this->zObjectStore->deleteZTesterFromZTesterResultsCache( $zid, $this->getLatestRevisionId() );
				break;

			case ZTypeRegistry::Z_TYPE:
				// Reconcile instanceofenum rows for this type. Non-enum types pass
				// an empty desired set, so any stale rows from a prior enum status
				// get cleared.
				$this->zObjectStore->synchroniseRelatedZObjects(
					[
						'wlzo_main_type' => $zid,
						'wlzo_key' => self::INSTANCEOFENUM_DB_KEY,
					],
					$instanceOfEnumRelatedRows
				);
				break;

			case ZTypeRegistry::Z_NLG_FUNCTION:
				$this->zObjectStore->refreshNlgFunctionZids();
				break;

			default:
				// No action.
		}
	}

	/**
	 * The latest revision of the page, i.e. the one this update is for.
	 *
	 * @return int|null null if the page has no revision
	 */
	private function getLatestRevisionId(): ?int {
		return $this->title->getLatestRevID( IDBAccessObject::READ_LATEST ) ?: null;
	}

	/**
	 * Return all important relations between the given object and others
	 * to insert in the wikilambda_zobject_join table. The relations are
	 * given by the key. Currently finds relations for:
	 * * Functions/Z8
	 * * Types/Z4
	 * * Instances of enum types
	 *
	 * @param string $zid
	 * @param string $ztype
	 * @param ZObject $innerZObject
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedZObjects( $zid, $ztype, $innerZObject ) {
		if ( $innerZObject instanceof ZFunction ) {
			return $this->getRelatedZObjectsOfFunction( $zid, $innerZObject );
		}

		if ( $innerZObject instanceof ZType ) {
			return $this->getRelatedZObjectsOfType( $zid, $innerZObject );
		}

		if ( $innerZObject instanceof ZFunctionCall ) {
			return $this->getRelatedZObjectsOfFunctionCall( $zid, $innerZObject );
		}

		if ( $ztype === ZTypeRegistry::Z_NLG_FUNCTION ) {
			return $this->getRelatedZObjectsOfNlgFunction( $zid, $innerZObject );
		}

		return $this->getRelatedZObjectsOfInstance( $zid, $ztype );
	}

	/**
	 * Return all important relations between the given function and others.
	 * Currently returns:
	 * * key:Z7K1: Function
	 *
	 * @param string $zid
	 * @param ZFunctionCall $innerZObject
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedZObjectsOfFunctionCall( $zid, $innerZObject ) {
		$relatedZObjects = [];

		// Key:Z7K1: Get function zid
		$functionZid = $innerZObject->getZValue();
		if ( $functionZid ) {
			$relatedZObjects[] = (object)[
				'zid' => $zid,
				'type' => ZTypeRegistry::Z_FUNCTIONCALL,
				'key' => ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION,
				'related_zid' => $functionZid,
				'related_type' => ZTypeRegistry::Z_FUNCTION
			];
		}

		return $relatedZObjects;
	}

	/**
	 * Return all important relations between the given function and others.
	 * Currently returns:
	 * * key:Z8K1: Type of every function input
	 * * key:Z8K2: Type of the function output
	 * * key:Z8K3: Test connected to the function
	 * * key:Z8K4: Implementation connected to the function
	 *
	 * @param string $zid
	 * @param ZFunction $innerZObject
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedZObjectsOfFunction( $zid, $innerZObject ) {
		$relatedZObjects = $this->getRelatedSignatureTypes(
			$zid,
			ZTypeRegistry::Z_FUNCTION,
			$innerZObject->getValueByKey( ZTypeRegistry::Z_FUNCTION_ARGUMENTS ),
			$innerZObject->getValueByKey( ZTypeRegistry::Z_FUNCTION_RETURN_TYPE )
		);

		// Key:Z8K3: Get tests
		$tests = $innerZObject->getValueByKey( ZTypeRegistry::Z_FUNCTION_TESTERS );
		if ( $tests instanceof ZTypedList ) {
			$testList = $tests->getAsArray();
			foreach ( $testList as $key => $test ) {
				if ( $test instanceof ZReference && $test->isValid() ) {
					$relatedZObjects[] = (object)[
						'zid' => $zid,
						'type' => ZTypeRegistry::Z_FUNCTION,
						'key' => ZTypeRegistry::Z_FUNCTION_TESTERS,
						'related_zid' => $test->getZValue(),
						'related_type' => ZTypeRegistry::Z_TESTER
					];
				}
			}
		}

		// Key:Z8K4: Get implementations
		$implementations = $innerZObject->getValueByKey( ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS );
		if ( $implementations instanceof ZTypedList ) {
			$implementationList = $implementations->getAsArray();
			foreach ( $implementationList as $key => $implementation ) {
				if ( $implementation instanceof ZReference && $implementation->isValid() ) {
					$relatedZObjects[] = (object)[
						'zid' => $zid,
						'type' => ZTypeRegistry::Z_FUNCTION,
						'key' => ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS,
						'related_zid' => $implementation->getZValue(),
						'related_type' => ZTypeRegistry::Z_IMPLEMENTATION
					];
				}
			}
		}

		return $relatedZObjects;
	}

	/**
	 * Return all important relations between the given NLG Function and others.
	 * Currently returns:
	 * * key:Z8K1: Type of every input, under the Z8 key so that function searches find it
	 * * key:Z8K2: Type of the output, under the Z8 key so that function searches find it
	 * * key:Z81K3: Function of each option
	 * * key:Z81K4: Default Function
	 *
	 * @param string $zid
	 * @param ZObject $innerZObject
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedZObjectsOfNlgFunction( string $zid, ZObject $innerZObject ): array {
		$relatedZObjects = $this->getRelatedSignatureTypes(
			$zid,
			ZTypeRegistry::Z_NLG_FUNCTION,
			$innerZObject->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_ARGUMENTS ),
			$innerZObject->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_RETURN_TYPE )
		);

		$options = $innerZObject->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_OPTIONS );
		foreach ( $options instanceof ZTypedList ? $options->getAsArray() : [] as $option ) {
			$function = $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_FUNCTION );
			if ( $function instanceof ZReference && $function->isValid() ) {
				$relatedZObjects[] = self::makeRelatedRow(
					$zid, ZTypeRegistry::Z_NLG_FUNCTION, ZTypeRegistry::Z_NLG_FUNCTION_OPTIONS,
					$function->getZValue(), ZTypeRegistry::Z_FUNCTION
				);
			}
		}

		$default = $innerZObject->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_DEFAULT );
		if ( $default instanceof ZReference && $default->isValid() ) {
			$relatedZObjects[] = self::makeRelatedRow(
				$zid, ZTypeRegistry::Z_NLG_FUNCTION, ZTypeRegistry::Z_NLG_FUNCTION_DEFAULT,
				$default->getZValue(), ZTypeRegistry::Z_FUNCTION
			);
		}

		return $relatedZObjects;
	}

	/**
	 * Return the input and output types of a Z8/Function or a Z81/NLG Function. Both use
	 * the Z8 keys, so that function searches can match them without more query conditions.
	 *
	 * @param string $zid
	 * @param string $type
	 * @param ZObject|null $inputs
	 * @param ZObject|null $outputType
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedSignatureTypes(
		string $zid, string $type, ?ZObject $inputs, ?ZObject $outputType
	): array {
		$relatedZObjects = [];

		// Key:Z8K1: Get input types
		if ( $inputs instanceof ZTypedList ) {
			$inputList = $inputs->getAsArray();
			foreach ( $inputList as $key => $input ) {
				$inputTypeObject = $input->getValueByKey( ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE );
				$inputTypeString = ZObjectUtils::makeTypeFingerprint( $inputTypeObject->getSerialized() );
				if ( $inputTypeString !== null ) {
					$relatedZObjects[] = self::makeRelatedRow(
						$zid, $type, ZTypeRegistry::Z_FUNCTION_ARGUMENTS, $inputTypeString, ZTypeRegistry::Z_TYPE
					);
				}
			}
		}

		// Key:Z8K2: Get output type
		$outputTypeString = $outputType ? ZObjectUtils::makeTypeFingerprint( $outputType->getSerialized() ) : null;
		if ( $outputTypeString !== null ) {
			$relatedZObjects[] = self::makeRelatedRow(
				$zid, $type, ZTypeRegistry::Z_FUNCTION_RETURN_TYPE, $outputTypeString, ZTypeRegistry::Z_TYPE
			);
		}

		return $relatedZObjects;
	}

	/**
	 * @param string $zid
	 * @param string $type
	 * @param string $key
	 * @param string $relatedZid
	 * @param string $relatedType
	 * @return stdClass A row to insert in the join table
	 */
	private static function makeRelatedRow(
		string $zid, string $type, string $key, string $relatedZid, string $relatedType
	): stdClass {
		return (object)[
			'zid' => $zid,
			'type' => $type,
			'key' => $key,
			'related_zid' => $relatedZid,
			'related_type' => $relatedType
		];
	}

	/**
	 * Return all important relations between the given type and others.
	 * Currently returns:
	 * * key:Z4K5: Renderer function for the type
	 * * key:Z4K6: Parser function for the type
	 *
	 * @param string $zid
	 * @param ZType $innerZObject
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedZObjectsOfType( $zid, $innerZObject ) {
		$relatedZObjects = [];

		// Key:Z4K5: Get renderer function
		$rendererFunction = $innerZObject->getRendererFunction();
		if ( $rendererFunction ) {
			$relatedZObjects[] = (object)[
				'zid' => $zid,
				'type' => ZTypeRegistry::Z_TYPE,
				'key' => ZTypeRegistry::Z_TYPE_RENDERER,
				'related_zid' => $rendererFunction,
				'related_type' => ZTypeRegistry::Z_FUNCTION
			];
		}

		// Key:Z4K6: Get parser function
		$parserFunction = $innerZObject->getParserFunction();
		if ( $parserFunction ) {
			$relatedZObjects[] = (object)[
				'zid' => $zid,
				'type' => ZTypeRegistry::Z_TYPE,
				'key' => ZTypeRegistry::Z_TYPE_PARSER,
				'related_zid' => $parserFunction,
				'related_type' => ZTypeRegistry::Z_FUNCTION
			];
		}

		// Key:instanceofenum: Get all instances of enum type
		if ( $innerZObject->isEnumType() ) {
			// Gather all instances of this type,
			// add them into the table
			$instances = $this->zObjectStore->fetchZidsOfType( $zid );
			foreach ( $instances as $instance ) {
				$relatedZObjects[] = (object)[
					'zid' => $instance,
					'type' => $zid,
					'key' => self::INSTANCEOFENUM_DB_KEY,
					'related_zid' => $zid,
					'related_type' => ZTypeRegistry::Z_TYPE
				];
			}
		}

		return $relatedZObjects;
	}

	/**
	 * Return all important relations between arbitrary objects.
	 * Currently returns:
	 * * key:instanceofenum: if the given object is an instance of an enum type.
	 *
	 * @param string $zid
	 * @param string $type
	 * @return array Array of rows to insert in the join table
	 */
	private function getRelatedZObjectsOfInstance( $zid, $type ) {
		$relatedZObjects = [];

		$typeTitle = Title::newFromText( $type, NS_MAIN );
		$typeContent = $this->zObjectStore->fetchZObjectByTitle( $typeTitle );
		if ( !$typeContent ) {
			// Error: type is not found, nothing we can do except log
			$this->logger->warning(
				__METHOD__ . ' failed to update relations for "{zid}": type "{type}" not found',
				[ 'zid' => $zid, 'type' => $type ]
			);
			return [];
		}

		try {
			$typeObject = $typeContent->getInnerZObject();
		} catch ( ZErrorException $e ) {
			// Error: type is not valid, nothing we can do except log
			$this->logger->warning(
				__METHOD__ . ' failed to update relations for "{zid}": type "{type}" not valid',
				[ 'zid' => $zid, 'type' => $type, 'exception' => $e ]
			);
			return [];
		}

		// Key:instanceofenum: If object is an instance of an Enum type
		if ( $typeObject instanceof ZType && $typeObject->isEnumType() ) {
			$relatedZObjects[] = (object)[
				'zid' => $zid,
				'type' => $type,
				'key' => self::INSTANCEOFENUM_DB_KEY,
				'related_zid' => $type,
				'related_type' => ZTypeRegistry::Z_TYPE
			];
		}

		return $relatedZObjects;
	}
}
