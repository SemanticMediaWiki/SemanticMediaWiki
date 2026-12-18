<?php

namespace SMW\Tests\Unit\SQLStore\QueryDependency;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\QueryDependency\DependencyLinksTableUpdater;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Unit\MediaWiki\Connection\MockSelectQueryBuilderTrait;
use SMW\Tests\Unit\MediaWiki\Connection\MockWriteQueryBuilderTrait;

/**
 * @covers \SMW\SQLStore\QueryDependency\DependencyLinksTableUpdater
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class DependencyLinksTableUpdaterTest extends TestCase {

	use MockSelectQueryBuilderTrait;
	use MockWriteQueryBuilderTrait;

	private $testEnvironment;
	private $spyLogger;
	private $store;

	private array $selectTables = [];
	private array $selectWheres = [];
	private array $deleteTables = [];
	private array $deleteWheres = [];
	private array $insertTables = [];
	private array $insertRows = [];
	private array $updateTables = [];
	private array $updateSets = [];
	private array $updateWheres = [];

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();
		$this->spyLogger = $this->testEnvironment->newSpyLogger();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			DependencyLinksTableUpdater::class,
			new DependencyLinksTableUpdater( $this->store )
		);
	}

	public function testInsertsTheFirstLinksOfAQueryWithoutDeleting() {
		$instance = $this->newUpdater( [], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [], $this->deleteTables );
		$this->assertSame( [ SQLStore::QUERY_LINKS_TABLE ], $this->insertTables );
		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testAddToUpdateListOnNull_List() {
		$instance = new DependencyLinksTableUpdater(
			$this->store
		);

		$this->assertNull(
			$instance->addToUpdateList( 42, null )
		);
	}

	public function testAddToUpdateListOnZero_Id() {
		$instance = new DependencyLinksTableUpdater(
			$this->store
		);

		$this->assertNull(
			$instance->addToUpdateList( 0, [] )
		);
	}

	public function testAddToUpdateListOnEmpty_List() {
		$instance = new DependencyLinksTableUpdater(
			$this->store
		);

		$this->assertNull(
			$instance->addToUpdateList( 42, [] )
		);
	}

	public function testLinksADependencyWithoutIdUnderANewlyCreatedId() {
		$instance = $this->newUpdater( [], [], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testLeavesUnchangedLinksAloneWhateverTheirOrder() {
		$instance = $this->newUpdater( [ 1002, 1003, 1001 ], [ 'Foo' => 1003, 'Bar' => 1001, 'Baz' => 1002 ] );

		$instance->addToUpdateList(
			42,
			[ WikiPage::newFromText( 'Foo' ), WikiPage::newFromText( 'Bar' ), WikiPage::newFromText( 'Baz' ) ]
		);
		$instance->doUpdate();

		$this->assertSame( [], $this->deleteTables );
		$this->assertSame( [], $this->insertRows );
	}

	public function testTouchesTheQueryWhenItsLinksAreUnchanged() {
		$instance = $this->newUpdater( [ 1001 ], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ SQLStore::ID_TABLE ], $this->updateTables );
		$this->assertSame( [ [ 'smw_touched' => '20260503000000' ] ], $this->updateSets );
		$this->assertSame( [ [ 'smw_id' => 42 ] ], $this->updateWheres );
	}

	public function testReadsTheStoredLinksOfTheQuery() {
		$instance = $this->newUpdater( [ 1001 ], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ SQLStore::QUERY_LINKS_TABLE ], $this->selectTables );
		$this->assertSame( [ [ 's_id' => 42 ] ], $this->selectWheres );
	}

	public function testReplacesChangedLinks() {
		$instance = $this->newUpdater( [ 1000, 1001 ], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ SQLStore::QUERY_LINKS_TABLE ], $this->deleteTables );
		$this->assertSame( [ [ 's_id' => 42 ] ], $this->deleteWheres );
		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testRewritesDuplicatedLinks() {
		$instance = $this->newUpdater( [ 1001, 1001 ], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ [ 's_id' => 42 ] ], $this->deleteWheres );
		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testLinksAPageListedTwiceOnce() {
		$instance = $this->newUpdater( [], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ), WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testDeletesTheLinksOfAQueryLeftWithoutDependencies() {
		$instance = $this->newUpdater( [ 1001 ], [] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate();

		$this->assertSame( [ [ 's_id' => 42 ] ], $this->deleteWheres );
		$this->assertSame( [], $this->insertRows );
	}

	/**
	 * @param int[] $storedDependencyIds
	 * @param int[] $pageIds IDs of the pages the ID table knows, by title
	 * @param int[] $newPageIds IDs the ID table creates for the pages it does not know, by title
	 */
	private function newUpdater(
		array $storedDependencyIds,
		array $pageIds,
		array $newPageIds = []
	): DependencyLinksTableUpdater {
		$idTable = new class( $pageIds, $newPageIds ) {

			public function __construct(
				private readonly array $pageIds,
				private readonly array $newPageIds
			) {
			}

			public function getId( WikiPage $page ): int {
				return $this->pageIds[$page->getDBkey()] ?? 0;
			}

			public function makeSMWPageID( string $title ): int {
				return $this->newPageIds[$title] ?? 0;
			}

		};

		$selectQueryBuilder = $this->createMockSelectQueryBuilder(
			array_map( static fn ( int $id ) => (object)[ 'o_id' => (string)$id ], $storedDependencyIds ),
			whereConditions: $this->selectWheres,
			capturedTables: $this->selectTables
		);

		$connection = $this->createMock( Database::class );
		$connection->method( 'timestamp' )->willReturn( '20260503000000' );
		$connection->method( 'newPrimarySelectQueryBuilder' )->willReturn( $selectQueryBuilder );
		$connection->method( 'newDeleteQueryBuilder' )->willReturn(
			$this->createMockDeleteQueryBuilder( $this->deleteTables, $this->deleteWheres )
		);
		$connection->method( 'newInsertQueryBuilder' )->willReturn(
			$this->createMockInsertQueryBuilder( $this->insertTables, $this->insertRows )
		);
		$connection->method( 'newUpdateQueryBuilder' )->willReturn(
			$this->createMockUpdateQueryBuilder( $this->updateTables, $this->updateSets, $this->updateWheres )
		);

		$store = $this->createMock( SQLStore::class );
		$store->method( 'getConnection' )->willReturn( $connection );
		$store->method( 'getObjectIds' )->willReturn( $idTable );

		$instance = new DependencyLinksTableUpdater( $store );
		$instance->setLogger( $this->spyLogger );
		$instance->clear();

		return $instance;
	}

}
