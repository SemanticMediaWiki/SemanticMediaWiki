<?php

namespace SMW\Tests\Unit\DataValues;

use MediaWiki\Linker\Linker;
use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataValues\WikiPageValue;

/**
 * @covers \SMW\DataValues\WikiPageValue
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class WikiPageValueTest extends TestCase {

	private $dataItemFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->dataItemFactory = new DataItemFactory();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			WikiPageValue::class,
			new WikiPageValue( '' )
		);
	}

	public function testDisableInfolinksOnSpecialUsernamePrefix() {
		$instance = new WikiPageValue( '_wpg' );

		$this->assertFalse(
			$instance->getOption( WikiPageValue::OPT_DISABLE_INFOLINKS )
		);

		$instance->setDataItem(
			$this->dataItemFactory->newDIWikiPage( '>Foo', NS_USER )
		);
	}

	public function testImportedUserNameIsShownWithoutALink() {
		$instance = $this->newImportedUserValue();

		$this->assertStringEndsWith( 'imported&gt;Foo', $instance->getShortHTMLText( new Linker() ) );
		$this->assertStringNotContainsString( 'User:', $instance->getShortHTMLText( new Linker() ) );
		$this->assertStringEndsWith( 'User:imported&gt;Foo', $instance->getLongHTMLText( new Linker() ) );
	}

	public function testImportedUserNameKeepsItsCaption() {
		$instance = $this->newImportedUserValue();
		$instance->setCaption( 'Bar' );

		$this->assertStringEndsWith( 'Bar', $instance->getShortHTMLText( new Linker() ) );
		$this->assertStringEndsWith( 'Bar', $instance->getLongHTMLText( new Linker() ) );
	}

	private function newImportedUserValue(): WikiPageValue {
		$instance = new WikiPageValue( '_wpg' );
		$instance->setDataItem( $this->dataItemFactory->newDIWikiPage( 'imported>Foo', NS_USER ) );

		return $instance;
	}

}
