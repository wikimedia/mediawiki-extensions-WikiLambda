<?php

/**
 * WikiLambda integration test suite for the NlgFunctionDispatcher class
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use MediaWiki\Extension\WikiLambda\NlgFunctionDispatcher;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZErrorFactory;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use Psr\Log\NullLogger;

/**
 * @covers \MediaWiki\Extension\WikiLambda\NlgFunctionDispatcher
 * @group Database
 */
class NlgFunctionDispatcherTest extends WikiLambdaRepoModeIntegrationTestCase {

	private const NLG_FUNCTION = 'Z10001';
	private const ENGLISH_FUNCTION = 'Z10011';
	private const DEFAULT_FUNCTION = 'Z10012';
	private const STORED_LIST_FUNCTION = 'Z10013';
	private const DISABLED_FUNCTION = 'Z10014';
	private const SHORT_FUNCTION = 'Z10015';
	private const MISSING_FUNCTION = 'Z10016';
	private const STORED_LANGUAGE_LIST = 'Z10020';

	protected function setUp(): void {
		parent::setUp();
		$this->insertZids( [ 'Z17', 'Z60', 'Z81', 'Z82', 'Z96' ] );
	}

	/**
	 * @param array $objectsByZid Inner objects of the store, by ZID
	 * @return NlgFunctionDispatcher
	 */
	private function makeDispatcher( array $objectsByZid ): NlgFunctionDispatcher {
		$store = $this->createMock( ZObjectStore::class );
		$store->method( 'fetchNlgFunctionZids' )->willReturn(
			array_keys( array_filter( $objectsByZid, static fn ( $inner ) => ( $inner['Z1K1'] ?? null ) === 'Z81' ) )
		);
		$store->method( 'fetchZObject' )->willReturnCallback(
			static function ( string $zid ) use ( $objectsByZid ) {
				if ( !isset( $objectsByZid[ $zid ] ) ) {
					return false;
				}
				return new ZObjectContent( json_encode( [
					'Z1K1' => 'Z2',
					'Z2K1' => [ 'Z1K1' => 'Z6', 'Z6K1' => $zid ],
					'Z2K2' => $objectsByZid[ $zid ],
					'Z2K3' => [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11' ] ],
				] ) );
			}
		);
		$langRegistry = $this->createMock( ZLangRegistry::class );
		$langRegistry->method( 'getLanguageZidFromCode' )->willReturnCallback( static function ( string $code ) {
			if ( $code !== 'en' ) {
				throw new ZErrorException( ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_LANG_NOT_FOUND, [ 'lang' => $code ]
				) );
			}
			return 'Z1002';
		} );
		return new NlgFunctionDispatcher( $store, $langRegistry, new NullLogger() );
	}

	private static function makeArgument( string $type, string $key ): array {
		$emptyLabel = [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11' ] ];
		return [ 'Z1K1' => 'Z17', 'Z17K1' => $type, 'Z17K2' => $key, 'Z17K3' => $emptyLabel ];
	}

	private static function makeFunction( string $zid, int $argumentCount = 2 ): array {
		$arguments = [ self::makeArgument( 'Z6', "{$zid}K1" ), self::makeArgument( 'Z60', "{$zid}K2" ) ];
		return [
			'Z1K1' => 'Z8',
			'Z8K1' => [ 'Z17', ...array_slice( $arguments, 0, $argumentCount ) ],
			'Z8K2' => 'Z89',
			'Z8K3' => [ 'Z20' ],
			'Z8K4' => [ 'Z14' ],
			'Z8K5' => $zid,
		];
	}

	private static function makeOption( $languages, string $functionZid, string $enabled ): array {
		return [ 'Z1K1' => 'Z82', 'Z82K1' => $languages, 'Z82K2' => $functionZid, 'Z82K3' => $enabled ];
	}

	private static function getStoreObjects(): array {
		$nlgFunction = self::NLG_FUNCTION;
		return [
			self::NLG_FUNCTION => [
				'Z1K1' => 'Z81',
				'Z81K1' => [
					'Z17',
					self::makeArgument( 'Z6', "{$nlgFunction}K1" ),
					self::makeArgument( 'Z60', "{$nlgFunction}K2" ),
				],
				'Z81K2' => 'Z89',
				'Z81K3' => [
					'Z82',
					self::makeOption( [ 'Z60', 'Z1003' ], self::DISABLED_FUNCTION, 'Z42' ),
					self::makeOption( [ 'Z60', 'Z1002' ], self::ENGLISH_FUNCTION, 'Z41' ),
					self::makeOption( self::STORED_LANGUAGE_LIST, self::STORED_LIST_FUNCTION, 'Z41' ),
					self::makeOption( [ 'Z60', 'Z1005' ], self::SHORT_FUNCTION, 'Z41' ),
					self::makeOption( [ 'Z60', 'Z1007' ], self::MISSING_FUNCTION, 'Z41' ),
				],
				'Z81K4' => self::DEFAULT_FUNCTION,
				'Z81K5' => [ 'Z1K1' => 'Z96', 'Z96K1' => self::NLG_FUNCTION ],
			],
			self::ENGLISH_FUNCTION => self::makeFunction( self::ENGLISH_FUNCTION ),
			self::DEFAULT_FUNCTION => self::makeFunction( self::DEFAULT_FUNCTION ),
			self::STORED_LIST_FUNCTION => self::makeFunction( self::STORED_LIST_FUNCTION ),
			self::DISABLED_FUNCTION => self::makeFunction( self::DISABLED_FUNCTION ),
			self::SHORT_FUNCTION => self::makeFunction( self::SHORT_FUNCTION, 1 ),
			self::STORED_LANGUAGE_LIST => [ 'Z60', 'Z1003', 'Z1004' ],
		];
	}

	private static function makeNlgCall( $language ): array {
		return [
			'Z1K1' => 'Z7',
			'Z7K1' => self::NLG_FUNCTION,
			self::NLG_FUNCTION . 'K1' => 'some text',
			self::NLG_FUNCTION . 'K2' => $language,
		];
	}

	private static function makeSelectedCall( string $functionZid, $language ): array {
		return [
			'Z1K1' => 'Z7',
			'Z7K1' => $functionZid,
			"{$functionZid}K1" => 'some text',
			"{$functionZid}K2" => $language,
		];
	}

	private static function toCanonical( array $zObject ) {
		return json_decode( json_encode( $zObject ) );
	}

	/**
	 * @dataProvider provideDispatch
	 */
	public function testDispatch( array $call, array $expectedCall ) {
		$dispatcher = $this->makeDispatcher( self::getStoreObjects() );
		$this->assertEquals(
			self::toCanonical( $expectedCall ),
			$dispatcher->dispatch( self::toCanonical( $call ) )
		);
	}

	public static function provideDispatch() {
		yield 'enabled option for the language' => [
			self::makeNlgCall( 'Z1002' ),
			self::makeSelectedCall( self::ENGLISH_FUNCTION, 'Z1002' ),
		];
		yield 'disabled option for the language, so the next enabled option' => [
			self::makeNlgCall( 'Z1003' ),
			self::makeSelectedCall( self::STORED_LIST_FUNCTION, 'Z1003' ),
		];
		yield 'language in a stored list' => [
			self::makeNlgCall( 'Z1004' ),
			self::makeSelectedCall( self::STORED_LIST_FUNCTION, 'Z1004' ),
		];
		yield 'no option for the language, so the default' => [
			self::makeNlgCall( 'Z1006' ),
			self::makeSelectedCall( self::DEFAULT_FUNCTION, 'Z1006' ),
		];
		yield 'option Function takes other arguments, so the default' => [
			self::makeNlgCall( 'Z1005' ),
			self::makeSelectedCall( self::DEFAULT_FUNCTION, 'Z1005' ),
		];
		yield 'option Function is missing, so the default' => [
			self::makeNlgCall( 'Z1007' ),
			self::makeSelectedCall( self::DEFAULT_FUNCTION, 'Z1007' ),
		];
		yield 'literal language object' => [
			self::makeNlgCall( [ 'Z1K1' => 'Z60', 'Z60K1' => 'en' ] ),
			self::makeSelectedCall( self::ENGLISH_FUNCTION, [ 'Z1K1' => 'Z60', 'Z60K1' => 'en' ] ),
		];
		yield 'call in an argument of another call' => [
			[ 'Z1K1' => 'Z7', 'Z7K1' => 'Z10050', 'Z10050K1' => self::makeNlgCall( 'Z1002' ) ],
			[
				'Z1K1' => 'Z7',
				'Z7K1' => 'Z10050',
				'Z10050K1' => self::makeSelectedCall( self::ENGLISH_FUNCTION, 'Z1002' )
			],
		];
		$quotedCall = [
			'Z1K1' => 'Z7',
			'Z7K1' => 'Z10050',
			'Z10050K1' => [ 'Z1K1' => 'Z99', 'Z99K1' => self::makeNlgCall( 'Z1002' ) ],
		];
		yield 'call in a quote' => [ $quotedCall, $quotedCall ];
		$pairType = [ 'Z1K1' => 'Z7', 'Z7K1' => 'Z882', 'Z882K1' => 'Z6', 'Z882K2' => 'Z6' ];
		$typedPairCall = [
			'Z1K1' => 'Z7',
			'Z7K1' => 'Z10050',
			'Z10050K1' => [ 'Z1K1' => $pairType, 'K1' => 'a', 'K2' => 'b' ],
		];
		yield 'call with a typed pair' => [ $typedPairCall, $typedPairCall ];
		yield 'call with no NLG Function' => [
			[ 'Z1K1' => 'Z7', 'Z7K1' => 'Z10050', 'Z10050K1' => 'Z1002' ],
			[ 'Z1K1' => 'Z7', 'Z7K1' => 'Z10050', 'Z10050K1' => 'Z1002' ],
		];

		// Like the Z825 call that renders an abstract fragment
		$languageReference = [ 'Z1K1' => 'Z18', 'Z18K1' => 'Z825K2' ];
		$makeFragmentCall = static fn ( array $compositionCall ) => [
			'Z1K1' => 'Z7',
			'Z7K1' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [ 'Z17' ],
				'Z8K2' => 'Z89',
				'Z8K3' => [ 'Z20' ],
				'Z8K4' => [ 'Z14', [ 'Z1K1' => 'Z14', 'Z14K1' => 'Z825', 'Z14K2' => $compositionCall ] ],
				'Z8K5' => 'Z825',
			],
			'Z825K2' => 'Z1002',
		];
		yield 'language as an argument reference to an enclosing literal function call' => [
			$makeFragmentCall( self::makeNlgCall( $languageReference ) ),
			$makeFragmentCall( self::makeSelectedCall( self::ENGLISH_FUNCTION, $languageReference ) ),
		];
	}

	public function testDispatch_noNlgFunctions() {
		$dispatcher = $this->makeDispatcher( [] );
		$call = self::toCanonical( self::makeNlgCall( 'Z1002' ) );
		$this->assertSame( $call, $dispatcher->dispatch( $call ) );
	}

	public function testDispatch_listedZidIsNotNlgFunction() {
		$store = $this->createMock( ZObjectStore::class );
		$store->method( 'fetchNlgFunctionZids' )->willReturn( [ self::ENGLISH_FUNCTION ] );
		$store->method( 'fetchZObject' )->willReturn( false );
		$dispatcher = new NlgFunctionDispatcher( $store, $this->createMock( ZLangRegistry::class ), new NullLogger() );

		$call = self::makeSelectedCall( self::ENGLISH_FUNCTION, 'Z1002' );
		$this->assertEquals( self::toCanonical( $call ), $dispatcher->dispatch( self::toCanonical( $call ) ) );
	}

	/**
	 * @dataProvider provideDispatch_error
	 */
	public function testDispatch_error( array $call, string $expectedMessage, ?string $defaultZid = null ) {
		$storeObjects = self::getStoreObjects();
		if ( $defaultZid !== null ) {
			$storeObjects[ self::NLG_FUNCTION ]['Z81K4'] = $defaultZid;
		}
		$dispatcher = $this->makeDispatcher( $storeObjects );
		try {
			$dispatcher->dispatch( self::toCanonical( $call ) );
			$this->fail( 'The call was dispatched' );
		} catch ( ZErrorException $e ) {
			$this->assertStringContainsString( $expectedMessage, json_encode( $e->getZError()->getSerialized() ) );
		}
	}

	public static function provideDispatch_error() {
		yield 'language from a function call' => [
			self::makeNlgCall( [ 'Z1K1' => 'Z7', 'Z7K1' => 'Z10050' ] ),
			'has no literal language',
		];
		yield 'argument reference with no enclosing call' => [
			self::makeNlgCall( [ 'Z1K1' => 'Z18', 'Z18K1' => 'Z825K2' ] ),
			'has no literal language',
		];
		yield 'unknown language code' => [
			self::makeNlgCall( [ 'Z1K1' => 'Z60', 'Z60K1' => 'xx' ] ),
			'has no literal language',
		];
		yield 'default Function takes other arguments' => [
			self::makeNlgCall( 'Z1006' ),
			'which does not take the same arguments',
			self::SHORT_FUNCTION,
		];
		yield 'default Function is missing' => [
			self::makeNlgCall( 'Z1006' ),
			'which is not a Function',
			self::MISSING_FUNCTION,
		];
		yield 'option and default Functions are missing' => [
			self::makeNlgCall( 'Z1007' ),
			'selected ' . self::MISSING_FUNCTION . ', which is not a Function',
			self::MISSING_FUNCTION,
		];
	}
}
