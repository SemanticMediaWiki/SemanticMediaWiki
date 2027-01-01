<?php

declare( strict_types = 1 );

namespace SMW\Tests\Unit\SQLStore\QueryEngine;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\QueryEngine\QuerySegment;
use SMW\SQLStore\QueryEngine\SortOrderWalkPlanner;
use SMW\SQLStore\QueryEngine\SubqueryQueryBuilder;
use SMW\SQLStore\SQLStore;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @covers \SMW\SQLStore\QueryEngine\SortOrderWalkPlanner
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class SortOrderWalkPlannerTest extends TestCase {

	private const MARIADB = '11.8.3-MariaDB';
	private const MYSQL = '8.4.13';

	public function testBroadConditionIsWorthAWalk(): void {
		$this->assertGreaterThan( 0, $this->getCandidateLimit( matches: 50000 ) );
	}

	public function testSelectiveConditionIsNotWorthAWalk(): void {
		$this->assertSame( 0, $this->getCandidateLimit( matches: 1000 ) );
	}

	public function testDeepOffsetIsNotWorthAWalk(): void {
		$this->assertSame( 0, $this->getCandidateLimit( matches: 50000, offset: 20000 ) );
	}

	public function testWalkChecksFewerCandidatesThanTheRegularQueryCollectsMatches(): void {
		$this->assertLessThanOrEqual( 10000, $this->getCandidateLimit( matches: 50000, offset: 1000 ) );
	}

	public function testQueryThatMySQLSortsIsWorthAWalk(): void {
		$this->assertGreaterThan(
			0,
			$this->getCandidateLimit( 50000, 0, self::MYSQL, 'Using where; Using temporary; Using filesort' )
		);
	}

	public function testQueryThatMySQLReadsInSortOrderIsNotWorthAWalk(): void {
		$this->assertSame( 0, $this->getCandidateLimit( 50000, 0, self::MYSQL, 'Using where; Using temporary' ) );
	}

	public function testMembersOfACachedConceptAreNotWorthAWalk(): void {
		$this->assertSame(
			0,
			$this->getCandidateLimit( matches: 50000, from: ' INNER JOIN `smw_concept_cache` AS t1 ON t0.smw_id=t1.s_id' )
		);
	}

	private function getCandidateLimit(
		int $matches,
		int $offset = 0,
		string $serverVersion = self::MARIADB,
		string $planExtra = '',
		string $from = ''
	): int {
		$entityCount = $this->createMock( SelectQueryBuilder::class );
		$entityCount->method( $this->logicalNot( $this->equalTo( 'fetchField' ) ) )->willReturnSelf();
		$entityCount->method( 'fetchField' )->willReturn( '100000' );

		$connection = $this->createMock( Database::class );
		$connection->method( 'getInfo' )->willReturn( [ 'mysql' => $serverVersion ] );
		$connection->method( 'tableName' )->willReturnArgument( 0 );
		$connection->method( 'newSelectQueryBuilder' )->willReturn( $entityCount );
		$connection->method( 'readQuery' )->willReturn(
			new FakeResultWrapper( [ [ 'rows' => $matches, 'Extra' => $planExtra ] ] )
		);

		$root = new QuerySegment();
		$root->alias = 't0';
		$root->joinTable = SQLStore::ID_TABLE;
		$root->joinfield = 't0.smw_id';
		$root->from = $from;

		return ( new SortOrderWalkPlanner( $connection, new SubqueryQueryBuilder( $connection ) ) )->getCandidateLimit(
			$root,
			[ 'LIMIT' => 15, 'OFFSET' => $offset, 'ORDER BY' => 't0.smw_sort ASC ' ]
		);
	}

}
