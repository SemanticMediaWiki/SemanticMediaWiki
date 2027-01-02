<?php

namespace SMW\Tests\Unit\SQLStore\EntityStore;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\GeoCoord;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SequenceMap;
use SMW\MediaWiki\LinkBatch;
use SMW\RequestOptions;
use SMW\SQLStore\EntityStore\CachingSemanticDataLookup;
use SMW\SQLStore\EntityStore\DataItemHandler;
use SMW\SQLStore\EntityStore\DataItemHandlers\DIGeoCoordinateHandler;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\EntityStore\PrefetchItemLookup;
use SMW\SQLStore\EntityStore\PropertySubjectsLookup;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\SQLStore;

/**
 * @covers \SMW\SQLStore\EntityStore\PrefetchItemLookup
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class PrefetchItemLookupTest extends TestCase {

	private $store;
	private $semanticDataLookup;
	private $propertySubjectsLookup;
	private $linkBatch;
	private $requestOptions;

	protected function setUp(): void {
		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->getMock();

		$this->semanticDataLookup = $this->getMockBuilder( CachingSemanticDataLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->propertySubjectsLookup = $this->getMockBuilder( PropertySubjectsLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->linkBatch = $this->getMockBuilder( LinkBatch::class )
			->disableOriginalConstructor()
			->getMock();

		$this->requestOptions = $this->getMockBuilder( RequestOptions::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			PrefetchItemLookup::class,
			new PrefetchItemLookup( $this->store, $this->semanticDataLookup, $this->propertySubjectsLookup, $this->linkBatch )
		);
	}

	public function testGetPropertyValues() {
		$subjects = [
			WikiPage::newFromText( __METHOD__ ),
		];

		$expected = [
			WikiPage::newFromText( 'Bar_1' ),
			WikiPage::newFromText( 'Bar_2' ),
			WikiPage::newFromText( 'Bar_3' )
		];

		$sequenceMap = $this->getMockBuilder( SequenceMap::class )
			->disableOriginalConstructor()
			->getMock();

		$sequenceMap->expects( $this->atLeastOnce() )
			->method( 'hasSequenceMap' )
			->willReturn( true );

		$entityIdManager = $this->getMockBuilder( EntityIdManager::class )
			->disableOriginalConstructor()
			->getMock();

		$entityIdManager->expects( $this->atLeastOnce() )
			->method( 'getSequenceMap' )
			->willReturn( [] );

		$diHandler = $this->getMockBuilder( DataItemHandler::class )
			->disableOriginalConstructor()
			->getMock();

		$diHandler->expects( $this->atLeastOnce() )
			->method( 'newFromDBKeys' )
			->willReturnOnConsecutiveCalls( $expected[0], $expected[1], $expected[2] );

		$propertyTableDef = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->atLeastOnce() )
			->method( 'getPropertyTables' )
			->willReturn( [ 'smw_foo' => $propertyTableDef ] );

		$this->store->expects( $this->atLeastOnce() )
			->method( 'getDataItemHandlerForDIType' )
			->willReturn( $diHandler );

		$this->store->expects( $this->atLeastOnce() )
			->method( 'findPropertyTableID' )
			->willReturn( 'smw_foo' );

		$this->store->expects( $this->atLeastOnce() )
			->method( 'getObjectIds' )
			->willReturn( $entityIdManager );

		$this->semanticDataLookup->expects( $this->atLeastOnce() )
			->method( 'prefetchDataFromTable' )
			->willReturn( [ 'Foo' => [ 42 => [ 'Bar_1#0##', 'Bar_2#0##', 'Bar_3#0##' ] ] ] );

		$instance = new PrefetchItemLookup(
			$this->store,
			$this->semanticDataLookup,
			$this->propertySubjectsLookup,
			$this->linkBatch,
			$sequenceMap
		);

		$requestOptions = new RequestOptions();

		$requestOptions->setLimit( 1 );
		$requestOptions->setLookahead( 1 );

		$res = $instance->getPropertyValues( $subjects, new Property( 'Foo' ), $requestOptions );

		$this->assertCount(
			2,
			$res[42]
		);
	}

	public function testGetPropertyValuesSkipsValuesWithUndecodableDbKeys() {
		$instance = $this->newInstanceWithPrefetchedGeoDbKeys(
			[ 42 => [ '52,5', null, 'not-a-coordinate', '53,6' ] ]
		);

		$res = $instance->getPropertyValues(
			[ WikiPage::newFromText( __METHOD__ ) ],
			new Property( 'Foo' ),
			new RequestOptions()
		);

		$this->assertEquals(
			[
				new GeoCoord( [ 'lat' => 52, 'lon' => 5 ] ),
				new GeoCoord( [ 'lat' => 53, 'lon' => 6 ] )
			],
			array_values( $res[42] )
		);
	}

	public function testKeepsARedirectAndItsTargetWhenTheValuesHaveNoStoredOrder(): void {
		$redirect = WikiPage::newFromText( 'City A' );
		$target = WikiPage::newFromText( 'City AA' );

		$entityIdManager = $this->createStub( EntityIdManager::class );
		$entityIdManager->method( 'findRedirectSource' )->willReturnCallback(
			static fn ( WikiPage $page ) => $page->equals( $target ) ? $redirect : false
		);

		$dataItemHandler = $this->createStub( DataItemHandler::class );
		$dataItemHandler->method( 'newFromDBKeys' )->willReturnOnConsecutiveCalls( $redirect, $target );

		$this->store->method( 'getObjectIds' )->willReturn( $entityIdManager );
		$this->store->method( 'getPropertyTables' )->willReturn( [ 'pages' => $this->createStub( PropertyTableDefinition::class ) ] );
		$this->store->method( 'findPropertyTableID' )->willReturn( 'pages' );
		$this->store->method( 'getDataItemHandlerForDIType' )->willReturn( $dataItemHandler );
		$this->semanticDataLookup->method( 'prefetchDataFromTable' )->willReturn( [ 'Foo' => [ 42 => [ 'first', 'second' ] ] ] );

		$instance = new PrefetchItemLookup(
			$this->store,
			$this->semanticDataLookup,
			$this->propertySubjectsLookup,
			$this->linkBatch,
			$this->createStub( SequenceMap::class )
		);

		$values = $instance->getPropertyValues( [ WikiPage::newFromText( 'Trip' ) ], new Property( 'Foo' ), new RequestOptions() );

		$this->assertSame( [ $redirect, $target ], array_values( $values[42] ) );
	}

	private function newInstanceWithPrefetchedGeoDbKeys( array $dbKeysBySubjectId ): PrefetchItemLookup {
		$this->store->method( 'getPropertyTables' )
			->willReturn( [ 'smw_di_coords' => $this->createStub( PropertyTableDefinition::class ) ] );

		$this->store->method( 'findPropertyTableID' )
			->willReturn( 'smw_di_coords' );

		$this->store->method( 'getDataItemHandlerForDIType' )
			->willReturn( new DIGeoCoordinateHandler( $this->store ) );

		$this->store->method( 'getObjectIds' )
			->willReturn( $this->createStub( EntityIdManager::class ) );

		$this->semanticDataLookup->method( 'prefetchDataFromTable' )
			->willReturn( [ 'Foo' => $dbKeysBySubjectId ] );

		return new PrefetchItemLookup(
			$this->store,
			$this->semanticDataLookup,
			$this->propertySubjectsLookup,
			$this->linkBatch,
			$this->createStub( SequenceMap::class )
		);
	}

	public function testGetPropertyValues_InvertedProperty() {
		$subjects = [
			WikiPage::newFromText( __METHOD__ ),
		];

		$idTable = $this->getMockBuilder( EntityIdManager::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->atLeastOnce() )
			->method( 'getObjectIds' )
			->willReturn( $idTable );

		$propertyTableDef = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->atLeastOnce() )
			->method( 'getPropertyTables' )
			->willReturn( [ 'smw_foo' => $propertyTableDef ] );

		$this->store->expects( $this->atLeastOnce() )
			->method( 'findPropertyTableID' )
			->willReturn( 'smw_foo' );

		$this->propertySubjectsLookup->expects( $this->atLeastOnce() )
			->method( 'prefetchFromTable' )
			->willReturn( [ 42 => [ 'Bar#0##' ] ] );

		$instance = new PrefetchItemLookup(
			$this->store,
			$this->semanticDataLookup,
			$this->propertySubjectsLookup,
			$this->linkBatch
		);

		$res = $instance->getPropertyValues( $subjects, new Property( 'Foo', true ), $this->requestOptions );

		$this->assertEquals(
			[
				42 => [ 'Bar#0##' ]
			],
			$res
		);
	}

	public function testHashIndexUsesTheHashOfTheRequestedSubject(): void {
		$subjectWithoutValue = new WikiPage( 'Foo', SMW_NS_PROPERTY );
		$subjectWithoutValue->setId( 41 );

		// The canonical name of this property is "Display units"
		$aliasOfPredefinedProperty = new WikiPage( 'Display_unit', SMW_NS_PROPERTY );
		$aliasOfPredefinedProperty->setId( 42 );

		$this->propertySubjectsLookup->method( 'prefetchFromTable' )
			->willReturn( [ 42 => [ 'Bar#0##' ] ] );

		$requestOptions = new RequestOptions();
		$requestOptions->setOption( PrefetchItemLookup::HASH_INDEX, true );

		$this->assertSame(
			[ 'Display_unit#102##' => [ 'Bar#0##' ] ],
			$this->newInverseLookup( idFoundByLookup: 0 )->getPropertyValues(
				[ $subjectWithoutValue, $aliasOfPredefinedProperty ],
				new Property( 'Foo', true ),
				$requestOptions
			)
		);
	}

	public function testInvertedPropertyQueriesTheIdsItsSubjectsCarry() {
		$subject = WikiPage::newFromText( 'Foo' );
		$subject->setId( 42 );

		$this->assertSame( [ 42 ], $this->prefetchInverted( $subject, idFoundByLookup: 7 ) );
	}

	public function testInvertedPropertyGivesASubjectWithoutIdTheIdFoundByLookup() {
		$subject = WikiPage::newFromText( 'Foo' );

		$this->prefetchInverted( $subject, idFoundByLookup: 7 );

		$this->assertSame( 7, $subject->getId() );
	}

	/**
	 * @return int[] subject IDs the inverse prefetch queries
	 */
	private function prefetchInverted( WikiPage $subject, int $idFoundByLookup ): array {
		$queriedIds = [];

		$this->propertySubjectsLookup->method( 'prefetchFromTable' )
			->willReturnCallback( static function ( array $ids ) use ( &$queriedIds ): array {
				$queriedIds = $ids;
				return [];
			} );

		$this->newInverseLookup( $idFoundByLookup )
			->getPropertyValues( [ $subject ], new Property( 'Foo', true ), new RequestOptions() );

		return $queriedIds;
	}

	private function newInverseLookup( int $idFoundByLookup ): PrefetchItemLookup {
		$this->store->method( 'getObjectIds' )
			->willReturn( $this->newEntityIdManagerFinding( $idFoundByLookup ) );

		$this->store->method( 'getPropertyTables' )
			->willReturn( [ 'smw_foo' => $this->createStub( PropertyTableDefinition::class ) ] );

		$this->store->method( 'findPropertyTableID' )
			->willReturn( 'smw_foo' );

		return new PrefetchItemLookup(
			$this->store,
			$this->semanticDataLookup,
			$this->propertySubjectsLookup,
			$this->linkBatch
		);
	}

	/**
	 * An ID manager whose database lookup finds the given ID for every page.
	 */
	private function newEntityIdManagerFinding( int $id ): EntityIdManager {
		return new class( $id ) extends EntityIdManager {

			public function __construct( private readonly int $id ) {
			}

			public function getSMWPageID( $title, $namespace, $iw, $subobjectName, $canonical = true, $fetchHashes = false ): int {
				return $this->id;
			}
		};
	}

}
