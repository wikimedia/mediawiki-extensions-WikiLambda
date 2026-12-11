<?php

namespace MediaWiki\Extension\WikiLambda\Tests\Integration;

use MediaWiki\Extension\WikiLambda\RESTAPI\FetchHandler;
use MediaWiki\Rest\RequestData;
use MediaWiki\Tests\Rest\Handler\HandlerTestTrait;

/**
 * @covers \MediaWiki\Extension\WikiLambda\RESTAPI\FetchHandler
 *
 * - {zids}
 * - {zids}/{revisions}
 *
 * - {zids}?language={language}
 * - {zids}?getDependencies={getDependencies}
 *
 * @group Standalone
 * @group Database
 */
class FetchHandlerTest extends WikiLambdaRepoModeIntegrationTestCase {
	use HandlerTestTrait;

	/** @var array */
	private $standardCall;

	protected function setUp(): void {
		parent::setUp();

		// First, we need to insert the ZObjects we're going to try to fetch
		$this->insertZids( [
			// Base types
			'Z1', 'Z2', 'Z6', 'Z8', 'Z17', 'Z40', 'Z41', 'Z42', 'Z60',
			// Languages we use
			'Z1002', 'Z1004'
		] );
		$this->registerLangs( [ 'en', 'fr' ] );

		$this->registerErrors( [ 'Z504' ] );
	}

	/**
	 * The simplest call, just getting one ZObject
	 */
	public function testExecute_basicFetch() {
		$request = new RequestData( [
			'pathParams' => [ 'zids' => 'Z8' ],
			'queryParams' => []
		] );
		$handler = new FetchHandler( $this->getServiceContainer()->getTracer() );

		$response = $this->executeHandler( $handler, $request );

		$this->assertEquals( 200, $response->getStatusCode() );

		$responseBody = $response->getBody()->getContents();

		$decodedContents = json_decode( $responseBody, true );
		$this->assertArrayHasKey( 'Z8', $decodedContents );

		$decodedSubContents = json_decode( $decodedContents['Z8'], true );
		$this->assertEquals( 'Z2', $decodedSubContents['Z1K1'] );
		$this->assertEquals( 'Z8', $decodedSubContents['Z2K1']['Z6K1'] );
	}

	/**
	 * Fetch two ZObjects at once
	 */
	public function testExecute_basicMultiFetch() {
		$request = new RequestData( [
			'pathParams' => [ 'zids' => 'Z8|Z2' ],
			'queryParams' => []
		] );
		$handler = new FetchHandler( $this->getServiceContainer()->getTracer() );

		$response = $this->executeHandler( $handler, $request );

		$this->assertEquals( 200, $response->getStatusCode() );

		$responseBody = $response->getBody()->getContents();

		$decodedContents = json_decode( $responseBody, true );
		$this->assertArrayHasKey( 'Z8', $decodedContents );
		$this->assertArrayHasKey( 'Z2', $decodedContents );

		$decodedSubContents = json_decode( $decodedContents['Z8'], true );
		$this->assertEquals( 'Z2', $decodedSubContents['Z1K1'] );
		$this->assertEquals( 'Z8', $decodedSubContents['Z2K1']['Z6K1'] );

		$decodedSubContents = json_decode( $decodedContents['Z2'], true );
		$this->assertEquals( 'Z2', $decodedSubContents['Z1K1'] );
		$this->assertEquals( 'Z2', $decodedSubContents['Z2K1']['Z6K1'] );
	}

	/**
	 * @return array<string,string> The fetched objects, as JSON, by ZID
	 */
	private function fetchWithDependencies( string $zid ): array {
		$request = new RequestData( [
			'pathParams' => [ 'zids' => $zid ],
			'queryParams' => [ 'getDependencies' => true ]
		] );
		$handler = new FetchHandler( $this->getServiceContainer()->getTracer() );

		$response = $this->executeHandler( $handler, $request );

		$this->assertEquals( 200, $response->getStatusCode() );
		return json_decode( $response->getBody()->getContents(), true );
	}

	public function testExecute_dependenciesOfNlgFunction() {
		// No group has this right by default
		$this->setGroupPermissions( 'sysop', 'wikilambda-create-nlg-function', true );
		$this->insertZids( [ 'Z4', 'Z81', 'Z82', 'Z96' ] );
		$testDataPath = dirname( __DIR__, 2 ) . '/test_data';
		foreach ( [
			'Z10014' => 'type-dependencies-Z10014.json',
			'Z10015' => 'type-dependencies-Z10015.json',
			'Z10017' => 'nlg-function-dependencies-Z10017.json',
			'Z10018' => 'nlg-function-dependencies-Z10018.json',
		] as $zid => $fileName ) {
			$this->editPage( $zid, file_get_contents( "$testDataPath/$fileName" ) );
		}

		$this->assertSame( [ 'Z10018', 'Z10015' ], array_keys( $this->fetchWithDependencies( 'Z10018' ) ) );
	}

	/**
	 * The type of an instance of a generic type is a function call, not a ZID
	 */
	public function testExecute_dependenciesOfGenericTypeInstance() {
		$this->insertZids( [ 'Z882' ] );
		$this->editPage( 'Z10019', json_encode( [
			'Z1K1' => 'Z2',
			'Z2K1' => [ 'Z1K1' => 'Z6', 'Z6K1' => 'Z10019' ],
			'Z2K2' => [
				'Z1K1' => [ 'Z1K1' => 'Z7', 'Z7K1' => 'Z882', 'Z882K1' => 'Z6', 'Z882K2' => 'Z6' ],
				'K1' => 'first',
				'K2' => 'second'
			],
			'Z2K3' => [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11' ] ],
			'Z2K4' => [ 'Z1K1' => 'Z32', 'Z32K1' => [ 'Z31' ] ],
			'Z2K5' => [ 'Z1K1' => 'Z12', 'Z12K1' => [ 'Z11' ] ]
		] ) );

		$this->assertSame( [ 'Z10019' ], array_keys( $this->fetchWithDependencies( 'Z10019' ) ) );
	}

	// TESTME: Revisions
	// TESTME: Language filtering
}
