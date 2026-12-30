<?php

namespace SMW\Tests\Integration\SQLStore;

use Closure;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Lookup\ListLookup;
use SMW\RequestOptions;
use SMW\Services\ServicesFactory;
use SMW\Store;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database because the store queries the lists before caching them.
 *
 * @covers \SMW\SQLStore\SQLStore
 * @covers \SMW\SQLStore\SQLStoreFactory
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class SpecialPageListCachingTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgMainCacheType', CACHE_HASH );
		ServicesFactory::getInstance()->getObjectCache()->clear();
	}

	/**
	 * @dataProvider specialPageListProvider
	 */
	public function testRepeatedListIsServedFromCache( string $cacheUsageKey, Closure $getListLookup ) {
		$this->setCacheUsage( $cacheUsageKey, 3600 );
		$this->fetchFirstPage( $getListLookup );

		$this->assertTrue( $this->fetchFirstPage( $getListLookup )->isFromCache() );
	}

	public static function specialPageListProvider(): iterable {
		yield 'Special:Properties' => [ 'special.properties', self::propertyListLookup() ];

		yield 'Special:UnusedProperties' => [ 'special.unusedproperties', self::unusedPropertyListLookup() ];

		yield 'Special:WantedProperties' => [
			'special.wantedproperties',
			self::wantedPropertyListLookup()
		];
	}

	public function testRepeatedStatisticsAreServedFromCache() {
		$this->setCacheUsage( 'special.statistics', 3600 );
		$this->getStore()->getStatistics();

		$this->assertArrayHasKey( '_cache', $this->getStore()->getStatistics() );
	}

	/**
	 * @dataProvider specialPageListProvider
	 */
	public function testEditingAPropertyPageClearsTheCachedList( string $cacheUsageKey, Closure $getListLookup ) {
		$this->setCacheUsage( $cacheUsageKey, 3600 );
		$this->fetchFirstPage( $getListLookup );

		$this->getStore()->updateData( new SemanticData( new WikiPage( 'Edited_property', SMW_NS_PROPERTY ) ) );

		$this->assertFalse( $this->fetchFirstPage( $getListLookup )->isFromCache() );
	}

	public function testCachedListIsKeptUntilTheEditOfAPropertyPageIsCommitted(): void {
		$this->setCacheUsage( 'special.properties', 3600 );
		$this->fetchFirstPage( self::propertyListLookup() );
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();

		$dbw->begin( __METHOD__ );
		$this->getStore()->updateData( new SemanticData( new WikiPage( 'Edited_property', SMW_NS_PROPERTY ) ) );
		$isCachedBeforeTheCommit = $this->fetchFirstPage( self::propertyListLookup() )->isFromCache();
		$dbw->commit( __METHOD__ );
		DeferredUpdates::doUpdates();

		$this->assertSame(
			[ true, false ],
			[ $isCachedBeforeTheCommit, $this->fetchFirstPage( self::propertyListLookup() )->isFromCache() ]
		);
	}

	public function testListIsFetchedAgainWhenItsCacheIsOff() {
		$this->setCacheUsage( 'special.properties', false );
		$this->fetchFirstPage( self::propertyListLookup() );

		$this->assertFalse( $this->fetchFirstPage( self::propertyListLookup() )->isFromCache() );
	}

	public function testListIsFetchedAgainOnceItsConfiguredTimeToLiveHasPassed() {
		$time = 1800000000.0;
		ServicesFactory::getInstance()->getObjectCache()->setMockTime( $time );
		$this->setCacheUsage( 'special.properties', 60 );
		$this->fetchFirstPage( self::propertyListLookup() );

		$time += 61;

		$this->assertFalse( $this->fetchFirstPage( self::propertyListLookup() )->isFromCache() );
	}

	/**
	 * @dataProvider pagedListProvider
	 */
	public function testCachedFirstPageKeepsTheCursorOfTheNextPage(
		string $cacheUsageKey,
		Closure $getListLookup,
		Closure $storeTwoListedProperties
	) {
		$this->setCacheUsage( $cacheUsageKey, 3600 );
		$storeTwoListedProperties( $this->getStore() );
		$this->fetchFirstPage( $getListLookup );

		$requestOptions = $this->newFirstPageRequestOptions();
		$listLookup = $getListLookup( $this->getStore(), $requestOptions );
		$listLookup->fetchList();

		$this->assertTrue( $listLookup->isFromCache() );
		$this->assertTrue( $requestOptions->getCursorHasMore() );
	}

	public static function pagedListProvider(): iterable {
		yield 'Special:Properties' => [
			'special.properties',
			self::propertyListLookup(),
			self::storeTwoPropertiesInUse( ... )
		];

		yield 'Special:UnusedProperties' => [
			'special.unusedproperties',
			self::unusedPropertyListLookup(),
			self::storeTwoUnusedProperties( ... )
		];

		yield 'Special:WantedProperties' => [
			'special.wantedproperties',
			self::wantedPropertyListLookup(),
			self::storeTwoPropertiesInUse( ... )
		];
	}

	private static function storeTwoPropertiesInUse( Store $store ): void {
		$semanticData = new SemanticData( new WikiPage( 'Special_page_list_caching', NS_MAIN ) );
		$semanticData->addPropertyObjectValue( new Property( 'Cached_list_first' ), new WikiPage( 'Value', NS_MAIN ) );
		$semanticData->addPropertyObjectValue( new Property( 'Cached_list_second' ), new WikiPage( 'Value', NS_MAIN ) );

		// The subject's ID row outlives a test, and its hash would make the store skip unchanged data
		$store->clearData( $semanticData->getSubject() );
		$store->updateData( $semanticData );
	}

	private static function storeTwoUnusedProperties( Store $store ): void {
		$store->updateData( self::newPropertyPage( 'Unused_list_first' ) );
		$store->updateData( self::newPropertyPage( 'Unused_list_second' ) );
	}

	private static function newPropertyPage( string $name ): SemanticData {
		$semanticData = new SemanticData( new WikiPage( $name, SMW_NS_PROPERTY ) );
		$semanticData->addPropertyObjectValue( new Property( 'Unused_list_note' ), new WikiPage( 'Value', NS_MAIN ) );

		return $semanticData;
	}

	private function setCacheUsage( string $cacheUsageKey, int|false $ttl ): void {
		$this->testEnvironment->addConfiguration( 'smwgCacheUsage', [ $cacheUsageKey => $ttl ] );
	}

	private function fetchFirstPage( Closure $getListLookup ): ListLookup {
		$listLookup = $getListLookup( $this->getStore(), $this->newFirstPageRequestOptions() );
		$listLookup->fetchList();

		return $listLookup;
	}

	private function newFirstPageRequestOptions(): RequestOptions {
		$requestOptions = new RequestOptions();
		$requestOptions->limit = 1;

		return $requestOptions;
	}

	private static function propertyListLookup(): Closure {
		return static fn ( Store $store, RequestOptions $options ) => $store->getPropertiesSpecial( $options );
	}

	private static function unusedPropertyListLookup(): Closure {
		return static fn ( Store $store, RequestOptions $options ) => $store->getUnusedPropertiesSpecial( $options );
	}

	private static function wantedPropertyListLookup(): Closure {
		return static fn ( Store $store, RequestOptions $options ) => $store->getWantedPropertiesSpecial( $options );
	}

}
