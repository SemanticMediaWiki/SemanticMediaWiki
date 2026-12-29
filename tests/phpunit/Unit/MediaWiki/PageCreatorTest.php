<?php

namespace SMW\Tests\Unit\MediaWiki;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\PageCreator;
use SMW\Tests\Utils\Mock\MockTitle;
use WikiFilePage;
use WikiPage;

/**
 * @covers \SMW\MediaWiki\PageCreator
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since   2.0
 *
 * @author mwjames
 */
class PageCreatorTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			PageCreator::class,
			 new PageCreator()
		);
	}

	public function testCreatePage() {
		$instance = new PageCreator();

		$this->assertInstanceOf(
			WikiPage::class,
			 $instance->createPage( MockTitle::buildMock( __METHOD__ ) )
		);
	}

	public function testCreateFilePage() {
		$instance = new PageCreator();

		$this->assertInstanceOf(
			WikiFilePage::class,
			 $instance->createFilePage( MockTitle::buildMock( __METHOD__ ) )
		);
	}

}
