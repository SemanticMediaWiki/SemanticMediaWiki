<?php

namespace SMW\Tests\Unit\SQLStore\EntityStore;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\UpdateJob;
use SMW\SQLStore\EntityStore\IdChanger;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\QueryEngine\Fulltext\ReferenceChangeUpdater;
use SMW\SQLStore\SQLStore;
use SMW\SQLStore\TableBuilder\FieldType;
use SMW\SQLStore\TableFieldUpdater;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Unit\MediaWiki\Connection\MockSelectQueryBuilderTrait;
use SMW\Tests\Unit\MediaWiki\Connection\MockWriteQueryBuilderTrait;
use Wikimedia\Rdbms\DeleteQueryBuilder;
use Wikimedia\Rdbms\UpdateQueryBuilder;

/**
 * @covers \SMW\SQLStore\EntityStore\IdChanger
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class IdChangerTest extends TestCase {

	use MockSelectQueryBuilderTrait;
	use MockWriteQueryBuilderTrait;

	private $testEnvironment;
	private $store;
	private $connection;
	private $jobFactory;
	private $updateJob;
	private TableFieldUpdater $tableFieldUpdater;
	private ReferenceChangeUpdater $referenceChangeUpdater;

	protected function setUp(): void {
		$this->testEnvironment = new TestEnvironment();
		$this->referenceChangeUpdater = $this->createStub( ReferenceChangeUpdater::class );

		$this->jobFactory = $this->getMockBuilder( JobFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$this->updateJob = $this->getMockBuilder( UpdateJob::class )
			->disableOriginalConstructor()
			->getMock();

		$this->connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$this->connection->method( 'escape_bytea' )->willReturnArgument( 0 );

		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getConnection', 'getPropertyTables' ] )
			->getMock();

		$this->store->expects( $this->any() )
			->method( 'getConnection' )
			->willReturn( $this->connection );

		$this->tableFieldUpdater = new TableFieldUpdater( $this->store );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			IdChanger::class,
			new IdChanger( $this->store, $this->tableFieldUpdater, $this->referenceChangeUpdater )
		);
	}

	public function testMove_NoMatch() {
		$selectWheres = [];
		$selectBuilder = $this->createMockSelectQueryBuilder( [], $selectWheres );

		$this->connection->expects( $this->once() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$instance = new IdChanger( $this->store, $this->tableFieldUpdater, $this->referenceChangeUpdater );

		$instance->move( 42 );

		$this->assertSame(
			[ [ 'smw_id' => 42 ] ],
			$selectWheres
		);
	}

	public function testMove_ZeroTarget() {
		$row = [
			'smw_id' => 42,
			'smw_title' => 'Foo',
			'smw_namespace' => 0,
			'smw_iw' => '',
			'smw_subobject' => '',
			'smw_sortkey' => 'FOO',
			'smw_sort' => 'FOO',
			'smw_hash' => sha1( json_encode( [ 'Foo', 0, '', '' ] ), true )
		];

		$selectBuilder = $this->createMockSelectQueryBuilder( [ (object)$row ] );

		$this->connection->expects( $this->any() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$this->connection->expects( $this->once() )
			->method( 'nextSequenceValue' )
			->willReturn( 1 );

		$insertTables = $insertRows = [];
		$insertBuilder = $this->createMockInsertQueryBuilder( $insertTables, $insertRows );

		$this->connection->expects( $this->once() )
			->method( 'newInsertQueryBuilder' )
			->willReturn( $insertBuilder );

		$this->connection->expects( $this->once() )
			->method( 'insertId' )
			->willReturn( 9999 );

		$deleteTables = $deleteWheres = [];
		$deleteBuilder = $this->createMockDeleteQueryBuilder( $deleteTables, $deleteWheres );

		$this->connection->expects( $this->any() )
			->method( 'newDeleteQueryBuilder' )
			->willReturn( $deleteBuilder );

		$updateBuilder = $this->createMockUpdateQueryBuilder();

		$this->connection->expects( $this->any() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$this->store->expects( $this->any() )
			->method( 'getPropertyTables' )
			->willReturnOnConsecutiveCalls( [] );

		$this->jobFactory->expects( $this->once() )
			->method( 'newUpdateJob' )
			->willReturn( $this->updateJob );

		$instance = new IdChanger(
			$this->store,
			$this->tableFieldUpdater,
			$this->referenceChangeUpdater,
			$this->jobFactory
		);

		$expected = [ 'smw_id' => 9999 ] + $row;

		$this->assertEquals(
			(object)$expected,
			$instance->move( 42, 0 )
		);

		$this->assertSame(
			[ [ 'smw_id' => 1 ] + $row ],
			$insertRows
		);
		$deletes = $this->deletePairs( $deleteTables, $deleteWheres );
		$this->assertContains( [ SQLStore::ID_AUXILIARY_TABLE, [ 'smw_id' => 42 ] ], $deletes );
		$this->assertContains( [ SQLStore::ID_TABLE, [ 'smw_id' => 42 ] ], $deletes );
	}

	public function testMove_UsesNamespaceForHash() {
		// smw_hash must be recomputed from the entity's namespace. Using
		// (int)$row->smw_title (which is 0 for any non-numeric title) instead
		// would store a wrong hash for entities in a non-zero namespace and
		// break hash-based lookups after a move.
		$namespace = NS_CATEGORY;
		$row = [
			'smw_id' => 42,
			'smw_title' => 'Foo',
			'smw_namespace' => $namespace,
			'smw_iw' => '',
			'smw_subobject' => '',
			'smw_sortkey' => 'FOO',
			'smw_sort' => 'FOO',
			'smw_hash' => sha1( json_encode( [ 'Foo', $namespace, '', '' ] ), true )
		];

		$selectBuilder = $this->createMockSelectQueryBuilder( [ (object)$row ] );

		$this->connection->expects( $this->any() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$this->connection->expects( $this->once() )
			->method( 'nextSequenceValue' )
			->willReturn( 1 );

		$insertTables = $insertRows = [];
		$insertBuilder = $this->createMockInsertQueryBuilder( $insertTables, $insertRows );

		$this->connection->expects( $this->once() )
			->method( 'newInsertQueryBuilder' )
			->willReturn( $insertBuilder );

		$this->connection->expects( $this->once() )
			->method( 'insertId' )
			->willReturn( 9999 );

		$deleteTables = $deleteWheres = [];
		$deleteBuilder = $this->createMockDeleteQueryBuilder( $deleteTables, $deleteWheres );

		$this->connection->expects( $this->any() )
			->method( 'newDeleteQueryBuilder' )
			->willReturn( $deleteBuilder );

		$updateBuilder = $this->createMockUpdateQueryBuilder();

		$this->connection->expects( $this->any() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$this->store->expects( $this->any() )
			->method( 'getPropertyTables' )
			->willReturnOnConsecutiveCalls( [] );

		$this->jobFactory->expects( $this->once() )
			->method( 'newUpdateJob' )
			->willReturn( $this->updateJob );

		$instance = new IdChanger(
			$this->store,
			$this->tableFieldUpdater,
			$this->referenceChangeUpdater,
			$this->jobFactory
		);

		$instance->move( 42, 0 );

		$this->assertSame(
			[ [ 'smw_id' => 1 ] + $row ],
			$insertRows
		);
	}

	public function testMove_Target() {
		$row = [
			'smw_id' => 42,
			'smw_title' => 'Foo',
			'smw_namespace' => 0,
			'smw_iw' => '',
			'smw_subobject' => '',
			'smw_sortkey' => 'FOO',
			'smw_sort' => 'FOO',
			'smw_hash' => sha1( json_encode( [ 'Foo', 0, '', '' ] ), true )
		];

		$selectBuilder = $this->createMockSelectQueryBuilder( [ (object)$row ] );

		$this->connection->expects( $this->any() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$insertTables = $insertRows = [];
		$insertBuilder = $this->createMockInsertQueryBuilder( $insertTables, $insertRows );

		$this->connection->expects( $this->once() )
			->method( 'newInsertQueryBuilder' )
			->willReturn( $insertBuilder );

		$deleteTables = $deleteWheres = [];
		$deleteBuilder = $this->createMockDeleteQueryBuilder( $deleteTables, $deleteWheres );

		$this->connection->expects( $this->any() )
			->method( 'newDeleteQueryBuilder' )
			->willReturn( $deleteBuilder );

		$updateBuilder = $this->createMockUpdateQueryBuilder();

		$this->connection->expects( $this->any() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$this->store->expects( $this->any() )
			->method( 'getPropertyTables' )
			->willReturnOnConsecutiveCalls( [] );

		$this->jobFactory->expects( $this->once() )
			->method( 'newUpdateJob' )
			->willReturn( $this->updateJob );

		$instance = new IdChanger(
			$this->store,
			$this->tableFieldUpdater,
			$this->referenceChangeUpdater,
			$this->jobFactory
		);

		$expected = [ 'smw_id' => 1001 ] + $row;

		$this->assertEquals(
			(object)$expected,
			$instance->move( 42, 1001 )
		);

		$this->assertSame(
			[ [ 'smw_id' => 1001 ] + $row ],
			$insertRows
		);
		$deletes = $this->deletePairs( $deleteTables, $deleteWheres );
		$this->assertContains( [ SQLStore::ID_AUXILIARY_TABLE, [ 'smw_id' => 42 ] ], $deletes );
		$this->assertContains( [ SQLStore::ID_TABLE, [ 'smw_id' => 42 ] ], $deletes );
	}

	public function testChange_IdSubject_Fields_NotFixedPropertyTable() {
		$table = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$table->expects( $this->any() )
			->method( 'getName' )
			->willReturn( 'smw_foo' );

		$table->expects( $this->any() )
			->method( 'usesIdSubject' )
			->willReturn( true );

		$table->expects( $this->any() )
			->method( 'isFixedPropertyTable' )
			->willReturn( false );

		$table->expects( $this->any() )
			->method( 'getFields' )
			->willReturn( [ '_foo' => FieldType::FIELD_ID ] );

		$this->store->expects( $this->any() )
			->method( 'getPropertyTables' )
			->willReturnOnConsecutiveCalls( [ $table ] );

		$selectBuilder = $this->createMockSelectQueryBuilder( [ (object)[] ] );

		$this->connection->expects( $this->any() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$updateTables = $updateSets = $updateWheres = [];
		$updateBuilder = $this->createMockUpdateQueryBuilder( $updateTables, $updateSets, $updateWheres );

		$this->connection->expects( $this->any() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$instance = new IdChanger( $this->store, $this->tableFieldUpdater, $this->referenceChangeUpdater );

		$instance->change( 42, 1001 );

		$this->assertContains( [ 's_id' => 1001 ], $updateSets );
		$this->assertContains( [ 'p_id' => 1001 ], $updateSets );
		$this->assertContains( [ '_foo' => 1001 ], $updateSets );
	}

	public function testChange_IdSubject_PropertyNS_Fields_NotFixedPropertyTable() {
		$table = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$table->expects( $this->any() )
			->method( 'getName' )
			->willReturn( 'smw_foo' );

		$table->expects( $this->any() )
			->method( 'usesIdSubject' )
			->willReturn( true );

		$table->expects( $this->any() )
			->method( 'isFixedPropertyTable' )
			->willReturn( false );

		$table->expects( $this->any() )
			->method( 'getFields' )
			->willReturn( [ '_foo' => FieldType::FIELD_ID ] );

		$this->store->expects( $this->any() )
			->method( 'getPropertyTables' )
			->willReturnOnConsecutiveCalls( [ $table ] );

		$selectBuilder = $this->createMockSelectQueryBuilder( [ (object)[] ] );

		$this->connection->expects( $this->any() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$updateTables = $updateSets = [];
		$updateBuilder = $this->createMockUpdateQueryBuilder( $updateTables, $updateSets );

		$this->connection->expects( $this->any() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$deleteTables = $deleteWheres = [];
		$deleteBuilder = $this->createMockDeleteQueryBuilder( $deleteTables, $deleteWheres );

		$this->connection->expects( $this->any() )
			->method( 'newDeleteQueryBuilder' )
			->willReturn( $deleteBuilder );

		$instance = new IdChanger( $this->store, $this->tableFieldUpdater, $this->referenceChangeUpdater );

		$instance->change( 42, 1001, SMW_NS_PROPERTY, NS_MAIN );

		// a property id cannot move to a non-property, so its values are deleted
		$this->assertNotContains( [ 'p_id' => 1001 ], $updateSets );
		$this->assertContains( [ 'p_id' => 42 ], $deleteWheres );
	}

	public function testChange_IdSubject_ConceptNS_Fields_NotFixedPropertyTable() {
		$table = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$table->expects( $this->any() )
			->method( 'getName' )
			->willReturn( 'smw_foo' );

		$table->expects( $this->any() )
			->method( 'usesIdSubject' )
			->willReturn( true );

		$table->expects( $this->any() )
			->method( 'isFixedPropertyTable' )
			->willReturn( false );

		$table->expects( $this->any() )
			->method( 'getFields' )
			->willReturn( [] );

		$this->store->expects( $this->any() )
			->method( 'getPropertyTables' )
			->willReturnOnConsecutiveCalls( [ $table ] );

		$selectWheres = [];
		$selectBuilder = $this->createMockSelectQueryBuilder( [ (object)[] ], $selectWheres );

		$this->connection->expects( $this->once() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$updateTables = [];
		$updateBuilder = $this->createMockUpdateQueryBuilder( $updateTables );

		$this->connection->expects( $this->any() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$deleteTables = $deleteWheres = [];
		$deleteBuilder = $this->createMockDeleteQueryBuilder( $deleteTables, $deleteWheres );

		$this->connection->expects( $this->any() )
			->method( 'newDeleteQueryBuilder' )
			->willReturn( $deleteBuilder );

		$instance = new IdChanger( $this->store, $this->tableFieldUpdater, $this->referenceChangeUpdater );

		$instance->change( 42, 1001, SMW_NS_CONCEPT, NS_MAIN );

		$this->assertSame(
			[ [ 's_id' => 42 ] ],
			$selectWheres
		);
		// a concept id cannot move to a non-concept, so its concept data is deleted
		$this->assertNotContains( SQLStore::CONCEPT_TABLE, $updateTables );
		$deletes = $this->deletePairs( $deleteTables, $deleteWheres );
		$this->assertContains( [ SQLStore::CONCEPT_TABLE, [ 's_id' => 42 ] ], $deletes );
		$this->assertContains( [ SQLStore::CONCEPT_CACHE_TABLE, [ 's_id' => 42 ] ], $deletes );
	}

	public function testChange_ClearsOldIdFromEveryReplacedColumn() {
		$deleteTables = $deleteWheres = [];

		$this->newIdChangerWithFooTable( $this->createMockDeleteQueryBuilder( $deleteTables, $deleteWheres ) )
			->change( 42, 1001 );

		$deletes = $this->deletePairs( $deleteTables, $deleteWheres );
		$this->assertContains( [ 'smw_foo', [ 's_id' => 42 ] ], $deletes );
		$this->assertContains( [ 'smw_foo', [ 'p_id' => 42 ] ], $deletes );
		$this->assertContains( [ 'smw_foo', [ '_foo' => 42 ] ], $deletes );
		$this->assertContains( [ SQLStore::CONCEPT_TABLE, [ 's_id' => 42 ] ], $deletes );
		$this->assertContains( [ SQLStore::CONCEPT_CACHE_TABLE, [ 's_id' => 42 ] ], $deletes );
		$this->assertContains( [ SQLStore::CONCEPT_CACHE_TABLE, [ 'o_id' => 42 ] ], $deletes );
	}

	public function testChange_TouchesTheEntitiesOfBothIds() {
		$updateTables = $updateSets = $updateWheres = [];
		$this->connection->method( 'timestamp' )->willReturn( '1970' );

		$this->newIdChangerWithFooTable(
			$this->createMockDeleteQueryBuilder(),
			$this->createMockUpdateQueryBuilder( $updateTables, $updateSets, $updateWheres )
		)->change( 42, 1001 );

		$this->assertContains( [ 'smw_id' => [ 42, 1001 ] ], $updateWheres );
	}

	public function testChange_ToSameIdDeletesNothing() {
		$deleteTables = [];

		$this->newIdChangerWithFooTable( $this->createMockDeleteQueryBuilder( $deleteTables ) )
			->change( 42, 42 );

		$this->assertSame( [], $deleteTables );
	}

	public function testChangeOfReferencesUpdatesTheIndexOfTheSubjectsThatReferToTheOldId() {
		$pushedSubjectIds = [];
		$this->referenceChangeUpdater = $this->newReferenceChangeUpdaterSpy( $pushedSubjectIds );

		$this->newIdChangerWithFooTable( $this->createMockDeleteQueryBuilder() )
			->change( 42, 1001, NS_MAIN, NS_MAIN, false, true );

		$this->assertEqualsCanonicalizing( [ 7, 8 ], $pushedSubjectIds );
	}

	public function testChangeOfTheSubjectOnlyUpdatesTheIndexOfTheOldAndTheNewId() {
		$pushedSubjectIds = [];
		$this->referenceChangeUpdater = $this->newReferenceChangeUpdaterSpy( $pushedSubjectIds );

		$this->newIdChangerWithFooTable( $this->createMockDeleteQueryBuilder() )
			->change( 42, 1001, NS_MAIN, NS_MAIN, true, false );

		$this->assertEqualsCanonicalizing( [ 42, 1001 ], $pushedSubjectIds );
	}

	/**
	 * @param int[] &$pushedSubjectIds
	 */
	private function newReferenceChangeUpdaterSpy( array &$pushedSubjectIds ): ReferenceChangeUpdater {
		$referenceChangeUpdater = $this->createStub( ReferenceChangeUpdater::class );
		$referenceChangeUpdater->method( 'findSubjectsByValue' )->willReturnMap( [ [ 42, [ 7 ] ] ] );
		$referenceChangeUpdater->method( 'findSubjectsByProperty' )->willReturnMap( [ [ 42, [ 8 ] ] ] );
		$referenceChangeUpdater->method( 'pushUpdates' )->willReturnCallback(
			static function ( array $subjectIds ) use ( &$pushedSubjectIds ): void {
				$pushedSubjectIds = $subjectIds;
			}
		);

		return $referenceChangeUpdater;
	}

	private function newIdChangerWithFooTable(
		DeleteQueryBuilder $deleteBuilder,
		?UpdateQueryBuilder $updateBuilder = null
	): IdChanger {
		$this->store->method( 'getPropertyTables' )->willReturn( [
			$this->newPropertyTableDefinition( 'smw_foo', [ '_foo' => FieldType::FIELD_ID ] )
		] );

		$this->connection->method( 'newSelectQueryBuilder' )
			->willReturn( $this->createMockSelectQueryBuilder( [ (object)[] ] ) );
		$this->connection->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder ?? $this->createMockUpdateQueryBuilder() );
		$this->connection->method( 'newDeleteQueryBuilder' )->willReturn( $deleteBuilder );

		return new IdChanger( $this->store, $this->tableFieldUpdater, $this->referenceChangeUpdater );
	}

	private function newPropertyTableDefinition( string $name, array $fields ): PropertyTableDefinition {
		$table = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$table->method( 'getName' )->willReturn( $name );
		$table->method( 'usesIdSubject' )->willReturn( true );
		$table->method( 'isFixedPropertyTable' )->willReturn( false );
		$table->method( 'getFields' )->willReturn( $fields );

		return $table;
	}

	/**
	 * @return array[] one [ table, conditions ] pair per delete
	 */
	private function deletePairs( array $tables, array $wheres ): array {
		return array_map( null, $tables, $wheres );
	}

}
