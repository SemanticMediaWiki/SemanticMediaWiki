<?php

namespace SMW\Tests\Integration\Query;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;
use SMW\Listener\EventListener\EventHandler;
use SMW\Query\Cache\CacheStats;
use SMW\Query\Cache\QueryResultStore;
use SMW\Query\Cache\ResultCache;
use SMW\Query\QueryResult;
use SMW\QueryEngine;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\ObjectCache\HashBagOStuff;
use Wikimedia\ScopedCallback;

/**
 * Needs the database and the hooks of an edit: the behaviour is which query result a request or job leaves
 * in the cache.
 *
 * @covers \SMW\Query\Cache\ResultCache
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class QueryResultCacheWriteDBIntegrationTest extends SMWIntegrationTestCase {

	private const QUERY = '{{#ask: [[Queried in a job::+]] |format=list}}';

	protected function setUp(): void {
		parent::setUp();

		// It would invalidate the query result cache of an earlier test instead of this one's
		EventHandler::clear();
	}

	public function testQueryOnAPageAJobCreatedFindsThatPage(): void {
		$lbFactory = MediaWikiServices::getInstance()->getDBLoadBalancerFactory();

		// As the job runner does with a job
		$lbFactory->beginPrimaryChanges( __METHOD__ );
		$this->editPage( 'Page a job created', '[[Queried in a job::Value]] ' . self::QUERY );
		$lbFactory->commitPrimaryChanges( __METHOD__ );
		DeferredUpdates::doUpdates();

		$this->assertStringContainsString( 'Page a job created', $this->resultOnThePageAJobCreated() );
	}

	public function testResultOfAQueryInAWebRequestIsCachedOnceDeferredUpdatesRun(): void {
		$cache = new HashBagOStuff();

		$scope = DeferredUpdates::preventOpportunisticUpdates();
		$this->queryInAWebRequest( $cache );
		$isCachedBeforeDeferredUpdatesRun = $this->queryInAWebRequest( $cache )->isFromCache();
		ScopedCallback::consume( $scope );
		DeferredUpdates::doUpdates();

		$this->assertSame(
			[ false, true ],
			[ $isCachedBeforeDeferredUpdatesRun, $this->queryInAWebRequest( $cache )->isFromCache() ]
		);
	}

	public function testResultOfAQueryInARolledBackWebRequestIsNotCached(): void {
		$cache = new HashBagOStuff();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();

		$scope = DeferredUpdates::preventOpportunisticUpdates();
		$dbw->begin( __METHOD__ );
		$this->queryInAWebRequest( $cache );
		$dbw->rollback( __METHOD__ );
		ScopedCallback::consume( $scope );
		DeferredUpdates::doUpdates();

		$this->assertFalse( $this->queryInAWebRequest( $cache )->isFromCache() );
	}

	private function queryInAWebRequest( HashBagOStuff $cache ): QueryResult {
		$servicesFactory = ServicesFactory::getInstance();
		$queryFactory = $servicesFactory->getQueryFactory();
		$servicesFactory->getInMemoryPoolCache()->resetPoolCacheById( ResultCache::POOLCACHE_ID );

		$resultStore = new QueryResultStore( ResultCache::CACHE_NAMESPACE, $cache );

		$resultCache = new class( $this->getStore(), $queryFactory, $resultStore, $this->createMock( CacheStats::class ) ) extends ResultCache {
			protected function isCommandLineMode(): bool {
				return false;
			}
		};
		$query = $queryFactory->newQuery( $queryFactory->newDescriptionFactory()->newNamespaceDescription( NS_MAIN ) );
		$query->setContextPage( new WikiPage( 'Page with a query', NS_MAIN ) );
		$query->setLimit( 10 );

		$queryEngine = $this->createMock( QueryEngine::class );
		$queryEngine->method( 'getQueryResult' )->willReturn(
			$queryFactory->newQueryResult( $this->getStore(), $query, [ new WikiPage( 'Found page', NS_MAIN ) ] )
		);
		$resultCache->setQueryEngine( $queryEngine );

		return $resultCache->getQueryResult( $query );
	}

	private function resultOnThePageAJobCreated(): string {
		return MediaWikiServices::getInstance()->getParserFactory()->getInstance()->parse(
			self::QUERY,
			Title::newFromText( 'Page a job created' ),
			ParserOptions::newFromAnon()
		)->getContentHolderText();
	}

}
