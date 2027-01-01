<?php

declare( strict_types = 1 );

namespace SMW\Tests\Integration\SQLStore\QueryEngine;

use LogicException;
use SMW\DataItems\WikiPage;
use SMW\Query\Query;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\QueryEngine\EngineOptions;
use SMW\SQLStore\QueryEngine\QueryEngine;
use SMW\SQLStore\QueryEngine\QuerySegment;
use SMW\SQLStore\QueryEngine\SortOrderWalk;
use SMW\SQLStore\QueryEngine\SortOrderWalkPlanner;
use SMW\SQLStore\QueryEngine\SubqueryQueryBuilder;
use SMW\SQLStore\QueryEngineFactory;
use SMW\SQLStore\SQLStore;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
use Wikimedia\Rdbms\Platform\ISQLPlatform;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * Needs the database to run the walk's SQL on stored pages. The walk is forced, as it otherwise takes thousands of
 * matches.
 *
 * @covers \SMW\SQLStore\QueryEngine\SortOrderWalk
 * @covers \SMW\SQLStore\QueryEngine\SubqueryQueryBuilder
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class SortOrderWalkDBIntegrationTest extends SMWIntegrationTestCase {

	private QuerySegment $plannedSortSegment;

	protected function setUp(): void {
		parent::setUp();

		if ( !$this->getStore() instanceof SQLStore || !$this->getStore()->getConnection( 'mw.db' )->isType( 'mysql' ) ) {
			$this->markTestSkipped( 'The walk only runs on MySQL and MariaDB' );
		}
	}

	public function addDBDataOnce(): void {
		parent::addDBDataOnce();

		$this->save( 'Property:Walk date', '[[Has type::Date]]' );
		$this->save( 'Property:Walk place', '[[Has type::Page]]' );

		// Saved last to first, so that the order of saving does not pass for the sort order
		foreach ( array_reverse( range( 'D', 'N' ) ) as $i => $letter ) {
			$year = 2007 + $i;

			$this->save( "Walk $letter", "[[Walk date::$year]] [[Walk place::Abbey $letter]] [[Category:Walked]]" );
		}

		$this->save( 'Walk C', '[[Walk date::2018]] [[Walk place::Yard]] [[Category:Not walked]]' );
		$this->save( 'Walk B', '[[Walk date::2019]] [[Walk date::1 January 2019]] [[Walk place::Zoo]] [[Category:Walked]]' );
		$this->save( 'Walk A', '[[Walk date::2020]] [[Walk place::Xystus]] [[Category:Walked]]' );

		// Links of another property, both to the same pages and to pages that sort after those
		$this->save( 'Property:Walk visit', '[[Has type::Page]]' );
		$visits = [ 'Zoo', 'Yard', 'Xystus', 'Abbey N', 'Abbey M', 'Abbey L', ...preg_filter( '/^/', 'Zoo ', range( 1, 12 ) ) ];
		$this->save( 'Tour', '{{#set:Walk visit=' . implode( ';', $visits ) . '|+sep=;}}' );

		ConvertibleTimestamp::setFakeTime( false );
	}

	private function save( string $page, string $text ): void {
		// A day later than the page before, so that no two pages have the same modification date
		ConvertibleTimestamp::setFakeTime( ConvertibleTimestamp::time() + 86400 );
		$this->editPage( $page, $text );
		TestEnvironment::executePendingDeferredUpdates();
	}

	public function testListsTheMatchingPagesByTitle(): void {
		$this->assertSame(
			[ 'Walk A', 'Walk B', 'Walk D' ],
			$this->walk( '[[Category:Walked]]', [ '' => 'ASC' ] )
		);
	}

	public function testListsTheMatchingPagesByPropertyValue(): void {
		$this->assertSame(
			[ 'Walk A', 'Walk B', 'Walk D' ],
			$this->walk( '[[Category:Walked]] [[Walk date::+]]', [ 'Walk_date' => 'DESC' ] )
		);
	}

	public function testListsTheMatchingPagesByModificationDate(): void {
		$this->assertSame(
			[ 'Walk A', 'Walk B', 'Walk D' ],
			$this->walk( '[[Category:Walked]]', [ '_MDAT' => 'DESC' ] )
		);
	}

	public function testListsTheMatchingPagesByTheNameOfALinkedPage(): void {
		// Fewer candidates than links, so that the walk has to start with the right ones
		$this->assertSame(
			[ 'Walk B', 'Walk A', 'Walk N' ],
			$this->walk( '[[Category:Walked]] [[Walk place::+]]', [ 'Walk_place' => 'DESC' ], candidateLimit: 12 )
		);
	}

	public function testFindsTheLinksOfTheSortPropertyForThePlanner(): void {
		$this->walk( '[[Category:Walked]] [[Walk place::+]]', [ 'Walk_place' => 'DESC' ] );

		$connection = $this->getStore()->getConnection( 'mw.db.queryengine' );
		$sql = ( new SubqueryQueryBuilder( $connection ) )->buildPropertyRowsSQL( $this->plannedSortSegment );

		$this->assertSame(
			14,
			$connection->readQuery( $sql, __METHOD__, ISQLPlatform::QUERY_CHANGE_NONE )->numRows()
		);
	}

	public function testListsTheMatchingPagesByTheirCategory(): void {
		// All in the same category, so the pages saved first come first
		$this->assertSame(
			[ 'Walk N', 'Walk M', 'Walk L' ],
			$this->walk( '[[Category:Walked]]', [ '_INST' => 'ASC' ] )
		);
	}

	public function testOffsetCountsAPageWithTwoEquallySortedValuesOnce(): void {
		$this->assertSame(
			[ 'Walk D', 'Walk E', 'Walk F' ],
			$this->walk( '[[Walk date::+]]', [ 'Walk_date' => 'DESC' ], offset: 3 )
		);
	}

	/**
	 * @return string[] Titles
	 */
	private function walk( string $condition, array $sortKeys, int $offset = 0, int $candidateLimit = 1000 ): array {
		$query = new Query(
			ApplicationFactory::getInstance()->getQueryFactory()->newQueryParser()->getQueryDescription( $condition )
		);
		$query->sort = true;
		$query->sortkeys = $sortKeys;
		$query->setOffset( $offset );
		$query->setLimit( 3 );

		return array_map(
			static fn ( WikiPage $page ) => $page->getTitle()->getText(),
			$this->newQueryEngineThatOnlyWalks( $candidateLimit )->getQueryResult( $query )->getResults()
		);
	}

	private function newQueryEngineThatOnlyWalks( int $candidateLimit ): QueryEngine {
		$connection = $this->getStore()->getConnection( 'mw.db.queryengine' );
		$factory = new QueryEngineFactory( $this->getStore() );

		$planner = $this->createMock( SortOrderWalkPlanner::class );
		$planner->method( 'getCandidateLimit' )->willReturnCallback(
			function ( QuerySegment $root, array $sqlOptions, QuerySegment $sortSegment ) use ( $candidateLimit ) {
				$this->plannedSortSegment = $sortSegment;

				return $candidateLimit;
			}
		);

		$regularQuery = $this->createMock( SubqueryQueryBuilder::class );
		$regularQuery->method( 'buildInstanceQuerySQL' )->willThrowException(
			new LogicException( 'The walk left the query to the regular query' )
		);

		return new QueryEngine(
			$this->getStore(),
			$factory->newConditionBuilder(),
			$factory->newQuerySegmentListProcessor(),
			new EngineOptions(),
			$regularQuery,
			new SortOrderWalk( $connection, new SubqueryQueryBuilder( $connection ), $planner )
		);
	}

}
