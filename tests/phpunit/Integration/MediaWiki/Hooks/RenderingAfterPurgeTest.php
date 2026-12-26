<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Content\Content;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\Parser\ParserOutput;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage as WikiPageItem;
use SMW\DataModel\SemanticData;
use SMW\Listener\EventListener\EventHandler;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\WebRequestsTrait;
use Wikimedia\Timestamp\ConvertibleTimestamp;
use WikiPage;

/**
 * Needs the database and a parser cache: a purge renders the page into the cache, and the store update of its data
 * decides whether the next view renders the page again.
 *
 * @covers \SMW\MediaWiki\Hooks\ArticlePurge
 * @covers \SMW\MediaWiki\Hooks\ParserCacheSaveComplete
 * @covers \SMW\MediaWiki\PageRendering
 * @covers \SMW\MediaWiki\PurgedPages
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class RenderingAfterPurgeTest extends SMWIntegrationTestCase {

	use WebRequestsTrait;

	private const STATUS_PROPERTY = 'Has purge rendering status';

	protected function setUp(): void {
		parent::setUp();

		// Integration tests run without a parser cache, which wikis have
		$this->overrideConfigValue( MainConfigNames::ParserCacheType, CACHE_HASH );
		ApplicationFactory::getInstance()->getSettings()->set( 'smwgAutoRefreshOnPurge', true );
		$this->useReplacedServices();

		// The store of integration tests gets none of the options that the SMW.Store service sets
		$this->getStore()->setOption( 'smwgAutoRefreshSubject', true );
	}

	protected function tearDown(): void {
		// A test that ends at the response of its purge leaves the rest of its request to finish
		DeferredUpdates::doUpdates();
		ConvertibleTimestamp::setFakeTime( false );
		// So that later tests do not get listeners holding this test's EntityCache
		EventHandler::clear();
		ApplicationFactory::getInstance()->clear();
		$this->reseatHookHandlers();

		parent::tearDown();
	}

	public function testPurgeAndTheViewAfterItParseThePageOnce(): void {
		$page = $this->createPage( 'Purge rendering once', $this->listingOpenPages() );
		$parses = 0;
		$this->countParses( $parses );

		$this->purgeInTheSameSecond( $page );
		$this->view( $page );

		$this->assertSame( 1, $parses );
	}

	public function testPurgeOfOnePageCachesItsRenderingBeforeTheResponse(): void {
		$page = $this->createPage( 'Purge rendering before response', $this->listingOpenPages() );
		ConvertibleTimestamp::setFakeTime( '20370101000000' );

		$this->purgeUntilTheResponse( $page );

		$this->assertTrue( $this->hasCachedRendering( $page ) );
	}

	public function testViewOfAQueryPurgedWithAPageItFindsListsThatPage(): void {
		$query = $this->createPage( 'Purge rendering open tasks', $this->listingOpenPages() );
		$task = $this->createPage( 'Purge rendering task', '[[' . self::STATUS_PROPERTY . '::Open]]' );
		$this->storeOtherStatus( $task, 'Closed' );
		ConvertibleTimestamp::setFakeTime( '20370101000000' );

		$this->purgeUntilTheResponse( $query, $task );
		$this->finishTheRequest();

		$this->assertStringContainsString( 'Purge rendering task', $this->viewText( $query ) );
	}

	public function testViewOfAQueryPurgedWithLinksUpdateWithAPageItFindsListsThatPage(): void {
		$query = $this->createPageBeforeThePurge( 'Purge rendering links update tasks', $this->listingOpenPages() );
		$task = $this->createPageBeforeThePurge( 'Purge rendering links update task', '[[' . self::STATUS_PROPERTY . '::Open]]' );
		$this->storeOtherStatus( $task, 'Closed' );

		$this->purgeWithLinksUpdateUntilTheResponse( $query, $task );
		$this->waitForTheNextSecond();
		$this->finishTheRequest();

		$this->assertStringContainsString( 'Purge rendering links update task', $this->viewText( $query ) );
	}

	public function testViewOfAQueryPurgedOnTheCommandLineBeforeAPageItFindsListsThatPage(): void {
		$query = $this->createPage( 'Purge rendering command line tasks', $this->listingOpenPages() );
		$task = $this->createPage( 'Purge rendering command line task', '[[' . self::STATUS_PROPERTY . '::Open]]' );
		$this->storeOtherStatus( $task, 'Closed' );
		ConvertibleTimestamp::setFakeTime( '20370101000000' );

		$this->purgeOnTheCommandLine( $query );
		$this->purgeOnTheCommandLine( $task );

		$this->assertStringContainsString( 'Purge rendering command line task', $this->viewText( $query ) );
	}

	/**
	 * MediaWiki refreshes the counts of a category after the purge, which the rendering shows; a test cannot make them
	 * stale, since the parser keeps the counts it read in the process
	 */
	public function testPurgeOfACategoryLeavesItsRenderingToTheView(): void {
		$category = $this->createPage( 'Category:Purge rendering category', $this->listingOpenPages() );
		ConvertibleTimestamp::setFakeTime( '20370101000000' );

		$this->purgeUntilTheResponse( $category );

		$this->assertFalse( $this->hasCachedRendering( $category ) );
	}

	public function testPurgeOfAPageThatTheParserCacheRefusesParsesItOnce(): void {
		$page = $this->createPage( 'Purge rendering uncacheable', $this->listingOpenPages() );
		$this->setTemporaryHook( 'ContentAlterParserOutput', static function ( Content $content, $title, ParserOutput $parserOutput ): void {
			$parserOutput->updateCacheExpiry( 0 );
		}, false );
		$parses = 0;
		$this->countParses( $parses );

		$this->purgeInTheSameSecond( $page );

		$this->assertSame( 1, $parses );
	}

	/**
	 * A rendering of a page without annotations, categories or queries holds no data under Parsoid, and one of an
	 * empty page under either parser
	 */
	public function testPurgeOfAPageWithoutDataParsesItOnce(): void {
		$page = $this->createPage( 'Purge rendering empty', '' );
		$parses = 0;
		$this->countParses( $parses );

		$this->purgeInTheSameSecond( $page );

		$this->assertSame( 1, $parses );
	}

	public function testViewOfTheReaderWhoPurgedAPageInAnotherLanguageUsesTheRenderingOfThePurge(): void {
		$page = $this->createPageWithAnAnnotationError( 'Purge rendering other language' );
		$this->setUserLang( 'de' );

		$this->purgeInTheSameSecond( $page );

		$this->assertSame( 0, $this->parsesToView( $page ) );
	}

	public function testViewAfterAPurgeWhoseStoreUpdateEndsInALaterSecondUsesTheRenderingOfThePurge(): void {
		$page = $this->createPageBeforeThePurge( 'Purge rendering later store', $this->listingOpenPages() );
		$this->endStoreUpdatesInTheNextSecond();

		$this->purgeUntilTheResponse( $page );
		$this->finishTheRequest();

		$this->assertSame( 0, $this->parsesToView( $page ) );
	}

	public function testViewAfterAPurgeWithLinksUpdateWhoseStoreUpdateEndsInALaterSecondUsesItsRendering(): void {
		$page = $this->createPageBeforeThePurge( 'Purge rendering links update', $this->listingOpenPages() );
		$this->endStoreUpdatesInTheNextSecond();

		$this->purgeWithLinksUpdateUntilTheResponse( $page );
		$this->finishTheRequest();

		$this->assertSame( 0, $this->parsesToView( $page ) );
	}

	public function testViewAfterAPurgeShowsTheValueThePageShowsOfItself(): void {
		$page = $this->createPage( 'Purge rendering own value', $this->showingItsOwnStatus( 'Own' ) );
		$this->storeOtherStatus( $page, 'Outdated' );

		$this->purgeInTheSameSecond( $page );

		$this->assertStringContainsString( '>Own</a>', $this->viewText( $page ) );
	}

	private function listingOpenPages(): string {
		return '{{#ask: [[' . self::STATUS_PROPERTY . '::Open]] |format=list |default=None }}';
	}

	/**
	 * The error is shown in the reader's interface language, so the rendering is cached for each
	 */
	private function createPageWithAnAnnotationError( string $name ): WikiPage {
		$this->createPage( 'Property:Has purge rendering number', '[[Has type::Number]]' );

		return $this->createPage( $name, '[[Has purge rendering number::abc]]' );
	}

	private function showingItsOwnStatus( string $status ): string {
		return '{{#set: ' . self::STATUS_PROPERTY . '=' . $status . ' }}Shown: {{#show: {{FULLPAGENAME}} |?' .
			self::STATUS_PROPERTY . ' }}';
	}

	private function storeOtherStatus( WikiPage $page, string $status ): void {
		$semanticData = new SemanticData( WikiPageItem::newFromTitle( $page->getTitle() ) );
		$semanticData->addPropertyObjectValue(
			Property::newFromUserLabel( self::STATUS_PROPERTY ),
			new WikiPageItem( $status, NS_MAIN )
		);

		$this->getStore()->updateData( $semanticData );
	}

	private function createPage( string $name, string $text ): WikiPage {
		$page = $this->getNonexistingTestPage( $name );
		$this->editPage( $page, $text );
		DeferredUpdates::doUpdates();
		$this->runJobs( [ 'minJobs' => 0 ] );

		return $page;
	}

	/**
	 * An edit also purges what the parser cache saves in its second, which the purge would render in
	 */
	private function createPageBeforeThePurge( string $name, string $text ): WikiPage {
		ConvertibleTimestamp::setFakeTime( '20200101000000' );
		$page = $this->createPage( $name, $text );
		ConvertibleTimestamp::setFakeTime( false );

		return $page;
	}

	/**
	 * MediaWiki's clock stands still ahead of the real one: the rendering and the store update share its second, and a
	 * purge by the real clock, as the purge marks the page touched, lands before it
	 */
	private function purgeInTheSameSecond( WikiPage $page ): void {
		ConvertibleTimestamp::setFakeTime( '20370101000000' );
		$this->purgeUntilTheResponse( $page );
		$this->finishTheRequest();
	}

	/**
	 * On the command line, deferred updates run as soon as they are queued, as purgePage.php has them
	 */
	private function purgeOnTheCommandLine( WikiPage $page ): void {
		$this->getServiceContainer()->getWikiPageFactory()->newFromTitle( $page->getTitle() )->doPurge();
		DeferredUpdates::doUpdates();
	}

	/**
	 * The purge marks the page touched by the real clock, in seconds, so a purge of its rendering in the next second
	 * replaces it
	 */
	private function waitForTheNextSecond(): void {
		time_sleep_until( time() + 1 );
	}

	/**
	 * Starting at the beginning of a second leaves the rendering of the purge and its mark of the page as touched in
	 * that second, however slowly the test runs
	 */
	private function endStoreUpdatesInTheNextSecond(): void {
		$this->setTemporaryHook( 'SMW::Store::BeforeDataUpdateComplete', function (): void {
			$this->waitForTheNextSecond();
		}, false );
		$this->waitForTheNextSecond();
	}

	private function hasCachedRendering( WikiPage $page ): bool {
		$viewedPage = $this->viewedPage( $page );

		return $this->getServiceContainer()->getParserOutputAccess()->getCachedParserOutput(
			$viewedPage,
			$this->readerOptions()
		) !== null;
	}

}
