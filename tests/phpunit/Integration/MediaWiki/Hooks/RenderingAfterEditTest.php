<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use RefreshLinksJob;
use SMW\DataItems\WikiPage as WikiPageItem;
use SMW\Listener\EventListener\EventHandler;
use SMW\Query\QueryProcessor;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\SMWDeclarativeHookReseater;
use Wikimedia\Parsoid\Parsoid;
use Wikimedia\Rdbms\IDBAccessObject;
use Wikimedia\Timestamp\ConvertibleTimestamp;
use WikiPage;

/**
 * Needs the database and a parser cache: an edit renders the page into the cache, and the store update of its data
 * decides whether the next view renders the page again.
 *
 * @covers \SMW\MediaWiki\CachedRenderings
 * @covers \SMW\MediaWiki\Hooks\AfterQueryResultLookupComplete
 * @covers \SMW\MediaWiki\Hooks\LinksUpdateComplete
 * @covers \SMW\MediaWiki\Hooks\ParserCacheSaveComplete
 * @covers \SMW\MediaWiki\Outputs
 * @covers \SMW\MediaWiki\PageRendering
 * @covers \SMW\MediaWiki\PageUpdater
 * @covers \SMW\SQLStore\SQLStoreUpdater
 * @covers \SMW\Store
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class RenderingAfterEditTest extends SMWIntegrationTestCase {

	private const STATUS_PROPERTY = 'Has rendering status';

	protected function setUp(): void {
		parent::setUp();

		// Integration tests run without a parser cache, which wikis have, and expire renderings from before they started
		$this->overrideConfigValues( [
			MainConfigNames::ParserCacheType => CACHE_HASH,
			MainConfigNames::CacheEpoch => '20190101000000',
		] );
		$this->useReplacedServices();

		// The store of integration tests gets none of the options that the SMW.Store service sets
		$this->getStore()->setOption( 'smwgAutoRefreshSubject', true );
	}

	protected function tearDown(): void {
		ConvertibleTimestamp::setFakeTime( false );
		// So that later tests do not get listeners holding this test's EntityCache
		EventHandler::clear();
		ApplicationFactory::getInstance()->clear();
		$this->reseatHookHandlers();

		parent::tearDown();
	}

	public function testViewAfterATextEditOfAPageWithAQueryUsesTheRenderingOfTheEdit(): void {
		$page = $this->createPage( 'Rendering after edit query', '{{#ask: [[' . self::STATUS_PROPERTY . '::Open]] }}' );

		$this->editEndingInALaterSecond( $page, '{{#ask: [[' . self::STATUS_PROPERTY . '::Open]] }} More text.' );

		$this->assertSame( 0, $this->parsesToView( $page ) );
	}

	public function testViewAfterADataEditOfAPageWithoutAQueryUsesTheRenderingOfTheEdit(): void {
		$page = $this->createPage( 'Rendering after edit data', '[[' . self::STATUS_PROPERTY . '::Open]]' );

		$this->editEndingInALaterSecond( $page, '[[' . self::STATUS_PROPERTY . '::Closed]]' );

		$this->assertSame( 0, $this->parsesToView( $page ) );
	}

	public function testViewAfterAnEditShowsTheNewValueThePageShowsOfItself(): void {
		$page = $this->createPage( 'Rendering after edit own value', $this->showingItsOwnStatus( 'Open' ) );

		$this->editEndingInTheSameSecond( $page, $this->showingItsOwnStatus( 'Closed' ) );

		$this->assertStringContainsString( 'Closed', $this->viewText( $page ) );
	}

	/**
	 * @dataProvider parserProvider
	 */
	public function testViewAfterAnEditShowsTheNewResultOfAQueryAnotherExtensionRunsForThePage( bool $parsoid ): void {
		$this->useParser( $parsoid );
		$this->setTemporaryHook( 'ParserFirstCallInit', function ( Parser $parser ): void {
			$parser->setHook( 'closedpages', fn ( $input, array $args, Parser $parser ): string => $this->closedPages() );
		}, false );
		$page = $this->createPage( 'Rendering after edit extension query', $this->listingClosedPages( 'Open' ) );

		$this->editEndingInTheSameSecond( $page, $this->listingClosedPages( 'Closed' ) );

		$this->assertStringContainsString( 'Closed: Rendering after edit extension query', $this->viewText( $page ) );
	}

	public function testViewAfterRefreshingThePagesOfATemplateShowsNewQueryResults(): void {
		$this->createPage( 'Template:Rendering refresh box', 'Box' );
		$page = $this->createPage(
			'Rendering refresh',
			'{{Rendering refresh box}} {{#ask: [[' . self::STATUS_PROPERTY . '::Fresh]] |format=list |default=None }}'
		);
		$this->cacheARenderingThatAPurgeReplaces( $page );
		$this->createPage( 'Rendering refresh fresh', '[[' . self::STATUS_PROPERTY . '::Fresh]]' );

		$this->refreshThroughItsTemplate( $page, 'Template:Rendering refresh box' );

		$this->assertStringContainsString( 'Rendering refresh fresh', $this->viewText( $page ) );
	}

	/**
	 * @dataProvider parserProvider
	 */
	public function testViewAfterATextEditShowsTheNewModificationDateThePageShowsOfItself( bool $parsoid ): void {
		$this->useParser( $parsoid );
		$text = 'Modified: {{#show: {{FULLPAGENAME}} |?Modification date }}';
		$page = $this->createPage( 'Rendering after edit modification date', $text );

		$this->editEndingInTheSameSecond( $page, $text . ' More text.' );

		$this->assertStringContainsString( '2037', $this->viewText( $page ) );
	}

	public function testViewAfterAnEditOfTheSortKeyShowsTheQueryResultsInTheirNewOrder(): void {
		$list = '[[Category:Rendering sorted]]{{#ask: [[Category:Rendering sorted]] |format=list }}';
		$this->createPage( 'Rendering sorted A', '[[Category:Rendering sorted]]' );
		$this->createPage( 'Rendering sorted C', '[[Category:Rendering sorted]]' );
		$page = $this->createPage( 'Rendering sorted B', $list );

		$this->editEndingInTheSameSecond( $page, '{{DEFAULTSORT:Z}}' . $list );

		$text = $this->viewText( $page );
		$this->assertLessThan( strpos( $text, 'Rendering sorted B' ), strpos( $text, 'Rendering sorted C' ) );
	}

	public function testViewAfterAnEditOfASubobjectSortKeyShowsTheQueryResultsInTheirNewOrder(): void {
		$page = $this->createPage( 'Rendering sorted subobjects', $this->listingSubobjectsSortedBy( 'A', 'M' ) );

		$this->editEndingInTheSameSecond( $page, $this->listingSubobjectsSortedBy( 'Z', 'M' ) );

		$text = $this->viewText( $page );
		$this->assertLessThan( strpos( $text, '#first' ), strpos( $text, '#second' ) );
	}

	public function testViewAfterCreatingAPageWhoseQueryFindsItselfListsIt(): void {
		$page = $this->getNonexistingTestPage( 'Rendering creation' );

		// Without the query profile that @notrace turns off, the page stores nothing but its modification date
		$this->editEndingInTheSameSecond( $page, '{{#ask: [[~Rendering creation*]] |@notrace |format=list |default=None }}' );

		$this->assertStringContainsString( 'Rendering creation', $this->viewText( $page ) );
	}

	public function testViewAfterAnEditOfAnExemptPropertySpecificationShowsTheValueThatThePageAnnotates(): void {
		ApplicationFactory::getInstance()->getSettings()->set(
			'smwgQueryDependencyPropertyExemptionList',
			[ '_MDAT', '_PEFU' ]
		);
		$page = $this->createPage( 'Property:Rendering id', $this->identifierProperty( 'https://a.example/$1' ) );

		$this->editEndingInTheSameSecond( $page, $this->identifierProperty( 'https://b.example/$1' ) );

		$this->assertStringContainsString( 'https://b.example/42', $this->viewText( $page ) );
	}

	public function testViewAfterAnEditOfAnExemptCategoryMembershipShowsTheNewResultOfAQueryForTheCategory(): void {
		$settings = ApplicationFactory::getInstance()->getSettings();
		$settings->set(
			'smwgQueryDependencyPropertyExemptionList',
			[ ...$settings->get( 'smwgQueryDependencyPropertyExemptionList' ), '_INST' ]
		);
		$page = $this->createPage( 'Rendering categorized', $this->inCategoryListingOpenPages( 'Rendering closed' ) );

		$this->editEndingInTheSameSecond( $page, $this->inCategoryListingOpenPages( 'Rendering open' ) );

		$this->assertStringContainsString( 'Rendering categorized', $this->viewText( $page ) );
	}

	public function testViewOfAPageWithADebugQueryShowsTheDebugOutput(): void {
		$page = $this->createPage(
			'Rendering debug query',
			'{{#ask: [[' . self::STATUS_PROPERTY . '::Open]] |format=debug }}'
		);

		$this->assertStringContainsString( 'Debug output', $this->viewText( $page ) );
	}

	public static function parserProvider(): iterable {
		yield 'legacy parser' => [ false ];
		yield 'Parsoid' => [ true ];
	}

	private function showingItsOwnStatus( string $status ): string {
		return '{{#set: ' . self::STATUS_PROPERTY . '=' . $status . ' }}Shown: {{#show: {{FULLPAGENAME}} |?' .
			self::STATUS_PROPERTY . ' }}';
	}

	private function listingSubobjectsSortedBy( string $first, string $second ): string {
		return '{{#subobject: first |' . self::STATUS_PROPERTY . '=Open |@sortkey=' . $first . ' }}' .
			'{{#subobject: second |' . self::STATUS_PROPERTY . '=Open |@sortkey=' . $second . ' }}' .
			'{{#ask: [[-Has subobject::{{FULLPAGENAME}}]] |format=list }}';
	}

	private function inCategoryListingOpenPages( string $category ): string {
		return '[[Category:' . $category . ']] {{#ask: [[Category:Rendering open]] |format=list |default=None }}';
	}

	private function identifierProperty( string $formatterUri ): string {
		return '[[Has type::External identifier]] [[External formatter uri::' . $formatterUri . ']] Example: ' .
			'[[Rendering id::42]]';
	}

	private function listingClosedPages( string $status ): string {
		return '{{#set: ' . self::STATUS_PROPERTY . '=' . $status . ' }}<closedpages/>';
	}

	/**
	 * What an extension such as Semantic Scribunto does, which queries the store itself
	 */
	private function closedPages(): string {
		$query = QueryProcessor::createQuery(
			'[[' . self::STATUS_PROPERTY . '::Closed]]',
			QueryProcessor::getProcessedParams( [ 'limit' => 10 ] ),
			QueryProcessor::INLINE_QUERY,
			'',
			[]
		);

		$titles = array_map(
			static fn ( WikiPageItem $page ): string => $page->getTitle()->getPrefixedText(),
			$this->getStore()->getQueryResult( $query )->getResults()
		);

		return 'Closed: ' . implode( ', ', $titles );
	}

	private function useParser( bool $parsoid ): void {
		if ( $parsoid && version_compare( Parsoid::version(), '0.24', '<' ) ) {
			$this->markTestSkipped( 'SMW reads Parsoid output from Parsoid 0.24 (MediaWiki 1.47) on' );
		}

		$this->overrideConfigValues( [ 'UseParsoidParser' => $parsoid, 'UseParsoidLinksUpdate' => null ] );
		$this->useReplacedServices();
	}

	/**
	 * A change of configuration replaces MediaWiki's services
	 */
	private function useReplacedServices(): void {
		$this->reseatHookHandlers();

		// Its listeners hold the services of the test that first dispatched an event, including an EntityCache other
		// than the one this test reads
		EventHandler::clear();

		// The tests run with a query result cache, which keeps results from before an edit
		ApplicationFactory::getInstance()->getResultCache()->disableCache();
	}

	private function reseatHookHandlers(): void {
		( new SMWDeclarativeHookReseater(
			MediaWikiServices::getInstance()->getHookContainer()
		) )->reseatDeclarativeHandlers();
	}

	private function createPage( string $name, string $text ): WikiPage {
		$page = $this->getNonexistingTestPage( $name );
		$this->editPage( $page, $text );
		DeferredUpdates::doUpdates();
		$this->runJobs( [ 'minJobs' => 0 ] );

		return $page;
	}

	/**
	 * MediaWiki's clock stands still behind the real one, which Title::invalidateCache() purges by unless given a time:
	 * any purge lands in a later second than the revision and its rendering
	 */
	private function editEndingInALaterSecond( WikiPage $page, string $text ): void {
		ConvertibleTimestamp::setFakeTime( '20200101000000' );
		$this->editInWebRequest( $page, $text );
	}

	/**
	 * MediaWiki's clock stands still ahead of the real one: the revision, its rendering and the store update share its
	 * second, and a purge by the real clock lands before it. It stays before 2038, where TIMESTAMP columns such as
	 * cl_timestamp end on MySQL and on MariaDB before 11.5.
	 */
	private function editEndingInTheSameSecond( WikiPage $page, string $text ): void {
		ConvertibleTimestamp::setFakeTime( '20370101000000' );
		$this->editInWebRequest( $page, $text );
	}

	/**
	 * A purge marks the page as touched by the real clock, in seconds. The rendering is made after the second the save
	 * of the page touched it, and a purge in the next second replaces it.
	 */
	private function cacheARenderingThatAPurgeReplaces( WikiPage $page ): void {
		sleep( 2 );
		$this->view( $page );
		sleep( 1 );
	}

	/**
	 * The job that a refresh of the pages using a template, as by action=purge&forcerecursivelinkupdate=1, runs for
	 * each of them
	 */
	private function refreshThroughItsTemplate( WikiPage $page, string $template ): void {
		( new RefreshLinksJob(
			$page->getTitle(),
			RefreshLinksJob::newRootJobParams( 'refreshlinks:templatelinks:' . $template ) + [ 'triggeredRecursive' => true ]
		) )->run();
		DeferredUpdates::doUpdates();
	}

	/**
	 * Deferred updates wait for the end of a web request
	 */
	private function editInWebRequest( WikiPage $page, string $text ): void {
		$updatesWait = DeferredUpdates::preventOpportunisticUpdates();
		$this->editPage( $page, $text );
		unset( $updatesWait );

		DeferredUpdates::doUpdates( DeferredUpdates::PRESEND );
		DeferredUpdates::doUpdates( DeferredUpdates::POSTSEND );
	}

	private function parsesToView( WikiPage $page ): int {
		$parses = 0;
		$this->setTemporaryHook( 'ContentAlterParserOutput', static function () use ( &$parses ): void {
			$parses++;
		}, false );

		$this->view( $page );

		return $parses;
	}

	private function viewText( WikiPage $page ): string {
		return $this->view( $page )->getContentHolderText();
	}

	private function view( WikiPage $page ): ParserOutput {
		$viewedPage = $this->getServiceContainer()->getWikiPageFactory()->newFromTitle( $page->getTitle() );
		$viewedPage->loadPageData( IDBAccessObject::READ_LATEST );

		// A view is a request of its own, which starts without the caches this one filled
		$this->getStore()->clear();
		$this->getServiceContainer()->resetServiceForTesting( 'ParserOutputAccess' );

		return $this->getServiceContainer()->getParserOutputAccess()
			->getParserOutput( $viewedPage, ParserOptions::newFromAnon() )
			->getValue();
	}

}
