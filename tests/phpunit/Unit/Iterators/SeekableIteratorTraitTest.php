<?php

namespace SMW\Tests\Unit\Iterators;

use Countable;
use Iterator;
use NoRewindIterator;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use SeekableIterator;
use SMW\Iterators\SeekableIteratorTrait;

/**
 * @covers \SMW\Iterators\SeekableIteratorTrait
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class SeekableIteratorTraitTest extends TestCase {

	public function testIterate_Indexed() {
		$container = [
			1, 42, 1001
		];

		$instance = $this->newSeekableIterator(
			$container
		);

		$this->assertCount(
			3,
			$instance
		);

		$instance->seek( 2 );

		$this->assertEquals(
			1001,
			$instance->current()
		);

		$this->assertSame(
			$container,
			iterator_to_array( $instance )
		);
	}

	public function testIterate_Associative() {
		$container = [
			'foo' => 1, 'bar' => 42, 'foobar' => 1001
		];

		$instance = $this->newSeekableIterator(
			$container
		);

		$this->assertCount(
			3,
			$instance
		);

		$instance->seek( 'foobar' );

		$this->assertEquals(
			1001,
			$instance->current()
		);

		$this->assertSame(
			$container,
			iterator_to_array( $instance )
		);
	}

	public function testIterate_Mixed() {
		$container = [
			1, 'bar' => 42, 'foobar' => 1001
		];

		$instance = $this->newSeekableIterator(
			$container
		);

		$this->assertCount(
			3,
			$instance
		);

		$instance->seek( 'foobar' );

		$this->assertEquals(
			1001,
			$instance->current()
		);

		$this->assertSame(
			$container,
			iterator_to_array( $instance )
		);
	}

	public function testSeek_Indexed() {
		$container = [
			1, 42, 1001
		];

		$instance = $this->newSeekableIterator(
			$container
		);

		$instance->seek( 1 );

		$this->assertEquals(
			42,
			$instance->current()
		);
	}

	public function testSeek_Associative() {
		$container = [
			'foo' => 1, 'bar' => 42, 'foobar' => 1001
		];

		$instance = $this->newSeekableIterator(
			$container
		);

		$instance->seek( 'bar' );

		$this->assertEquals(
			42,
			$instance->current()
		);
	}

	public function testSeek_Mixed() {
		$container = [
			1, 'bar' => 42, 'foobar' => 1001
		];

		$instance = $this->newSeekableIterator(
			$container
		);

		$instance->seek( 'bar' );

		$this->assertEquals(
			42,
			$instance->current()
		);
	}

	public function testIterate_NullValue() {
		$container = [
			'foo' => 1, 'bar' => null, 'foobar' => 1001
		];

		$this->assertSame(
			$container,
			iterator_to_array( $this->newSeekableIterator( $container ) )
		);
	}

	/**
	 * @dataProvider seekPositionProvider
	 */
	public function testIterationContinuesFromSeekPosition( array $container, int|string $position, array $expected ) {
		$instance = $this->newSeekableIterator( $container );
		$instance->seek( $position );

		$this->assertSame(
			$expected,
			iterator_to_array( new NoRewindIterator( $instance ) )
		);
	}

	public static function seekPositionProvider(): iterable {
		yield 'indexed' => [ [ 1, 42, 1001 ], 1, [ 1 => 42, 2 => 1001 ] ];
		yield 'numeric string' => [ [ 1, 42, 1001 ], '1', [ 1 => 42, 2 => 1001 ] ];
		yield 'associative' => [
			[ 'foo' => 1, 'bar' => 42, 'foobar' => 1001 ], 'bar', [ 'bar' => 42, 'foobar' => 1001 ]
		];
	}

	public function testInvalidSeekPositionThrowsException() {
		$instance = $this->newSeekableIterator();

		$this->expectException( OutOfBoundsException::class );
		$instance->seek( 'foo' );
	}

	private function newSeekableIterator( array $container = [] ) {
		return new class( $container ) implements Iterator, Countable, SeekableIterator {

			use SeekableIteratorTrait;

			public function __construct( array $container = [] ) {
				$this->container = $container;
			}
		};
	}

}
