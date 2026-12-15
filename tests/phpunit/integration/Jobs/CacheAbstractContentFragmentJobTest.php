<?php

/**
 * WikiLambda integration test suite for the CacheAbstractContentFragmentJob class
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\Jobs;

use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiCaller;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRequest;
use MediaWiki\Extension\WikiLambda\Jobs\CacheAbstractContentFragmentJob;
use MediaWiki\Extension\WikiLambda\Tests\Integration\WikiLambdaAbstractModeIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\WikiLambda\Jobs\CacheAbstractContentFragmentJob
 * @group Database
 */
class CacheAbstractContentFragmentJobTest extends WikiLambdaAbstractModeIntegrationTestCase {

	private function buildJob( array $overrides = [] ): CacheAbstractContentFragmentJob {
		return new CacheAbstractContentFragmentJob( array_merge( [
			'fragment' => [ 'Z1K1' => 'Z7', 'Z7K1' => 'Z801' ],
			'qid' => 'Q42',
			'language' => 'Z1002',
			'datetime' => '20260410405000',
			'fragmentKey' => 'some-fragment-key'
		], $overrides ) );
	}

	public function testRun_success() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->with(
				[ 'Z1K1' => 'Z7', 'Z7K1' => 'Z801' ],
				'Q42',
				'Z1002',
				'20260410405000',
				'some-fragment-key'
			)
			->willReturn( [ 'success' => true, 'value' => '<b>rendered</b>' ] );

		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob();

		$this->assertTrue( $job->run() );
	}

	/**
	 * (T449037) The job charges the render to the caller who queued it.
	 */
	public function testRun_passesTheCaller() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->with(
				$this->anything(),
				$this->anything(),
				$this->anything(),
				$this->anything(),
				$this->anything(),
				false,
				new AbstractWikiCaller( 'Reader', true )
			)
			->willReturn( [ 'success' => true, 'value' => '<b>rendered</b>' ] );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob( [ 'caller' => [ 'name' => 'Reader', 'isNewbie' => true ] ] );

		$this->assertTrue( $job->run() );
	}

	// T434284 Make sure that any lingering jobs in the queue with the date
	// parameter can be properly executed with the new signature.
	public function testRun_success_dateParameter() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->with(
				[ 'Z1K1' => 'Z7', 'Z7K1' => 'Z801' ],
				'Q42',
				'Z1002',
				// method is called with full datetime built from
				// input date value and time set to 00:00:00
				'20260410000000',
				'some-fragment-key'
			)
			->willReturn( [ 'success' => true, 'value' => '<b>rendered</b>' ] );

		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = new CacheAbstractContentFragmentJob( [
			'fragment' => [ 'Z1K1' => 'Z7', 'Z7K1' => 'Z801' ],
			'qid' => 'Q42',
			'language' => 'Z1002',
			'date' => '2026-04-10',
			'fragmentKey' => 'some-fragment-key'
		] );

		$this->assertTrue( $job->run() );
	}

	public function testRun_failedRender_badRequest() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->willReturn( [
				'success' => false,
				'value' => [
					'msg' => 'bad request',
					'httpStatusCode' => '400'
				]
			] );

		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob();

		// Job returns true so that http 400 are not retried
		$this->assertTrue( $job->run() );
	}

	public function testRun_failedRender_serviceUnavailable() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->willReturn( [
				'success' => false,
				'value' => [
					'msg' => 'service unavailable',
					'httpStatusCode' => '503'
				]
			] );

		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob();

		// Job returns false so that http 503 are retried
		$this->assertFalse( $job->run() );
	}

	public function testRun_failedRender_tooManyRequests() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->willReturn( [
				'success' => false,
				'value' => [
					'msg' => 'too many requests',
					'httpStatusCode' => '429'
				]
			] );

		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob();

		// Job returns false so that http 429 are retried
		$this->assertFalse( $job->run() );
	}

	public function testIgnoreDuplicates() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob();

		$this->assertTrue( $job->ignoreDuplicates() );
	}

	public function testAllowRetries() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob();

		$this->assertTrue( $job->allowRetries() );
	}

	public function testGetDeduplicationInfo() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$job = $this->buildJob( [ 'caller' => [ 'name' => 'Reader', 'isNewbie' => false ] ] );

		$info = $job->getDeduplicationInfo();

		// Deduplication should only keep fragment-defining parameters
		$this->assertSame( 'Q42', $info[ 'params' ][ 'qid' ] );
		$this->assertSame( 'Z1002', $info[ 'params' ][ 'language' ] );
		$this->assertArrayHasKey( 'fragment', $info[ 'params' ] );

		// T434284 Assert that date and datetime are not part of the deduplication parameters
		$this->assertArrayNotHasKey( 'date', $info[ 'params' ] );
		$this->assertArrayNotHasKey( 'datetime', $info[ 'params' ] );
		// T449037 The first caller pays for a render that everyone then shares
		$this->assertArrayNotHasKey( 'caller', $info[ 'params' ] );
	}

	public function testDeduplication_identicalCollapses() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		// Should only be called once despite two jobs being pushed
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->willReturn( [ 'success' => true, 'value' => '<b>rendered</b>' ] );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$jobQueueGroup = $this->getServiceContainer()->getJobQueueGroup();

		// Push two jobs with all params identical
		$job1 = $this->buildJob();
		$job2 = $this->buildJob();

		$jobQueueGroup->push( $job1 );
		$jobQueueGroup->push( $job2 );

		// Queue should have deduplicated them to a single job
		$this->assertSame( 1, $jobQueueGroup->getQueueSizes()[ 'cacheAbstractContentFragment' ] );

		// Run and verify the queue is drained
		$this->runJobs( [ 'maxJobs' => 2 ], [ 'type' => 'cacheAbstractContentFragment' ] );
		$this->assertSame( 0, $jobQueueGroup->getQueueSizes()[ 'cacheAbstractContentFragment' ] );
	}

	public function testDeduplication_sameFragmentCollapses() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		// Should only be called once despite two jobs being pushed
		$mockRequest->expects( $this->once() )
			->method( 'fetchRenderedAWFragment' )
			->willReturn( [ 'success' => true, 'value' => '<b>rendered</b>' ] );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$jobQueueGroup = $this->getServiceContainer()->getJobQueueGroup();

		// Push two jobs with identical fragment-defining params but different cache keys
		$job1 = $this->buildJob();
		$job2 = $this->buildJob( [ 'fragmentKey' => 'different-fragment-key' ] );

		$jobQueueGroup->push( $job1 );
		$jobQueueGroup->push( $job2 );

		// Queue should have deduplicated them to a single job
		$this->assertSame( 1, $jobQueueGroup->getQueueSizes()[ 'cacheAbstractContentFragment' ] );

		// Run and verify the queue is drained
		$this->runJobs( [ 'maxJobs' => 2 ], [ 'type' => 'cacheAbstractContentFragment' ] );
		$this->assertSame( 0, $jobQueueGroup->getQueueSizes()[ 'cacheAbstractContentFragment' ] );
	}

	public function testDeduplication_differentFragmentKeepsBoth() {
		$mockRequest = $this->createMock( AbstractWikiRequest::class );
		// Should be called twice — once per distinct fragment
		$mockRequest->expects( $this->exactly( 2 ) )
			->method( 'fetchRenderedAWFragment' )
			->willReturn( [ 'success' => true, 'value' => '<b>rendered</b>' ] );
		$this->setService( 'AbstractWikiRequest', $mockRequest );

		$jobQueueGroup = $this->getServiceContainer()->getJobQueueGroup();

		$job1 = $this->buildJob();
		$job2 = $this->buildJob( [ 'qid' => 'Q99' ] );

		$jobQueueGroup->push( $job1 );
		$jobQueueGroup->push( $job2 );

		// Different QIDs mean different deduplication keys — both should be queued
		$this->assertSame( 2, $jobQueueGroup->getQueueSizes()[ 'cacheAbstractContentFragment' ] );

		// Run both
		$this->runJobs( [ 'maxJobs' => 2 ], [ 'type' => 'cacheAbstractContentFragment' ] );
		$this->assertSame( 0, $jobQueueGroup->getQueueSizes()[ 'cacheAbstractContentFragment' ] );
	}
}
