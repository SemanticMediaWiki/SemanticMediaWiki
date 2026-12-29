<?php

namespace SMW\Tests\Unit\Serializers;

use MediaWiki\MediaWikiServices;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\Time;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataValues\NumberValue;
use SMW\Formatters\Infolink;
use SMW\Property\SpecificationLookup;
use SMW\Query\PrintRequest;
use SMW\Query\PrintRequestFactory;
use SMW\Query\Query;
use SMW\Serializers\QueryResultSerializer;
use SMW\SQLStore\Lookup\MonolingualTextLookup;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\Mock\CoreMockObjectRepository;
use SMW\Tests\Utils\Mock\MediaWikiMockObjectRepository;
use SMW\Tests\Utils\Mock\MockObjectBuilder;

/**
 * @covers \SMW\Serializers\QueryResultSerializer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class QueryResultSerializerTest extends TestCase {

	private $testEnvironment;
	private $dataItemFactory;
	private SpecificationLookup $propertySpecificationLookup;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();
		$this->dataItemFactory = new DataItemFactory();

		$this->propertySpecificationLookup = $this->createMock( SpecificationLookup::class );

		$this->testEnvironment->registerObject( 'PropertySpecificationLookup', $this->propertySpecificationLookup );
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstructor() {
		$this->assertInstanceOf(
			QueryResultSerializer::class,
			new QueryResultSerializer()
		);
	}

	public function testSerializeOutOfBoundsException() {
		$this->expectException( OutOfBoundsException::class );

		$instance = new QueryResultSerializer();
		$instance->serialize( 'Foo' );
	}

	/**
	 * @dataProvider numberDataProvider
	 */
	public function testQueryResultSerializerOnMock( $setup, $expected ) {
		$instance = new QueryResultSerializer();
		$results = $instance->serialize( $setup['queryResult'] );

		$this->assertIsArray(

			$results
		);

		$this->assertEquals(
			$expected['printrequests'],
			$results['printrequests']
		);
	}

	public function testQueryResultSerializerForRecordType() {
		$semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		$semanticData->expects( $this->atLeastOnce() )
			->method( 'getProperties' )
			->willReturn( [ $this->dataItemFactory->newDIProperty( 'Foobar' ) ] );

		$semanticData->expects( $this->atLeastOnce() )
			->method( 'getPropertyValues' )
			->willReturn( [ $this->dataItemFactory->newDIWikiPage( 'Bar', NS_MAIN ) ] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$store->expects( $this->atLeastOnce() )
			->method( 'getSemanticData' )
			->willReturn( $semanticData );

		$this->propertySpecificationLookup->expects( $this->atLeastOnce() )
			->method( 'getFieldListBy' )
			->willReturn( $this->dataItemFactory->newDIBlob( 'BarList1;BarList2' ) );

		$this->testEnvironment->registerObject( 'Store', $store );

		$property = Property::newFromUserLabel( 'Foo' );
		$property->setPropertyValueType( '_rec' );

		$printRequestFactory = new PrintRequestFactory();

		$serialization = QueryResultSerializer::getSerialization(
			WikiPage::newFromText( 'ABC' ),
			$printRequestFactory->newFromProperty( $property )
		);

		$expected = [
			'BarList1' => [
				'label'  => 'BarList1',
				'typeid' => '_wpg',
				'item'   => [],
				'key'    => 'BarList1'
			],
			'BarList2' => [
				'label'  => 'BarList2',
				'typeid' => '_wpg',
				'item'   => [],
				'key'    => 'BarList2'
			]
		];

		$this->assertEquals(
			$expected,
			$serialization
		);
	}

	public function testQueryResultSerializerForPropertyChainEndingInRecordType() {
		$this->registerStoreWithRecordFields();

		$printRequest = $this->newRecordPrintRequestForChain( 'Page.Foo' );

		$serialization = QueryResultSerializer::getSerialization(
			WikiPage::newFromText( 'ABC' ),
			$printRequest
		);

		$expected = [
			'BarList1' => [
				'label'  => 'BarList1',
				'typeid' => '_wpg',
				'item'   => [],
				'key'    => 'BarList1'
			],
			'BarList2' => [
				'label'  => 'BarList2',
				'typeid' => '_wpg',
				'item'   => [],
				'key'    => 'BarList2'
			]
		];

		$this->assertEquals(
			$expected,
			$serialization
		);
	}

	public function testQueryResultSerializerForUnresolvableMonolingualTextValue() {
		$monolingualTextLookup = $this->getMockBuilder( MonolingualTextLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$monolingualTextLookup->expects( $this->once() )
			->method( 'newDIContainer' )
			->willReturn( null );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'service' ] )
			->getMockForAbstractClass();

		$store->method( 'service' )
			->with( 'MonolingualTextLookup' )
			->willReturn( $monolingualTextLookup );

		$this->testEnvironment->registerObject( 'Store', $store );

		$property = Property::newFromUserLabel( 'Foo' );
		$property->setPropertyValueType( '_mlt_rec' );

		$serialization = QueryResultSerializer::getSerialization(
			WikiPage::newFromText( 'ABC' ),
			( new PrintRequestFactory() )->newFromProperty( $property )
		);

		$this->assertSame(
			[],
			$serialization
		);
	}

	private function registerStoreWithRecordFields() {
		$semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		$semanticData->method( 'getProperties' )
			->willReturn( [ $this->dataItemFactory->newDIProperty( 'Foobar' ) ] );

		$semanticData->method( 'getPropertyValues' )
			->willReturn( [ $this->dataItemFactory->newDIWikiPage( 'Bar', NS_MAIN ) ] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$store->method( 'getSemanticData' )
			->willReturn( $semanticData );

		$this->propertySpecificationLookup->method( 'getFieldListBy' )
			->willReturn( $this->dataItemFactory->newDIBlob( 'BarList1;BarList2' ) );

		$this->testEnvironment->registerObject( 'Store', $store );
	}

	private function newRecordPrintRequestForChain( string $chain ): PrintRequest {
		$printRequest = ( new PrintRequestFactory() )->newFromText( $chain );

		$printRequest->getData()->getLastPropertyChainValue()->getDataItem()->setPropertyValueType( '_rec' );

		return $printRequest;
	}

	public function testSerializeFormatForTimeValue() {
		$property = Property::newFromUserLabel( 'Foo' );
		$property->setPropertyValueType( '_dat' );

		$printRequestFactory = new PrintRequestFactory();

		$serialization = QueryResultSerializer::getSerialization(
			Time::doUnserialize( '2/1393/1/1' ),
			$printRequestFactory->newFromProperty( $property )
		);

		$expected = [
			'timestamp' => '-18208281600',
			'raw' => '2/1393/1/1'
		];

		$this->assertEquals(
			$expected,
			$serialization
		);
	}

	public function testQueryResultSerializerOnMockOnWikiPageNonTitle() {
		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$dataItem = $this->newMockBuilder()->newObject( 'DataItem', [
			'getDIType' => DataItem::TYPE_WIKIPAGE,
			'getTitle'  => null
		] );

		$queryResult = $this->newMockBuilder()->newObject( 'QueryResult', [
			'getPrintRequests'  => [],
			'getResults'        => [ $dataItem ],
			'getQuery'          => $query
		] );

		$instance = new QueryResultSerializer();
		$results = $instance->serialize( $queryResult );

		$this->assertIsArray( $results );
		$this->assertEmpty( $results['printrequests'] );
		$this->assertEmpty( $results['results'] );
	}

	/**
	 * @return array
	 */
	public function numberDataProvider() {
		$provider = [];

		$setup = [
			[ 'printRequest' => 'Foo-1', 'typeId' => '_num', 'number' => 10, 'dataValue' => 'Quuey' ],
			[ 'printRequest' => 'Foo-2', 'typeId' => '_num', 'number' => 20, 'dataValue' => 'Vey' ],
		];

		$provider[] = [
			[
				'queryResult' => $this->buildMockQueryResult( $setup )
				],
			[
				'printrequests' => [
					[ 'label' => 'Foo-1', 'typeid' => '_num', 'mode' => 2, 'format' => false, 'key' => '', 'redi' => '' ],
					[ 'label' => 'Foo-2', 'typeid' => '_num', 'mode' => 2, 'format' => false, 'key' => '', 'redi' => '' ]
				],
			]
		];

		return $provider;
	}

	/**
	 * @return QueryResult
	 */
	private function buildMockQueryResult( $setup ) {
		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$printRequests = [];
		$resultArray   = [];
		$getResults    = [];

		foreach ( $setup as $value ) {

			$printRequest = $this->newMockBuilder()->newObject( 'PrintRequest', [
				'getText'   => $value['printRequest'],
				'getLabel'  => $value['printRequest'],
				'getTypeID' => $value['typeId'],
				'getOutputFormat' => false
			] );

			$printRequests[] = $printRequest;
			$getResults[] = WikiPage::newFromTitle( MediaWikiServices::getInstance()->getTitleFactory()->newFromText( $value['printRequest'], NS_MAIN ) );

			$dataItem = $this->newMockBuilder()->newObject( 'DataItem', [
				'getDIType' => DataItem::TYPE_NUMBER,
				'getNumber' => $value['number']
			] );

			$dataValue = $this->newMockBuilder()->newObject( 'DataValue', [
				'DataValueType'    => NumberValue::class,
				'getTypeID'        => '_num',
				'getShortWikiText' => $value['dataValue'],
				'getDataItem'      => $dataItem
			] );

			$resultArray[] = $this->newMockBuilder()->newObject( 'ResultArray', [
				'getText'          => $value['printRequest'],
				'getPrintRequest'  => $printRequest,
				'getNextDataValue' => $dataValue,
				'getNextDataItem'  => $dataItem,
				'getContent'       => [ $dataItem ]
			] );

		}

		$queryResult = $this->newMockBuilder()->newObject( 'QueryResult', [
			'getPrintRequests'  => $printRequests,
			'getNext'           => $resultArray,
			'getResults'        => $getResults,
			'getQuery'          => $query,
			'getStore'          => $this->newMockBuilder()->newObject( 'Store' ),
			'getQueryLink'      => new Infolink( true, 'Lala', 'Lula' ),
			'hasFurtherResults' => true
		] );

		return $queryResult;
	}

	private function newMockBuilder() {
		$builder = new MockObjectBuilder();
		$builder->registerRepository( new CoreMockObjectRepository() );
		$builder->registerRepository( new MediaWikiMockObjectRepository() );

		return $builder;
	}

}
