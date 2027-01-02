<?php

namespace SMW\Tests\Unit\SQLStore\QueryDependency;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\QueryDependency\DependencyLinksTableUpdater;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Unit\MediaWiki\Connection\MockWriteQueryBuilderTrait;
use Wikimedia\Rdbms\SelectQueryBuilder;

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

	use MockWriteQueryBuilderTrait;

	private $testEnvironment;
	private $spyLogger;
	private $store;

	private array $linkWrites = [];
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
		$instance->doUpdate( 1777766400 );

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

	public function testWritesNothingForAQueryWithoutId() {
		$instance = $this->newUpdater( [], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 0, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [], $this->updateTables );
		$this->assertSame( [], $this->insertRows );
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
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testLeavesUnchangedLinksAloneWhateverTheirOrder() {
		$instance = $this->newUpdater( [ 1002, 1003, 1001 ], [ 'Foo' => 1003, 'Bar' => 1001, 'Baz' => 1002 ] );

		$instance->addToUpdateList(
			42,
			[ WikiPage::newFromText( 'Foo' ), WikiPage::newFromText( 'Bar' ), WikiPage::newFromText( 'Baz' ) ]
		);
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [], $this->deleteTables );
		$this->assertSame( [], $this->insertRows );
	}

	/**
	 * @dataProvider storedDependencyIdsProvider
	 */
	public function testTouchesTheQueryWhateverItsStoredLinks( array $storedDependencyIds ) {
		$instance = $this->newUpdater( $storedDependencyIds, [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [ SQLStore::ID_TABLE ], $this->updateTables );
		$this->assertSame( [ [ 'smw_touched' => '20260503000000' ] ], $this->updateSets );
		$this->assertSame( [ [ 'smw_id' => 42 ] ], $this->updateWheres );
	}

	public static function storedDependencyIdsProvider(): iterable {
		yield 'none' => [ [] ];
		yield 'the same' => [ [ 1001 ] ];
		yield 'others' => [ [ 1000 ] ];
	}

	/**
	 * @dataProvider differingStoredDependencyIdsProvider
	 */
	public function testReplacesStoredLinksThatDiffer( array $storedDependencyIds ) {
		$instance = $this->newUpdater( $storedDependencyIds, [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [ SQLStore::QUERY_LINKS_TABLE ], $this->deleteTables );
		$this->assertSame( [ [ 's_id' => 42 ] ], $this->deleteWheres );
		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public static function differingStoredDependencyIdsProvider(): iterable {
		yield 'one link more' => [ [ 1000, 1001 ] ];
		yield 'a link to another page' => [ [ 1000 ] ];
		yield 'the same link twice' => [ [ 1001, 1001 ] ];
	}

	public function testDeletesTheStoredLinksBeforeInsertingTheNewOnes() {
		$instance = $this->newUpdater( [ 1000 ], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [ 'DELETE', 'INSERT' ], $this->linkWrites );
	}

	public function testLinksAPageListedTwiceOnce() {
		$instance = $this->newUpdater( [], [ 'Bar' => 1001 ] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ), WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate( 1777766400 );

		$this->assertSame( [ [ [ 's_id' => 42, 'o_id' => 1001 ] ] ], $this->insertRows );
	}

	public function testDeletesTheLinksWhenNoDependencyGetsAnId() {
		$instance = $this->newUpdater( [ 1001 ], [] );

		$instance->addToUpdateList( 42, [ WikiPage::newFromText( 'Bar' ) ] );
		$instance->doUpdate( 1777766400 );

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

		$deleteQueryBuilder = $this->createMockDeleteQueryBuilder( $this->deleteTables, $this->deleteWheres );
		$insertQueryBuilder = $this->createMockInsertQueryBuilder( $this->insertTables, $this->insertRows );

		$connection = $this->createMock( Database::class );
		$connection->method( 'timestamp' )->willReturnCallback( static fn ( int $time ) => gmdate( 'YmdHis', $time ) );
		$connection->method( 'newPrimarySelectQueryBuilder' )->willReturn(
			$this->newStoredLinksQueryBuilder( $storedDependencyIds )
		);
		$connection->method( 'newDeleteQueryBuilder' )->willReturnCallback( function () use ( $deleteQueryBuilder ) {
			$this->linkWrites[] = 'DELETE';
			return $deleteQueryBuilder;
		} );
		$connection->method( 'newInsertQueryBuilder' )->willReturnCallback( function () use ( $insertQueryBuilder ) {
			$this->linkWrites[] = 'INSERT';
			return $insertQueryBuilder;
		} );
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

	/**
	 * @param int[] $storedDependencyIds IDs linked from query 42, which only a read of its links returns
	 */
	private function newStoredLinksQueryBuilder( array $storedDependencyIds ): SelectQueryBuilder {
		$query = [];
		$queryBuilder = $this->createMock( SelectQueryBuilder::class );

		foreach ( [ 'select', 'from', 'where' ] as $clause ) {
			$queryBuilder->method( $clause )->willReturnCallback(
				static function ( $value ) use ( $clause, &$query, $queryBuilder ) {
					$query[$clause] = $value;
					return $queryBuilder;
				}
			);
		}

		$queryBuilder->method( 'caller' )->willReturnSelf();
		$queryBuilder->method( 'fetchFieldValues' )->willReturnCallback(
			static function () use ( &$query, $storedDependencyIds ) {
				$readsTheLinksOfQuery42 = (array)$query['select'] === [ 'o_id' ]
					&& $query['from'] === SQLStore::QUERY_LINKS_TABLE
					&& $query['where'] === [ 's_id' => 42 ];

				return $readsTheLinksOfQuery42 ? array_map( 'strval', $storedDependencyIds ) : [];
			}
		);

		return $queryBuilder;
	}

}
