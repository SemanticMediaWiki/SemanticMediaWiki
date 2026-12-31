<?php

namespace SMW\Tests\Unit\DataValues;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValues\PropertyValue;

/**
 * @covers \SMW\DataValues\PropertyValue
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class PropertyValueTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			PropertyValue::class,
			new PropertyValue()
		);
	}

	public function testLoadedPropertyCanBeCloned() {
		$property = $this->createStub( Property::class );
		$instance = new PropertyValue();
		$instance->setDataItem( $property );

		$this->assertSame( $property, ( clone $instance )->getDataItem() );
	}

	public function testCaptionOfAClonedPropertyDoesNotChangeTheOriginal() {
		$property = $this->createStub( Property::class );
		$property->method( 'getCanonicalDiWikiPage' )->willReturn( new WikiPage( 'Foo', SMW_NS_PROPERTY ) );

		$instance = new PropertyValue();
		$instance->setDataItem( $property );
		$instance->getWikiPageValue();

		( clone $instance )->setCaption( 'Changed' );

		$this->assertStringNotContainsString(
			'Changed',
			(string)$instance->getWikiPageValue()->getShortWikiText()
		);
	}

	/**
	 * @dataProvider featuresProvider
	 */
	public function testOptions( $options, $expected ) {
		$instance = new PropertyValue();
		$instance->setOption( 'smwgDVFeatures', $options );

		$this->assertEquals(
			$expected,
			$instance->getOption( 'smwgDVFeatures' )
		);
	}

	public function featuresProvider() {
		$provider[] = [
			SMW_DV_PROV_REDI,
			true
		];

		$provider[] = [
			SMW_DV_NONE | SMW_DV_PROV_REDI,
			true
		];

		$provider[] = [
			SMW_DV_NONE,
			false
		];

		$provider[] = [
			false,
			false
		];

		return $provider;
	}

}
