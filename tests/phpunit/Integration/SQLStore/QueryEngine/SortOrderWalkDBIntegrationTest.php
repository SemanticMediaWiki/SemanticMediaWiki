<?php

declare( strict_types = 1 );

namespace SMW\Tests\Integration\SQLStore\QueryEngine;

use LogicException;
use SMW\DataItems\WikiPage;
use SMW\Query\Query;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\QueryEngine\EngineOptions;
use SMW\SQLStore\QueryEngine\QueryEngine;
use SMW\SQLStore\QueryEngine\SortOrderWalk;
use SMW\SQLStore\QueryEngine\SortOrderWalkPlanner;
use SMW\SQLStore\QueryEngine\SubqueryQueryBuilder;
use SMW\SQLStore\QueryEngineFactory;
use SMW\SQLStore\SQLStore;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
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

	protected function setUp(): void {
		parent::setUp();

		if ( !$this->getStore() instanceof SQLStore || !$this->getStore()->getConnection( 'mw.db' )->isType( 'mysql' ) ) {
			$this->markTestSkipped( 'The walk only runs on MySQL and MariaDB' );
		}
	}

	public function addDBDataOnce(): void {
		parent::addDBDataOnce();

		$this->save( 'Property:Walk date', '[[Has type::Date]]' );

		// Saved last to first, so that the order of saving does not pass for the sort order
		foreach ( array_reverse( range( 'D', 'N' ) ) as $i => $letter ) {
			$year = 2007 + $i;

			$this->save( "Walk $letter", "[[Walk date::$year]] [[Category:Walked]]" );
		}

		$this->save( 'Walk C', '[[Walk date::2018]] [[Category:Not walked]]' );
		$this->save( 'Walk B', '[[Walk date::2019]] [[Walk date::1 January 2019]] [[Category:Walked]]' );
		$this->save( 'Walk A', '[[Walk date::2020]] [[Category:Walked]]' );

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

	public function testOffsetCountsAPageWithTwoEquallySortedValuesOnce(): void {
		$this->assertSame(
			[ 'Walk D', 'Walk E', 'Walk F' ],
			$this->walk( '[[Walk date::+]]', [ 'Walk_date' => 'DESC' ], offset: 3 )
		);
	}

	/**
	 * @return string[] Titles
	 */
	private function walk( string $condition, array $sortKeys, int $offset = 0 ): array {
		$query = new Query(
			ApplicationFactory::getInstance()->getQueryFactory()->newQueryParser()->getQueryDescription( $condition )
		);
		$query->sort = true;
		$query->sortkeys = $sortKeys;
		$query->setOffset( $offset );
		$query->setLimit( 3 );

		return array_map(
			static fn ( WikiPage $page ) => $page->getTitle()->getText(),
			$this->newQueryEngineThatOnlyWalks()->getQueryResult( $query )->getResults()
		);
	}

	private function newQueryEngineThatOnlyWalks(): QueryEngine {
		$connection = $this->getStore()->getConnection( 'mw.db.queryengine' );
		$factory = new QueryEngineFactory( $this->getStore() );

		$planner = $this->createMock( SortOrderWalkPlanner::class );
		$planner->method( 'getCandidateLimit' )->willReturn( 1000 );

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
