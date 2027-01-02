<?php

namespace SMW\Tests\Unit\SQLStore\TableBuilder;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\TableBuilder\TemporaryTableBuilder;

/**
 * @covers \SMW\SQLStore\TableBuilder\TemporaryTableBuilder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class TemporaryTableBuilderTest extends TestCase {

	private $connection;

	protected function setUp(): void {
		parent::setUp();

		$this->connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		// `create()` and `drop()` resolve the logical name via tableName()
		// internally so the temp table lives at the prefix-applied physical
		// name. Stub the resolver as identity so existing assertions on the
		// emitted SQL keep matching the bare input name.
		$this->connection->method( 'tableName' )->willReturnArgument( 0 );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			TemporaryTableBuilder::class,
			new TemporaryTableBuilder( $this->connection )
		);
	}

	public function testCreateWithoutAutoCommit() {
		$this->connection->expects( $this->atLeastOnce() )
			->method( 'query' );

		$instance = new TemporaryTableBuilder(
			$this->connection
		);

		$instance->create( 'Foo' );
	}

	public function testCreateWithoutAutoCommitOnPostgres() {
		$this->connection->expects( $this->never() )
			->method( 'setFlag' );

		$this->connection->expects( $this->once() )
			->method( 'query' )
			->with(
				$this->anything(),
				$this->anything(),
				$this->anything() );

		$this->connection->method( 'isType' )
			->with( 'postgres' )
			->willReturn( true );

		$instance = new TemporaryTableBuilder(
			$this->connection
		);

		$instance->create( 'Foo' );
	}

	public function testCreateWithAutoCommitFlag() {
		$this->connection->expects( $this->once() )
			->method( 'setFlag' )
			->with( Database::AUTO_COMMIT );

		$this->connection->expects( $this->atLeastOnce() )
			->method( 'query' )
			->with(
				$this->anything(),
				$this->anything(),
				$this->anything() );

		$instance = new TemporaryTableBuilder(
			$this->connection
		);

		$instance->setAutoCommitFlag( true );
		$instance->create( 'Foo' );
	}

	public function testDropWithoutAutoCommit() {
		$this->connection->expects( $this->never() )
			->method( 'setFlag' );

		$this->connection->expects( $this->once() )
			->method( 'query' )
			->with(
				$this->anything(),
				$this->anything(),
				$this->anything() );

		$instance = new TemporaryTableBuilder(
			$this->connection
		);

		$instance->drop( 'Foo' );
	}

	public function testDropWithAutoCommitFlag() {
		$this->connection->expects( $this->once() )
			->method( 'setFlag' )
			->with( Database::AUTO_COMMIT );

		$this->connection->expects( $this->once() )
			->method( 'query' )
			->with(
				$this->anything(),
				$this->anything(),
				$this->anything() );

		$instance = new TemporaryTableBuilder(
			$this->connection
		);

		$instance->setAutoCommitFlag( true );
		$instance->drop( 'Foo' );
	}

	public function testCreateOnSQLite(): void {
		$this->connection->method( 'isType' )
			->willReturnCallback( static fn ( $type ) => $type === 'sqlite' );

		// Must be CREATE TEMPORARY (not the TEMP synonym): MediaWiki's rdbms
		// Query verb parser only registers `CREATE TEMPORARY` tables as
		// temporary, otherwise later inserts count as permanent primary writes.
		$statements = [];
		$this->connection->method( 'query' )->willReturnCallback(
			static function ( string $sql ) use ( &$statements ) {
				$statements[] = $sql;
				return true;
			}
		);

		$instance = new TemporaryTableBuilder( $this->connection );
		$instance->create( 'Foo' );

		$this->assertStringContainsString( 'CREATE TEMPORARY TABLE IF NOT EXISTS Foo', $statements[0] );
	}

	public function testDropOnSQLite(): void {
		$this->connection->method( 'isType' )
			->willReturnCallback( static fn ( $type ) => $type === 'sqlite' );

		$this->connection->expects( $this->once() )
			->method( 'query' )
			->with(
				'DROP TABLE IF EXISTS Foo',
				$this->anything(),
				$this->anything()
			);

		$instance = new TemporaryTableBuilder( $this->connection );
		$instance->drop( 'Foo' );
	}

	public function testDropOnPostgres(): void {
		$this->connection->method( 'isType' )
			->willReturnCallback( static fn ( $type ) => $type === 'postgres' );

		$this->connection->expects( $this->once() )
			->method( 'query' )
			->with(
				'DROP TABLE IF EXISTS Foo',
				$this->anything(),
				$this->anything()
			);

		$instance = new TemporaryTableBuilder( $this->connection );
		$instance->drop( 'Foo' );
	}

	public function testCreatePassesNameThroughTableName(): void {
		// Fresh mock so we can assert tableName() invocation explicitly
		// (the shared setUp() stub uses the loose any-args matcher).
		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$connection->expects( $this->once() )
			->method( 'tableName' )
			->with( 'Foo' )
			->willReturn( 'unittest_Foo' );

		$connection->expects( $this->atLeastOnce() )
			->method( 'query' )
			->with(
				$this->stringContains( 'unittest_Foo' ),
				$this->anything(),
				$this->anything()
			);

		$instance = new TemporaryTableBuilder( $connection );
		$instance->create( 'Foo' );
	}

	public function testDropPassesNameThroughTableName(): void {
		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$connection->method( 'isType' )->willReturn( false );

		$connection->expects( $this->once() )
			->method( 'tableName' )
			->with( 'Foo' )
			->willReturn( 'unittest_Foo' );

		$connection->expects( $this->once() )
			->method( 'query' )
			->with(
				'DROP TEMPORARY TABLE IF EXISTS unittest_Foo',
				$this->anything(),
				$this->anything()
			);

		$instance = new TemporaryTableBuilder( $connection );
		$instance->drop( 'Foo' );
	}

	public function testDropOnMySQL(): void {
		$this->connection->method( 'isType' )
			->willReturn( false );

		$this->connection->expects( $this->once() )
			->method( 'query' )
			->with(
				'DROP TEMPORARY TABLE IF EXISTS Foo',
				$this->anything(),
				$this->anything()
			);

		$instance = new TemporaryTableBuilder( $this->connection );
		$instance->drop( 'Foo' );
	}

	public function testReadsReturnToTheReplicaWhenDroppingFails(): void {
		$this->connection->method( 'query' )->willThrowException( new RuntimeException( 'Transaction aborted' ) );
		$this->connection->expects( $this->once() )->method( 'removeTemporaryTable' )->with( 'Foo' );

		$this->expectException( RuntimeException::class );
		( new TemporaryTableBuilder( $this->connection ) )->drop( 'Foo' );
	}

}
