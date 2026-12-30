<?php

namespace SMW\Tests\Unit\MediaWiki\Specials\Browse;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\DataValues\PropertyValue;
use SMW\MediaWiki\Specials\Browse\ValueFormatter;
use SMW\Store;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\MediaWiki\Specials\Browse\ValueFormatter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class ValueFormatterTest extends TestCase {

	private $testEnvironment;
	private Store $store;
	private ValueFormatter $valueFormatter;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();
		$this->store = $this->createMock( Store::class );
		$this->valueFormatter = new ValueFormatter( $this->store );
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testGetFormattedSubject() {
		$dataItem = WikiPage::newFromText( 'Foo', SMW_NS_PROPERTY );

		$dataValue = $this->getMockBuilder( DataValue::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getDataItem' ] )
			->getMockForAbstractClass();

		$dataValue->expects( $this->once() )
			->method( 'getLongHTMLText' )
			->willReturn( 'Foo' );

		$dataValue->expects( $this->atLeastOnce() )
			->method( 'getDataItem' )
			->willReturn( $dataItem );

		$this->assertIsString(

			$this->valueFormatter->getFormattedSubject( $dataValue )
		);
	}

	public function testCanonicalLabelSuffixSplitKeepsUserMarkupOffTheRawSuffix() {
		$method = new \ReflectionMethod( ValueFormatter::class, 'splitCanonicalLabelSuffix' );

		// A preferred label that itself contains `&nbsp;` and markup, followed by
		// the SMW-generated canonical-label span suffix.
		$input = 'x&nbsp;<img src=x onerror=alert(1)>&nbsp;<span style="font-size:small;">(X)</span>';

		[ $label, $extra ] = $method->invoke( $this->valueFormatter, $input );

		// Only the SMW span is split off into the raw-appended suffix; the user
		// markup stays on the label, which getLongHTMLText then sanitises.
		$this->assertSame( '&nbsp;<span style="font-size:small;">(X)</span>', $extra );
		$this->assertStringNotContainsString( '<img', $extra );
		$this->assertStringContainsString( '<img', $label );
	}

	public function testGetFormattedValue() {
		$dataValue = $this->getMockBuilder( DataValue::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$dataValue->expects( $this->once() )
			->method( 'getLongHTMLText' )
			->willReturn( 'Foo' );

		$propertyValue = $this->getMockBuilder( PropertyValue::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertIsString(

			$this->valueFormatter->getFormattedValue( $dataValue, $propertyValue )
		);
	}

	public function testGetPropertyLabel() {
		$propertyValue = $this->getMockBuilder( PropertyValue::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyValue->expects( $this->once() )
			->method( 'isVisible' )
			->willReturn( true );

		$propertyValue->method( 'getDataItem' )
			->willReturn( new Property( 'Foo' ) );

		$propertyValue->expects( $this->once() )
			->method( 'getShortHTMLText' )
			->willReturn( 'Foo' );

		$this->assertIsString(

			$this->valueFormatter->getPropertyLabel( $propertyValue )
		);
	}

	public function testIncomingPropertyShowsItsStatedInverseLabel() {
		$inversePropertyLabel = wfMessage( 'smw_inverse_label_property' )->text();

		$this->store->method( 'getPropertyValues' )->willReturnCallback(
			static fn ( WikiPage $subject, Property $property ) =>
				[ $subject->getDBkey(), $property->getLabel() ] === [ 'Has_child', $inversePropertyLabel ]
					? [ new WikiPage( 'Is_child_of', NS_MAIN ) ]
					: []
		);

		$this->assertStringContainsString(
			'>Is&#160;child&#160;of</a>',
			$this->valueFormatter->getPropertyLabel(
				DataValueFactory::getInstance()->newPropertyValueByLabel( 'Has child' ),
				true,
				true
			)
		);
	}

	public function testCategoriesRowLinksToTheListOfCategories() {
		$this->assertStringContainsString(
			'Special:Categories',
			(string)$this->valueFormatter->getPropertyLabel(
				DataValueFactory::getInstance()->newDataValueByItem( new Property( '_INST' ) )
			)
		);
	}

}
