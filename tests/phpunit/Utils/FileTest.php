<?php

namespace SMW\Tests\Utils;

use PHPUnit\Framework\TestCase;
use SMW\Exception\FileNotWritableException;
use SMW\Utils\File;

/**
 * @covers \SMW\Utils\File
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class FileTest extends TestCase {

	public function testCanConstruct() {
		$instance = new File();

		$this->assertInstanceOf(
			File::class,
			$instance
		);
	}

	public function testWrite_ThrowsException() {
		$instance = new File();

		$this->expectException( FileNotWritableException::class );
		$instance->write( 'abc/Foo', '' );
	}

	public function testWrittenAndAppendedContentsCanBeRead(): void {
		$file = tempnam( sys_get_temp_dir(), 'smw' );
		$instance = new File();

		$instance->write( $file, 'Foo' );
		$instance->write( $file, 'Bar', FILE_APPEND );
		$contents = $instance->read( $file );
		$instance->delete( $file );

		$this->assertSame( 'FooBar', $contents );
		$this->assertFalse( $instance->exists( $file ) );
	}

	public function testDir() {
		$this->assertIsString(

			File::dir( 'foo' )
		);
	}

}
