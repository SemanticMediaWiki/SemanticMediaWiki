<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use JobQueue;
use JobQueueDB;
use JobSpecification;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Jobs\ChangePropagationDispatchJob;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * Uses the database job queue: in the in-memory queue that integration tests default to, a job superseded by a
 * newer root job never pops as a no-op.
 *
 * @covers \SMW\MediaWiki\Jobs\ChangePropagationDispatchJob
 * @covers \SMW\MediaWiki\Job
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class RepeatedChangePropagationDispatchTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->overrideConfigValue( MainConfigNames::JobTypeConf, [ 'default' => [ 'class' => JobQueueDB::class ] ] );
	}

	public function testSameChangeAgainBeforeItsChunkJobRanLeavesOneChunkJobThatRuns(): void {
		$this->dispatchTwice( 'Same_change_twice', [ '_PVAL' ], [ '_PVAL' ] );

		$this->assertSame( [ 'runs' ], $this->popChunkJobs() );
	}

	public function testDifferentChangesToTheSamePagesEachLeaveAChunkJobThatRuns(): void {
		$this->dispatchTwice( 'Forced_then_shallow_change', [ '_PVAL' ], [ '_SUBP' ] );

		$this->assertSame( [ 'runs', 'runs' ], $this->popChunkJobs() );
	}

	/**
	 * Job queues outside MediaWiki core, such as EventBus, read them from the parameters
	 */
	public function testChunkJobsCarryNoRootJobParameters(): void {
		$this->runFirstDispatchStage( 'Single_change', [ '_PVAL' ] );

		$this->assertArrayNotHasKey( 'rootJobSignature', $this->chunkJobQueue()->pop()->getParams() );
	}

	public function testChunkJobsQueuedBeforeTheUpgradeEachRun(): void {
		$this->inConsecutiveSeconds(
			fn () => $this->queueChunkJobAsBeforeTheUpgrade( 'Queued_before_upgrade', [ '_PVAL' ] ),
			fn () => $this->queueChunkJobAsBeforeTheUpgrade( 'Queued_before_upgrade', [ '_SUBP' ] )
		);

		$this->assertSame( [ 'runs', 'runs' ], $this->popChunkJobs() );
	}

	private function dispatchTwice( string $property, array $firstDiffKeys, array $secondDiffKeys ): void {
		$this->inConsecutiveSeconds(
			fn () => $this->runFirstDispatchStage( $property, $firstDiffKeys ),
			fn () => $this->runFirstDispatchStage( $property, $secondDiffKeys )
		);
	}

	/**
	 * The second call gets a later timestamp, as it would in a later request.
	 */
	private function inConsecutiveSeconds( callable $first, callable $second ): void {
		ConvertibleTimestamp::setFakeTime( '20261220120000' );
		$first();

		ConvertibleTimestamp::setFakeTime( '20261220120001' );
		$second();
	}

	private function runFirstDispatchStage( string $property, array $diffKeys ): void {
		ServicesFactory::getInstance()->getJobFactory()->newChangePropagationDispatchJob(
			Title::makeTitle( SMW_NS_PROPERTY, $property ),
			[ 'diffKeys' => $diffKeys ]
		)->run();
	}

	/**
	 * Earlier versions keyed the root job on the chunk's page list
	 */
	private function queueChunkJobAsBeforeTheUpgrade( string $property, array $diffKeys ): void {
		$title = Title::makeTitle( SMW_NS_PROPERTY, $property );
		$pageList = WikiPage::newFromTitle( $title )->getHash();

		MediaWikiServices::getInstance()->getJobQueueGroup()->push( new JobSpecification(
			'smw.changePropagationDispatch',
			[
				'data' => $pageList,
				'diffKeys' => $diffKeys,
				'rootJobIsSelf' => true,
				'rootJobSignature' => sha1( $pageList ),
				'rootJobTimestamp' => wfTimestampNow(),
			],
			[],
			$title
		) );
	}

	/**
	 * @return string[] For each job a job runner would get, whether it runs; a job superseded by a newer root job
	 *  pops as a no-op
	 */
	private function popChunkJobs(): array {
		$queue = $this->chunkJobQueue();
		$jobs = [];

		$job = $queue->pop();

		while ( $job ) {
			$jobs[] = $job instanceof ChangePropagationDispatchJob ? 'runs' : 'no-op';
			$queue->ack( $job );
			$job = $queue->pop();
		}

		return $jobs;
	}

	private function chunkJobQueue(): JobQueue {
		return MediaWikiServices::getInstance()->getJobQueueGroup()->get( 'smw.changePropagationDispatch' );
	}

}
