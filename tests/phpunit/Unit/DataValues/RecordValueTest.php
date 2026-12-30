<?php

namespace SMW\Tests\Unit\DataValues;

use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataItems\Container;
use SMW\DataItems\Error;
use SMW\DataValues\RecordValue;
use SMW\DataValues\ValueValidators\ConstraintValueValidator;
use SMW\Property\SpecificationLookup;
use SMW\Query\DescriptionBuilderRegistry;
use SMW\Services\DataValueServiceFactory;
use SMW\Store;

/**
 * @covers \SMW\DataValues\RecordValue
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class RecordValueTest extends TestCase {

	private DataItemFactory $dataItemFactory;
	private SpecificationLookup $propertySpecificationLookup;
	private DataValueServiceFactory $dataValueServiceFactory;
	private Store $store;

	protected function setUp(): void {
		parent::setUp();

		$this->dataItemFactory = new DataItemFactory();

		$this->propertySpecificationLookup = $this->getMockBuilder( SpecificationLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getRedirectTarget' ] )
			->getMockForAbstractClass();

		$this->store->expects( $this->any() )
			->method( 'getRedirectTarget' )
			->willReturnArgument( 0 );

		$constraintValueValidator = $this->getMockBuilder( ConstraintValueValidator::class )
			->getMock();

		$this->dataValueServiceFactory = $this->getMockBuilder( DataValueServiceFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$this->dataValueServiceFactory->expects( $this->any() )
			->method( 'getPropertySpecificationLookup' )
			->willReturn( $this->propertySpecificationLookup );

		$this->dataValueServiceFactory->expects( $this->any() )
			->method( 'getStore' )
			->willReturn( $this->store );

		$this->dataValueServiceFactory->expects( $this->any() )
			->method( 'getConstraintValueValidator' )
			->willReturn( $constraintValueValidator );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			RecordValue::class,
			new RecordValue()
		);
	}

	public function testGetPropertyDataItems() {
		$expected = [
			$this->dataItemFactory->newDIProperty( 'Bar' ),
			$this->dataItemFactory->newDIProperty( 'Foobar' )
		];

		$this->propertySpecificationLookup->expects( $this->atLeastOnce() )
			->method( 'getFieldListBy' )
			->willReturn( $this->dataItemFactory->newDIBlob( 'Bar;Foobar' ) );

		$instance = new RecordValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );
		$instance->setProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' )
		);

		$this->assertEquals(
			$expected,
			$instance->getPropertyDataItems()
		);

		$this->assertEquals(
			$this->dataItemFactory->newDIProperty( 'Foobar' ),
			$instance->getPropertyDataItemByIndex( 'Foobar' )
		);
	}

	public function testParseValue() {
		$this->propertySpecificationLookup->expects( $this->atLeastOnce() )
			->method( 'getFieldListBy' )
			->willReturn( $this->dataItemFactory->newDIBlob( 'Bar;Foobar' ) );

		$instance = new RecordValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );
		$instance->setProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' )
		);

		$instance->setUserValue( '123;abc' );
		$container = $instance->getDataItem();

		$this->assertInstanceOf(
			Container::class,
			$container
		);

		$semanticData = $container->getSemanticData();

		$this->assertTrue(
			$semanticData->hasProperty( $this->dataItemFactory->newDIProperty( 'Foobar' ) )
		);
	}

	public function testFieldWithoutValueIsNull() {
		$this->propertySpecificationLookup->method( 'getFieldListBy' )
			->willReturn( $this->dataItemFactory->newDIBlob( 'Bar;Foobar' ) );

		$instance = new RecordValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );
		$instance->setProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' )
		);

		$instance->setUserValue( '123;?' );

		$this->assertNull( $instance->getDataItemByIndex( 'Foobar' ) );
	}

	public function testParseValueOnMissingValues() {
		$instance = new RecordValue();
		$instance->setProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' )
		);

		$instance->setUserValue( '' );

		$this->assertInstanceOf(
			Error::class,
			$instance->getDataItem()
		);
	}

	public function testParseValueWithErroredDv() {
		$this->propertySpecificationLookup->expects( $this->atLeastOnce() )
			->method( 'getFieldListBy' )
			->willReturn( $this->dataItemFactory->newDIBlob( 'Bar;Foobar' ) );

		$instance = new RecordValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );
		$instance->setProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' )
		);

		$instance->setUserValue( 'Foo;<>Foo' );

		$this->assertInstanceOf(
			Error::class,
			$instance->getDataItem()
		);

		$this->assertStringContainsString(
			"smw-datavalue-wikipage-property-invalid-title",
			implode( ' ', $instance->getErrors() )
		);
	}

	public function testGetValuesFromStringWithEncodedSemicolon() {
		$instance = new RecordValue();

		$this->assertEquals(
			[ 'abc', '1;2', 3 ],
			$instance->getValuesFromString( 'abc;1\;2;3' )
		);
	}

	public function testGetValuesFromStringDoesNotDecodeEscapedMarkup() {
		$instance = new RecordValue();

		$values = $instance->getValuesFromString( '&lt;img src=x onerror=alert(1)&gt;;x' );

		$this->assertStringNotContainsString( '<img', $values[0] );
		$this->assertStringContainsString( '&lt;img', $values[0] );
	}

	public function testGetValuesFromStringKeepsAnEntityWithinOneField() {
		$instance = new RecordValue();

		// The semicolon inside "&amp;" must not split the field (T23926).
		$this->assertCount(
			2,
			$instance->getValuesFromString( 'Alpha &amp; Beta;Gamma' )
		);
	}

	public function testGetValuesFromStringKeepsARawValueVerbatim() {
		$instance = new RecordValue();

		// A raw value (query/VALUE path, not pre-escaped) must not be escaped.
		$this->assertSame(
			[ '1 < 2', 'x' ],
			$instance->getValuesFromString( '1 < 2;x' )
		);
	}

	public function testGetValuesFromStringSplitsAtANonEntitySemicolon() {
		$instance = new RecordValue();

		// "&b;" is not an HTML entity, so its semicolon still separates fields.
		$this->assertCount(
			2,
			$instance->getValuesFromString( 'a&b;c' )
		);
	}

	/**
	 * @dataProvider valueProvider
	 */
	public function testGetQueryDescription( $properties, $value, $expected ) {
		$dataValueServiceFactory = $this->getMockBuilder( DataValueServiceFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$dataValueServiceFactory->expects( $this->atLeastOnce() )
			->method( 'getDescriptionBuilderRegistry' )
			->willReturn( new DescriptionBuilderRegistry() );

		$instance = new RecordValue( '_rec' );
		$instance->setFieldProperties( $properties );
		$instance->setDataValueServiceFactory( $dataValueServiceFactory );

		$description = $instance->getQueryDescription( htmlspecialchars( $value ) );

		$this->assertEquals(
			$expected['description'],
			$description->getQueryString()
		);
	}

	/**
	 * @dataProvider valueProvider
	 */
	public function testGetWikiValue( $properties, $value, $expected ) {
		$instance = new RecordValue( '_rec' );
		$instance->setFieldProperties( $properties );

		$instance->setUserValue( $value );

		$this->assertEquals(
			$expected['wikivalue'],
			$instance->getWikiValue()
		);
	}

	public function valueProvider() {
		$dataItemFactory = new DataItemFactory();

		$properties = [
			$dataItemFactory->newDIProperty( 'Foo' ),
			$dataItemFactory->newDIProperty( 'Bar' ),
			'InvalidFieldPropertyNotSet'
		];

		$provider[] = [
			$properties,
			"Title without special characters;2001",
			[
				'description' => "[[Foo::Title without special characters]] [[Bar::2001]]",
				'wikivalue'   => "Title without special characters; 2001"
			]

		];

		$provider[] = [
			$properties,
			"Title with $&%'* special characters;(..&^%..)",
			[
				'description' => "[[Foo::Title with $&%'* special characters]] [[Bar::(..&^%..)]]",
				'wikivalue'   => "Title with $&%'* special characters; (..&^%..)"
			]
		];

		$provider[] = [
			$properties,
			" Title with space before ; After the divider ",
			[
				'description' => "[[Foo::Title with space before]] [[Bar::After the divider]]",
				'wikivalue'   => "Title with space before; After the divider"
			]
		];

		$provider[] = [
			$properties,
			" Title with backslash\; escape ; After the divider ",
			[
				'description' => "[[Foo::Title with backslash; escape]] [[Bar::After the divider]]",
				'wikivalue'   => "Title with backslash\; escape; After the divider"
			]
		];

		return $provider;
	}

	public function testGetValuesFromStringKeepsSentinelLikeTextVerbatim() {
		$instance = new RecordValue();

		// Field splitting must not reinterpret ordinary value text; "A340-3C"
		// is a legitimate value and must pass through unchanged.
		$this->assertSame(
			[ 'A340-3C', 'x' ],
			$instance->getValuesFromString( 'A340-3C;x' )
		);
	}

}
