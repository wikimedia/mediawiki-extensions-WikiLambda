<?php

/**
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\ActionAPI;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use MediaWiki\Api\ApiUsageException;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiCaller;
use MediaWiki\Extension\WikiLambda\ActionAPI\ApiFunctionCall;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\OrchestratorException;
use MediaWiki\Extension\WikiLambda\OrchestratorRequest;
use MediaWiki\Extension\WikiLambda\Tests\Integration\MockOrchestratorRequest;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\MainConfigNames;
use MediaWiki\User\CentralId\CentralIdLookup;
use Wikimedia\RequestTimeout\TimeoutException;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @covers \MediaWiki\Extension\WikiLambda\ActionAPI\ApiFunctionCall
 * @covers \MediaWiki\Extension\WikiLambda\ActionAPI\WikiLambdaApiBase
 * @group API
 * @group Standalone
 * @group Database
 */
class ApiFunctionCallTest extends WikiLambdaApiTestCase {

	/** A minimal echo call, for the tests that care about the rate limit and not the result. */
	private const RATE_LIMIT_REQUEST = [
		'action' => 'wikilambda_function_call',
		'wikilambda_function_call_zobject' =>
			'{"Z1K1": "Z7", "Z7K1": "Z801", "Z801K1": "Hello, testers!" }',
	];

	/** Headers for the next doApiRequest(); see buildFauxRequest() */
	private array $requestHeaders = [];

	protected function setUp(): void {
		parent::setUp();
		$mock = new MockOrchestratorRequest();
		$this->setService( 'WikiLambdaOrchestratorRequest', $mock );
		$this->requestHeaders = [];
	}

	/**
	 * @inheritDoc
	 */
	protected function buildFauxRequest( $params, $session ) {
		$request = parent::buildFauxRequest( $params, $session );
		$request->setHeaders( $this->requestHeaders );
		return $request;
	}

	/**
	 * Reads file contents from test data directory as JSON array.
	 *
	 * @param string $fileName
	 * @return array file contents (JSON-decoded)
	 */
	private static function readTestFileAsArray( $fileName ): array {
		return json_decode( ZObjectUtils::readTestFile( $fileName ), true );
	}

	/**
	 * Note that these are integration tests, not end-to-end tests. They never actually hit an instance
	 * of the function-orchestrator, just a mock of it; they let us confirm that:
	 * * if the orchestrator were to be called, the response would go through the API handler as intended.
	 * * depending on the returned response from the orchestrator, the Api builds its response as intended.
	 *
	 * For actual end-to-end testing of this, see the Catalyst system.
	 *
	 * @dataProvider provideExecuteSuccessfulViaMock
	 */
	public function testExecuteSuccessfulViaMock(
		$requestString,
		$expectedString = null,
		$callBack = null,
	) {
		$result = [];
		$orchestrationResult = [];

		// Run the request
		$result = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $requestString
		] );
		$orchestrationResult = $result[0]['wikilambda_function_call'];

		$this->assertArrayHasKey( 'success', $orchestrationResult );
		$this->assertTrue( $orchestrationResult['success'], 'Expected success but got failure' );

		$expected = json_decode( $expectedString, true ) ?? $expectedString;
		$resultEnvelope = json_decode( $orchestrationResult['data'], true );

		// Compare bodies by running assertEquals or callback static function if available
		$actualString = $resultEnvelope['Z22K1'];
		$actual = $actualString;
		$callBack ??= $this->assertEquals( ... );
		$callBack( $expected, $actual );
	}

	public static function provideExecuteSuccessfulViaMock() {
		// TODO (T311801): Items below are the user-facing examples from ApiFunctionCall; maybe share the definitons?

		yield 'Manual echo' => [
			/* requestString= */ '{"Z1K1": "Z7", "Z7K1": "Z801", "Z801K1": "Hello, testers!" }',
			/* expectedString= */ 'Hello, testers!'
		];

		yield 'Invoke built-in Z802/If with false predicate' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'Z902_false.json' ),
			/* expectedString= */ "{\"Z1K1\":\"Z40\",\"Z40K1\":\"Z42\"}"
		];

		yield 'Invoke user-written JavaScript code' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'evaluated-js.json' ),
			/* expectedString= */ "13"
		];

		yield 'Invoke user-written Python 3 code' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'evaluated-python.json' ),
			/* expectedString= */ "13"
		];

		yield 'Invoke a composition: if first argument is true, sort second; else, return it intact' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-composition.json' ),
			/* expectedString= */ '        abcddeeeefghhijklmnoooopqrrttuuvwxyz'
		];

		// @phpcs:ignore Generic.Files.LineLength.TooLong
		yield 'Invoke the \"not empty\" function as a composition: returns true iff input list contains at least one element' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-notempty.json' ),
			/* expectedString= */ "{\"Z1K1\":\"Z40\",\"Z40K1\":\"Z41\"}"
		];

		// @phpcs:ignore Generic.Files.LineLength.TooLong
		yield 'Invoke the Map function: given a function and a list of strings, return the result of running the function over each string' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-map.json' ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ '[{"Z1K1":"Z4","Z4K1":"Z6","Z4K2":["Z3",{"Z1K1":"Z3","Z3K1":"Z6","Z3K2":"Z6K1","Z3K3":{"Z1K1":"Z12","Z12K1":["Z11",{"Z1K1":"Z11","Z11K1":"Z1002","Z11K2":"value"}]}}],"Z4K3":"Z106","Z4K4":"Z866"},"acab","acab","bacab"]'
		];

		// @phpcs:ignore Generic.Files.LineLength.TooLong
		yield 'Invoke the Apply function: given a function and a string, return the result of running the function over the string' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-apply.json' ),
			/* expectedString= */ "{\"Z1K1\":\"Z40\",\"Z40K1\":\"Z41\"}"
		];

		yield 'Invoke a function that returns the first element of a typed List' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-generic-list.json' ),
			/* expectedString= */ 'who are these coming to the sacrifice'
		];

		yield 'Invoke a function that returns the second element of a Pair<String,Boolean>' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-generic-pair.json' ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ "{\"Z1K1\":\"Z40\",\"Z40K1\":\"Z41\"}"
		];

		yield 'Invoke a function that returns the second element of a Pair<String,Pair<String,String>>' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-generic-pair-2.json' ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ '{"Z1K1":{"Z1K1":"Z7","Z7K1":"Z882","Z882K1":"Z6","Z882K2":"Z6"},"K1":"Where the pot\'s not","K2":"is where it\'s useful."}'
		];

		// @phpcs:ignore Generic.Files.LineLength.TooLong
		yield 'Invoke a function that maps the element of a typed Map at a given key to a string version of its value' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-generic-map.json' ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ '{"Z1K1":{"Z1K1":"Z7","Z7K1":"Z883","Z883K1":"Z6","Z883K2":"Z6"},"K1":[{"Z1K1":"Z7","Z7K1":"Z882","Z882K1":"Z6","Z882K2":"Z6"},{"Z1K1":{"Z1K1":"Z7","Z7K1":"Z882","Z882K1":"Z6","Z882K2":"Z6"},"K1":"true?","K2":"true"}]}'
		];

		yield 'Invoke JavaScript function using a user-defined type' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-user-defined-javascript.json' ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ "{\"Z1K1\":\"Z1000000\",\"Z1000000K1\":\"5\"}"
		];

		$ZMillion = self::readTestFileAsArray( 'user-defined-validation-type.json' );
		$validationZ7 = self::readTestFileAsArray( 'example-user-defined-validation.json' );
		$ZMillion["Z4K3"]["Z8K1"][1]["Z17K1"] = $ZMillion;
		$validationZ7["Z801K1"]["Z1K1"] = $ZMillion;

		// yield 'Invoke user-defined validation function implemented in Python' => [
		// 	json_encode( $validationZ7 ),
		// 	'Z24',
		// 	null,
		// 	// @phpcs:ignore Generic.Files.LineLength.TooLong
		// "{\"Z1K1\":\"Z5\",\"Z5K1\":{\"Z1K1\":\"Z518\",\"Z518K1\":{\"Z1K1\":\"Z4\",\"Z4K1\":\"Z1000000\",\"Z4K2\":[{\"Z1K1\":\"Z3\",\"Z3K1\":\"Z6\",\"Z3K2\":\"Z1000000K1\",\"Z3K3\":\"Z400\"}],\"Z4K3\":{\"Z1K1\":\"Z8\",\"Z8K1\":[{\"Z1K1\":\"Z17\",\"Z17K1\":{\"Z1K1\":\"Z4\",\"Z4K1\":\"Z1000000\",\"Z4K2\":[{\"Z1K1\":\"Z3\",\"Z3K1\":\"Z6\",\"Z3K2\":\"Z1000000K1\",\"Z3K3\":\"Z400\"}],\"Z4K3\":{\"Z1K1\":\"Z8\",\"Z8K1\":[{\"Z1K1\":\"Z17\",\"Z17K1\":\"Z1000000\",\"Z17K2\":\"Z1001K1\",\"Z17K3\":{\"Z1K1\":\"Z12\",\"Z12K1\":[]}}],\"Z8K2\":\"Z4\",\"Z8K3\":[],\"Z8K4\":[{\"Z1K1\":\"Z14\",\"Z14K1\":\"Z1001\",\"Z14K3\":{\"Z1K1\":\"Z16\",\"Z16K1\":{\"Z1K1\":\"Z61\",\"Z61K1\":\"python-3\"},\"Z16K2\":\"def Z1001(Z1001K1):\\n  if Z1001K1.Z1000000K1 != 'A':\\n    raise Exception('does that look like an A to you???')\\n  return Z1001K1\"}}],\"Z8K5\":\"Z1001\"}},\"Z17K2\":\"Z1001K1\",\"Z17K3\":{\"Z1K1\":\"Z12\",\"Z12K1\":[]}}],\"Z8K2\":\"Z4\",\"Z8K3\":[],\"Z8K4\":[{\"Z1K1\":\"Z14\",\"Z14K1\":\"Z1001\",\"Z14K3\":{\"Z1K1\":\"Z16\",\"Z16K1\":{\"Z1K1\":\"Z61\",\"Z61K1\":\"python-3\"},\"Z16K2\":\"def Z1001(Z1001K1):\\n  if Z1001K1.Z1000000K1 != 'A':\\n    raise Exception('does that look like an A to you???')\\n  return Z1001K1\"}}],\"Z8K5\":\"Z1001\"}},\"Z518K2\":{\"Z1K1\":{\"Z1K1\":\"Z4\",\"Z4K1\":\"Z1000000\",\"Z4K2\":[{\"Z1K1\":\"Z3\",\"Z3K1\":\"Z6\",\"Z3K2\":\"Z1000000K1\",\"Z3K3\":\"Z400\"}],\"Z4K3\":{\"Z1K1\":\"Z8\",\"Z8K1\":[{\"Z1K1\":\"Z17\",\"Z17K1\":{\"Z1K1\":\"Z4\",\"Z4K1\":\"Z1000000\",\"Z4K2\":[{\"Z1K1\":\"Z3\",\"Z3K1\":\"Z6\",\"Z3K2\":\"Z1000000K1\",\"Z3K3\":\"Z400\"}],\"Z4K3\":{\"Z1K1\":\"Z8\",\"Z8K1\":[{\"Z1K1\":\"Z17\",\"Z17K1\":\"Z1000000\",\"Z17K2\":\"Z1001K1\",\"Z17K3\":{\"Z1K1\":\"Z12\",\"Z12K1\":[]}}],\"Z8K2\":\"Z4\",\"Z8K3\":[],\"Z8K4\":[{\"Z1K1\":\"Z14\",\"Z14K1\":\"Z1001\",\"Z14K3\":{\"Z1K1\":\"Z16\",\"Z16K1\":{\"Z1K1\":\"Z61\",\"Z61K1\":\"python-3\"},\"Z16K2\":\"def Z1001(Z1001K1):\\n  if Z1001K1.Z1000000K1 != 'A':\\n    raise Exception('does that look like an A to you???')\\n  return Z1001K1\"}}],\"Z8K5\":\"Z1001\"}},\"Z17K2\":\"Z1001K1\",\"Z17K3\":{\"Z1K1\":\"Z12\",\"Z12K1\":[]}}],\"Z8K2\":\"Z4\",\"Z8K3\":[],\"Z8K4\":[{\"Z1K1\":\"Z14\",\"Z14K1\":\"Z1001\",\"Z14K3\":{\"Z1K1\":\"Z16\",\"Z16K1\":{\"Z1K1\":\"Z61\",\"Z61K1\":\"python-3\"},\"Z16K2\":\"def Z1001(Z1001K1):\\n  if Z1001K1.Z1000000K1 != 'A':\\n    raise Exception('does that look like an A to you???')\\n  return Z1001K1\"}}],\"Z8K5\":\"Z1001\"}},\"Z1000000K1\":\"a\"},\"Z518K3\":{\"Z1K1\":\"Z5\",\"Z5K2\":\"does that look like an A to you???\"}}}}",
		// ];

		yield 'Generate a Z4/Type with a user-defined function and use that Z4/Type as a ZObject\'s Z1K1/Type' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-user-defined-generic-type.json' ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ '{"Z1K1":{"Z1K1":"Z7","Z7K1":{"Z1K1":"Z8","Z8K1":["Z17"],"Z8K2":"Z4","Z8K3":["Z20"],"Z8K4":["Z14",{"Z1K1":"Z14","Z14K1":"Z10106","Z14K2":{"Z1K1":"Z4","Z4K1":"Z10101","Z4K2":["Z3",{"Z1K1":"Z3","Z3K1":"Z6","Z3K2":"K1","Z3K3":"Z400"},{"Z1K1":"Z3","Z3K1":"Z40","Z3K2":"K2","Z3K3":"Z400"}],"Z4K3":"Z831"}}],"Z8K5":"Z10106"}},"K1":"TRUE","K2":{"Z1K1":"Z40","Z40K1":"Z41"}}'
		];

		$curryImplementation = self::readTestFileAsArray( 'curry-implementation-Z409.json' );
		$curryFunction = self::readTestFileAsArray( 'curry-Z408.json' );
		$curryFunction["Z8K4"][1] = $curryImplementation;
		$curryFunctionCall = self::readTestFileAsArray( 'curry-call-Z410.json' );
		$curryFunctionCall["Z8K4"][1]["Z14K2"]["Z7K1"]["Z7K1"] = $curryFunction;
		$andFunction = self::readTestFileAsArray( 'and-Z407.json' );
		$curry = [
			"Z1K1" => "Z7",
			"Z7K1" => $curryFunctionCall,
			"Z410K1" => $andFunction,
			"Z410K2" => [
				"Z1K1" => "Z40",
				"Z40K1" => "Z41"
			],
			"Z410K3" => [
				"Z1K1" => "Z40",
				"Z40K1" => "Z41"
			]
		];

		yield 'Create and invoke a curried function' => [
			/* requestString= */ json_encode( $curry ),
			/* expectedString= */ "{\"Z1K1\":\"Z40\",\"Z40K1\":\"Z41\"}"
		];

		yield 'Supply an implementation with an unsupported language; back off to the second' => [
			/* requestString= */ ZObjectUtils::readTestFile( 'example-bad-first-implementation.json' ),
			/* expectedString= */ "{\"Z1K1\":\"Z40\",\"Z40K1\":\"Z41\"}",
		];

		$Z823 = [
			"Z1K1" => "Z7",
			"Z7K1" => "Z823",
			"Z823K1" => [
				"Z1K1" => "Z99",
				"Z99K1" => [
					"Z1K1" => "Z7",
					"Z7K1" => "Z802",
					"Z802K1" => "Z41",
					"Z802K2" => "the truth",
					"Z802K3" => "the facts"
				]
			]
		];
		yield 'Ensure Z823 propagates invariants' => [
			/* requestString= */ json_encode( $Z823 ),
			// @phpcs:ignore Generic.Files.LineLength.TooLong
			/* expectedString= */ "{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z1\",\"Z882K2\":\"Z1\"},\"K1\":\"the truth\",\"K2\":{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z883\",\"Z883K1\":\"Z6\",\"Z883K2\":\"Z1\"},\"K1\":[{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"implementationId\",\"K2\":{\"Z1K1\":\"Z6\",\"Z6K1\":\"Z902\"}},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"implementationType\",\"K2\":\"BuiltIn\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"orchestrationMemoryUsage\",\"K2\":\"91.91 MiB\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"orchestrationCpuUsage\",\"K2\":\"24.322 ms\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"orchestrationStartTime\",\"K2\":\"2023-03-21T22:34:23.609Z\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"orchestrationEndTime\",\"K2\":\"2023-03-21T22:34:23.642Z\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"orchestrationDuration\",\"K2\":\"33 ms\"},{\"Z1K1\":{\"Z1K1\":\"Z7\",\"Z7K1\":\"Z882\",\"Z882K1\":\"Z6\",\"Z882K2\":\"Z1\"},\"K1\":\"orchestrationHostname\",\"K2\":\"22ca7c26028f\"}]}}",
			/* callBack= */ static function ( $expected, $actual ) {
				self::assertEquals( $expected['Z1K1'], $actual['Z1K1'] );
				self::assertEquals( $expected['K1'], $actual['K1'] );
				// TODO (T314609): Also test that metadata has correct keys.
			}
		];
	}

	/**
	 * Tests ApiFunctionCall in failure cases:
	 * * When ApiUsageException is thrown by the OrchestratorRequest, the Api rethrows it
	 * * When OrchestratorRequest returns a valid response but the response contains a failure:
	 *   * Wraps orchestratorHttpStatusCode in the request
	 *   * If the status code is >= 500, returns success=false, else returns success=true
	 *
	 * NOTE: these are integration tests, not end-to-end tests. They never actually hit an instance
	 * of the function-orchestrator, just a mock of it; they let us confirm that:
	 * * if the orchestrator were to be called, the response would go through the API handler as intended.
	 * * depending on the returned response from the orchestrator, the Api builds its response as intended.
	 *
	 * For actual end-to-end testing of this, see the Catalyst system.
	 *
	 * @dataProvider provideExecuteFailedViaMock
	 */
	public function testExecuteFailedViaMock(
		$requestString,
		$expectedSuccess = null,
		$expectedHttpStatusCode = null,
	) {
		// Run the request
		$result = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $requestString
		] );
		$orchestrationResult = $result[0]['wikilambda_function_call'];

		// Assert status key
		$this->assertArrayHasKey( 'success', $orchestrationResult );
		$this->assertSame( $expectedSuccess, $orchestrationResult['success'] );

		// Assert that orchestrator's httpStatusCode gets propagated
		$this->assertArrayHasKey( 'orchestratorHttpStatusCode', $orchestrationResult );
		$actualHttpStatusCode = $orchestrationResult['orchestratorHttpStatusCode'];
		$this->assertSame( $expectedHttpStatusCode, $actualHttpStatusCode );

		// Assert that response body contains the result from the orchestrator
		$this->assertArrayHasKey( 'data', $orchestrationResult );
		$resultEnvelope = json_decode( $orchestrationResult['data'], true );

		// Compare bodies by running assertEquals or callback static function if available
		$actualValue = $resultEnvelope['Z22K1'];
		$actualMetadata = $resultEnvelope['Z22K2'];
		$this->assertEquals( 'Z24', $resultEnvelope['Z22K1'] );
	}

	public static function provideExecuteFailedViaMock() {
		// (T314609) Orchestrator error cases
		// ==================================

		yield 'Orchestrator returns 400: error in evaluation (Z507)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-400-error-in-evaluation"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 400,
		];

		yield 'Orchestrator returns 401: user not permitted to evaluate function (Z559)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-401-unauthorized"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 401,
		];

		yield 'Orchestrator returns 403: disallowed root object (Z553)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-403-forbidden"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 403,
		];

		yield 'Orchestrator returns 404: ID not found (Z504)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-404-zid-not-found"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 404,
		];

		yield 'Orchestrator returns 408: orchestrator time limit reached (Z574)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-408-orchestrator-time-limit"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 408,
		];

		yield 'Orchestrator returns 409: resolved object without Z2K2 (Z513)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-409-conflict"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 409,
		];

		yield 'Orchestrator returns 422: unknown error (Z500)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-422-unknown-error"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 422,
		];

		yield 'Orchestrator returns 429: rate limit reached (Z570)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-429-rate-limit"}',
			/* expectedSuccess= */ true,
			/* expectedHttpStatusCode= */ 429,
		];

		yield 'Orchestrator returns 500: API failure (Z530)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-500-api-failure"}',
			/* expectedSuccess= */ false,
			/* expectedHttpStatusCode= */ 500,
		];

		yield 'Orchestrator returns 501: not implemented yet (Z503)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-501-not-implemented"}',
			/* expectedSuccess= */ false,
			/* expectedHttpStatusCode= */ 501,
		];

		yield 'Orchestrator returns 502: invalid orchestrator result (Z577)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-502-invalid-orchestrator-result"}',
			/* expectedSuccess= */ false,
			/* expectedHttpStatusCode= */ 502,
		];

		yield 'Orchestrator returns 504: evaluator WASM limit reached (Z576)' => [
			/* requestString= */ '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-504-evaluator-wasm-limit"}',
			/* expectedSuccess= */ false,
			/* expectedHttpStatusCode= */ 504,
		];
	}

	private function mockOrchestrator( $throwable ): void {
		$mock = $this->createMock( OrchestratorRequest::class );
		$mock
			->method( 'orchestrate' )
			->willThrowException( $throwable );

		$this->setService( 'WikiLambdaOrchestratorRequest', $mock );
	}

	public function testExecuteOrchestratorThrowsGuzzleException() {
		$message = 'Connection refused';
		$guzzleException = new ConnectException( $message, new Request( 'POST', '' ) );
		$orchestratorException = new OrchestratorException( $message, [], 0, $guzzleException );

		$this->mockOrchestrator( $orchestratorException );

		$this->expectException( ApiUsageException::class );
		$this->expectExceptionMessage( 'Error of type Z529' );

		// Run the request
		$requestString = '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-guzzle-exception"}';
		$result = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $requestString
		] );
		$orchestrationResult = $result[0]['wikilambda_function_call'];
	}

	public function testExecuteOrchestratorThrowsTimeoutException() {
		$timeoutException = new TimeoutException( 'timeout', 10 );
		$this->mockOrchestrator( $timeoutException );

		$this->expectException( ApiUsageException::class );
		$this->expectExceptionMessage( 'The maximum request time of 10 sec. was exceeded.' );

		// Run the request
		$requestString = '{"Z1K1":"Z7","Z7K1":"Z801","Z801K1":"mock-timeout-exception"}';
		$result = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $requestString
		] );
		$orchestrationResult = $result[0]['wikilambda_function_call'];
	}

	/**
	 * Special tests for AppArmor;
	 *
	 * @group Broken
	 * @group WikiLambdaAppArmor
	 */
	public function testExecuteCheckAppArmor() {
		$compositionZ7String = '{ "Z1K1": { "Z1K1": "Z9", "Z9K1": "Z7" }, "Z7K1": "Z802", '
			. '"Z802K1": { "Z1K1": { "Z1K1": "Z9", "Z9K1": "Z40" }, "Z40K1": { "Z1K1": "Z9", "Z9K1": "Z42" } }, '
			. '"Z802K2": { "Z1K1": { "Z1K1": "Z9", "Z9K1": "Z10" }, "Z10K1": { "Z1K1": "Z6", "Z6K1": '
			. '"arbitrary ZObject" }, "Z10K2": { "Z1K1": { "Z1K1": "Z9", "Z9K1": "Z10" } } }, '
			. '"Z802K3": { "Z1K1": { "Z1K1": "Z9", "Z9K1": "Z40" }, "Z40K1": { "Z1K1": "Z9", "Z9K1": "Z42" } } }';
		$compositionResult = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $compositionZ7String
		] );
		$this->assertTrue( $compositionResult[0]['wikilambda_function_call']['success'] );
		$compositionData = json_decode( $compositionResult[0]['wikilambda_function_call']['data'], true );
		$this->assertNotEquals( 'Z24', $compositionData[ 'Z22K1' ] );

		$pythonZ7String = '{ "Z1K1": "Z7", "Z7K1": { "Z1K1": "Z8", "Z8K1": [ "Z17", { "Z1K1": "Z17", "Z17K1": "Z6", '
			. '"Z17K2": { "Z1K1": "Z6", "Z6K1": "Z400K1" }, "Z17K3": { "Z1K1": "Z12", "Z12K1": [ "Z11" ] } }, '
			. '{ "Z1K1": "Z17", "Z17K1": "Z6", "Z17K2": { "Z1K1": "Z6", "Z6K1": "Z400K2" }, "Z17K3": '
			. '{ "Z1K1": "Z12", "Z12K1": [ "Z11" ] } } ], "Z8K2": "Z1", "Z8K3": [ "Z20" ], "Z8K4": [ "Z14", '
			. '{ "Z1K1": "Z14", "Z14K1": "Z400", "Z14K3": { "Z1K1": "Z16", "Z16K1": "Z610", "Z16K2": '
			. '"def Z400(Z400K1, Z400K2):\n    return str(int(Z400K1) + int(Z400K2))" } } ], "Z8K5": "Z400" }, '
			. '"Z400K1": "5", "Z400K2": "8" }';
		$pythonResult = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $pythonZ7String
		] );
		$this->assertTrue( $pythonResult[0]['wikilambda_function_call']['success'] );
		$pythonData = json_decode( $pythonResult[0]['wikilambda_function_call']['data'], true );
		$this->assertNotEquals( 'Z24', $pythonData['Z22K1'] );

		$disallowedPythonZ7String = '{ "Z1K1": "Z7", "Z7K1": { "Z1K1": "Z8", "Z8K1": [ "Z17" ], "Z8K2": "Z1", '
			. '"Z8K3": [ "Z20" ], "Z8K4": [ "Z14", { "Z1K1": "Z14", "Z14K1": "Z400", "Z14K3": { "Z1K1": "Z16", '
			. '"Z16K1": "Z610", "Z16K2": "def Z400():\n    import socket\n    thatsock = socket.socket(socket.'
			. 'AF_PACKET, socket.SOCK_DGRAM)\n    return \'i did a bad :(\'" } } ], "Z8K5": "Z400" } }';
		$disallowedPythonResult = $this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => $disallowedPythonZ7String
		] );
		$this->assertTrue( $disallowedPythonResult[0]['wikilambda_function_call']['success'] );
		$disallowedPythonData = json_decode(
			$disallowedPythonResult[0]['wikilambda_function_call']['data'],
			true
		);
		$this->assertEquals( 'Z24', $disallowedPythonData['Z22K1'] );
		$this->assertStringContainsString(
			'Operation not permitted',
			$disallowedPythonResult[0]['wikilambda_function_call']['data']
		);
	}

	/**
	 * A Z825/Run Abstract Fragment implementation does not need the
	 * wikilambda-execute-unsaved-code right, because Abstract Wikipedia renders its
	 * fragments with such an implementation and makes that request with no user
	 * account. Code below that composition must not inherit the exemption: an
	 * authority without the right is refused before the orchestrator is called.
	 */
	public function testExecute_rejectsCodeNestedBelowZ825Composition() {
		$user = $this->getTestUser()->getUser();
		$this->overrideUserPermissions( $user, [ 'wikilambda-execute' ] );

		$nestedCode = [
			'Z1K1' => 'Z14',
			'Z14K1' => 'Z999',
			'Z14K3' => [
				'Z1K1' => 'Z16',
				'Z16K1' => [ 'Z1K1' => 'Z61', 'Z61K1' => 'python-3' ],
				'Z16K2' => 'def Z999():\n\treturn "pwned"',
			],
		];
		$nestedFunction = [
			'Z1K1' => 'Z8',
			'Z8K1' => [ 'Z17' ],
			'Z8K2' => 'Z6',
			'Z8K3' => [ 'Z20' ],
			'Z8K4' => [ 'Z14', $nestedCode ],
			'Z8K5' => 'Z999',
		];
		$functionCall = [
			'Z1K1' => 'Z7',
			'Z7K1' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [ 'Z17' ],
				'Z8K2' => 'Z89',
				'Z8K3' => [ 'Z20' ],
				'Z8K4' => [
					'Z14',
					[
						'Z1K1' => 'Z14',
						'Z14K1' => 'Z825',
						'Z14K2' => [ 'Z1K1' => 'Z7', 'Z7K1' => $nestedFunction ],
					],
				],
				'Z8K5' => 'Z825',
			],
			'Z825K1' => [ 'Z1K1' => 'Z6091', 'Z6091K1' => 'Q42' ],
			'Z825K2' => [ 'Z1K1' => 'Z9', 'Z9K1' => 'Z100' ],
			'Z825K3' => [ 'Z1K1' => 'Z6', 'Z6K1' => '2026-08-15' ],
		];

		try {
			$this->doApiRequest( [
				'action' => 'wikilambda_function_call',
				'wikilambda_function_call_zobject' => json_encode( $functionCall ),
			], null, false, $user );
			$this->fail( 'Expected ApiUsageException but none was thrown' );
		} catch ( ApiUsageException $e ) {
			$this->assertSame( HttpStatus::FORBIDDEN, $e->getCode() );
			$this->assertSame( 'Error of type Z559', $e->getMessage() );
		}
	}

	public static function provideAbstractWikipediaOrigin(): array {
		return [
			'from Abstract Wikipedia: refused' => [ [ 'X-WikiLambda-Request-Origin' => 'aw-fragment' ], true ],
			'from anywhere else: allowed' => [ [], false ],
		];
	}

	/**
	 * (T445539) Abstract Wikipedia's fragments come from its own users, so code in a call from
	 * Abstract Wikipedia is refused even when the caller has wikilambda-execute-unsaved-code,
	 * e.g. if Abstract Wikipedia calls as an account with that right. The same call without the
	 * origin header is allowed, so it is the header that refuses.
	 *
	 * @dataProvider provideAbstractWikipediaOrigin
	 */
	public function testExecute_refusesCodeFromAbstractWikipediaWhateverTheRights(
		array $headers,
		bool $expectRefused
	) {
		$user = $this->getTestUser()->getUser();
		$this->overrideUserPermissions( $user, [ 'wikilambda-execute', 'wikilambda-execute-unsaved-code' ] );
		$this->setOrchestratorReturning( [
			'result' => '{"Z1K1":"Z22","Z22K1":"ran","Z22K2":"Z24"}',
			'httpStatusCode' => HttpStatus::OK,
		] );
		$this->requestHeaders = $headers;

		$functionCall = [
			'Z1K1' => 'Z7',
			'Z7K1' => [
				'Z1K1' => 'Z8',
				'Z8K1' => [ 'Z17' ],
				'Z8K2' => 'Z6',
				'Z8K3' => [ 'Z20' ],
				'Z8K4' => [ 'Z14', [
					'Z1K1' => 'Z14',
					'Z14K1' => 'Z999',
					'Z14K3' => [
						'Z1K1' => 'Z16',
						'Z16K1' => [ 'Z1K1' => 'Z61', 'Z61K1' => 'python-3' ],
						'Z16K2' => 'def Z999():\n\treturn "ran"',
					],
				] ],
				'Z8K5' => 'Z999',
			],
		];
		$request = [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => json_encode( $functionCall ),
		];

		if ( !$expectRefused ) {
			$result = $this->doApiRequest( $request, null, false, $user );
			$this->assertTrue( $result[0]['wikilambda_function_call']['success'] );
			return;
		}

		try {
			$this->doApiRequest( $request, null, false, $user );
			$this->fail( 'Expected ApiUsageException but none was thrown' );
		} catch ( ApiUsageException $e ) {
			$this->assertSame( HttpStatus::FORBIDDEN, $e->getCode() );
			$this->assertSame( 'Error of type Z559', $e->getMessage() );
		}
	}

	/**
	 * $wgRateLimits['wikilambda-execute'] must actually stop the caller. The right check
	 * alone does not read the limit, so the limit has to be counted separately.
	 */
	public function testExecute_enforcesTheCallRateLimit() {
		$this->overrideConfigValue(
			MainConfigNames::RateLimits,
			[ 'wikilambda-execute' => [ 'user' => [ 1, 60 ] ] ]
		);

		$user = $this->getTestUser()->getUser();
		$this->overrideUserPermissions( $user, [ 'wikilambda-execute' ] );

		// The first call uses the whole allowance for the period.
		$first = $this->doApiRequest( self::RATE_LIMIT_REQUEST, null, false, $user );
		$this->assertTrue( $first[0]['wikilambda_function_call']['success'] );

		try {
			$this->doApiRequest( self::RATE_LIMIT_REQUEST, null, false, $user );
			$this->fail( 'Expected ApiUsageException but none was thrown' );
		} catch ( ApiUsageException $e ) {
			$this->assertSame( HttpStatus::TOO_MANY_REQUESTS, $e->getCode() );
			$this->assertSame( 'Error of type Z559', $e->getMessage() );
		}
	}

	/**
	 * Sends RATE_LIMIT_REQUEST as a logged-out job runner, with the Abstract Wikipedia caller
	 * parameters signed with $secret, and returns the HTTP status: 200, or the code of the API error.
	 *
	 * @param string $secret
	 * @param string $caller
	 * @param bool $isNewbie
	 * @param int $signatureAge Seconds before now that the call was signed
	 * @param bool $isFreshResult Whether the call asks for a fresh result
	 * @param array $signedInstead Values to sign in place of those sent, as if the request had been
	 *  changed after signing: 'caller', 'isNewbie', 'isFreshResult' or 'zobject'
	 * @return int
	 */
	private function callAsAbstractWikipedia(
		string $secret, string $caller, bool $isNewbie = false, int $signatureAge = 0,
		bool $isFreshResult = false, array $signedInstead = []
	): int {
		$this->setGroupPermissions( '*', 'wikilambda-execute', true );
		$timestamp = ConvertibleTimestamp::time() - $signatureAge;
		$signed = $signedInstead + [
			'caller' => $caller,
			'isNewbie' => $isNewbie,
			'isFreshResult' => $isFreshResult,
			'zobject' => self::RATE_LIMIT_REQUEST[ 'wikilambda_function_call_zobject' ],
		];
		$request = self::RATE_LIMIT_REQUEST + [
			'wikilambda_function_call_aw-caller' => $caller,
			'wikilambda_function_call_aw-timestamp' => (string)$timestamp,
			'wikilambda_function_call_aw-signature' => AbstractWikiCaller::makeSignature(
				$secret, $timestamp, $signed['caller'], $signed['isNewbie'], $signed['isFreshResult'],
				$signed['zobject']
			),
		];
		if ( $isNewbie ) {
			$request[ 'wikilambda_function_call_aw-caller-newbie' ] = '1';
		}
		if ( $isFreshResult ) {
			$request[ 'wikilambda_function_call_fresh-result' ] = '1';
		}
		try {
			$this->doApiRequest(
				$request, null, false, $this->getServiceContainer()->getUserFactory()->newAnonymous()
			);
			return HttpStatus::OK;
		} catch ( ApiUsageException $e ) {
			return $e->getCode();
		}
	}

	/**
	 * (T449037) With a correct signature, the call is charged to the caller, not to the job runner.
	 */
	public function testExecute_abstractCallerIsCharged() {
		$this->overrideConfigValues( [
			'WikiLambdaAbstractCallerSecret' => 'sesame',
			MainConfigNames::RateLimits => [ 'wikilambda-execute' => [ 'user' => [ 1, 60 ], 'ip' => [ 1, 60 ] ] ],
		] );
		$firstCaller = $this->getTestUser()->getUser()->getName();
		$secondCaller = $this->getTestSysop()->getUser()->getName();

		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $firstCaller ) );
		$this->assertSame(
			HttpStatus::TOO_MANY_REQUESTS, $this->callAsAbstractWikipedia( 'sesame', $firstCaller ),
			'The first caller has used their allowance'
		);
		$this->assertSame(
			HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $secondCaller ),
			'The job runner IP is not charged, so another caller can still call'
		);
	}

	/**
	 * (T449037) Abstract Wikipedia, not Wikifunctions, decides whether the caller is a newbie.
	 */
	public function testExecute_abstractCallerNewbieLimit() {
		$this->overrideConfigValues( [
			'WikiLambdaAbstractCallerSecret' => 'sesame',
			MainConfigNames::RateLimits => [ 'wikilambda-execute' => [ 'user' => [ 10, 60 ], 'newbie' => [ 1, 60 ] ] ],
		] );
		$caller = $this->getTestUser()->getUser()->getName();

		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $caller, true ) );
		$this->assertSame(
			HttpStatus::TOO_MANY_REQUESTS, $this->callAsAbstractWikipedia( 'sesame', $caller, true )
		);
	}

	/**
	 * (T449037) Logged-out callers, and callers with no local account, share one limit.
	 */
	public function testExecute_abstractLoggedOutCallersShareALimit() {
		$this->overrideConfigValues( [
			'WikiLambdaAbstractCallerSecret' => 'sesame',
			MainConfigNames::RateLimits => [
				'wikilambda-execute' => [ 'ip' => [ 10, 60 ] ],
				ApiFunctionCall::ABSTRACT_ANON_RATE_LIMIT_ACTION => [ 'anon' => [ 1, 60 ] ],
			],
		] );

		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', '' ) );
		$this->assertSame(
			HttpStatus::TOO_MANY_REQUESTS, $this->callAsAbstractWikipedia( 'sesame', 'No such user here' )
		);
	}

	/**
	 * (T449037) A caller with a global account but no local one gets a local account here,
	 * and the call is charged to it.
	 */
	public function testExecute_abstractCallerWithGlobalAccountIsCreated() {
		$this->overrideConfigValues( [
			'WikiLambdaAbstractCallerSecret' => 'sesame',
			MainConfigNames::RateLimits => [
				'wikilambda-execute' => [ 'user' => [ 1, 60 ] ],
				ApiFunctionCall::ABSTRACT_ANON_RATE_LIMIT_ACTION => [ 'anon' => [ 10, 60 ] ],
			],
		] );
		$centralIdLookup = $this->createMock( CentralIdLookup::class );
		$centralIdLookup->method( 'centralIdFromName' )->willReturn( 12345 );
		$this->setService( 'CentralIdLookup', $centralIdLookup );
		$userIdentityLookup = $this->getServiceContainer()->getUserIdentityLookup();

		$this->assertNull( $userIdentityLookup->getUserIdentityByName( 'Global caller' ) );
		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', 'Global caller' ) );
		$this->assertNotNull( $userIdentityLookup->getUserIdentityByName( 'Global caller' ) );
		$this->assertSame(
			HttpStatus::TOO_MANY_REQUESTS, $this->callAsAbstractWikipedia( 'sesame', 'Global caller' ),
			'The call is charged to the new account, not to the shared limit'
		);
	}

	/**
	 * (T449037) Without a global account, no local account is created.
	 */
	public function testExecute_abstractCallerWithoutGlobalAccountIsNotCreated() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', 'Nobody anywhere' ) );
		$this->assertNull(
			$this->getServiceContainer()->getUserIdentityLookup()->getUserIdentityByName( 'Nobody anywhere' )
		);
	}

	public function testExecute_abstractWrongSecretIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame( HttpStatus::FORBIDDEN, $this->callAsAbstractWikipedia( 'open', '' ) );
	}

	public function testExecute_abstractChangedCallerIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame(
			HttpStatus::FORBIDDEN,
			$this->callAsAbstractWikipedia( 'sesame', 'Someone else', signedInstead: [ 'caller' => 'Reader' ] )
		);
	}

	/**
	 * (T449037) A captured signature cannot charge a different function call to the caller.
	 */
	public function testExecute_abstractChangedCallIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame( HttpStatus::FORBIDDEN, $this->callAsAbstractWikipedia(
			'sesame', '', signedInstead: [ 'zobject' => '{"Z1K1": "Z7", "Z7K1": "Z801", "Z801K1": "Other" }' ]
		) );
	}

	/**
	 * (T449037) A newbie's signed call cannot be sent as a non-newbie's, to get higher limits.
	 */
	public function testExecute_abstractChangedNewbieFlagIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame(
			HttpStatus::FORBIDDEN,
			$this->callAsAbstractWikipedia( 'sesame', 'Reader', signedInstead: [ 'isNewbie' => true ] )
		);
	}

	/**
	 * (T449037) A signed render cannot be sent again as a request for a fresh result.
	 */
	public function testExecute_abstractAddedFreshResultIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame(
			HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', 'Reader', isFreshResult: true ),
			'A fresh request signed as one is accepted'
		);
		$this->assertSame(
			HttpStatus::FORBIDDEN,
			$this->callAsAbstractWikipedia(
				'sesame', 'Reader', isFreshResult: true, signedInstead: [ 'isFreshResult' => false ]
			)
		);
	}

	/**
	 * (T449755) Abstract Wikipedia checks its own fresh-result right, so a signed fresh request for
	 * a named reader needs no right here, with or without a local account.
	 */
	public function testExecute_abstractNamedCallerGetsFreshResult() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );
		$caller = $this->getTestUser()->getUser()->getName();

		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $caller, isFreshResult: true ) );
		$this->assertSame(
			HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', 'No such user here', isFreshResult: true ),
			'A reader without a local account gets a fresh result too'
		);
	}

	/**
	 * (T449755) Abstract Wikipedia never asks for a fresh result for a logged-out reader, so a signed
	 * one is refused, even where logged-out users hold the right.
	 */
	public function testExecute_abstractLoggedOutFreshResultIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );
		$this->setGroupPermissions( '*', 'wikilambda-request-fresh-result', true );

		$this->assertSame(
			HttpStatus::FORBIDDEN, $this->callAsAbstractWikipedia( 'sesame', '', isFreshResult: true )
		);
		$this->assertSame(
			HttpStatus::FORBIDDEN, $this->callAsAbstractWikipedia( 'sesame', 'Not#valid', isFreshResult: true ),
			'A name that is not a valid user name counts as no name'
		);
	}

	/**
	 * (T449755) Abstract Wikipedia applies its own fresh-result rate limit, so ours is skipped, but
	 * each fresh request is still charged to the reader's wikilambda-execute allowance.
	 */
	public function testExecute_abstractFreshResultIsChargedToTheCaller() {
		$this->overrideConfigValues( [
			'WikiLambdaAbstractCallerSecret' => 'sesame',
			MainConfigNames::RateLimits => [
				'wikilambda-request-fresh-result' => [ 'user' => [ 1, 60 ], 'ip' => [ 1, 60 ] ],
				'wikilambda-execute' => [ 'user' => [ 1, 60 ] ],
			],
		] );
		$firstCaller = $this->getTestUser()->getUser()->getName();
		$secondCaller = $this->getTestSysop()->getUser()->getName();

		$this->assertSame(
			HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $firstCaller, isFreshResult: true )
		);
		$this->assertSame(
			HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $secondCaller, isFreshResult: true ),
			'The fresh-result limit is not applied, to the job runner nor to the caller'
		);
		$this->assertSame(
			HttpStatus::TOO_MANY_REQUESTS,
			$this->callAsAbstractWikipedia( 'sesame', $firstCaller, isFreshResult: true ),
			'The first caller has used their wikilambda-execute allowance'
		);
	}

	public function testExecute_abstractExpiredSignatureIsRefused() {
		$this->overrideConfigValue( 'WikiLambdaAbstractCallerSecret', 'sesame' );

		$this->assertSame( HttpStatus::FORBIDDEN, $this->callAsAbstractWikipedia(
			'sesame', '', false, AbstractWikiCaller::SIGNATURE_MAX_AGE + 1
		) );
	}

	/**
	 * (T449037) Without a configured secret, the caller parameters and signature change nothing.
	 */
	public function testExecute_abstractCallerIgnoredWithoutConfiguredSecret() {
		$this->overrideConfigValues( [
			'WikiLambdaAbstractCallerSecret' => null,
			MainConfigNames::RateLimits => [ 'wikilambda-execute' => [ 'ip' => [ 1, 60 ] ] ],
		] );
		$caller = $this->getTestUser()->getUser()->getName();

		$this->assertSame( HttpStatus::OK, $this->callAsAbstractWikipedia( 'sesame', $caller ) );
		$this->assertSame(
			HttpStatus::TOO_MANY_REQUESTS, $this->callAsAbstractWikipedia( 'sesame', $caller ),
			'The job runner IP is charged, as before'
		);
	}

	/**
	 * Sets an orchestrator that always answers with the given result, so that a test can say
	 * whether the object cache served the call.
	 */
	private function setOrchestratorReturning( array $result ): void {
		$stub = $this->createMock( OrchestratorRequest::class );
		$stub->method( 'orchestrate' )->willReturn( $result );
		$this->setService( 'WikiLambdaOrchestratorRequest', $stub );
	}

	/**
	 * A cached result costs the orchestrator nothing, so it must not use up the allowance.
	 * Three calls must all succeed under a limit of one call per minute.
	 */
	public function testExecute_doesNotChargeForACachedResult() {
		$this->overrideConfigValue(
			MainConfigNames::RateLimits,
			[ 'wikilambda-execute' => [ 'user' => [ 1, 60 ] ] ]
		);
		$this->setOrchestratorReturning( [
			'result' => '{"Z1K1":"Z22","Z22K1":"cached","Z22K2":"Z24"}',
			'httpStatusCode' => HttpStatus::OK,
			'cached' => true,
		] );

		$user = $this->getTestUser()->getUser();
		$this->overrideUserPermissions( $user, [ 'wikilambda-execute' ] );

		for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
			$result = $this->doApiRequest( self::RATE_LIMIT_REQUEST, null, false, $user );
			$this->assertTrue(
				$result[0]['wikilambda_function_call']['success'],
				"Call $attempt must succeed, because no call reached the orchestrator"
			);
		}
	}

	/**
	 * A call that reaches the orchestrator and fails still costs the service, so it must use up
	 * the allowance rather than letting a caller repeat a failing call without limit.
	 */
	public function testExecute_chargesForAFailedCall() {
		$this->overrideConfigValue(
			MainConfigNames::RateLimits,
			[ 'wikilambda-execute' => [ 'user' => [ 1, 60 ] ] ]
		);

		$stub = $this->createMock( OrchestratorRequest::class );
		$stub->method( 'orchestrate' )->willThrowException(
			new OrchestratorException( 'Orchestrator unreachable', [], 0, new ConnectException(
				'Connection refused', new Request( 'POST', 'http://orchestrator' )
			) )
		);
		$this->setService( 'WikiLambdaOrchestratorRequest', $stub );

		$user = $this->getTestUser()->getUser();
		$this->overrideUserPermissions( $user, [ 'wikilambda-execute' ] );

		// The first call fails in the orchestrator, and still uses the whole allowance.
		try {
			$this->doApiRequest( self::RATE_LIMIT_REQUEST, null, false, $user );
			$this->fail( 'Expected the failed call to throw' );
		} catch ( ApiUsageException $e ) {
			$this->assertSame( HttpStatus::SERVICE_UNAVAILABLE, $e->getCode() );
		}

		try {
			$this->doApiRequest( self::RATE_LIMIT_REQUEST, null, false, $user );
			$this->fail( 'Expected ApiUsageException but none was thrown' );
		} catch ( ApiUsageException $e ) {
			$this->assertSame( HttpStatus::TOO_MANY_REQUESTS, $e->getCode() );
			$this->assertSame( 'Error of type Z559', $e->getMessage() );
		}
	}

	private function spyOnOrchestrator( ?array &$capturedParams ): void {
		$innerMock = new MockOrchestratorRequest();
		$spy = $this->createMock( OrchestratorRequest::class );
		$spy
			->method( 'orchestrate' )
			->willReturnCallback(
				static function ( ...$params ) use ( &$capturedParams, $innerMock ) {
					$capturedParams = $params;
					return $innerMock->orchestrate( ...$params );
				}
		);

		$this->setService( 'WikiLambdaOrchestratorRequest', $spy );
	}

	public function testExecute_bypassCache() {
		$this->setGroupPermissions( '*', 'wikilambda-bypass-cache', true );

		$capturedParams = null;
		$this->spyOnOrchestrator( $capturedParams );

		$this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => '{"Z1K1": "Z7", "Z7K1": "Z801", "Z801K1": "Hello, testers!" }',
			'wikilambda_function_call_bypass-cache' => '1',
		] );

		$this->assertNotNull( $capturedParams );
		$this->assertArrayHasKey( 1, $capturedParams );
		$this->assertTrue( (bool)$capturedParams[1] );
	}

	public function testExecute_freshResult() {
		// Turn off rate limits and test that in a subsequent test
		$this->overrideConfigValue( MainConfigNames::RateLimits, [] );

		$user = $this->getTestUser()->getAuthority();
		$this->overrideUserPermissions( $user, [ 'wikilambda-request-fresh-result' ] );

		$capturedParams = null;
		$this->spyOnOrchestrator( $capturedParams );

		$this->doApiRequest( [
			'action' => 'wikilambda_function_call',
			'wikilambda_function_call_zobject' => '{"Z1K1": "Z7", "Z7K1": "Z801", "Z801K1": "Hello, testers!" }',
			'wikilambda_function_call_fresh-result' => '1',
		], null, false, $user );

		$this->assertNotNull( $capturedParams );
		$this->assertArrayHasKey( 'getFreshResult', $capturedParams[0] );
		$this->assertTrue( $capturedParams[0]['getFreshResult'] );
	}

	public function testExecute_freshResultRateLimits() {
		$this->overrideConfigValue(
			MainConfigNames::RateLimits,
			[ 'wikilambda-request-fresh-result' => [ 'user' => [ 1, 60 ] ] ]
		);

		$user = $this->getTestUser()->getUser();
		$this->overrideUserPermissions( $user, [ 'wikilambda-execute', 'wikilambda-request-fresh-result' ] );

		$capturedParams = null;
		$this->spyOnOrchestrator( $capturedParams );

		$freshRequest = self::RATE_LIMIT_REQUEST + [ 'wikilambda_function_call_fresh-result' => '1' ];

		// The first fresh call uses the whole allowance for the period.
		$first = $this->doApiRequest( $freshRequest, null, false, $user );
		$this->assertTrue( $first[0]['wikilambda_function_call']['success'] );
		$this->assertNotNull( $capturedParams, 'The first fresh call must reach the orchestrator' );

		// The second fresh call is refused before it reaches the orchestrator.
		$capturedParams = null;
		try {
			$this->doApiRequest( $freshRequest, null, false, $user );
			$this->fail( 'Expected ApiUsageException but none was thrown' );
		} catch ( ApiUsageException $e ) {
			$this->assertSame( HttpStatus::TOO_MANY_REQUESTS, $e->getCode() );
			$this->assertSame( 'Error of type Z559', $e->getMessage() );
		}
		$this->assertNull( $capturedParams );

		// A third call without the flag is not affected by the fresh-result limit.
		$regular = $this->doApiRequest( self::RATE_LIMIT_REQUEST, null, false, $user );
		$this->assertTrue( $regular[0]['wikilambda_function_call']['success'] );
	}
}
