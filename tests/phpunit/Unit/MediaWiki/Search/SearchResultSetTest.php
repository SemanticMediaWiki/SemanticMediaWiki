<?php

namespace SMW\Tests\Unit\MediaWiki\Search;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SearchResult;
use SearchSuggestionSet;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Search\SearchResultSet;
use SMW\Query\Excerpts;
use SMW\Query\Query;
use SMW\Query\QueryResult;
use SMW\Query\QueryToken;

/**
 * @covers \SMW\MediaWiki\Search\SearchResultSet
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author Stephan Gambke
 */
class SearchResultSetTest extends TestCase {

	/**
	 * @var SearchResultSet The search result set under test
	 */
	protected $resultSet;
	private $queryResult;

	protected function setUp(): void {
		$queryToken = $this->getMockBuilder( QueryToken::class )
			->disableOriginalConstructor()
			->getMock();

		$queryToken->expects( $this->any() )
			->method( 'getTokens' )
			->willReturn( [] );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->any() )
			->method( 'getQueryToken' )
			->willReturn( $queryToken );

		$this->queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getQuery', 'getResults' ] )
			->getMock();

		$pageMock = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$pageMock->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( null );

		$this->queryResult->expects( $this->any() )
			->method( 'getQuery' )
			->willReturn( $query );

		$this->queryResult->expects( $this->any() )
			->method( 'getResults' )
			->willReturn( [ $pageMock, $pageMock, $pageMock ] );

		$this->resultSet = new SearchResultSet( $this->queryResult, 42 );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf( SearchResultSet::class, $this->resultSet );
	}

	public function testNumRows() {
		$this->assertEquals( 3, $this->resultSet->numRows() );
	}

	public function testHasResults() {
		$this->assertGreaterThan( 0, $this->resultSet->hasResults() );
	}

	public function testNext() {
		$this->assertInstanceOf( SearchResult::class, $this->resultSet->next() );
		$this->assertInstanceOf( SearchResult::class, $this->resultSet->next() );
		$this->assertInstanceOf( SearchResult::class, $this->resultSet->next() );
		$this->assertFalse( $this->resultSet->next() );
	}

	public function testExtractResults() {
		$res = $this->resultSet->extractResults();

		$this->assertCount(
			3,
			$res
		);

		$this->assertEquals(
			3,
			$this->resultSet->numRows()
		);

		foreach ( $res as $searchResult ) {
			$this->assertInstanceOf(
				SearchResult::class,
				 $searchResult
			);
		}
	}

	public function testSearchContainedSyntax() {
		$this->assertTrue( $this->resultSet->searchContainedSyntax() );
	}

	public function testGetTotalHits() {
		$this->assertEquals( 42, $this->resultSet->getTotalHits() );
	}

	public function testExcerpt() {
		$excerpts = $this->getMockBuilder( Excerpts::class )
			->disableOriginalConstructor()
			->getMock();

		$excerpts->expects( $this->any() )
			->method( 'getExcerpt' )
			->willReturn( 'Foo ...' );

		$this->queryResult->setExcerpts( $excerpts );

		$resultSet = new SearchResultSet( $this->queryResult, 42 );
		$searchResult = $resultSet->next();

		$this->assertEquals(
			'Foo ...',
			$searchResult->getExcerpt()
		);
	}

	public function testTermMatches() {
		$queryToken = $this->getMockBuilder( QueryToken::class )
			->disableOriginalConstructor()
			->getMock();

		$queryToken->expects( $this->any() )
			->method( 'getTokens' )
			->willReturn( [ 'Foo' => 1, 'Bar' => 2 ] );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->any() )
			->method( 'getQueryToken' )
			->willReturn( $queryToken );

		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getQuery', 'getResults' ] )
			->getMock();

		$queryResult->expects( $this->any() )
			->method( 'getQuery' )
			->willReturn( $query );

		$queryResult->expects( $this->any() )
			->method( 'getResults' )
			->willReturn( [] );

		$resultSet = new SearchResultSet( $queryResult, 42 );

		$this->assertEquals(
			[ '\bFoo\b', '\bBar\b' ],
			$resultSet->termMatches()
		);
	}

	public function testNewSearchSuggestionSet() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'exists' )
			->willReturn( true );

		$title->expects( $this->any() )
			->method( 'getText' )
			->willReturn( 'MockPageTitle' );

		$title->expects( $this->any() )
			->method( 'getFullURL' )
			->willReturn( 'https://example.com/mock-page-title' );

		$page = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $title );

		$queryToken = $this->getMockBuilder( QueryToken::class )
			->disableOriginalConstructor()
			->getMock();

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->any() )
			->method( 'getQueryToken' )
			->willReturn( $queryToken );

		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$queryResult->expects( $this->any() )
			->method( 'getResults' )
			->willReturn( [ $page ] );

		$queryResult->expects( $this->any() )
			->method( 'getQuery' )
			->willReturn( $query );

		$resultSet = new SearchResultSet( $queryResult, 42 );

		$this->assertInstanceOf(
			SearchSuggestionSet::class,
			$resultSet->newSearchSuggestionSet()
		);
	}

	public function testNewSearchSuggestionSet_FilterSameTitle() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'exists' )
			->willReturn( true );

		$title->expects( $this->any() )
			->method( 'getPrefixedDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->any() )
			->method( 'getText' )
			->willReturn( 'MockPageTitle' );

		$title->expects( $this->any() )
			->method( 'getFullURL' )
			->willReturn( 'https://example.com/mock-page-title' );

		$page_1 = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page_1->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $title );

		$page_2 = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page_2->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $title );

		$page_3 = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$queryResult->expects( $this->any() )
			->method( 'getResults' )
			->willReturn( [ $page_1, $page_2, $page_3 ] );

		$queryResult->expects( $this->any() )
			->method( 'getQuery' )
			->willReturn( $query );

		$resultSet = new SearchResultSet( $queryResult, 42 );

		$searchSuggestionSet = $resultSet->newSearchSuggestionSet();

		$this->assertCount(
			1,
			$searchSuggestionSet->getSuggestions()
		);
	}

}
