<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use Article;
use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\Request\FauxRequest;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use SMW\Listener\EventListener\EventHandler;
use SMW\MediaWiki\Hooks\GetPreferences;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SetupFile;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\ApprovedRevisionTrait;
use SMW\Tests\Utils\SteppedClockTrait;
use SMW\Tests\Utils\WebRequestsTrait;
use WikiPage;

/**
 * Needs the database and a parser cache: a browser revisits a page with the time of its copy, which MediaWiki
 * compares with the times of the page and of its cached rendering.
 *
 * @covers \SMW\MediaWiki\Hooks\OutputPageCheckLastModified
 * @covers \SMW\MediaWiki\Hooks\PersonalUrls
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class PageRevisitTest extends SMWIntegrationTestCase {

	use ApprovedRevisionTrait;
	use SteppedClockTrait;
	use WebRequestsTrait;

	private const STATUS_PROPERTY = 'Has revisit status';

	private const HISTORY = [ 'action' => 'history' ];

	protected function setUp(): void {
		parent::setUp();

		// Integration tests run without a parser cache, which wikis have
		$this->overrideConfigValues( [
			MainConfigNames::ParserCacheType => CACHE_HASH,
		] );

		EventHandler::clear();
		$this->reseatHookHandlers();
	}

	protected function tearDown(): void {
		EventHandler::clear();
		ApplicationFactory::getInstance()->clear();
		$this->reseatHookHandlers();

		parent::tearDown();
	}

	public function testRevisitOfAnUnchangedPageIsNotModified(): void {
		$page = $this->createPage( 'Revisit unchanged', 'Text.' );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $page ) );
	}

	public function testRevisitAfterThePageWasRenderedAgainGetsThePage(): void {
		$page = $this->createPage( 'Revisit rendered again', 'Text.' );
		$lastModified = $this->lastModifiedOfAViewAt( 1, $page );

		$this->setClock( 2 );
		$this->newWikiPage( $page )->updateParserCache();

		$this->assertFalse( $this->revisitIsNotModifiedAt( 3, $page, $lastModified ) );
	}

	public function testRevisitAfterTheCachedRenderingExpiredGetsThePage(): void {
		$this->overrideConfigValue( MainConfigNames::ParserCacheExpireTime, 2 );
		$page = $this->createPage( 'Revisit expired', 'Text.' );
		$lastModified = $this->lastModifiedOfAViewAt( 1, $page );

		$this->assertFalse( $this->revisitIsNotModifiedAt( 5, $page, $lastModified ) );
	}

	/**
	 * @dataProvider provideRevisionParameters
	 */
	public function testRevisitOfAnOlderRevisionGetsThePage( string $parameter ): void {
		$page = $this->createPage( "Revisit $parameter", 'First text.' );
		$olderRevision = [ $parameter => $page->getLatest() ];
		$this->editAt( 1, $page, 'Second text.' );
		$lastModified = $this->lastModifiedOfAViewAt( 2, $page, $olderRevision );

		$this->assertFalse( $this->revisitIsNotModifiedAt( 3, $page, $lastModified, $olderRevision ) );
	}

	public static function provideRevisionParameters(): iterable {
		yield 'old revision' => [ 'oldid' ];
		yield 'diff' => [ 'diff' ];
	}

	public function testRevisitOfAPageWhoseApprovedRevisionIsOlderGetsThePage(): void {
		$page = $this->createPage( 'Revisit approved', 'First text.' );
		$approved = $page->getRevisionRecord();
		$this->editAt( 1, $page, 'Second text.' );
		$this->approveOnly( $approved );
		$lastModified = $this->lastModifiedOfAViewAt( 2, $page );

		$this->assertFalse( $this->revisitIsNotModifiedAt( 3, $page, $lastModified ) );
	}

	public function testRevisitOfTheRawTextOfAPageIsNotModified(): void {
		$page = $this->createPage( 'Revisit raw text', 'Text.' );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $page, [ 'action' => 'raw' ] ) );
	}

	public function testRevisitOfTheExpandedTextOfAPageGetsThePage(): void {
		$page = $this->createPage( 'Revisit expanded text', 'Text.' );

		$this->assertFalse( $this->revisitAfterAViewIsNotModified( $page, [ 'action' => 'raw', 'templates' => 'expand' ] ) );
	}

	/**
	 * @dataProvider providePagesListingStoredData
	 */
	public function testRevisitOfAPageListingStoredDataGetsThePage( int $namespace, string $text ): void {
		$page = $this->createPage( 'Revisit listing', $text, $namespace );

		$this->assertFalse( $this->revisitAfterAViewIsNotModified( $page ) );
	}

	public static function providePagesListingStoredData(): iterable {
		yield 'property page' => [ SMW_NS_PROPERTY, '[[Has type::Text]]' ];
		yield 'concept page' => [ SMW_NS_CONCEPT, '{{#concept: [[Category:Revisit concept]] }}' ];
	}

	public function testRevisitOfACategoryPageGetsThePageWhileSubcategoryChangesPropagate(): void {
		$this->changeSetting( 'smwgChangePropagationWatchlist', [ '_PVAL', '_SUBC', '_PDESC' ] );
		$page = $this->createPage( 'Revisit category', 'Text.', NS_CATEGORY );

		$this->assertFalse( $this->revisitAfterAViewIsNotModified( $page ) );
	}

	public function testRevisitOfACategoryPageIsNotModifiedWhileSubcategoryChangesDoNotPropagate(): void {
		$this->changeSetting( 'smwgChangePropagationWatchlist', [ '_PVAL', '_PDESC' ] );
		$page = $this->createPage( 'Revisit unwatched category', 'Text.', NS_CATEGORY );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $page ) );
	}

	public function testRevisitOfAPageHistoryByAUserWhoSeesTheJobQueueGetsThePage(): void {
		$user = $this->createUserWhoSeesTheJobQueue();
		$page = $this->createPage( 'Revisit job queue', 'Text.' );

		$this->assertFalse( $this->revisitAfterAViewIsNotModified( $page, self::HISTORY, $user ) );
	}

	public function testRevisitOfAPageHistoryByAnAdministratorWhileTheSetupIsIncompleteGetsThePage(): void {
		$this->setIncompleteSetupTasks( 'smw-updateentitycollation-incomplete' );
		$administrator = $this->createUser( 'sysop' );
		$page = $this->createPage( 'Revisit incomplete setup', 'Text.' );

		$this->assertFalse( $this->revisitAfterAViewIsNotModified( $page, self::HISTORY, $administrator ) );
	}

	public function testRevisitOfTheHistoryOfAPageWithoutACachedRenderingIsNotModified(): void {
		$page = $this->createPage( 'Revisit history', 'Text.' );
		$this->getServiceContainer()->getParserCache()->deleteOptionsKey( $page );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $page, self::HISTORY ) );
	}

	public function testRevisitOfAPageHistoryByAnAdministratorAfterTheSetupIsCompleteIsNotModified(): void {
		$this->setIncompleteSetupTasks();
		$administrator = $this->createUser( 'sysop' );
		$page = $this->createPage( 'Revisit complete setup', 'Text.' );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $page, self::HISTORY, $administrator ) );
	}

	public function testRevisitOfAPageHistoryByAReaderWhileTheSetupIsIncompleteIsNotModified(): void {
		$this->setIncompleteSetupTasks( 'smw-updateentitycollation-incomplete' );
		$page = $this->createPage( 'Revisit incomplete setup reader', 'Text.' );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $page, self::HISTORY ) );
	}

	public function testRevisitOfASpecialPageIsNotModified(): void {
		$this->setClock( 2 );
		$request = new FauxRequest();
		$request->setHeader( 'If-Modified-Since', wfTimestamp( TS_RFC2822, $this->timeAt( 1 ) ) );
		$context = new RequestContext();
		$context->setRequest( $request );
		$context->setTitle( SpecialPage::getTitleFor( 'Blankpage' ) );

		$this->assertTrue( $this->withoutCompressionWarnings(
			fn (): bool => $context->getOutput()->checkLastModified( $this->timeAt( 1 ) )
		) );
	}

	public function testRevisitOfAPageWithAQueryIsNotModifiedWhileWhatItQueriesIsUnchanged(): void {
		$this->trackQueryDependencies();
		[ , $listing ] = $this->createListing( 'Revisit unchanged listing' );

		$this->assertTrue( $this->revisitAfterAViewIsNotModified( $listing ) );
	}

	public function testRevisitAfterAPageThatAQueryListsChangedGetsThePage(): void {
		$this->trackQueryDependencies();
		[ $item, $listing ] = $this->createListing( 'Revisit changed listing' );
		$lastModified = $this->lastModifiedOfAViewAt( 1, $listing );

		$this->editAt( 2, $item, $this->itemWithStatus( 'Closed' ) );

		$this->assertFalse( $this->revisitIsNotModifiedAt( 3, $listing, $lastModified ) );
	}

	public function testViewAfterAPageThatAQueryListsChangedShowsTheNewValue(): void {
		$this->trackQueryDependencies();
		[ $item, $listing ] = $this->createListing( 'Revisit listing view' );
		$this->lastModifiedOfAViewAt( 1, $listing );

		$this->editAt( 2, $item, $this->itemWithStatus( 'Closed' ) );

		$this->assertStringContainsString( 'Closed', $this->viewTextAt( 3, $listing ) );
	}

	private function createPage( string $name, string $text, int $namespace = NS_MAIN ): WikiPage {
		$page = $this->getNonexistingTestPage( Title::makeTitle( $namespace, $name ) );
		$this->editAt( 0, $page, $text );

		return $page;
	}

	private function createUserWhoSeesTheJobQueue(): User {
		$this->changeSetting( 'smwgJobQueueWatchlist', [ 'smw.update' ] );
		$user = $this->createUser( 'smwcurator' );

		$userOptionsManager = $this->getServiceContainer()->getUserOptionsManager();
		$userOptionsManager->setOption( $user, GetPreferences::VIEW_JOBQUEUE_WATCHLIST, true );
		$userOptionsManager->saveOptions( $user );

		return $user;
	}

	private function setIncompleteSetupTasks( string ...$tasks ): void {
		$setupFile = $this->createStub( SetupFile::class );
		$setupFile->method( 'findIncompleteTasks' )->willReturn( $tasks );

		$this->testEnvironment->registerObject( 'SetupFile', $setupFile );
		$this->getServiceContainer()->resetServiceForTesting( 'SMW.SetupFile' );
	}

	/**
	 * Before the views: the user's touched time is one of those MediaWiki compares
	 */
	private function createUser( string $group ): User {
		$this->setClock( 0 );

		return $this->getMutableTestUser( [ $group ] )->getUser();
	}

	/**
	 * The test environment changes the settings of the services that setUp() replaced
	 */
	private function changeSetting( string $key, mixed $value ): void {
		$this->testEnvironment->addConfiguration( $key, $value );
		ApplicationFactory::getInstance()->getSettings()->set( $key, $value );
	}

	private function trackQueryDependencies(): void {
		$this->changeSetting( 'smwgEnabledQueryDependencyLinksStore', true );
		$this->useReplacedServices();
	}

	/**
	 * @return WikiPage[] the item and the page whose query lists it
	 */
	private function createListing( string $name ): array {
		$item = $this->createPage( "$name item", $this->itemWithStatus( 'Open' ) );
		$listing = $this->createPage( $name, "{{#ask: [[$name item]] |?" . self::STATUS_PROPERTY . ' }}' );

		return [ $item, $listing ];
	}

	private function itemWithStatus( string $status ): string {
		return '[[' . self::STATUS_PROPERTY . '::' . $status . ']]';
	}

	private function revisitAfterAViewIsNotModified( WikiPage $page, array $query = [], ?User $user = null ): bool {
		$lastModified = $this->lastModifiedOfAViewAt( 1, $page, $query, $user );

		return $this->revisitIsNotModifiedAt( 2, $page, $lastModified, $query, $user );
	}

	private function lastModifiedOfAViewAt( int $second, WikiPage $page, array $query = [], ?User $user = null ): string {
		$output = $this->requestAt( $second, $page, new FauxRequest( $query ), $user )->getOutput();
		$output->sendCacheControl();

		return $output->getRequest()->response()->getHeader( 'Last-Modified' );
	}

	private function revisitIsNotModifiedAt(
		int $second,
		WikiPage $page,
		string $lastModified,
		array $query = [],
		?User $user = null
	): bool {
		$request = new FauxRequest( $query );
		$request->setHeader( 'If-Modified-Since', $lastModified );

		return $this->requestAt( $second, $page, $request, $user )->getRequest()->response()->getStatusCode() === 304;
	}

	private function viewTextAt( int $second, WikiPage $page ): string {
		return $this->requestAt( $second, $page, new FauxRequest(), null )->getOutput()->getHTML();
	}

	/**
	 * A request of its own, which starts without the caches this one filled, by an anonymous reader unless a user is
	 * given
	 */
	private function requestAt( int $second, WikiPage $page, FauxRequest $request, ?User $user ): RequestContext {
		$this->setClock( $second );
		$this->getStore()->clear();
		$this->getServiceContainer()->resetServiceForTesting( 'ParserOutputAccess' );
		$this->reseatHookHandlers();

		$context = new RequestContext();
		$context->setRequest( $request );
		$context->setTitle( $page->getTitle() );

		if ( $user !== null ) {
			$context->setUser( $user );
		}

		$article = Article::newFromTitle( $page->getTitle(), $context );
		$context->setWikiPage( $article->getPage() );
		$action = $this->getServiceContainer()->getActionFactory()->getAction( $context->getActionName(), $article, $context );

		// The raw text goes straight to the output
		ob_start();
		$this->withoutCompressionWarnings( static fn () => $action->show() );
		ob_end_clean();
		DeferredUpdates::doUpdates();

		return $context;
	}

	/**
	 * MediaWiki 1.43 turns off output compression for a 304, which warns once PHPUnit has written output
	 */
	private function withoutCompressionWarnings( callable $request ): mixed {
		$previous = set_error_handler(
			static function ( int $level, string $message, ...$location ) use ( &$previous ): bool {
				return str_contains( $message, 'zlib.output_compression' ) ||
					( $previous !== null && (bool)$previous( $level, $message, ...$location ) );
			}
		);

		try {
			return $request();
		} finally {
			restore_error_handler();
		}
	}

}
