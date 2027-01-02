<?php

namespace SMW\Tests\Unit\MediaWiki\Api\Tasks;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Api\Tasks\CheckQueryTask;
use SMW\Query\Query;
use SMW\Query\QueryResult;
use SMW\Store;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\MediaWiki\Api\Tasks\CheckQueryTask
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class CheckQueryTaskTest extends TestCase {

	private $store;
	private $testEnvironment;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$instance = new CheckQueryTask( $this->store, true );

		$this->assertInstanceOf(
			CheckQueryTask::class,
			$instance
		);
	}

	public function testProcess() {
		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->atLeastOnce() )
			->method( 'getQueryResult' )
			->willReturn( $queryResult );

		$instance = new CheckQueryTask(
			$this->store,
			true
		);

		$query = [
			'query_hash_1#result_hash_2' => [
				'parameters' => [
					'limit' => 5,
					'offset' => 0,
					'querymode' => 1
				],
				'conditions' => ''
			]
		];

		$instance->process( [ 'subject' => 'Foo#0##', 'query' => $query ] );
	}

	public function testRequestIsNotPermittedWhenThePostEditCheckIsOff() {
		$instance = new CheckQueryTask( $this->store, false );

		$this->assertFalse( $instance->requestedWorkIsPermitted( [ 'subject' => 'Foo#0##' ] ) );
	}

	public function testRequestIsPermittedWhenThePostEditCheckIsOn() {
		$instance = new CheckQueryTask( $this->store, true );

		$this->assertTrue( $instance->requestedWorkIsPermitted( [ 'subject' => 'Foo#0##' ] ) );
	}

	public function testRequestChecksEveryQueryOfThePage() {
		$queries = $this->runQueries( $this->queryList( 3, 5, 0, Query::MODE_INSTANCES ) );

		$this->assertCount( 3, $queries );
	}

	public function testRequestChecksAtMostTenQueriesWhateverTheNumberSent() {
		$queries = $this->runQueries( $this->queryList( 1000, 5, 0, Query::MODE_INSTANCES ) );

		$this->assertCount( 10, $queries );
	}

	public function testQueryKeepsTheLimitOfThePageQuery() {
		$queries = $this->runQueries( $this->queryList( 1, 5, 0, Query::MODE_INSTANCES ) );

		$this->assertSame( 5, $queries[0]->getLimit() );
	}

	public function testQueryLimitStaysWithinTheInlineQueryLimit() {
		$queries = $this->runQueries( $this->queryList( 1, 1000000, 0, Query::MODE_INSTANCES ) );

		$this->assertSame( $GLOBALS['smwgQMaxInlineLimit'], $queries[0]->getLimit() );
	}

	public function testQueryLimitSentAsTextStaysWithinTheInlineQueryLimit() {
		$queries = $this->runQueries( $this->queryList( 1, '1.9e9-', 0, Query::MODE_INSTANCES ) );

		$this->assertSame( $GLOBALS['smwgQMaxInlineLimit'], $queries[0]->getLimit() );
	}

	public function testCountQueryLimitStaysWithinTheMaximumQueryLimit() {
		$queries = $this->runQueries( $this->queryList( 1, 1000000, 0, Query::MODE_COUNT ) );

		$this->assertSame( $GLOBALS['smwgQMaxLimit'], $queries[0]->getLimit() );
	}

	public function testQueryDoesNotCountAsARenderingOfThePage() {
		$queries = $this->runQueries( $this->queryList( 1, 5, 0, Query::MODE_INSTANCES ) );

		$this->assertTrue( $queries[0]->getOption( Query::NO_DEPENDENCY_TRACE ) );
	}

	public function testQueryKeepsTheOffsetOfThePageQuery() {
		$queries = $this->runQueries( $this->queryList( 1, 5, 20, Query::MODE_INSTANCES ) );

		$this->assertSame( 20, $queries[0]->getOffset() );
	}

	public function testQueryOffsetStaysWithinTheQueryUpperBound() {
		$queries = $this->runQueries( $this->queryList( 1, 5, 1000000, Query::MODE_INSTANCES ) );

		$this->assertLessThanOrEqual( $GLOBALS['smwgQUpperbound'], $queries[0]->getOffset() );
	}

	/**
	 * Every entry carries the hash its result has, so the check goes on to the
	 * next entry as it does for a page whose query results did not change.
	 *
	 * @return array[]
	 */
	private function queryList( int $count, int|string $limit, int $offset, int $queryMode ): array {
		$list = [];

		for ( $i = 0; $i < $count; $i++ ) {
			$list["query_$i#same_result"] = [
				'parameters' => [ 'limit' => $limit, 'offset' => $offset, 'querymode' => $queryMode ],
				'conditions' => '[[Category:Foo]]'
			];
		}

		return $list;
	}

	/**
	 * @return Query[] the queries the task ran, in order
	 */
	private function runQueries( array $queryList ): array {
		$queryResult = $this->createStub( QueryResult::class );
		$queryResult->method( 'getHash' )->willReturn( 'same_result' );

		$queries = [];
		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();
		$store->method( 'getQueryResult' )
			->willReturnCallback( static function ( Query $query ) use ( &$queries, $queryResult ) {
				$queries[] = $query;
				return $queryResult;
			} );

		$instance = new CheckQueryTask( $store, true );
		$instance->process( [ 'subject' => 'Foo#0##', 'query' => $queryList ] );

		return $queries;
	}

}
