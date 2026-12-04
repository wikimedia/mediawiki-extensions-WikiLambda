<?php

/**
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\AbstractContent;

use MediaWiki\Tests\Logging\LogFormatterTestCase;

/**
 * @covers \MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiLogFormatter
 * @group Database
 */
class AbstractWikiLogFormatterTest extends LogFormatterTestCase {

	public static function provideLogDatabaseRows(): array {
		return [
			'Opt-out' => [
				'row' => [
					'type' => 'abstractwiki',
					'action' => 'optout',
					'title' => 'Douglas_Adams',
					'params' => [ '4::qid' => 'Q42' ],
				],
				'extra' => [
					'text' => 'User disabled showing the Abstract Wikipedia topic Q42 on page Douglas Adams',
					'api' => [ 'qid' => 'Q42' ],
				],
			],
			'Opt-out with reasons' => [
				'row' => [
					'type' => 'abstractwiki',
					'action' => 'optout',
					'title' => 'Douglas_Adams',
					'params' => [ '4::qid' => 'Q42', '6:array:reasons' => [ 'inaccurate', 'other' ] ],
				],
				'extra' => [
					'text' => 'User disabled showing the Abstract Wikipedia topic Q42 on page Douglas Adams '
						. '(reasons: Content is inaccurate or outdated, Other)',
					'api' => [ 'qid' => 'Q42', 'reasons' => [ 'inaccurate', 'other' ] ],
				],
			],
		];
	}

	/**
	 * @dataProvider provideLogDatabaseRows
	 */
	public function testLogDatabaseRows( array $row, array $extra ): void {
		$this->doTestLogFormatter( $row, $extra );
	}
}
