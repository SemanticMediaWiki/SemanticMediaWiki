<?php

declare( strict_types = 1 );

namespace SMW\Tests\Unit\SQLStore\QueryEngine;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\QueryEngine\QuerySegment;
use SMW\SQLStore\QueryEngine\SortOrderWalk;
use SMW\SQLStore\QueryEngine\SortOrderWalkPlanner;
use SMW\SQLStore\QueryEngine\SubqueryQueryBuilder;
use SMW\SQLStore\SQLStore;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\IResultWrapper;

/**
 * @covers \SMW\SQLStore\QueryEngine\SortOrderWalk
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class SortOrderWalkTest extends TestCase {

	private const LIMIT = 15;
	private const BY_TITLE = 't0.smw_sort ASC ';

	public function testBroadConditionIsAnsweredByTheWalk(): void {
		$this->assertSame( self::LIMIT, $this->walk( self::BY_TITLE )?->numRows() );
	}

	public function testQueryThatIsNotWorthAWalkIsLeftToTheRegularQuery(): void {
		$this->assertNull( $this->walk( self::BY_TITLE, candidateLimit: 0 ) );
	}

	public function testWalkThatRunsOutOfCandidatesIsLeftToTheRegularQuery(): void {
		$this->assertNull( $this->walk( self::BY_TITLE, found: self::LIMIT - 1 ) );
	}

	public function testSortByAPropertyOfTheResultPagesIsAnsweredByTheWalk(): void {
		$this->assertNotNull( $this->walk( 't1.o_sortkey DESC ' ) );
	}

	public function testSortByAPropertyOfLinkedPagesIsLeftToTheRegularQuery(): void {
		$this->assertNull( $this->walk( 't2.o_sortkey ASC ' ) );
	}

	public function testSortByAPropertyJoinedThroughAnotherPropertyOfTheResultPagesIsAnsweredByTheWalk(): void {
		$this->assertNotNull( $this->walk( 't3.o_sortkey ASC ' ) );
	}

	public function testSortByAPropertyWithItsOwnTableIsAnsweredByTheWalk(): void {
		$this->assertNotNull( $this->walk( 't4.o_sortkey DESC ' ) );
	}

	public function testSortByAPropertyWithSubpropertiesIsLeftToTheRegularQuery(): void {
		$this->assertNull( $this->walk( 't5.o_sortkey DESC ' ) );
	}

	public function testSortByTheNamesOfLinkedPagesIsAnsweredByTheWalk(): void {
		$this->assertNotNull( $this->walk( 'idst3.smw_sort ASC ', sortLinkField: 'o_id' ) );
	}

	public function testSortByTheNamesOfLinkedPagesWithAConditionIsLeftToTheRegularQuery(): void {
		$this->assertNull( $this->walk( 'idst1.smw_sort ASC ', sortLinkField: 'o_id' ) );
	}

	public function testSortByTwoColumnsIsLeftToTheRegularQuery(): void {
		$this->assertNull( $this->walk( 't1.o_sortkey ASC , t0.smw_sort ASC ' ) );
	}

	public function testOtherDatabasesThanMySQLGetTheRegularQuery(): void {
		$this->assertNull( $this->walk( self::BY_TITLE, databaseType: 'postgres' ) );
	}

	public function testWalkThatAnswersTheQueryGivesItsSQL(): void {
		$this->assertNotNull( $this->findAnsweringSQL( found: self::LIMIT ) );
	}

	public function testWalkThatRunsOutOfCandidatesGivesNoSQL(): void {
		$this->assertNull( $this->findAnsweringSQL( found: self::LIMIT - 1 ) );
	}

	public function testGivesTheSQLThatRanWhenTheEstimateChangesAfterwards(): void {
		$connection = $this->newConnection( self::LIMIT, 'mysql' );

		$planner = $this->createMock( SortOrderWalkPlanner::class );
		$planner->method( 'getCandidateLimit' )->willReturnOnConsecutiveCalls( 5000, 6000 );

		$sql = ( new SortOrderWalk( $connection, new SubqueryQueryBuilder( $connection ), $planner ) )->findAnsweringSQL(
			$this->newRoot(),
			[ 'LIMIT' => self::LIMIT, 'OFFSET' => 0, 'ORDER BY' => self::BY_TITLE ],
			[]
		);

		$this->assertStringContainsString( 'LIMIT 5000', (string)$sql );
	}

	private function findAnsweringSQL( int $found ): ?string {
		return $this->newSortOrderWalk( 5000, $found, 'mysql' )->findAnsweringSQL(
			$this->newRoot(),
			[ 'LIMIT' => self::LIMIT, 'OFFSET' => 0, 'ORDER BY' => self::BY_TITLE ],
			[]
		);
	}

	private function walk(
		string $orderBy,
		int $candidateLimit = 5000,
		int $found = self::LIMIT,
		string $databaseType = 'mysql',
		?string $sortLinkField = null
	): ?IResultWrapper {
		$segments = [
			...array_map( $this->newPropertySegment( ... ), [ 't1', 't2', 't3' ] ),
			$this->newPropertySegment( 't4', ownWhere: '' ),
			$this->newPropertySegment( 't5', ownWhere: '' ),
		];

		foreach ( $segments as $segment ) {
			$segment->sortLinkField = $sortLinkField;
		}

		return $this->newSortOrderWalk( $candidateLimit, $found, $databaseType )->fetchResults(
			$this->newRoot(),
			[ 'LIMIT' => self::LIMIT, 'OFFSET' => 0, 'ORDER BY' => $orderBy ],
			$segments
		);
	}

	private function newSortOrderWalk( int $candidateLimit, int $found, string $databaseType ): SortOrderWalk {
		$connection = $this->newConnection( $found, $databaseType );

		$planner = $this->createMock( SortOrderWalkPlanner::class );
		$planner->method( 'getCandidateLimit' )->willReturn( $candidateLimit );

		return new SortOrderWalk( $connection, new SubqueryQueryBuilder( $connection ), $planner );
	}

	private function newConnection( int $found, string $databaseType ): Database {
		$connection = $this->createMock( Database::class );
		$connection->method( 'isType' )->willReturnCallback( static fn ( string $type ) => $type === $databaseType );
		$connection->method( 'tableName' )->willReturnArgument( 0 );
		$connection->method( 'readQuery' )->willReturn(
			new FakeResultWrapper( array_fill( 0, $found, [ 'id' => 1 ] ) )
		);

		return $connection;
	}

	private function newRoot(): QuerySegment {
		$root = new QuerySegment();
		$root->alias = 't0';
		$root->joinTable = SQLStore::ID_TABLE;
		$root->joinfield = 't0.smw_id';
		$root->from = ' INNER JOIN (smw_di_wikipage AS t1 INNER JOIN smw_di_time AS t2 ON t1.o_id=t2.s_id' .
			' INNER JOIN smw_di_time AS t3 ON t1.s_id=t3.s_id)' .
			' ON t0.smw_id=t1.s_id' .
			' INNER JOIN smw_fpt_mdat AS t4 ON t0.smw_id=t4.s_id' .
			' INNER JOIN (smw_di_time AS t5 INNER JOIN t6 AS t6 ON t5.p_id=t6.id) ON t0.smw_id=t5.s_id';
		$root->where = 't1.p_id=1 AND t2.p_id=2';

		return $root;
	}

	private function newPropertySegment( string $alias, ?string $ownWhere = null ): QuerySegment {
		$segment = new QuerySegment();
		$segment->alias = $alias;
		$segment->joinTable = 'smw_di_time';
		$segment->joinfield = "$alias.s_id";
		$segment->ownWhere = $ownWhere ?? "$alias.p_id=1";

		return $segment;
	}

}
