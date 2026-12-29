<?php

namespace SMW\Tests\Unit;

use MediaWiki\WikiMap\WikiMap;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\CacheFactory;
use SMW\Query\Cache\QueryResultStore;

/**
 * @covers \SMW\CacheFactory
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class CacheFactoryTest extends TestCase {

	private string|false|null $originalCachePrefix;

	protected function setUp(): void {
		parent::setUp();
		$this->originalCachePrefix = $GLOBALS['wgCachePrefix'] ?? null;
	}

	protected function tearDown(): void {
		if ( $this->originalCachePrefix === null ) {
			unset( $GLOBALS['wgCachePrefix'] );
		} else {
			$GLOBALS['wgCachePrefix'] = $this->originalCachePrefix;
		}

		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			CacheFactory::class,
			new CacheFactory( 'hash' )
		);
	}

	public function testGetMainCacheType() {
		$instance = new CacheFactory( 'hash' );

		$this->assertEquals(
			'hash',
			$instance->getMainCacheType()
		);

		$instance = new CacheFactory( CACHE_NONE );

		$this->assertEquals(
			CACHE_NONE,
			$instance->getMainCacheType()
		);
	}

	public function testCachePrefixIsWikiIdWhenCachePrefixSettingIsAbsent() {
		unset( $GLOBALS['wgCachePrefix'] );

		$this->assertSame( WikiMap::getCurrentWikiId(), CacheFactory::getCachePrefix() );
	}

	public function testCachePrefixIsWikiIdWhenCachePrefixSettingIsFalse() {
		$GLOBALS['wgCachePrefix'] = false;

		$this->assertSame( WikiMap::getCurrentWikiId(), CacheFactory::getCachePrefix() );
	}

	public function testCachePrefixIsCachePrefixSettingWhenSet() {
		$GLOBALS['wgCachePrefix'] = 'smw-test-prefix';

		$this->assertSame( 'smw-test-prefix', CacheFactory::getCachePrefix() );
	}

	public function testCanConstructCacheOptions() {
		$instance = new CacheFactory( 'hash' );

		$cacheOptions = $instance->newCacheOptions( [
			'useCache' => true,
			'ttl' => 0
		] );

		$this->assertTrue(
			$cacheOptions->useCache
		);
	}

	public function testIncompleteCacheOptionsThrowsException() {
		$instance = new CacheFactory( 'hash' );

		$this->expectException( RuntimeException::class );

		$cacheOptions = $instance->newCacheOptions( [
			'useCache' => true
		] );
	}

	public function testCanConstructQueryResultStore() {
		$instance = new CacheFactory( 'hash' );

		$this->assertInstanceOf(
			QueryResultStore::class,
			$instance->newQueryResultStore( 'foo', CACHE_NONE )
		);
	}

}
