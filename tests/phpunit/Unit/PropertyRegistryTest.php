<?php

namespace SMW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\DataItems\Property;
use SMW\DataTypeRegistry;
use SMW\PropertyAliasFinder;
use SMW\PropertyLabelFinder;
use SMW\PropertyRegistry;
use SMW\Store;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\ObjectCache\EmptyBagOStuff;

/**
 * @covers \SMW\PropertyRegistry
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class PropertyRegistryTest extends TestCase {

	private $cache;
	private $store;

	protected function setUp(): void {
		parent::setUp();

		$this->cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		PropertyRegistry::clear();
		DataTypeRegistry::clear();

		parent::tearDown();
	}

	public function testCanConstruct() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$propertyLabelFinder = $this->getMockBuilder( PropertyLabelFinder::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyAliasFinder = $this->getMockBuilder( PropertyAliasFinder::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			PropertyRegistry::class,
			new PropertyRegistry( $datatypeRegistry, $propertyLabelFinder, $propertyAliasFinder )
		);
	}

	public function testGetInstance() {
		$instance = PropertyRegistry::getInstance();

		$this->assertSame(
			$instance,
			PropertyRegistry::getInstance()
		);

		PropertyRegistry::clear();

		$this->assertNotSame(
			$instance,
			PropertyRegistry::getInstance()
		);
	}

	public function testLanguageIndependantPropertyLabelAliasInvocation() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [ '_uri' => 'URL' ] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [ 'URI' => '_uri' ] );

		$propertyLabelFinder = $this->getMockBuilder( PropertyLabelFinder::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyAliases = new PropertyAliasFinder(
			$this->cache,
			[ 'Has type' => '_TYPE' ]
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$this->assertEquals(
			[
				'Has type' => '_TYPE',
				'URI' => '_uri' ],
			$instance->getKnownPropertyAliases()
		);
	}

	public function testRegisterProperty() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$propertyLabelFinder = $this->getMockBuilder( PropertyLabelFinder::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$instance->registerProperty(
			Property::TYPE_HAS_TYPE,
			'__typ',
			'Has type',
			true,
			true
		);

		$this->assertEquals(
			[ '_TYPE' => [ '__typ', true, true, false ] ],
			$instance->getPropertyList()
		);

		$this->assertTrue(
			$instance->isVisible( '_TYPE' )
		);

		$this->assertTrue(
			$instance->isAnnotable( '_TYPE' )
		);

		$this->assertTrue(
			$instance->isRegistered( '_TYPE' )
		);
	}

	public function testRegisterProperty_DifferentSignatureThrowsException() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$propertyLabelFinder = $this->getMockBuilder( PropertyLabelFinder::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$instance->registerProperty( '_TYPE', '__typ', 'Has type', true, true );

		$this->expectException( RuntimeException::class );
		$instance->registerProperty( '_TYPE', '__typ', 'Has type', true, false );
	}

	public function testUnregisterProperty() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$propertyLabelFinder = $this->getMockBuilder( PropertyLabelFinder::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$this->assertFalse(
			$instance->isVisible( '_UnregisteredType' )
		);

		$this->assertFalse(
			$instance->isAnnotable( '_UnregisteredType' )
		);

		$this->assertFalse(
			$instance->isRegistered( '_UnregisteredType' )
		);
	}

	public function testFindPropertyId() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$instance->registerProperty(
			Property::TYPE_HAS_TYPE,
			'__typ',
			'Has type',
			true
		);

		$instance->registerPropertyAlias( '_TYPE', 'foo' );

		$this->assertEquals(
			'_TYPE',
			$instance->findPropertyIdByLabel( 'Has type' )
		);

		$this->assertEquals(
			'_TYPE',
			$instance->findPropertyIdByLabel( 'foo', true )
		);
	}

	public function testFindPropertyLabelForRegisteredId() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$instance->registerProperty(
			Property::TYPE_HAS_TYPE,
			'__typ',
			'Has type',
			true
		);

		$this->assertEquals(
			'Has type',
			$instance->findPropertyLabelById( '_TYPE' )
		);

		// This was part of an extra test but the extra test caused an segfault on postgres travis-ci

		$this->assertEquals(
			'__typ',
			$instance->getPropertyValueTypeById( '_TYPE' )
		);
	}

	public function testFindPropertyInfoForUnregisteredId() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$this->assertSame(
			'',
			$instance->findPropertyLabelById( '_UnknownId' )
		);

		$this->assertSame(
			'',
			$instance->getPropertyValueTypeById( '_UnknownId' )
		);

		$this->assertFalse(
			$instance->findPropertyIdByLabel( 'unknownLabel' )
		);

		$this->assertFalse(
			$instance->findPropertyIdByLabel( 'unknownLabel', true )
		);
	}

	public function testfindPropertyIdFromLabelByLanguageCode() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$this->assertEquals(
			'_TYPE',
			$instance->findPropertyIdFromLabelByLanguageCode( 'A le type', 'fr' )
		);
	}

	public function testFindsPropertyIdByAliasOfTheGivenLanguage() {
		$datatypeRegistry = $this->createStub( DataTypeRegistry::class );
		$datatypeRegistry->method( 'getKnownTypeLabels' )->willReturn( [] );
		$datatypeRegistry->method( 'getKnownTypeAliases' )->willReturn( [] );

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			new PropertyLabelFinder( $this->createStub( Store::class ), [] ),
			new PropertyAliasFinder( new EmptyBagOStuff() )
		);

		$this->assertSame(
			'_TYPE',
			$instance->findPropertyIdFromLabelByLanguageCode( '有类型', 'zh-hant' )
		);
	}

	public function testDatatypeAliasOfTheGivenLanguageWinsOverItsPropertyAliasWithTheSameText() {
		$datatypeRegistry = $this->createStub( DataTypeRegistry::class );
		$datatypeRegistry->method( 'getKnownTypeLabels' )->willReturn( [] );
		$datatypeRegistry->method( 'getKnownTypeAliases' )->willReturn( [] );

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			new PropertyLabelFinder( $this->createStub( Store::class ), [] ),
			new PropertyAliasFinder( new EmptyBagOStuff() )
		);

		$this->assertSame(
			'_txt',
			$instance->findPropertyIdFromLabelByLanguageCode( '文字', 'zh-cn' )
		);
	}

	public function testFindPropertyLabelByLanguageCode() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$this->assertEquals(
			'A le type',
			$instance->findPropertyLabelFromIdByLanguageCode( '_TYPE', 'fr' )
		);
	}

	public function testPropertyDescriptionMsgKey() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases
		);

		$instance->registerPropertyDescriptionByMsgKey( '_foo', 'bar' );

		$this->assertEquals(
			'bar',
			$instance->findPropertyDescriptionMsgKeyById( '_foo' )
		);

		$this->assertEmpty(
			$instance->findPropertyDescriptionMsgKeyById( 'unknown' )
		);
	}

	public function testDataTypePropertyExemptionList() {
		$datatypeRegistry = $this->getMockBuilder( DataTypeRegistry::class )
			->disableOriginalConstructor()
			->getMock();

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeLabels' )
			->willReturn( [ '_foo' => 'Foo', '_foobar' => 'Foobar' ] );

		$datatypeRegistry->expects( $this->once() )
			->method( 'getKnownTypeAliases' )
			->willReturn( [ 'Bar' => '_bar' ] );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$propertyLabelFinder = new PropertyLabelFinder( $store, [] );

		$propertyAliases = new PropertyAliasFinder(
			$this->cache
		);

		$dataTypePropertyExemptionList = [ 'Foo', 'Bar' ];

		$instance = new PropertyRegistry(
			$datatypeRegistry,
			$propertyLabelFinder,
			$propertyAliases,
			$dataTypePropertyExemptionList
		);

		$this->assertEquals(
			'_foobar',
			$instance->findPropertyIdByLabel( 'Foobar' )
		);

		$this->assertFalse(
			$instance->findPropertyIdByLabel( 'Foo' )
		);

		$this->assertFalse(
			$instance->findPropertyIdByLabel( 'Bar' )
		);
	}

	/**
	 * @dataProvider typeToCanonicalLabelProvider
	 */
	public function testFindCanonicalPropertyLabelById( $id, $expected ) {
		$instance = PropertyRegistry::getInstance();

		$this->assertSame(
			$expected,
			$instance->findCanonicalPropertyLabelById( $id )
		);
	}

	public function typeToCanonicalLabelProvider() {
		$provider[] = [
			'_txt',
			'Text'
		];

		$provider[] = [
			'_TEXT',
			'Text'
		];

		return $provider;
	}

}
