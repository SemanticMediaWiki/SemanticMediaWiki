<?php

namespace SMW\Exporter\Controller;

use SMW\DataItems\WikiPage;

/**
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class Queue {

	/**
	 * An array that keeps track of the elements for which we still need to
	 * write auxiliary definitions/declarations.
	 */
	private array $queue = [];

	/**
	 * An array that keeps track of the recursion depth with which each object
	 * has been serialised.
	 */
	private array $done = [];

	/**
	 * @since 3.2
	 */
	public function clear(): void {
		$this->queue = [];
		$this->done = [];
	}

	/**
	 * @since 3.2
	 */
	public function getMembers(): array {
		return $this->queue;
	}

	/**
	 * @since 3.2
	 */
	public function remove( string $key ): void {
		unset( $this->queue[$key] );
	}

	/**
	 * @since 3.2
	 */
	public function count(): int {
		return count( $this->queue );
	}

	/**
	 * @since 3.2
	 */
	public function reset(): mixed {
		return reset( $this->queue );
	}

	/**
	 * @since 3.2
	 */
	public function add( WikiPage $dataItem, int $recdepth ): void {
		if ( $this->isDone( $dataItem, $recdepth ) || $this->isQueued( $dataItem, $recdepth ) ) {
			return;
		}

		// add a field
		$dataItem->recdepth = $recdepth;
		$this->queue[$dataItem->getSha1()] = $dataItem;
	}

	/**
	 * Check if the given object waits to be serialised at sufficient
	 * recursion depth.
	 *
	 * @since 7.5.3
	 */
	public function isQueued( WikiPage $dataItem, int $recdepth ): bool {
		$hash = $dataItem->getSha1();

		return isset( $this->queue[$hash] ) && $this->isSufficient( $this->queue[$hash]->recdepth, $recdepth );
	}

	/**
	 * @since 3.2
	 */
	public function isNotDone( WikiPage $dataItem ): bool {
		return !isset( $this->done[$dataItem->getSha1()] );
	}

	/**
	 * Check if the given object has already been serialised at sufficient
	 * recursion depth.
	 *
	 * @since 3.2
	 */
	public function isDone( WikiPage $dataItem, int $recdepth ): bool {
		return $this->isHashDone( $dataItem->getSha1(), $recdepth );
	}

	/**
	 * Mark an article as done.
	 *
	 * @since 3.2
	 */
	public function done( WikiPage $dataItem, int $recdepth ): void {
		$hash = $dataItem->getSha1();

		// mark title as done, with given recursion
		if ( !$this->isHashDone( $hash, $recdepth ) ) {
			$this->done[$hash] = $recdepth;
		}

		// make sure it is not in the queue
		unset( $this->queue[$hash] );
	}

	/**
	 * Check if the given task has already been completed at sufficient
	 * recursion depth.
	 */
	private function isHashDone( string $hash, int $recdepth ): bool {
		return isset( $this->done[$hash] ) && $this->isSufficient( $this->done[$hash], $recdepth );
	}

	private function isSufficient( int $depth, int $requiredDepth ): bool {
		return $depth == -1 || ( $requiredDepth != -1 && $depth >= $requiredDepth );
	}

}
