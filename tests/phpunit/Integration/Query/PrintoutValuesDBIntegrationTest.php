<?php

declare( strict_types = 1 );

namespace SMW\Tests\Integration\Query;

use Psr\Log\NullLogger;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Query\QueryProcessor;
use SMW\Query\QueryResult;
use SMW\Query\Result\ResultArray;
use SMW\RequestOptions;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
use TestLogger;

/**
 * Needs the database because printouts are read from the property tables, several of them with one query.
 *
 * @covers \SMW\Query\Result\ItemFetcher
 * @covers \SMW\SQLStore\EntityStore\PrefetchCache
 * @covers \SMW\SQLStore\EntityStore\PrefetchItemLookup
 * @covers \SMW\SQLStore\EntityStore\SemanticDataLookup
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class PrintoutValuesDBIntegrationTest extends SMWIntegrationTestCase {

	public function addDBDataOnce(): void {
		parent::addDBDataOnce();

		$this->editPage( 'Property:Printout height', '[[Has type::Number]]' );
		$this->editPage( 'Property:Printout width', '[[Has type::Number]]' );
		$this->editPage( 'Property:Printout note', '[[Has type::Text]]' );
		$this->editPage( 'Property:Printout parent', '[[Has type::Page]]' );
		$this->editPage( 'Property:Printout friend', '[[Has type::Page]]' );
		$this->editPage( 'Property:Printout breadth', '#REDIRECT [[Property:Printout width]]' );

		$this->editPage( 'Printout box', '[[Printout height::1]] [[Printout width::2]] [[Printout note::Large]] [[Category:Printouts]]' );
		$this->editPage( 'Printout cube', '[[Printout height::3]] [[Printout width::3]] [[Printout width::4]] [[Category:Printouts]]' );
		$this->editPage( 'Printout dot', '[[Printout width::5]] [[Category:Printouts]]' );

		$this->editPage( 'Printout middle', '[[Printout parent::Printout top]] [[Printout friend::Printout pal]] [[Category:Printout tree]]' );
		$this->editPage( 'Printout low', '[[Printout parent::Printout middle]]' );

		TestEnvironment::executePendingDeferredUpdates();
	}

	public function testEachColumnHasTheValuesOfItsProperty(): void {
		$this->assertSame(
			[
				'Printout box' => [ '1', '2', 'Large' ],
				'Printout cube' => [ '3', '3, 4', '' ],
				'Printout dot' => [ '', '5', '' ],
			],
			$this->getTable( '[[Category:Printouts]]', '?Printout height', '?Printout width', '?Printout note' )
		);
	}

	public function testALimitOnOneColumnDoesNotAffectTheOthers(): void {
		$this->assertSame(
			[ 'Printout cube' => [ '3', '3, 4', '3' ] ],
			$this->getTable( '[[Printout cube]]', '?Printout height', '?Printout width', '?Printout width', '+limit=1' )
		);
	}

	public function testAnInverseColumnNextToPlainOnesHasItsOwnValues(): void {
		$this->assertSame(
			[ 'Printout middle' => [ 'Printout top', 'Printout low', 'Printout pal' ] ],
			$this->getTable( '[[Category:Printout tree]]', '?Printout parent', '?-Printout parent', '?Printout friend' )
		);
	}

	/**
	 * Query syntax replaces a redirected property by its target, but code that builds its own printouts may not.
	 */
	public function testARedirectedPropertyAndItsTargetBothGetTheValues(): void {
		$values = $this->getStore()->service( 'PrefetchItemLookup' )->getValuesByProperty(
			[ WikiPage::newFromText( 'Printout box' ) ],
			[ new Property( 'Printout_breadth' ), new Property( 'Printout_width' ) ],
			new RequestOptions()
		);

		$this->assertCount( 1, $values['Printout_breadth'] );
		$this->assertEquals( $values['Printout_width'], $values['Printout_breadth'] );
	}

	public function testColumnsThatShareATableNeedOneDatabaseQuery(): void {
		$result = $this->runQuery( '[[Category:Printouts]]', '?Printout height', '?Printout width' );

		$queries = $this->recordDatabaseQueries( fn () => $this->getCells( $result ) );

		$this->assertCount(
			1,
			array_filter( $queries, static fn ( string $query ) => str_contains( $query, 'smw_di_number' ) )
		);
	}

	/**
	 * @return string[]
	 */
	private function recordDatabaseQueries( callable $action ): array {
		$logger = new TestLogger( true, null, true );
		$profiler = $this->getServiceContainer()->getDBLoadBalancerFactory()->getTransactionProfiler();

		// The profiler logs every query above the expected number
		$profiler->setLogger( $logger );
		$profiler->redefineExpectations( [ 'queries' => 0 ], __METHOD__ );

		try {
			$action();
		} finally {
			$profiler->resetExpectations();
			$profiler->setLogger( new NullLogger() );
		}

		return array_map( static fn ( array $entry ) => json_encode( $entry ), $logger->getBuffer() );
	}

	private function runQuery( string ...$parameters ): QueryResult {
		[ $query ] = QueryProcessor::getQueryAndParamsFromFunctionParams(
			[ ...$parameters, 'mainlabel=-' ],
			SMW_OUTPUT_WIKI,
			QueryProcessor::INLINE_QUERY,
			false
		);

		return $this->getStore()->getQueryResult( $query );
	}

	/**
	 * @return array<string,string[]> Cells by page title
	 */
	private function getTable( string ...$parameters ): array {
		return $this->getCells( $this->runQuery( ...$parameters ) );
	}

	/**
	 * @return array<string,string[]> Cells by page title
	 */
	private function getCells( QueryResult $result ): array {
		$table = [];

		for ( $row = $result->getNext(); $row !== false; $row = $result->getNext() ) {
			$table[$row[0]->getResultSubject()->getTitle()->getText()] = array_map( $this->getCell( ... ), $row );
		}

		ksort( $table );

		return $table;
	}

	private function getCell( ResultArray $cell ): string {
		$values = [];

		for ( $value = $cell->getNextDataValue(); $value !== false; $value = $cell->getNextDataValue() ) {
			$values[] = $value->getWikiValue();
		}

		sort( $values );

		return implode( ', ', $values );
	}

}
