<?php

namespace SMW\Tests\Unit\MediaWiki\Api\Tasks;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Api\Tasks\UpdateTask;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\UpdateJob;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\MediaWiki\Api\Tasks\UpdateTask
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class UpdateTaskTest extends TestCase {

	private $jobFactory;
	private $testEnvironment;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->jobFactory = $this->getMockBuilder( JobFactory::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$instance = new UpdateTask( $this->jobFactory );

		$this->assertInstanceOf(
			UpdateTask::class,
			$instance
		);
	}

	public function testProcess() {
		$updateJob = $this->getMockBuilder( UpdateJob::class )
			->disableOriginalConstructor()
			->getMock();

		$updateJob->expects( $this->atLeastOnce() )
			->method( 'run' );

		$this->jobFactory->expects( $this->atLeastOnce() )
			->method( 'newUpdateJob' )
			->willReturn( $updateJob );

		$instance = new UpdateTask(
			$this->jobFactory
		);

		$instance->process( [ 'subject' => 'Foo#0##', 'ref' => [ 'Bar' ] ] );
	}

	public function testRequestWithoutRefsRunsOneUpdate() {
		$instance = new UpdateTask( $this->jobFactoryReturning( $this->updateJobExpecting( 'run', 1 ) ) );

		$instance->process( [ 'subject' => 'Foo#0##' ] );
	}

	public function testRequestRunsOneUpdatePerRef() {
		$instance = new UpdateTask( $this->jobFactoryReturning( $this->updateJobExpecting( 'run', 3 ) ) );

		$instance->process( [ 'subject' => 'Foo#0##', 'ref' => [ 'a', 'b', 'c' ] ] );
	}

	public function testRequestRunsAtMostTenUpdatesWhateverTheNumberOfRefs() {
		$instance = new UpdateTask( $this->jobFactoryReturning( $this->updateJobExpecting( 'run', 10 ) ) );

		$instance->process( [ 'subject' => 'Foo#0##', 'ref' => range( 1, 1000 ) ] );
	}

	public function testPostedRequestQueuesAtMostTenUpdatesWhateverTheNumberOfRefs() {
		$instance = new UpdateTask( $this->jobFactoryReturning( $this->updateJobExpecting( 'insert', 10 ) ) );

		$instance->process( [ 'subject' => 'Foo#0##', 'post' => true, 'ref' => range( 1, 1000 ) ] );
	}

	private function updateJobExpecting( string $method, int $times ): UpdateJob {
		$updateJob = $this->createMock( UpdateJob::class );

		$updateJob->expects( $this->exactly( $times ) )
			->method( $method );

		return $updateJob;
	}

	private function jobFactoryReturning( UpdateJob $updateJob ): JobFactory {
		$jobFactory = $this->createStub( JobFactory::class );
		$jobFactory->method( 'newUpdateJob' )->willReturn( $updateJob );

		return $jobFactory;
	}

}
