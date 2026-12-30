<?php

namespace SMW\Tests\Integration\SQLStore\Lookup;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\RequestOptions;
use SMW\SQLStore\Lookup\UndeclaredPropertyListLookup;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * The list may hold properties of other tests, so the pages are compared with the whole list.
 *
 * @covers \SMW\SQLStore\Lookup\UndeclaredPropertyListLookup
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class UndeclaredPropertyListLookupTest extends SMWIntegrationTestCase {

	private const PAGE_SIZE = 2;

	protected function setUp(): void {
		parent::setUp();

		$this->storeSubject( 'Wanted_list_first', [ 'Wanted_list_C', 'Wanted_list_B', 'Wanted_list_A' ] );
		$this->storeSubject( 'Wanted_list_second', [ 'Wanted_list_A', 'Wanted_list_D', 'Wanted_list_E' ] );
	}

	private function storeSubject( string $title, array $properties ): void {
		$semanticData = new SemanticData( new WikiPage( $title, NS_MAIN ) );

		foreach ( $properties as $property ) {
			$semanticData->addPropertyObjectValue( new Property( $property ), new WikiPage( 'Value', NS_MAIN ) );
			$semanticData->addPropertyObjectValue(
				new Property( '_ERRP' ),
				new WikiPage( $property, SMW_NS_PROPERTY )
			);
		}

		// The subject's ID row outlives a test, and its hash would make the store skip unchanged data
		$this->getStore()->clearData( $semanticData->getSubject() );
		$this->getStore()->updateData( $semanticData );
	}

	/**
	 * @dataProvider filterProvider
	 */
	public function testNextPagesShowTheWholeList( bool $isFiltered ): void {
		$labels = [];
		$options = $this->newRequestOptions( self::PAGE_SIZE, $isFiltered );

		for ( $page = 0; $page < 100; $page++ ) {
			$labels = array_merge( $labels, $this->fetchLabels( $options ) );

			if ( !$options->getCursorHasMore() ) {
				break;
			}

			$cursor = $options->getLastCursor();
			$options = $this->newRequestOptions( self::PAGE_SIZE, $isFiltered );
			$options->setCursorAfter( $cursor );
		}

		$this->assertSame( $this->fetchWholeList( $isFiltered ), $labels );
	}

	/**
	 * @dataProvider filterProvider
	 */
	public function testPreviousPagesLeadBackToTheStartOfTheList( bool $isFiltered ): void {
		$wholeList = $this->fetchWholeList( $isFiltered );
		$start = 2 * self::PAGE_SIZE;

		$secondPage = $this->newRequestOptions( self::PAGE_SIZE, $isFiltered );
		$secondPage->setCursorBefore( $start );
		$secondLabels = $this->fetchLabels( $secondPage );

		$firstPage = $this->newRequestOptions( self::PAGE_SIZE, $isFiltered );
		$firstPage->setCursorBefore( $secondPage->getFirstCursor() );
		$firstLabels = $this->fetchLabels( $firstPage );

		$this->assertSame( array_slice( $wholeList, 0, $start ), array_merge( $firstLabels, $secondLabels ) );
		$this->assertSame( [ true, false ], [ $secondPage->getCursorHasMore(), $firstPage->getCursorHasMore() ] );
	}

	public static function filterProvider(): iterable {
		yield 'all wanted properties' => [ false ];
		yield 'unapproved properties' => [ true ];
	}

	public function testUnapprovedPropertiesAreListedWhenTheDefaultTypeIsNotPage(): void {
		$this->assertContains(
			'Wanted list B',
			$this->fetchLabels( $this->newRequestOptions( 500, true ), '_txt' )
		);
	}

	private function newRequestOptions( int $limit, bool $isFiltered ): RequestOptions {
		$options = new RequestOptions();
		$options->setLimit( $limit );

		if ( $isFiltered ) {
			$options->addExtraCondition( [ 'filter.unapprove' => true ] );
		}

		return $options;
	}

	/**
	 * @return string[]
	 */
	private function fetchWholeList( bool $isFiltered ): array {
		$labels = $this->fetchLabels( $this->newRequestOptions( 500, $isFiltered ) );
		$this->assertGreaterThan( 2 * self::PAGE_SIZE, count( $labels ) );

		return $labels;
	}

	/**
	 * @return string[]
	 */
	private function fetchLabels( RequestOptions $options, string $defaultType = '_wpg' ): array {
		$lookup = new UndeclaredPropertyListLookup( $this->getStore(), $defaultType, $options );

		return array_map( static fn ( array $entry ) => $entry[0]->getLabel(), $lookup->fetchList() );
	}

}
