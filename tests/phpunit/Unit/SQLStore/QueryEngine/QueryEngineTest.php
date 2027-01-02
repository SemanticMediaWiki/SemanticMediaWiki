<?php

namespace SMW\Tests\Unit\SQLStore\QueryEngine;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\MediaWiki\Connection\Database;
use SMW\Query\Language\Description;
use SMW\Query\Query;
use SMW\Query\QueryResult;
use SMW\SQLStore\QueryEngine\ConditionBuilder;
use SMW\SQLStore\QueryEngine\EngineOptions;
use SMW\SQLStore\QueryEngine\QueryEngine;
use SMW\SQLStore\QueryEngine\QuerySegment;
use SMW\SQLStore\QueryEngine\QuerySegmentListProcessor;
use SMW\SQLStore\QueryEngine\SortOrderWalk;
use SMW\SQLStore\QueryEngine\SubqueryQueryBuilder;
use SMW\SQLStore\SQLStore;
use Wikimedia\Rdbms\FakeResultWrapper;

/**
 * @covers \SMW\SQLStore\QueryEngine\QueryEngine
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class QueryEngineTest extends TestCase {

	private $store;
	private $conditionBuilder;
	private $querySegmentListProcessor;
	private $engineOptions;
	private $subqueryQueryBuilder;

	protected function setUp(): void {
		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->getMock();

		$this->conditionBuilder = $this->getMockBuilder( ConditionBuilder::class )
			->disableOriginalConstructor()
			->getMock();

		$this->querySegmentListProcessor = $this->getMockBuilder( QuerySegmentListProcessor::class )
			->disableOriginalConstructor()
			->getMock();

		$this->engineOptions = $this->getMockBuilder( EngineOptions::class )
			->disableOriginalConstructor()
			->getMock();

		$this->subqueryQueryBuilder = $this->getMockBuilder( SubqueryQueryBuilder::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			QueryEngine::class,
			new QueryEngine( $this->store, $this->conditionBuilder, $this->querySegmentListProcessor, $this->engineOptions, $this->subqueryQueryBuilder, $this->createMock( SortOrderWalk::class ) )
		);
	}

	public function testGetQueryResultForDebugQueryMode() {
		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->any() )
			->method( 'getConnection' )
			->willReturn( $connection );

		$this->conditionBuilder->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( [] );

		$this->querySegmentListProcessor->expects( $this->any() )
			->method( 'getExecutedQueries' )
			->willReturn( [] );

		$description = $this->getMockForAbstractClass( Description::class );

		$instance = new QueryEngine(
			$this->store,
			$this->conditionBuilder,
			$this->querySegmentListProcessor,
			$this->engineOptions,
			$this->subqueryQueryBuilder,
			$this->createMock( SortOrderWalk::class )
		);

		$query = new Query( $description );
		$query->querymode = Query::MODE_DEBUG;

		$this->assertIsString(

			$instance->getQueryResult( $query )
		);
	}

	public function testDropsTemporaryTablesWhenTheQueryFails(): void {
		$this->store->method( 'getConnection' )->willReturn( $this->createMock( Database::class ) );
		$this->conditionBuilder->method( 'getErrors' )->willReturn( [] );
		$this->querySegmentListProcessor->method( 'process' )->willThrowException( new RuntimeException( 'Table is full' ) );
		$this->querySegmentListProcessor->expects( $this->once() )->method( 'cleanUp' );

		$instance = new QueryEngine(
			$this->store,
			$this->conditionBuilder,
			$this->querySegmentListProcessor,
			$this->engineOptions,
			$this->subqueryQueryBuilder,
			$this->createMock( SortOrderWalk::class )
		);
		$query = new Query( $this->createMock( Description::class ) );
		$query->setLimit( 10 );

		$this->expectException( RuntimeException::class );
		$instance->getQueryResult( $query );
	}

	public function testDebugOutputShowsTheSortOrderWalkThatAnswersTheQuery(): void {
		$debugOutput = $this->getDebugOutput( walkSQL: 'SELECT walk' );

		$this->assertStringContainsString( 'SELECT walk', $debugOutput );
		$this->assertStringNotContainsString( 'SELECT regular', $debugOutput );
	}

	public function testDebugOutputShowsTheRegularQueryWithoutASortOrderWalk(): void {
		$this->assertStringContainsString( 'SELECT regular', $this->getDebugOutput( walkSQL: null ) );
	}

	private function getDebugOutput( ?string $walkSQL ): string {
		$connection = $this->createMock( Database::class );
		$connection->method( 'getType' )->willReturn( 'mysql' );
		$connection->method( 'query' )->willReturn( new FakeResultWrapper( [] ) );
		$this->store->method( 'getConnection' )->willReturn( $connection );

		$segment = new QuerySegment();
		$segment->alias = 't0';
		$segment->joinfield = 't0.smw_id';

		$this->conditionBuilder->method( 'buildCondition' )->willReturn( 1 );
		$this->conditionBuilder->method( 'getQuerySegmentList' )->willReturn( [ 1 => $segment ] );
		$this->conditionBuilder->method( 'getErrors' )->willReturn( [] );
		$this->querySegmentListProcessor->method( 'getExecutedQueries' )->willReturn( [] );
		$this->subqueryQueryBuilder->method( 'buildInstanceQuerySQL' )->willReturn( 'SELECT regular' );

		$sortOrderWalk = $this->createMock( SortOrderWalk::class );
		$sortOrderWalk->method( 'findAnsweringSQL' )->willReturn( $walkSQL );

		$query = new Query( $this->createMock( Description::class ) );
		$query->querymode = Query::MODE_DEBUG;

		return ( new QueryEngine(
			$this->store,
			$this->conditionBuilder,
			$this->querySegmentListProcessor,
			$this->engineOptions,
			$this->subqueryQueryBuilder,
			$sortOrderWalk
		) )->getQueryResult( $query );
	}

	public function testGetImmediateEmptyQueryResultForLimitLessThanOne() {
		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->never() )
			->method( 'getConnection' )
			->willReturn( $connection );

		$this->conditionBuilder->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( [] );

		$description = $this->getMockForAbstractClass( Description::class );

		$instance = new QueryEngine(
			$this->store,
			$this->conditionBuilder,
			$this->querySegmentListProcessor,
			$this->engineOptions,
			$this->subqueryQueryBuilder,
			$this->createMock( SortOrderWalk::class )
		);

		$query = new Query( $description );
		$query->setUnboundLimit( -1 );

		$this->assertInstanceOf(
			QueryResult::class,
			$instance->getQueryResult( $query )
		);
	}

}
