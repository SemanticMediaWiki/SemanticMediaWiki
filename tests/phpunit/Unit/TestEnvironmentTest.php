<?php

namespace SMW\Tests\Unit;

use InvalidArgumentException;
use JobQueueGroup;
use MediaWiki\MediaWikiServices;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\JobFactory;
use SMW\Services\ServicesFactory;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use stdClass;

/**
 * @covers \SMW\Tests\TestEnvironment
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class TestEnvironmentTest extends TestCase {

	private TestEnvironment $testEnvironment;

	protected function setUp(): void {
		parent::setUp();
		$this->testEnvironment = new TestEnvironment();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testRegisteredObjectReplacesTheService() {
		$store = $this->createStub( Store::class );

		$this->testEnvironment->registerObject( 'Store', $store );

		$this->assertSame( $store, MediaWikiServices::getInstance()->getService( 'SMW.Store' ) );
		$this->assertSame( $store, ServicesFactory::getInstance()->getStore() );
	}

	public function testRegisteredObjectReplacesTheSMWServiceRatherThanTheMediaWikiServiceOfThatName() {
		$jobFactory = $this->createStub( JobFactory::class );

		$this->testEnvironment->registerObject( 'JobFactory', $jobFactory );

		$this->assertSame( $jobFactory, MediaWikiServices::getInstance()->getService( 'SMW.JobFactory' ) );
	}

	public function testRegisteredCallableProvidesTheService() {
		$store = $this->createStub( Store::class );

		$this->testEnvironment->registerObject( 'Store', static fn ( ServicesFactory $servicesFactory ) => $store );

		$this->assertSame( $store, ServicesFactory::getInstance()->getStore() );
	}

	public function testRegisteredObjectReachesServiceBuiltBefore() {
		ServicesFactory::getInstance()->getJobQueue();

		$this->testEnvironment->registerObject( 'JobQueueGroup', $this->newJobQueueGroupWithUpdateJobs( 42 ) );

		$this->assertSame( [ 'smw.update' => 42 ], ServicesFactory::getInstance()->getJobQueue()->getQueueSizes() );
	}

	private function newJobQueueGroupWithUpdateJobs( int $count ): JobQueueGroup {
		$jobQueueGroup = $this->createStub( JobQueueGroup::class );
		$jobQueueGroup->method( 'getQueueSizes' )->willReturn( [ 'smw.update' => $count ] );

		return $jobQueueGroup;
	}

	public function testServiceBuiltWithARegisteredObjectIsNotUsedAfterTearDown() {
		$this->testEnvironment->registerObject( 'JobQueueGroup', $this->newJobQueueGroupWithUpdateJobs( 42 ) );
		$jobQueue = ServicesFactory::getInstance()->getJobQueue();

		$this->testEnvironment->tearDown();

		$this->assertNotSame( $jobQueue, ServicesFactory::getInstance()->getJobQueue() );
	}

	public function testConfigurationAddedAfterRegisteringAnObjectIsUsed() {
		$this->testEnvironment->registerObject( 'Store', $this->createStub( Store::class ) );
		ServicesFactory::getInstance()->getSettings();

		$this->testEnvironment->addConfiguration( 'smwgQMaxLimit', 42 );

		$this->assertSame( 42, ServicesFactory::getInstance()->getSettings()->get( 'smwgQMaxLimit' ) );
	}

	public function testTearDownRestoresTheServices() {
		$store = $this->createStub( Store::class );
		$jobQueueGroup = $this->createStub( JobQueueGroup::class );
		$this->testEnvironment->registerObject( 'Store', $store );
		$this->testEnvironment->registerObject( 'JobQueueGroup', $jobQueueGroup );

		$this->testEnvironment->tearDown();

		$this->assertInstanceOf( $GLOBALS['smwgDefaultStore'], ServicesFactory::getInstance()->getStore() );
		$this->assertNotSame( $jobQueueGroup, MediaWikiServices::getInstance()->getJobQueueGroup() );
	}

	public function testTearDownRestoresServicesThatAnotherEnvironmentReplaced() {
		( new TestEnvironment() )->registerObject( 'Store', $this->createStub( Store::class ) );

		$this->testEnvironment->tearDown();

		$this->assertInstanceOf( $GLOBALS['smwgDefaultStore'], ServicesFactory::getInstance()->getStore() );
	}

	public function testUnknownServiceIsRejected() {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'PageUpdater' );
		$this->testEnvironment->registerObject( 'PageUpdater', new stdClass() );
	}

}
