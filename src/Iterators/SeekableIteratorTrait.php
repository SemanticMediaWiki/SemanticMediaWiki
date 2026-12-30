<?php

namespace SMW\Iterators;

use OutOfBoundsException;
use ReturnTypeWillChange;

/**
 * @note Traits cannot implement interfaces which means the class that uses this
 * trait is required to add `Iterator, Countable, SeekableIterator` as
 * implementation detail.
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
trait SeekableIteratorTrait {

	private array $container = [];

	private int|string $position = 0;

	/**
	 * @var int
	 */
	private ?int $count = null;

	/**
	 * @see Countable::count
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function count(): int {
		if ( $this->count === null ) {
			$this->count = count( $this->container );
		}

		return $this->count;
	}

	/**
	 * @see SeekableIterator::seek
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function seek( $position ): void {
		if ( !isset( $this->container[$position] ) ) {
			throw new OutOfBoundsException( "Invalid seek position ($position)" );
		}

		$this->moveTo( $position );
	}

	private function moveTo( int|string $position ): void {
		reset( $this->container );

		// Compared as strings, since PHP turns a numeric string key into an integer
		while ( key( $this->container ) !== null && (string)key( $this->container ) !== (string)$position ) {
			next( $this->container );
		}

		$this->syncPosition();
	}

	/**
	 * @see Iterator::rewind
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function rewind(): void {
		reset( $this->container );
		$this->syncPosition();
	}

	private function syncPosition(): void {
		$this->position = key( $this->container ) ?? $this->position;
	}

	/**
	 * @see Iterator::current
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	#[ReturnTypeWillChange]
	public function current() {
		return $this->container[$this->position];
	}

	/**
	 * @see Iterator::key
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function key(): int|string {
		return $this->position;
	}

	/**
	 * @see Iterator::next
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function next(): void {
		next( $this->container );
		$this->syncPosition();
	}

	/**
	 * @see Iterator::valid
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function valid(): bool {
		return key( $this->container ) !== null;
	}

}
