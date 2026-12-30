<?php

namespace SMW\Tests\Unit\Iterators;

use Countable;
use Iterator;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use SeekableIterator;
use SMW\Iterators\DotSeekableIteratorTrait;

/**
 * @covers \SMW\Iterators\DotSeekableIteratorTrait
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class DotSeekableIteratorTraitTest extends TestCase {

	public function testSeek_MultiAssociative_Dot() {
		$container = [
			'foo' => 1, 'bar' => [ 'foo' => [ 'foobar' => 42 ] ], 'foobar' => 1001
		];

		$instance = $this->newDotSeekableIterator(
			$container
		);

		$instance->seek( 'bar.foo.foobar' );

		$this->assertEquals(
			42,
			$instance->current()
		);
	}

	public function testSeek_MultiInstanceAssociative_Dot() {
		$container = [
			'foo' => $this->newDotSeekableIterator( [ 1 ] ),
			'bar' => $this->newDotSeekableIterator( [ 'foo' => [ 'foobar' => 42 ], 'foobar' => 1001 ] )
		];

		$instance = $this->newDotSeekableIterator(
			$container
		);

		$instance->seek( 'bar' );
		$bar = $instance->current();

		$bar->seek( 'foo.foobar' );

		$this->assertEquals(
			42,
			$bar->current()
		);
	}

	public function testIterate_AfterDotSeek() {
		$container = [
			'foo' => 1, 'bar' => [ 'foobar' => 42 ], 'foobar' => 1001
		];

		$instance = $this->newDotSeekableIterator( $container );
		$instance->seek( 'bar.foobar' );

		$this->assertSame(
			$container,
			iterator_to_array( $instance )
		);
	}

	public function testIterationContinuesFromSeekPosition() {
		$instance = $this->newDotSeekableIterator( [ 'foo' => 1, 'bar' => 42, 'foobar' => 1001 ] );
		$instance->seek( 'bar' );
		$instance->next();

		$this->assertSame( 'foobar', $instance->key() );
		$this->assertSame( 1001, $instance->current() );
	}

	public function testInvalidSeekPositionThrowsException() {
		$instance = $this->newDotSeekableIterator();

		$this->expectException( OutOfBoundsException::class );
		$instance->seek( 'foo' );
	}

	private function newDotSeekableIterator( array $container = [] ) {
		return new class( $container ) implements Iterator, Countable, SeekableIterator {

			use DotSeekableIteratorTrait;

			public function __construct( array $container = [] ) {
				$this->container = $container;
			}
		};
	}

}
