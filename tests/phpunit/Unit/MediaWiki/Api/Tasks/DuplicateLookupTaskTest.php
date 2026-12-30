<?php

namespace SMW\Tests\Unit\MediaWiki\Api\Tasks;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Api\Tasks\DuplicateLookupTask;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * @covers \SMW\MediaWiki\Api\Tasks\DuplicateLookupTask
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class DuplicateLookupTaskTest extends TestCase {

	private $store;
	private $cache;
	private $testEnvironment;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$instance = new DuplicateLookupTask( $this->store, $this->cache );

		$this->assertInstanceOf(
			DuplicateLookupTask::class,
			$instance
		);
	}

	public function testProcess() {
		$this->cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();

		$this->cache->expects( $this->once() )
			->method( 'get' )
			->willReturn( false );

		$this->cache->expects( $this->once() )
			->method( 'set' );

		$entityTable = $this->getMockBuilder( EntityIdManager::class )
			->disableOriginalConstructor()
			->getMock();

		$entityTable->expects( $this->atLeastOnce() )
			->method( 'findDuplicates' )
			->willReturn( [] );

		$store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->getMock();

		$store->expects( $this->atLeastOnce() )
			->method( 'getObjectIds' )
			->willReturn( $entityTable );

		$instance = new DuplicateLookupTask(
			$store,
			$this->cache
		);

		$instance->process( [] );
	}

	public function testCountIsTheNumberOfDuplicatesInAllTables(): void {
		$entityTable = $this->createMock( EntityIdManager::class );
		$entityTable->method( 'findDuplicates' )->willReturn( [
			'smw_object_ids' => [ [ 'count' => 2, 'smw_title' => 'Foo' ], [ 'count' => 3, 'smw_title' => 'Bar' ] ],
			'smw_fpt_redi' => [],
			'smw_di_wikipage' => [ [ 'count' => 2, 's_id' => 42 ], [ 'count' => 2, 's_id' => 43 ] ]
		] );

		$store = $this->createMock( SQLStore::class );
		$store->method( 'getObjectIds' )->willReturn( $entityTable );

		$this->cache->method( 'get' )->willReturn( false );

		$result = ( new DuplicateLookupTask( $store, $this->cache ) )->process( [] );

		$this->assertSame( 4, $result['count'] );
	}

}
