<?php

namespace SMW\Tests\Unit\Importer;

use Iterator;
use PHPUnit\Framework\TestCase;
use SMW\Importer\ContentIterator;
use SMW\Importer\JsonContentIterator;
use SMW\Importer\JsonImportContentsFileDirReader;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\Importer\JsonContentIterator
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class JsonContentIteratorTest extends TestCase {

	private $testEnvironment;
	private $jsonImportContentsFileDirReader;

	protected function setUp(): void {
		parent::setUp();

		$this->jsonImportContentsFileDirReader = $this->getMockBuilder( JsonImportContentsFileDirReader::class )
			->disableOriginalConstructor()
			->getMock();

		$this->testEnvironment = new TestEnvironment();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			JsonContentIterator::class,
			new JsonContentIterator( $this->jsonImportContentsFileDirReader )
		);

		$this->assertInstanceOf(
			ContentIterator::class,
			new JsonContentIterator( $this->jsonImportContentsFileDirReader )
		);
	}

	public function testGetIterator() {
		$this->jsonImportContentsFileDirReader->expects( $this->atLeastOnce() )
			->method( 'getContentList' )
			->willReturn( [] );

		$instance = new JsonContentIterator(
			$this->jsonImportContentsFileDirReader
		);

		$this->assertInstanceOf(
			Iterator::class,
			$instance->getIterator()
		);
	}

	public function testGetDescription() {
		$instance = new JsonContentIterator(
			$this->jsonImportContentsFileDirReader
		);

		$instance->setDescription( 'Foo' );

		$this->assertSame(
			'Foo',
			$instance->getDescription()
		);
	}

}
