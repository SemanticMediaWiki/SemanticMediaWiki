<?php

namespace SMW\Tests\Unit\Iterators;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SMW\Iterators\ChunkedIterator;
use TypeError;

/**
 * @covers \SMW\Iterators\ChunkedIterator
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ChunkedIteratorTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ChunkedIterator::class,
			new ChunkedIterator( [] )
		);
	}

	public function testChunkedOnArray() {
		$result = [
			1, 42, 1001, 9999
		];

		$instance = new ChunkedIterator( $result, 2 );

		foreach ( $instance as $chunk ) {
			$this->assertCount(
				2,
				$chunk
			);
		}

		$chunks = iterator_to_array( $instance, false );

		$this->assertEquals(
			[ 1, 42 ],
			$chunks[0]
		);

		$this->assertEquals(
			[ 1001, 9999 ],
			$chunks[1]
		);
	}

	public function testInvalidConstructorArgumentThrowsException() {
		$this->expectException( TypeError::class );
		$instance = new ChunkedIterator( 2 );
	}

	public function testInvalidChunkSizeArgumentThrowsException() {
		$this->expectException( InvalidArgumentException::class );
		$instance = new ChunkedIterator( [], -1 );
	}

}
