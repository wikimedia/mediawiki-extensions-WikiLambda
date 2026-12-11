<?php
/**
 * WikiLambda dispatcher for calls to Z81/NLG Functions
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda;

use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZObjects\ZFunction;
use MediaWiki\Extension\WikiLambda\ZObjects\ZObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZReference;
use MediaWiki\Extension\WikiLambda\ZObjects\ZTypedList;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * Replaces each call to a Z81/NLG Function with a call to the Function that it selects for
 * the language of the call. The orchestrator does not know Z81, so this runs before each
 * function call, and before its cache key is made.
 */
class NlgFunctionDispatcher {

	/** @var array<string,ZObject|false> Inner objects fetched in this request, by ZID */
	private array $fetchedObjects = [];

	public function __construct(
		private readonly ZObjectStore $zObjectStore,
		private readonly ZLangRegistry $langRegistry,
		private readonly LoggerInterface $logger
	) {
	}

	/**
	 * @param mixed $zObject A function call, in canonical form
	 * @return mixed The function call, with each call to an NLG Function replaced
	 * @throws ZErrorException If a call to an NLG Function has no literal language
	 */
	public function dispatch( mixed $zObject ): mixed {
		$nlgFunctionZids = $this->zObjectStore->fetchNlgFunctionZids();
		if ( !$nlgFunctionZids ) {
			return $zObject;
		}
		// Do not keep objects from an earlier call; a job runner can live for hours.
		$this->fetchedObjects = [];
		return $this->rewrite( $zObject, array_flip( $nlgFunctionZids ), [] );
	}

	/**
	 * @param mixed $value
	 * @param array<string,int> $nlgFunctionZids
	 * @param stdClass[] $scopeCalls Calls to literal functions that enclose $value, innermost last
	 * @return mixed
	 * @throws ZErrorException
	 */
	private function rewrite( mixed $value, array $nlgFunctionZids, array $scopeCalls ): mixed {
		if ( is_array( $value ) ) {
			return array_map(
				fn ( $item ) => $this->rewrite( $item, $nlgFunctionZids, $scopeCalls ),
				$value
			);
		}
		if ( !( $value instanceof stdClass ) ) {
			return $value;
		}
		// A quoted value is data, so it must stay as it is.
		if ( ( $value->{ ZTypeRegistry::Z_OBJECT_TYPE } ?? null ) === ZTypeRegistry::Z_QUOTE ) {
			return $value;
		}

		$calledFunction = ZObjectUtils::isFunctionCall( $value )
			? ( $value->{ ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION } ?? null )
			: null;
		if ( is_string( $calledFunction ) && isset( $nlgFunctionZids[ $calledFunction ] ) ) {
			$value = $this->selectFunction( $value, $calledFunction, $scopeCalls );
		}

		// The body of a literal function can refer to the arguments of its call with Z18s.
		$isLiteralFunctionCall = $calledFunction instanceof stdClass;
		$rewritten = new stdClass();
		foreach ( get_object_vars( $value ) as $key => $child ) {
			$childScopeCalls = ( $isLiteralFunctionCall && $key === ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION )
				? [ ...$scopeCalls, $value ]
				: $scopeCalls;
			$rewritten->$key = $this->rewrite( $child, $nlgFunctionZids, $childScopeCalls );
		}
		return $rewritten;
	}

	/**
	 * @param stdClass $call
	 * @param string $nlgFunctionZid
	 * @param stdClass[] $scopeCalls
	 * @return stdClass The call to the selected Function, or the call unchanged if the ZID is
	 *   not an NLG Function now
	 * @throws ZErrorException
	 */
	private function selectFunction( stdClass $call, string $nlgFunctionZid, array $scopeCalls ): stdClass {
		$nlgFunction = $this->fetchInnerObject( $nlgFunctionZid );
		if ( !$nlgFunction || $nlgFunction->getZType() !== ZTypeRegistry::Z_NLG_FUNCTION ) {
			return $call;
		}

		// ZObjectFactory checks the shape of an NLG Function when it is saved.
		$argumentList = $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_ARGUMENTS );
		'@phan-var ZTypedList $argumentList';
		$arguments = $argumentList->getAsArray();
		$argumentKeys = self::getArgumentKeys( $arguments );
		$languageKey = null;
		foreach ( $arguments as $index => $argument ) {
			if ( $argument->getValueByKey( ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE )?->getZValue()
				=== ZTypeRegistry::Z_LANGUAGE
			) {
				$languageKey = $argumentKeys[ $index ];
			}
		}
		$language = $languageKey === null ? null : ( $call->$languageKey ?? null );
		$languageZid = $this->resolveLanguageZid( $language, $scopeCalls );
		if ( $languageZid === null ) {
			throw $this->createDispatchException(
				"The call to NLG Function $nlgFunctionZid has no literal language"
			);
		}

		$selectedZid = $this->selectFunctionZid( $nlgFunction, $languageZid );
		$selectedArgumentKeys = $this->fetchArgumentKeys( $selectedZid );
		$defaultZid = $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_DEFAULT )->getZValue();
		// An option's Function can change after the NLG Function is saved; the default still gives output.
		if ( count( $selectedArgumentKeys ?? [] ) !== count( $argumentKeys ) && $selectedZid !== $defaultZid ) {
			$this->logger->warning(
				__METHOD__ . ': NLG Function {nlgFunction} selected {function}, which it cannot call; '
					. 'it uses the default',
				[ 'nlgFunction' => $nlgFunctionZid, 'function' => $selectedZid ]
			);
			$selectedZid = $defaultZid;
			$selectedArgumentKeys = $this->fetchArgumentKeys( $selectedZid );
		}
		if ( $selectedArgumentKeys === null ) {
			throw $this->createDispatchException(
				"NLG Function $nlgFunctionZid selected $selectedZid, which is not a Function"
			);
		}
		if ( count( $selectedArgumentKeys ) !== count( $argumentKeys ) ) {
			throw $this->createDispatchException(
				"NLG Function $nlgFunctionZid selected $selectedZid, which does not take the same arguments"
			);
		}

		$selectedCall = [
			ZTypeRegistry::Z_OBJECT_TYPE => ZTypeRegistry::Z_FUNCTIONCALL,
			ZTypeRegistry::Z_FUNCTIONCALL_FUNCTION => $selectedZid,
		];
		foreach ( $argumentKeys as $index => $argumentKey ) {
			if ( property_exists( $call, $argumentKey ) ) {
				$selectedCall[ $selectedArgumentKeys[ $index ] ] = $call->$argumentKey;
			}
		}
		$this->logger->debug(
			__METHOD__ . ': NLG Function {nlgFunction} selected {function} for {language}',
			[ 'nlgFunction' => $nlgFunctionZid, 'function' => $selectedZid, 'language' => $languageZid ]
		);
		return (object)$selectedCall;
	}

	/**
	 * @param ZObject[] $arguments Z17/Argument declarations
	 * @return string[]
	 */
	private static function getArgumentKeys( array $arguments ): array {
		return array_map(
			static fn ( ZObject $argument ) =>
				$argument->getValueByKey( ZTypeRegistry::Z_ARGUMENTDECLARATION_ID )->getZValue(),
			$arguments
		);
	}

	/**
	 * @param string $functionZid
	 * @return string[]|null The argument keys, or null if the ZID is not a Function
	 */
	private function fetchArgumentKeys( string $functionZid ): ?array {
		$function = $this->fetchInnerObject( $functionZid );
		return $function instanceof ZFunction ? self::getArgumentKeys( $function->getArgumentDeclarations() ) : null;
	}

	/**
	 * Select the Function of the first enabled option for the language, or the default.
	 *
	 * @param ZObject $nlgFunction
	 * @param string $languageZid
	 * @return string
	 */
	private function selectFunctionZid( ZObject $nlgFunction, string $languageZid ): string {
		$options = $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_OPTIONS );
		'@phan-var ZTypedList $options';
		foreach ( $options->getAsArray() as $option ) {
			$enabled = $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_ENABLED )->getZValue();
			if ( $enabled === ZTypeRegistry::Z_BOOLEAN_TRUE
				&& in_array( $languageZid, $this->getOptionLanguageZids( $option ), true )
			) {
				return $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_FUNCTION )->getZValue();
			}
		}
		return $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_DEFAULT )->getZValue();
	}

	/**
	 * @param ZObject $option
	 * @return string[]
	 */
	private function getOptionLanguageZids( ZObject $option ): array {
		$languages = $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_LANGUAGES );
		if ( $languages instanceof ZReference ) {
			$languages = $this->fetchInnerObject( $languages->getZValue() );
		}
		if ( !( $languages instanceof ZTypedList ) ) {
			return [];
		}
		return array_map(
			static fn ( ZObject $language ) => $language->getZValue(),
			$languages->getAsArray()
		);
	}

	/**
	 * @param mixed $language The value of the language argument, in canonical form
	 * @param stdClass[] $scopeCalls
	 * @return string|null The ZID of the language, or null if it is not a literal value
	 */
	private function resolveLanguageZid( mixed $language, array $scopeCalls ): ?string {
		if ( is_string( $language ) ) {
			return ZObjectUtils::isValidZObjectReference( $language ) ? $language : null;
		}
		if ( !( $language instanceof stdClass ) ) {
			return null;
		}

		$type = $language->{ ZTypeRegistry::Z_OBJECT_TYPE } ?? null;
		if ( $type === ZTypeRegistry::Z_LANGUAGE ) {
			$code = self::getStringValue( $language->{ ZTypeRegistry::Z_LANGUAGE_CODE } ?? null );
			if ( $code === null ) {
				return null;
			}
			try {
				return $this->langRegistry->getLanguageZidFromCode( $code );
			} catch ( ZErrorException ) {
				return null;
			}
		}

		if ( $type === ZTypeRegistry::Z_ARGUMENTREFERENCE ) {
			$argumentKey = self::getStringValue( $language->{ ZTypeRegistry::Z_ARGUMENTREFERENCE_KEY } ?? null );
			// Find the innermost call that has this argument. Its value can itself
			// refer to an argument of a call further out.
			for ( $index = count( $scopeCalls ) - 1; $index >= 0; $index-- ) {
				if ( $argumentKey !== null && property_exists( $scopeCalls[ $index ], $argumentKey ) ) {
					return $this->resolveLanguageZid(
						$scopeCalls[ $index ]->$argumentKey,
						array_slice( $scopeCalls, 0, $index )
					);
				}
			}
		}

		return null;
	}

	/**
	 * @param mixed $string A Z6/String, in canonical form
	 * @return string|null
	 */
	private static function getStringValue( mixed $string ): ?string {
		if ( $string instanceof stdClass ) {
			$string = $string->{ ZTypeRegistry::Z_STRING_VALUE } ?? null;
		}
		return is_string( $string ) ? $string : null;
	}

	/**
	 * @param string $zid
	 * @return ZObject|false
	 */
	private function fetchInnerObject( string $zid ): ZObject|false {
		if ( !array_key_exists( $zid, $this->fetchedObjects ) ) {
			$content = $this->zObjectStore->fetchZObject( $zid );
			$this->fetchedObjects[ $zid ] = $content ? $content->getInnerZObject() : false;
		}
		return $this->fetchedObjects[ $zid ];
	}

	private function createDispatchException( string $message ): ZErrorException {
		$this->logger->info( __METHOD__ . ': {message}', [ 'message' => $message ] );
		// TODO (T440032): Use a specific Z50/Error type for this.
		return new ZErrorException( ZErrorFactory::createZErrorInstance(
			ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
			[ 'message' => $message ]
		) );
	}
}
