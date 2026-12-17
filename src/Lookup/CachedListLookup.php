<?php

namespace SMW\Lookup;

use SMW\RequestOptions;
use SMW\SQLStore\Lookup\UsageStatisticsListLookup;
use stdClass;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class CachedListLookup implements ListLookup {

	const VERSION = '0.3';

	private bool $isFromCache = false;

	/**
	 * @var string|false
	 */
	private $timestamp;

	/**
	 * @since 2.2
	 */
	public function __construct(
		private readonly ListLookup $listLookup,
		private readonly BagOStuff $cache,
		private readonly stdClass $cacheOptions,
		private readonly ?RequestOptions $requestOptions = null,
	) {
	}

	/**
	 * @since 2.2
	 */
	public function fetchList(): array {
		if ( !$this->cacheOptions->useCache ) {
			return $this->fetchFromListLookup();
		}

		$generationKey = $this->getGenerationKey();
		$entryKey = $this->getEntryKey();
		$cached = $this->cache->getMulti( [ $generationKey, $entryKey ] );
		$generation = $cached[$generationKey] ?? $this->newGeneration( $generationKey );
		$result = $this->tryFetchFromCache( $cached[$entryKey] ?? null, $generation );

		if ( $result !== null ) {
			return $result;
		}

		$list = $this->fetchFromListLookup();
		$this->saveToCache( $entryKey, $generation, $list );

		return $list;
	}

	/**
	 * FIXME NEEDS TO BE REMOVED QUICK
	 * https://github.com/wikimedia/mediawiki-extensions-SemanticForms/blob/master/specials/SF_CreateTemplate.php#L36
	 */
	public function runCollector() {
		return $this->fetchList();
	}

	/**
	 * @since 2.2
	 */
	public function isFromCache(): bool {
		return $this->isFromCache;
	}

	/**
	 * @since 2.2
	 *
	 * @return string|false
	 */
	public function getTimestamp() {
		return $this->timestamp;
	}

	/**
	 * @since 2.2
	 */
	public function getHash(): string {
		return $this->listLookup->getHash();
	}

	/**
	 * Clears every cached page of the list, whatever its options.
	 *
	 * @since 2.3
	 */
	public function deleteCache(): void {
		$this->cache->delete( $this->getGenerationKey() );
	}

	private function fetchFromListLookup(): array {
		$list = $this->listLookup->fetchList();
		$this->timestamp = $this->listLookup->getTimestamp();
		$this->isFromCache = false;

		return $list;
	}

	private function tryFetchFromCache( mixed $data, string $generation ): ?array {
		if ( !is_array( $data ) || $data['generation'] !== $generation ) {
			return null;
		}

		$this->isFromCache = true;
		$this->timestamp = $data['time'];
		$this->restoreCursor( $data['cursor'] );

		// This is a hack! but as long as Store::getStatistics returns a simple
		// array it is the only way to inform the consumer about the state of
		// the lookup.
		if ( $this->listLookup instanceof UsageStatisticsListLookup ) {
			$data['list'] += [ '_cache' => true ];
		}

		return $data['list'];
	}

	/**
	 * @param array{hasMore: bool, first: ?int, last: ?int}|null $cursor
	 */
	private function restoreCursor( ?array $cursor ): void {
		if ( $this->requestOptions === null || $cursor === null ) {
			return;
		}

		$this->requestOptions->setCursorHasMore( $cursor['hasMore'] );

		if ( $cursor['first'] !== null ) {
			$this->requestOptions->setFirstCursor( $cursor['first'] );
		}

		if ( $cursor['last'] !== null ) {
			$this->requestOptions->setLastCursor( $cursor['last'] );
		}
	}

	private function saveToCache( string $entryKey, string $generation, array $list ): void {
		$data = [
			'generation' => $generation,
			'time' => $this->timestamp,
			'list' => $list,
			'cursor' => $this->getCursor()
		];

		$this->cache->set( $entryKey, $data, $this->cacheOptions->ttl );
	}

	/**
	 * @return array{hasMore: bool, first: ?int, last: ?int}|null
	 */
	private function getCursor(): ?array {
		if ( $this->requestOptions === null ) {
			return null;
		}

		return [
			'hasMore' => $this->requestOptions->getCursorHasMore(),
			'first' => $this->requestOptions->getFirstCursor(),
			'last' => $this->requestOptions->getLastCursor()
		];
	}

	/**
	 * Created before the list is fetched, so that clearing the list during the fetch outdates the page it stores.
	 * One per list and without expiry, so that every page keeps its own TTL.
	 */
	private function newGeneration( string $generationKey ): string {
		$generation = bin2hex( random_bytes( 8 ) );
		$this->cache->set( $generationKey, $generation, BagOStuff::TTL_INDEFINITE );

		return $generation;
	}

	private function getGenerationKey(): string {
		[ $listId ] = explode( '#', $this->listLookup->getHash(), 2 );

		return $this->cache->makeKey( 'smw', 'store', 'lookup', md5( $listId . self::VERSION ), 'generation' );
	}

	private function getEntryKey(): string {
		return $this->cache->makeKey( 'smw', 'store', 'lookup', md5( $this->listLookup->getHash() . self::VERSION ) );
	}

}

/**
 * @deprecated since 7.0.0, use \SMW\Lookup\CachedListLookup
 */
class_alias( CachedListLookup::class, 'SMW\SQLStore\Lookup\CachedListLookup' );
