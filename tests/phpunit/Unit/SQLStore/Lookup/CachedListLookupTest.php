<?php

namespace SMW\Tests\Unit\SQLStore\Lookup;

use Closure;
use PHPUnit\Framework\TestCase;
use SMW\Lookup\CachedListLookup;
use SMW\Lookup\ListLookup;
use SMW\RequestOptions;
use stdClass;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\ObjectCache\HashBagOStuff;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @covers \SMW\Lookup\CachedListLookup
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since   2.2
 *
 * @author mwjames
 */
class CachedListLookupTest extends TestCase {

	private const TTL = 60;
	private const HASH = 'Foo#bar';
	private const FETCH_TIME = '1800000000';
	private const LATER = '1800000300';

	protected function tearDown(): void {
		ConvertibleTimestamp::setFakeTime( false );
		parent::tearDown();
	}

	public function testCanConstruct() {
		$listLookup = $this->getMockBuilder( ListLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			CachedListLookup::class,
			new CachedListLookup( $listLookup, $cache, new stdClass )
		);
	}

	public function testSecondFetchReturnsTheCachedList() {
		$cache = new HashBagOStuff();
		$this->fetchList( [ 'Foo' ], $cache );

		$this->assertSame( [ 'Foo' ], $this->fetchList( [ 'Bar' ], $cache ) );
	}

	public function testListFromCacheIsMarkedAsCached() {
		$this->assertTrue( $this->fetchAgainFromCache()->isFromCache() );
	}

	public function testListFromCacheCarriesTheTimeItWasFetched() {
		$this->assertSame( self::FETCH_TIME, $this->fetchAgainFromCache()->getTimestamp() );
	}

	private function fetchAgainFromCache(): CachedListLookup {
		$cache = new HashBagOStuff();
		ConvertibleTimestamp::setFakeTime( self::FETCH_TIME );
		$this->fetchList( [ 'Foo' ], $cache );

		ConvertibleTimestamp::setFakeTime( self::LATER );
		$instance = $this->newCachedListLookup( $cache, $this->newListLookup( [ 'Bar' ] ) );
		$instance->fetchList();

		return $instance;
	}

	public function testFetchedListCarriesTheTimeOfItsLookup() {
		ConvertibleTimestamp::setFakeTime( self::FETCH_TIME );
		$instance = $this->newCachedListLookup( new HashBagOStuff(), $this->newListLookup( [ 'Foo' ] ) );
		$instance->fetchList();

		$this->assertSame( self::FETCH_TIME, $instance->getTimestamp() );
	}

	public function testDisabledCacheFetchesTheListWithoutStoringIt() {
		$cache = new HashBagOStuff();
		$this->newCachedListLookupWithCacheOff( $cache, $this->newListLookup( [ 'Foo' ] ) )->fetchList();

		$this->assertSame( [ 'Bar' ], $this->fetchList( [ 'Bar' ], $cache ) );
	}

	public function testDisabledCacheIgnoresAListCachedEarlier() {
		$cache = new HashBagOStuff();
		$this->fetchList( [ 'Foo' ], $cache );

		$this->assertSame(
			[ 'Bar' ],
			$this->newCachedListLookupWithCacheOff( $cache, $this->newListLookup( [ 'Bar' ] ) )->fetchList()
		);
	}

	public function testEachPageOfAListIsCachedSeparately() {
		$cache = new HashBagOStuff();
		$this->fetchList( [ 'Foo' ], $cache, 'Foo#page1' );

		$this->assertSame( [ 'Bar' ], $this->fetchList( [ 'Bar' ], $cache, 'Foo#page2' ) );
	}

	public function testListIsFetchedAgainOnceItsTimeToLiveHasPassed() {
		$time = 1800000000.0;
		$cache = new HashBagOStuff();
		$cache->setMockTime( $time );
		$this->fetchList( [ 'Foo' ], $cache );

		$time += self::TTL + 1;

		$this->assertSame( [ 'Bar' ], $this->fetchList( [ 'Bar' ], $cache ) );
	}

	public function testDeletedPageStaysDeletedWhenAnotherPageIsCachedAgain() {
		$cache = new HashBagOStuff();
		$this->fetchList( [ 'Foo' ], $cache, 'Foo#page1' );
		$this->fetchList( [ 'Foo' ], $cache, 'Foo#page2' );
		$this->newCachedListLookup( $cache, $this->newListLookup( [] ) )->deleteCache();
		$this->fetchList( [ 'Foo' ], $cache, 'Foo#page1' );

		$this->assertSame( [ 'Bar' ], $this->fetchList( [ 'Bar' ], $cache, 'Foo#page2' ) );
	}

	public function testListDeletedWhileItIsFetchedIsFetchedAgain() {
		$cache = new HashBagOStuff();
		$sameList = $this->newCachedListLookup( $cache, $this->newListLookup( [] ) );
		$this->newCachedListLookup(
			$cache,
			$this->newListLookup( [ 'Foo' ], onFetch: static fn () => $sameList->deleteCache() )
		)->fetchList();

		$this->assertSame( [ 'Bar' ], $this->fetchList( [ 'Bar' ], $cache ) );
	}

	/**
	 * @param string[] $list
	 *
	 * @return string[]
	 */
	private function fetchList( array $list, BagOStuff $cache, string $hash = self::HASH ): array {
		return $this->newCachedListLookup( $cache, $this->newListLookup( $list, $hash ) )->fetchList();
	}

	public function testListFromCacheKeepsTheCursorOfTheNextPage() {
		$requestOptions = $this->fetchCursorFromCache( static function ( RequestOptions $page ): void {
			$page->setCursorHasMore( true );
			$page->setLastCursor( 7 );
		} );

		$this->assertTrue( $requestOptions->getCursorHasMore() );
		$this->assertSame( 7, $requestOptions->getLastCursor() );
	}

	public function testListFromCacheKeepsTheCursorOfThePreviousPage() {
		$requestOptions = $this->fetchCursorFromCache( static fn ( RequestOptions $page ) => $page->setFirstCursor( 3 ) );

		$this->assertSame( 3, $requestOptions->getFirstCursor() );
	}

	public function testLastPageFromCacheHasNoNextPage() {
		$requestOptions = $this->fetchCursorFromCache( static fn ( RequestOptions $page ) => $page->setLastCursor( 7 ) );

		$this->assertFalse( $requestOptions->getCursorHasMore() );
	}

	private function fetchCursorFromCache( Closure $setCursor ): RequestOptions {
		$cache = new HashBagOStuff();
		$pageOptions = new RequestOptions();
		$this->newCachedListLookup(
			$cache,
			$this->newListLookup( [ 'Foo' ], onFetch: static fn () => $setCursor( $pageOptions ) ),
			$pageOptions
		)->fetchList();

		$requestOptions = new RequestOptions();
		$this->newCachedListLookup( $cache, $this->newListLookup( [ 'Bar' ] ), $requestOptions )->fetchList();

		return $requestOptions;
	}

	private function newCachedListLookup(
		BagOStuff $cache,
		ListLookup $listLookup,
		?RequestOptions $requestOptions = null
	): CachedListLookup {
		return new CachedListLookup( $listLookup, $cache, $this->newCacheOptions( true, self::TTL ), $requestOptions );
	}

	private function newCachedListLookupWithCacheOff( BagOStuff $cache, ListLookup $listLookup ): CachedListLookup {
		return new CachedListLookup( $listLookup, $cache, $this->newCacheOptions( false, false ) );
	}

	private function newCacheOptions( bool $useCache, int|false $ttl ): stdClass {
		$cacheOptions = new stdClass;
		$cacheOptions->useCache = $useCache;
		$cacheOptions->ttl = $ttl;

		return $cacheOptions;
	}

	/**
	 * @param string[] $list
	 */
	private function newListLookup( array $list, string $hash = self::HASH, ?Closure $onFetch = null ): ListLookup {
		return new class( $list, $hash, $onFetch ) implements ListLookup {

			public function __construct(
				private readonly array $list,
				private readonly string $hash,
				private readonly ?Closure $onFetch,
			) {
			}

			public function fetchList(): array {
				$this->onFetch?->__invoke();

				return $this->list;
			}

			public function isFromCache(): bool {
				return false;
			}

			public function getHash(): string {
				return $this->hash;
			}

			public function getTimestamp() {
				return wfTimestamp( TS_UNIX );
			}

		};
	}

}
