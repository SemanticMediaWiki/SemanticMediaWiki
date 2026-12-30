<?php

namespace SMW\Tests\Unit\DataValues;

use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataValueFactory;
use SMW\DataValues\ExternalFormatterUriValue;
use SMW\DataValues\ExternalIdentifierValue;
use SMW\DataValues\ValueValidators\ConstraintValueValidator;
use SMW\Property\SpecificationLookup;
use SMW\Services\DataValueServiceFactory;

/**
 * @covers \SMW\DataValues\ExternalIdentifierValue
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class ExternalIdentifierValueTest extends TestCase {

	private $dataItemFactory;
	private $propertySpecificationLookup;
	private $dataValueServiceFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->dataItemFactory = new DataItemFactory();

		$this->propertySpecificationLookup = $this->getMockBuilder( SpecificationLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$constraintValueValidator = $this->getMockBuilder( ConstraintValueValidator::class )
			->disableOriginalConstructor()
			->getMock();

		$externalFormatterUriValue = $this->getMockBuilder( ExternalFormatterUriValue::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->dataValueServiceFactory = $this->getMockBuilder( DataValueServiceFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$this->dataValueServiceFactory->expects( $this->any() )
			->method( 'getPropertySpecificationLookup' )
			->willReturn( $this->propertySpecificationLookup );

		$this->dataValueServiceFactory->expects( $this->any() )
			->method( 'getConstraintValueValidator' )
			->willReturn( $constraintValueValidator );

		$this->dataValueServiceFactory->expects( $this->any() )
			->method( 'getDataValueFactory' )
			->willReturn( DataValueFactory::getInstance() );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ExternalIdentifierValue::class,
			new ExternalIdentifierValue()
		);
	}

	public function testGetShortWikiText() {
		$this->propertySpecificationLookup->expects( $this->once() )
			->method( 'getExternalFormatterUri' )
			->willReturn( $this->dataItemFactory->newDIUri( 'http', 'example.org/$1' ) );

		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );

		$instance->setUserValue( 'foo' );
		$instance->setProperty( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$this->assertEquals(
			'foo',
			$instance->getShortWikiText()
		);

		$this->assertEquals(
			'<span class="plainlinks smw-eid">[http://example.org/foo foo]</span>',
			$instance->getShortWikiText( 'linker' )
		);
	}

	public function testGetShortWikiText_Nowiki() {
		$this->propertySpecificationLookup->expects( $this->once() )
			->method( 'getExternalFormatterUri' )
			->willReturn( $this->dataItemFactory->newDIUri( 'http', 'example.org/$1' ) );

		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );

		$instance->setUserValue( 'foo' );
		$instance->setOutputFormat( 'nowiki' );
		$instance->setProperty( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$this->assertEquals(
			'foo',
			$instance->getShortWikiText()
		);

		$this->assertEquals(
			'<span class="plainlinks smw-eid">http&#58;//example.org/foo</span>',
			$instance->getShortWikiText( 'linker' )
		);
	}

	/**
	 * @dataProvider identifierProvider
	 */
	public function testGetShortHTMLText( $value, $uri, $expected_text, $expected_html ) {
		$this->propertySpecificationLookup->expects( $this->once() )
			->method( 'getExternalFormatterUri' )
			->willReturn( $uri );

		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );

		$instance->setUserValue( $value );
		$instance->setProperty( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$this->assertEquals(
			$expected_text,
			$instance->getShortHTMLText()
		);

		$this->assertEquals(
			$expected_html,
			$instance->getShortHTMLText( 'linker' )
		);

		$this->assertEmpty(
			$instance->getErrors()
		);
	}

	public function testTryToGetShortHTMLTextWithLinkerOnMissingFormatterUri() {
		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );

		$instance->setUserValue( 'foo' );
		$instance->setProperty( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$this->assertEquals(
			'foo',
			$instance->getShortHTMLText()
		);

		$instance->getShortHTMLText( 'linker' );

		$this->assertNotEmpty(
			$instance->getErrors()
		);
	}

	public function testMarkupValueIsEscapedInShortHtmlText() {
		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );

		$instance->setUserValue( '<img src=x onerror=alert(1)>' );
		$instance->setProperty( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$this->assertSame(
			'&lt;img src=x onerror=alert(1)&gt;',
			$instance->getShortHTMLText()
		);
	}

	public function testMarkupValueIsEscapedInLinkedShortHtmlText() {
		$this->propertySpecificationLookup->expects( $this->once() )
			->method( 'getExternalFormatterUri' )
			->willReturn( $this->dataItemFactory->newDIUri( 'http', 'example.org/$1' ) );

		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );

		$instance->setUserValue( '<img src=x onerror=alert(1)>' );
		$instance->setProperty( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$output = $instance->getShortHTMLText( 'linker' );

		$this->assertStringNotContainsString( '<img', $output );
		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $output );
	}

	public function identifierProvider() {
		$dataItemFactory = new DataItemFactory();

		yield [
			'foo',
			$dataItemFactory->newDIUri( 'http', 'example.org/$1' ),
			'foo',
			'<a href="http://example.org/foo" target="_blank">foo</a>'
		];

		// foo + 1001 [main,extra]
		yield [
			'foo{1001}',
			$dataItemFactory->newDIUri( 'http', 'example.org/$1&id=$2' ),
			'foo{1001}',
			'<a href="http://example.org/foo&amp;id=1001" target="_blank">foo</a>'
		];

		// trim space / main part and extra parameters
		yield [
			'foo {1001}',
			$dataItemFactory->newDIUri( 'http', 'example.org/$1&id=$2' ),
			'foo {1001}',
			'<a href="http://example.org/foo&amp;id=1001" target="_blank">foo</a>'
		];

		// encoded comma
		yield [
			'foo {1\,2\,and}',
			$dataItemFactory->newDIUri( 'http', 'example.org/$1&id=$2' ),
			'foo {1,2,and}',
			'<a href="http://example.org/foo&amp;id=1,2,and" target="_blank">foo</a>'
		];

		// no multi substitute
		yield [
			'foo {1001}',
			$dataItemFactory->newDIUri( 'http', 'example.org/$1' ),
			'foo {1001}',
			'<a href="http://example.org/foo_%7B1001%7D" target="_blank">foo {1001}</a>'
		];
	}

	public function testValueWithoutAPropertyIsShownWithoutALink() {
		$instance = new ExternalIdentifierValue();
		$instance->setDataValueServiceFactory( $this->dataValueServiceFactory );
		$instance->setUserValue( 'foo' );
		$instance->getUri();

		$this->assertSame( 'foo', $instance->getShortWikiText( 'linker' ) );
		$this->assertSame( 'foo', $instance->getShortHTMLText( 'linker' ) );
		$this->assertSame( 'foo', $instance->getShortHTMLText( 'linker' ) );
		$this->assertSame( [], $instance->getErrors() );
	}

}
