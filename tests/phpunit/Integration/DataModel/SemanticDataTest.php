<?php

namespace SMW\Tests\Integration\DataModel;

use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Error;
use SMW\DataItems\Property;
use SMW\DataItems\Time;
use SMW\DataItems\WikiPage;
use SMW\DataModel\ContainerSemanticData;
use SMW\DataModel\SemanticData;
use SMW\DataModel\Subobject;
use SMW\DataValueFactory;
use SMW\Exception\SemanticDataImportException;
use SMW\Exception\SubSemanticDataException;
use SMW\Localizer\Localizer;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\TestEnvironment;
use stdClass;

/**
 * @covers \SMW\DataModel\SemanticData
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class SemanticDataTest extends TestCase {

	private $semanticDataValidator;
	private $dataValueFactory;
	private $testEnvironment;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();
		$this->testEnvironment->addConfiguration( 'smwgCreateProtectionRight', false );

		$this->semanticDataValidator = $this->testEnvironment->getUtilityFactory()->newValidatorFactory()->newSemanticDataValidator();
		$this->dataValueFactory = DataValueFactory::getInstance();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
	}

	public function testConstructor() {
		$instance = new SemanticData( WikiPage::newFromText( __METHOD__ ) );

		$this->assertInstanceOf(
			SemanticData::class,
			$instance
		);

		$this->assertInstanceOf(
			SemanticData::class,
			$instance
		);
	}

	public function testGetPropertyValues() {
		$instance = new SemanticData( WikiPage::newFromText( __METHOD__ ) );

		$this->assertInstanceOf(
			WikiPage::class,
			$instance->getSubject()
		);

		$this->assertEmpty(
			$instance->getPropertyValues( new Property( 'Foo', true ) )
		);

		$this->assertEmpty(
			$instance->getPropertyValues( new Property( 'Foo' ) )
		);
	}

	public function testAddPropertyValue() {
		$instance = new SemanticData( WikiPage::newFromText( __METHOD__ ) );

		$instance->addPropertyValue(
			'addPropertyValue',
			WikiPage::doUnserialize( 'Foo#0##' )
		);

		$key = Localizer::getInstance()->getNsText( SMW_NS_PROPERTY ) . ':' . 'addPropertyValue';

		$expected = [
			'propertyCount'  => 1,
			'propertyLabels' => [ $key ],
			'propertyValues' => [ 'Foo' ]
		];

		$this->semanticDataValidator->assertThatPropertiesAreSet(
			$expected,
			$instance
		);
	}

	public function testGetHash() {
		$instance = new SemanticData( WikiPage::newFromText( __METHOD__ ) );

		$instance->addDataValue(
			DataValueFactory::getInstance()->newDataValueByText( 'Has fooQuex', 'Bar' )
		);

		$subobject = $this->newSubobject( $instance->getSubject()->getTitle() );

		$instance->addPropertyObjectValue(
			$subobject->getProperty(),
			$subobject->getContainer()
		);

		$this->assertIsString(

			$instance->getHash()
		);
	}

	public function testGetCountMap() {
		$instance = new SemanticData(
			WikiPage::newFromText( __METHOD__ )
		);

		$dv = DataValueFactory::getInstance()->newDataValueByText( 'Foo', 'Bar' );

		$instance->addDataValue(
			$dv
		);

		$subobject = $this->newSubobject(
			$instance->getSubject()->getTitle()
		);

		$instance->addPropertyObjectValue(
			$subobject->getProperty(),
			$subobject->getContainer()
		);

		$this->assertEquals(
			[
				'Foo' => 1,
				'_SOBJ' => 1
			],
			$instance->getCountMap()
		);

		$instance->removePropertyObjectValue(
			$dv->getProperty(),
			$dv->getDataItem()
		);

		$this->assertEquals(
			[
				'_SOBJ' => 1
			],
			$instance->getCountMap()
		);
	}

	public function testPropertyOrderDoesNotInfluenceHash() {
		$instance = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$instance->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Foo', 'Bar' )
		);

		$instance->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Bar', 'Foo' )
		);

		$instanceToCheck = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$instanceToCheck->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Bar', 'Foo' )
		);

		$instanceToCheck->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Foo', 'Bar' )
		);

		$this->assertEquals(
			$instance->getHash(),
			$instanceToCheck->getHash()
		);
	}

	public function testSubSemanticPropertyOrderDoesNotInfluenceHash() {
		$titleFactory = MediaWikiServices::getInstance()->getTitleFactory();
		$subobject = new Subobject( $titleFactory->newFromText( 'Foo' ) );
		$subobject->setEmptyContainerForId( 'Foo' );

		$subobject->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Foo', 'Bar' )
		);

		$subobject->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Bar', 'Foo' )
		);

		$instance = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$instance->addSubobject(
			$subobject
		);

		$subobject = new Subobject( $titleFactory->newFromText( 'Foo' ) );
		$subobject->setEmptyContainerForId( 'Foo' );

		$subobject->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Bar', 'Foo' )
		);

		$subobject->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Foo', 'Bar' )
		);

		$instanceToCheck = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$instanceToCheck->addSubobject(
			$subobject
		);

		$this->assertEquals(
			$instance->getHash(),
			$instanceToCheck->getHash()
		);
	}

	public function testThatChangingDataDoesEnforceDifferentHash() {
		$titleFactory = MediaWikiServices::getInstance()->getTitleFactory();
		$instance = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$firstHash = $instance->getHash();

		$instance->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Foo', 'Bar' )
		);

		$secondHash = $instance->getHash();

		$this->assertNotEquals(
			$firstHash,
			$secondHash
		);

		$subobject = new Subobject( $titleFactory->newFromText( 'Foo' ) );
		$subobject->setEmptyContainerForId( 'Foo' );

		$subobject->addDataValue(
			$this->dataValueFactory->newDataValueByText( 'Foo', 'Bar' )
		);

		$instance->addSubSemanticData(
			$subobject->getSemanticData()
		);

		$thirdHash = $instance->getHash();

		$this->assertNotEquals(
			$secondHash,
			$thirdHash
		);

		// Remove the data added in the third step and expect
		// the hash from the second
		$instance->removeSubSemanticData(
			$subobject->getSemanticData()
		);

		$this->assertEquals(
			$secondHash,
			$instance->getHash()
		);
	}

	public function testGetSubSemanticData() {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		// Adds only a subobject reference to the container
		$subobject = $this->newSubobject( $title );

		$instance->addPropertyObjectValue(
			$subobject->getProperty(),
			$subobject->getSemanticData()->getSubject()
		);

		$this->assertNotInstanceOf(
			ContainerSemanticData::class,
			$instance->getSubSemanticData()
		);

		// Adds a complete container
		$instance->addPropertyObjectValue(
			$subobject->getProperty(),
			$subobject->getContainer()
		);

		foreach ( $instance->getSubSemanticData() as $subSemanticData ) {

			$this->assertInstanceOf(
				ContainerSemanticData::class,
				$subSemanticData
			);
		}
	}

	public function testAddAndRemoveSubSemanticData() {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		// Adds only a subobject reference to the container
		$subobject = $this->newSubobject( $title );

		$instance->addSubobject( $subobject );

		$this->assertIsArray(

			$instance->getSubSemanticData()
		);

		foreach ( $instance->getSubSemanticData() as $subSemanticData ) {

			$this->assertInstanceOf(
				ContainerSemanticData::class,
				$subSemanticData
			);

			$this->assertEquals(
				$subSemanticData,
				$subobject->getSemanticData()
			);
		}

		$instance->removeSubSemanticData( $subobject->getSemanticData() );

		$this->assertNotInstanceOf(
			ContainerSemanticData::class,
			$instance->getSubSemanticData()
		);
	}

	public function testAddSubSemanticDataWithOutSubobjectNameThrowsException() {
		$titleFactory = MediaWikiServices::getInstance()->getTitleFactory();
		$instance = new SemanticData( WikiPage::newFromTitle( $titleFactory->newFromText( __METHOD__ ) ) );

		$this->expectException( SubSemanticDataException::class );

		$instance->addSubSemanticData(
			new SemanticData( WikiPage::newFromTitle( $titleFactory->newFromText( 'addSubSemanticData' ) ) )
		);
	}

	public function testDifferentSubSemanticDataSubjectThrowsException() {
		$titleFactory = MediaWikiServices::getInstance()->getTitleFactory();
		$instance = new SemanticData( WikiPage::newFromTitle( $titleFactory->newFromText( __METHOD__ ) ) );

		$this->expectException( SubSemanticDataException::class );
		$instance->addSubobject( $this->newSubobject( $titleFactory->newFromText( 'addSubSemanticData' ) ) );
	}

	public function testImportDataFromForDifferentSubjectThrowsException() {
		$titleFactory = MediaWikiServices::getInstance()->getTitleFactory();
		$instance = new SemanticData( WikiPage::newFromTitle( $titleFactory->newFromText( __METHOD__ ) ) );

		$this->expectException( SemanticDataImportException::class );

		$instance->importDataFrom(
			new SemanticData( WikiPage::newFromTitle( $titleFactory->newFromText( 'importDataFrom' ) ) )
		);
	}

	public function testValueImportedIntoEmptyDataIsKeptOnceWhenAddedAgain() {
		$subject = WikiPage::newFromText( __METHOD__ );
		$property = new Property( 'Foo' );
		$value = WikiPage::newFromText( 'Bar' );
		$imported = new SemanticData( $subject );
		$imported->addPropertyObjectValue( $property, $value );
		$instance = new SemanticData( $subject );
		$instance->importDataFrom( $imported );

		$instance->addPropertyObjectValue( $property, $value );

		$this->assertCount( 1, $instance->getPropertyValues( $property ) );
	}

	public function testHasAndFindSubSemanticData() {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		$subobject = $this->newSubobject( $title );
		$subobjectName = $subobject->getSemanticData()->getSubject()->getSubobjectName();

		$this->assertFalse(	$instance->hasSubSemanticData() );
		$this->assertEmpty(	$instance->findSubSemanticData( $subobjectName ) );

		// Adds only a subobject reference to the container
		$instance->addPropertyObjectValue(
			$subobject->getProperty(),
			$subobject->getSemanticData()->getSubject()
		);

		$this->assertFalse( $instance->hasSubSemanticData( $subobjectName ) );
		$this->assertEmpty( $instance->findSubSemanticData( $subobjectName ) );

		$instance->addSubSemanticData( $subobject->getSemanticData() );

		$this->assertTrue( $instance->hasSubSemanticData( $subobjectName ) );
		$this->assertNotEmpty( $instance->findSubSemanticData( $subobjectName ) );

		$this->assertInstanceOf(
			ContainerSemanticData::class,
			$instance->findSubSemanticData( $subobjectName )
		);
	}

	public function testSubSemanticDataForNonStringSubobjectName() {
		$instance = new SemanticData(
			WikiPage::newFromTitle( MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ ) )
		);

		$this->assertFalse(
			$instance->hasSubSemanticData( new stdClass )
		);

		$this->assertEmpty(
			$instance->findSubSemanticData( new stdClass )
		);
	}

	public function testSetLastModified() {
		$instance = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$instance->setOption( SemanticData::OPT_LAST_MODIFIED, 1001 );

		$this->assertEquals(
			1001,
			$instance->getOption( SemanticData::OPT_LAST_MODIFIED )
		);
	}

	public function testGetLastModifiedFromModificationDate() {
		$instance = new SemanticData(
			new WikiPage( 'Foo', NS_MAIN )
		);

		$instance->addPropertyObjectValue(
			new Property( '_MDAT' ),
			Time::newFromTimestamp( 1272508903 )
		);

		$this->assertEquals(
			1272508903,
			$instance->getOption( SemanticData::OPT_LAST_MODIFIED )
		);
	}

	/**
	 * @dataProvider valueOfAnotherKindProvider
	 */
	public function testValueOfAnotherKindIsKept( string $propertyKey ) {
		$instance = new SemanticData( new WikiPage( 'Foo', NS_MAIN ) );
		$property = new Property( $propertyKey );
		$value = new Error( [ 'No such value' ] );

		$instance->addPropertyObjectValue( $property, $value );

		$this->assertSame( [ $value ], $instance->getPropertyValues( $property ) );
	}

	public static function valueOfAnotherKindProvider(): iterable {
		yield 'modification date' => [ '_MDAT' ];
		yield 'category' => [ '_INST' ];
	}

	/**
	 * @dataProvider noDuplicatesProvider
	 */
	public function testCategoryValueOfAnotherKindCanBeRemoved( bool $noDuplicates ) {
		$instance = new SemanticData( new WikiPage( 'Foo', NS_MAIN ), $noDuplicates );
		$property = new Property( '_INST' );
		$value = new Error( [ 'No such value' ] );
		$instance->addPropertyObjectValue( $property, $value );

		$instance->removePropertyObjectValue( $property, $value );

		$this->assertFalse( $instance->hasProperty( $property ) );
	}

	public static function noDuplicatesProvider(): iterable {
		yield 'without duplicates' => [ true ];
		yield 'with duplicates' => [ false ];
	}

	public function testVisibility() {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		$instance->addDataValue(
			DataValueFactory::getInstance()->newDataValueByText( 'Has fooQuex', 'Bar' )
		);

		$this->assertTrue(
			$instance->hasVisibleProperties()
		);

		$instance->addSubobject(
			$this->newSubobject( $title )
		);

		$this->assertTrue(
			$instance->hasVisibleSpecialProperties()
		);
	}

	/**
	 * @dataProvider removePropertyObjectProvider
	 */
	public function testRemovePropertyObjectValue( $title, $property, $dataItem ) {
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		$instance->addPropertyObjectValue( $property, $dataItem );
		$this->assertFalse( $instance->isEmpty() );

		$instance->removePropertyObjectValue( $property, $dataItem );
		$this->assertTrue( $instance->isEmpty() );
	}

	public function testRemoveProperty() {
		$property = new Property( 'Foo' );
		$instance = new SemanticData( WikiPage::newFromText( __METHOD__ ) );

		$instance->addPropertyObjectValue(
			$property,
			new WikiPage( 'Bar', NS_MAIN, '', 'Foobar' )
		);

		$this->assertTrue(
			$instance->hasProperty( $property )
		);

		$instance->removeProperty( $property );

		$this->assertFalse(
			$instance->hasProperty( $property )
		);
	}

	public function testGetPropertyValuesToReturnAnUnmappedArray() {
		$property = new Property( 'Foo' );
		$instance = new SemanticData( WikiPage::newFromText( __METHOD__ ) );

		$instance->addPropertyObjectValue(
			$property,
			new WikiPage( 'Bar', NS_MAIN )
		);

		$this->assertArrayHasKey(
			0,
			$instance->getPropertyValues( $property )
		);
	}

	public function testClear() {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		$instance->addPropertyObjectValue(
			new Property( '_MDAT' ),
			Time::newFromTimestamp( 1272508903 )
		);

		$this->assertFalse( $instance->isEmpty() );

		$instance->clear();
		$this->assertTrue( $instance->isEmpty() );
	}

	public function testExtensionData() {
		$instance = new SemanticData(
			WikiPage::newFromText( __METHOD__ )
		);

		$instance->setExtensionData( 'Foo', 42 );

		$this->assertEquals(
			42,
			$instance->getExtensionData( 'Foo' )
		);

		$callback = static function () { return 42;
		};

		$instance->setExtensionData( 'Bar', $callback );

		$this->assertEquals(
			$callback,
			$instance->getExtensionData( 'Bar' )
		);
	}

	/**
	 * @dataProvider dataValueDataProvider
	 */
	public function testAddDataValues( $dataValues, $expected ) {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$instance = new SemanticData( WikiPage::newFromTitle( $title ) );

		foreach ( $dataValues as $dataValue ) {
			$instance->addDataValue( $dataValue );
		}

		if ( $expected['error'] > 0 ) {
			return $this->assertCount( $expected['error'], $instance->getErrors() );
		}

		$this->semanticDataValidator->assertThatPropertiesAreSet(
			$expected,
			$instance
		);
	}

	/**
	 * @return array
	 */
	public function removePropertyObjectProvider() {
		ApplicationFactory::clear();

		$provider = [];

		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( __METHOD__ );
		$subobject = $this->newSubobject( $title, __METHOD__, '999' );

		// #0
		$provider[] = [
			$title,
			new Property( '_MDAT' ),
			Time::newFromTimestamp( 1272508903 )
		];

		// #1
		$provider[] = [
			$title,
			$subobject->getProperty(),
			$subobject->getContainer()
		];

		return $provider;
	}

	/**
	 * @return array
	 */
	public function dataValueDataProvider() {
		ApplicationFactory::clear();

		$provider = [];

		// #0 Single DataValue is added
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( 'Foo', 'Bar' ),
			],
			[
				'error'         => 0,
				'propertyCount' => 1,
				'propertyLabels' => 'Foo',
				'propertyValues' => 'Bar'
			]
		];

		// #1 Equal Datavalues will only result in one added object
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( 'Foo', 'Bar' ),
				DataValueFactory::getInstance()->newDataValueByText( 'Foo', 'Bar' ),
			],
			[
				'error'         => 0,
				'propertyCount' => 1,
				'propertyLabels' => 'Foo',
				'propertyValues' => 'Bar'
			]
		];

		// #2 Two different DataValue objects
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( 'Foo', 'Bar' ),
				DataValueFactory::getInstance()->newDataValueByText( 'Lila', 'Lula' ),
			],
			[
				'error'         => 0,
				'propertyCount' => 2,
				'propertyLabels' => [ 'Foo', 'Lila' ],
				'propertyValues' => [ 'Bar', 'Lula' ]
			]
		];

		// #3 Error (Inverse)
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( '-Foo', 'Bar' ),
			],
			[
				'error'         => 1,
				'propertyCount' => 0,
			]
		];

		// #4 One valid DataValue + an error object
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( 'Foo', 'Bar' ),
				DataValueFactory::getInstance()->newDataValueByText( '-Foo', 'bar' ),
			],
			[
				'error'         => 1,
				'propertyCount' => 1,
				'propertyLabels' => [ 'Foo' ],
				'propertyValues' => [ 'Bar' ]
			]
		];

		// #5 Error (Predefined)
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( '_Foo', 'Bar' ),
			],
			[
				'error'         => 1,
				'propertyCount' => 0,
			]
		];

		// #6 Error (Known predefined property)
		$provider[] = [
			[
				DataValueFactory::getInstance()->newDataValueByText( 'Modification date', 'Bar' ),
			],
			[
				'error'         => 1,
				'propertyCount' => 0,
			]
		];

		return $provider;
	}

	private function newSubobject( Title $title, $property = 'Quuy', $value = 'Xeer' ) {
		$subobject = new Subobject( $title );
		$subobject->setEmptyContainerForId( 'Foo' );

		$subobject->addDataValue(
			DataValueFactory::getInstance()->newDataValueByText( $property, $value )
		);

		return $subobject;
	}

}
