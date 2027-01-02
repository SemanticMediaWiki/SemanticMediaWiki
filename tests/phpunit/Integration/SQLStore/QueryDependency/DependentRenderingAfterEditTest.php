<?php

namespace SMW\Tests\Integration\SQLStore\QueryDependency;

use Article;
use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage as SmwWikiPage;
use SMW\DataModel\SemanticData;
use SMW\Listener\EventListener\EventHandler;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\SteppedClockTrait;
use SMW\Tests\Utils\WebRequestsTrait;
use Wikimedia\ScopedCallback;
use WikiPage;

/**
 * Needs the database and a parser cache: a view of a page with a query checks its cached rendering against the
 * changes of the pages and properties the query depends on.
 *
 * @covers \SMW\DependencyValidator
 * @covers \SMW\SQLStore\PropertyTableUpdater
 * @covers \SMW\SQLStore\QueryDependency\DependencyLinksValidator
 * @covers \SMW\SQLStore\QueryDependency\QueryDependencyLinksStore
 * @covers \SMW\SQLStore\QueryDependency\QueryResultDependencyListResolver
 * @covers \SMW\SQLStore\RedirectUpdater
 * @covers \SMW\SQLStore\SQLStoreUpdater
 * @covers \SMW\SQLStore\TableFieldUpdater
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class DependentRenderingAfterEditTest extends SMWIntegrationTestCase {

	use SteppedClockTrait;
	use WebRequestsTrait;

	private const STATUS_PROPERTY = 'Has dependent status';

	private const DASHBOARD = '{{#ask: [[' . self::STATUS_PROPERTY . '::+]] |?' . self::STATUS_PROPERTY . ' |?Category |format=list }}';

	private const TASK_DASHBOARD = '{{#ask: [[Category:Dependent project]] |?Has subobject.' . self::STATUS_PROPERTY . ' |format=list }}';

	protected function setUp(): void {
		parent::setUp();

		// Integration tests run without a parser cache, which wikis have
		$this->overrideConfigValues( [
			MainConfigNames::ParserCacheType => CACHE_HASH,
		] );
		$this->testEnvironment->addConfiguration( 'smwgEnabledQueryDependencyLinksStore', true );

		// Its listeners hold the services of the test that first dispatched an event
		EventHandler::clear();
		$this->reseatHookHandlers();
	}

	protected function tearDown(): void {
		EventHandler::clear();
		ApplicationFactory::getInstance()->clear();
		$this->reseatHookHandlers();

		parent::tearDown();
	}

	public function testViewAfterATextEditOfAListedPageUsesTheCachedRendering(): void {
		[ $item, $dashboard ] = $this->createDashboardListing( 'Text edit', $this->itemWithStatus( 'Open' ), self::DASHBOARD );

		$this->editAt( 2, $item, $this->itemWithStatus( 'Open' ) . ' More text.' );

		$this->assertSame( 0, $this->parsesToViewAt( 3, $dashboard ) );
	}

	public function testViewAfterADataEditOfAListedPageShowsTheNewValue(): void {
		[ $item, $dashboard ] = $this->createDashboardListing( 'Data edit', $this->itemWithStatus( 'Open' ), self::DASHBOARD );

		$this->editAt( 2, $item, $this->itemWithStatus( 'Closed' ) );

		$this->assertStringContainsString( 'Closed', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterAnEditInTheSecondOfAnEarlierViewShowsTheNewValue(): void {
		[ $item, $dashboard ] = $this->createDashboardListing( 'Same second', $this->itemWithStatus( 'Open' ), self::DASHBOARD );
		$this->editAt( 2, $item, $this->itemWithStatus( 'Waiting' ) );
		$this->viewAt( 3, $dashboard );

		$this->editAt( 3, $item, $this->itemWithStatus( 'Closed' ) );

		$this->assertStringContainsString( 'Closed', $this->viewAt( 4, $dashboard ) );
	}

	/**
	 * @dataProvider queryProvider
	 */
	public function testViewAfterAnEditDuringAnEarlierViewShowsTheNewValue( string $name, string $query ): void {
		[ $item, $dashboard ] = $this->createDashboardListing( $name, $this->itemWithStatus( 'Open' ), $query );
		$this->editAt( 2, $item, $this->itemWithStatus( 'Waiting' ) );

		$this->viewAt( 3, $dashboard, function () use ( $item ): void {
			$this->setClock( 5 );
			$this->storeStatus( $item, 'Closed' );
			$this->setClock( 7 );
		} );

		$this->assertStringContainsString( 'Closed', $this->viewAt( 8, $dashboard ) );
	}

	public static function queryProvider(): iterable {
		yield '#ask' => [ 'During view', self::DASHBOARD ];
		yield '#show' => [ 'During show', '{{#show: Dependent item During show |?' . self::STATUS_PROPERTY . ' }}' ];
	}

	public function testPageWithAQueryForTheCurrentTimeIsRenderedOnceAfterItsOwnEdit(): void {
		$this->editAt( -3, $this->getNonexistingTestPage( 'Dependent item Current time' ), $this->itemWithStatus( 'Open' ) );
		$dashboard = $this->getNonexistingTestPage( 'Dependent dashboard Current time' );
		$this->setClock( 0 );
		$this->editInWebRequest(
			$dashboard,
			'{{#ask: [[' . self::STATUS_PROPERTY . '::+]] [[Modification date::<{{CURRENTTIMESTAMP}}]] }}'
		);
		$this->viewAt( 2, $dashboard );

		$this->assertSame( 0, $this->parsesToViewAt( 4, $dashboard ) );
	}

	/**
	 * @dataProvider sharedPageProvider
	 */
	public function testViewOfAPageThatQueriesItsOwnUsesFindsANewOne( Title $title, string $text, string $use ): void {
		$this->editAt( -3, $this->getNonexistingTestPage( 'Dependent first use in ' . $title->getNsText() ), $use );
		$page = $this->getNonexistingTestPage( $title );
		$this->createDashboard( $page, $text );

		$this->editAt( 2, $this->getNonexistingTestPage( 'Dependent second use in ' . $title->getNsText() ), $use );

		// The first view of an outdated property page still shows the old rendering
		$this->viewAt( 3, $page );

		// SMW and MediaWiki list the uses below the text of the page as well
		$this->assertMatchesRegularExpression(
			'/Uses: Dependent first use in \w+, Dependent second use in/',
			strip_tags( $this->viewAt( 5, $page ) )
		);
	}

	public static function sharedPageProvider(): iterable {
		yield 'property' => [
			Title::makeTitle( SMW_NS_PROPERTY, 'Has dependent use' ),
			'Uses: {{#ask: [[Has dependent use::+]] |format=list |link=none }}',
			'[[Has dependent use::Yes]]'
		];
		yield 'category' => [
			Title::makeTitle( NS_CATEGORY, 'Dependent use' ),
			'Uses: {{#ask: [[Category:Dependent use]] |format=list |link=none }}',
			'[[Category:Dependent use]]'
		];
	}

	/**
	 * @dataProvider refreshProvider
	 */
	public function testViewAfterAnEditShowsTheNewValueOfThePageItself( string $name, bool $autoRefresh ): void {
		$this->testEnvironment->addConfiguration( 'smwgAutoRefreshSubject', $autoRefresh );
		ApplicationFactory::getInstance()->clear();
		$this->reseatHookHandlers();
		$page = $this->getNonexistingTestPage( "Dependent self $name" );
		$text = "{{#show: Dependent self $name |?" . self::STATUS_PROPERTY . " }} {{#set:" . self::STATUS_PROPERTY . "=%s}}";
		$this->createDashboard( $page, sprintf( $text, 'Open' ) );

		$this->setClock( 2 );
		$this->editInWebRequest( $page, sprintf( $text, 'Closed' ) );

		$this->assertStringContainsString( 'Closed', $this->viewAt( 4, $page ) );
	}

	public static function refreshProvider(): iterable {
		yield 'pages are refreshed after an edit' => [ 'Refresh', true ];
		yield 'pages are not refreshed after an edit' => [ 'No refresh', false ];
	}

	/**
	 * @dataProvider refreshProvider
	 */
	public function testViewAfterANewSortKeyOfThePageItselfShowsTheNewOrder( string $name, bool $autoRefresh ): void {
		$this->testEnvironment->addConfiguration( 'smwgAutoRefreshSubject', $autoRefresh );
		ApplicationFactory::getInstance()->clear();
		$this->useReplacedServices();
		$page = $this->getNonexistingTestPage( "Dependent sort key $name" );
		$this->createDashboard( $page, $this->listingSubobjectsSortedBy( $name, 'A', 'B' ) );

		$this->setClock( 2 );
		$this->editInWebRequest( $page, $this->listingSubobjectsSortedBy( $name, 'B', 'A' ) );

		$this->assertMatchesRegularExpression( '/#second.*#first/s', $this->viewAt( 4, $page ) );
	}

	private function listingSubobjectsSortedBy( string $name, string $first, string $second ): string {
		$subobject = '{{#subobject: %s |' . self::STATUS_PROPERTY . '=Open |@sortkey=%s }}';

		return sprintf( $subobject, 'first', $first ) . sprintf( $subobject, 'second', $second ) .
			"{{#ask: [[-Has subobject::Dependent sort key $name]] |format=list }}";
	}

	public function testOutdatedPageIsRenderedOnceSoonAfterItsOwnEdit(): void {
		[ $item, $dashboard ] = $this->createDashboardListing( 'Own edit', $this->itemWithStatus( 'Open' ), self::DASHBOARD );
		$this->editAt( 2, $dashboard, self::DASHBOARD . ' More text.' );
		$this->editAt( 4, $item, $this->itemWithStatus( 'Closed' ) );

		$this->assertStringContainsString( 'Closed', $this->viewAt( 6, $dashboard ) );
		$this->assertSame( 0, $this->parsesToViewAt( 7, $dashboard ) );
	}

	public function testViewAfterACategoryEditOfAListedPageShowsTheNewCategory(): void {
		[ $item, $dashboard ] = $this->createDashboardListing( 'Category edit', $this->itemWithStatus( 'Open' ), self::DASHBOARD );

		$this->editAt( 2, $item, $this->itemWithStatus( 'Open' ) . ' [[Category:Dependent reviewed]]' );

		$this->assertStringContainsString( 'Dependent reviewed', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterASubobjectEditOfAListedPageShowsTheNewValueOfAChainPrintout(): void {
		[ $item, $dashboard ] = $this->createDashboardListing(
			'Subobject edit',
			$this->itemWithTaskStatus( 'Open' ),
			self::TASK_DASHBOARD
		);

		$this->editAt( 2, $item, $this->itemWithTaskStatus( 'Done' ) );

		$this->assertStringContainsString( 'Done', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterASubobjectIsAddedToAListedPageShowsItsValueInAChainPrintout(): void {
		[ $item, $dashboard ] = $this->createDashboardListing(
			'Subobject added',
			$this->itemWithTaskStatus( 'Open' ),
			self::TASK_DASHBOARD
		);

		$this->editAt(
			2,
			$item,
			$this->itemWithTaskStatus( 'Open' ) . ' {{#subobject:Review|' . self::STATUS_PROPERTY . '=Done}}'
		);

		$this->assertStringContainsString( 'Done', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterAStatusEditOfAnUnlistedPageUsesTheCachedRenderingOfAChainPrintout(): void {
		[ , $dashboard ] = $this->createDashboardListing(
			'Unlisted edit',
			$this->itemWithTaskStatus( 'Open' ),
			self::TASK_DASHBOARD
		);
		$unlisted = $this->getNonexistingTestPage( 'Dependent unlisted item' );
		$this->editAt( -3, $unlisted, $this->itemWithStatus( 'Open' ) );

		$this->editAt( 2, $unlisted, $this->itemWithStatus( 'Closed' ) );

		$this->assertSame( 0, $this->parsesToViewAt( 3, $dashboard ) );
	}

	/**
	 * @dataProvider sortValueProvider
	 */
	public function testViewAfterASortValueBringsAnotherPageFirstListsThatPage(
		string $name, string $sort, string $itemValues, string $otherValues, string $newOtherValues
	): void {
		[ , $other, $dashboard ] = $this->createSortedListing( $name, $sort, $itemValues, $otherValues );

		$this->editAt( 2, $other, "[[Category:Dependent $name]] $newOtherValues" );

		$this->assertStringContainsString( "Dependent other $name", $this->viewAt( 3, $dashboard ) );
	}

	public static function sortValueProvider(): iterable {
		yield 'only sort key' => [
			'Sort key', 'Has dependent rank',
			'[[Has dependent rank::M]]', '[[Has dependent rank::Z]]', '[[Has dependent rank::A]]',
		];
		yield 'second sort key' => [
			'Second sort key', 'Has dependent rank,Has dependent second rank',
			'[[Has dependent rank::M]] [[Has dependent second rank::M]]',
			'[[Has dependent rank::M]] [[Has dependent second rank::Z]]',
			'[[Has dependent rank::M]] [[Has dependent second rank::A]]',
		];
	}

	public function testViewAfterASubpropertySortValueBringsAnotherPageFirstListsThatPage(): void {
		$subproperty = $this->getNonexistingTestPage( Title::makeTitle( SMW_NS_PROPERTY, 'Has dependent subrank' ) );
		$this->editAt( -3, $subproperty, '[[Subproperty of::Has dependent rank]]' );
		[ , $other, $dashboard ] = $this->createSortedListing(
			'Subproperty', 'Has dependent rank', '[[Has dependent subrank::M]]', '[[Has dependent subrank::Z]]'
		);

		$this->editAt( 2, $other, '[[Category:Dependent Subproperty]] [[Has dependent subrank::A]]' );

		$this->assertStringContainsString( 'Dependent other Subproperty', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterASortValueOfALinkedPageBringsAnotherPageFirstListsThatPage(): void {
		$dashboard = $this->createListingSortedByParent( 'Chain value' )[1];

		$this->editAt( 2, $this->getExistingTestPage( 'Dependent last parent Chain value' ), '[[Has dependent rank::A]]' );

		$this->assertStringContainsString( 'Dependent other Chain value', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterAnotherLinkInASortChainBringsAnotherPageFirstListsThatPage(): void {
		[ $other, $dashboard ] = $this->createListingSortedByParent( 'Chain link' );

		$this->editAt(
			2,
			$other,
			'[[Category:Dependent Chain link]] [[Has dependent parent::Dependent first parent Chain link]]'
		);

		$this->assertStringContainsString( 'Dependent other Chain link', $this->viewAt( 3, $dashboard ) );
	}

	/**
	 * @dataProvider unchangedSortPropertyProvider
	 */
	public function testViewAfterATextEditOfAnUnlistedPageUsesTheCachedSortedRendering( string $name, string $sort ): void {
		[ , $other, $dashboard ] = $this->createSortedListing( $name, $sort, '', '' );

		$this->editAt( 2, $other, "[[Category:Dependent $name]] More text." );

		$this->assertSame( 0, $this->parsesToViewAt( 3, $dashboard ) );
	}

	public static function unchangedSortPropertyProvider(): iterable {
		yield 'exempt property' => [ 'Date sort', 'Modification date' ];
		yield 'property with a table of its own' => [ 'Category sort', 'Category' ];
	}

	/**
	 * @return WikiPage[] the listed page, another page the query leaves out, and the page with the query
	 */
	private function createSortedListing( string $name, string $sort, string $itemValues, string $otherValues ): array {
		$item = $this->getNonexistingTestPage( "Dependent item $name" );
		$other = $this->getNonexistingTestPage( "Dependent other $name" );
		$dashboard = $this->getNonexistingTestPage( "Dependent dashboard $name" );

		$this->editAt( -3, $item, "[[Category:Dependent $name]] $itemValues" );
		$this->editAt( -3, $other, "[[Category:Dependent $name]] $otherValues" );
		$this->createDashboard( $dashboard, "{{#ask: [[Category:Dependent $name]] |sort=$sort |limit=1 |searchlabel= }}" );

		return [ $item, $other, $dashboard ];
	}

	/**
	 * @return WikiPage[] the page the query leaves out, as its parent sorts last, and the page with the query
	 */
	private function createListingSortedByParent( string $name ): array {
		foreach ( [ 'first' => 'A', 'middle' => 'M', 'last' => 'Z' ] as $position => $rank ) {
			$this->editAt(
				-3,
				$this->getNonexistingTestPage( "Dependent $position parent $name" ),
				"[[Has dependent rank::$rank]]"
			);
		}

		[ , $other, $dashboard ] = $this->createSortedListing(
			$name,
			'Has dependent parent.Has dependent rank',
			"[[Has dependent parent::Dependent middle parent $name]]",
			"[[Has dependent parent::Dependent last parent $name]]"
		);

		return [ $other, $dashboard ];
	}

	public function testViewAfterAnEditThatReordersTheValuesOfAListedPageRendersItAgain(): void {
		[ $item, $dashboard ] = $this->createListingWithOrderedValues( 'Reorder', 'Zoe', 'Charlotte' );

		$this->editAt( 2, $item, $this->itemWithAuthors( 'Reorder', 'Charlotte', 'Zoe' ) );

		$this->assertSame( 1, $this->parsesToViewAt( 3, $dashboard ) );
	}

	public function testViewAfterATextEditOfAListedPageWithOrderedValuesUsesTheCachedRendering(): void {
		[ $item, $dashboard ] = $this->createListingWithOrderedValues( 'Ordered text edit', 'Zoe', 'Charlotte' );

		$this->editAt( 2, $item, $this->itemWithAuthors( 'Ordered text edit', 'Zoe', 'Charlotte' ) . ' More text.' );

		$this->assertSame( 0, $this->parsesToViewAt( 3, $dashboard ) );
	}

	public function testViewAfterTheDeletionOfAListedPageNoLongerListsIt(): void {
		[ $item, $dashboard ] = $this->createDashboardListing(
			'Deletion',
			'Text.',
			'{{#ask: [[Dependent item Deletion]] |link=none |default=Nothing listed }}'
		);

		$this->setClock( 2 );
		$this->deletePage( $item );
		$this->runUpdates();

		$this->assertStringContainsString( 'Nothing listed', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterAListedPageBecomesARedirectListsItsTarget(): void {
		$this->editAt( -3, $this->getNonexistingTestPage( 'Dependent item Redirect target' ), 'Text.' );
		[ $item, $dashboard ] = $this->createDashboardListing(
			'Redirect source',
			'Text.',
			'{{#ask: [[Dependent item Redirect source]] |link=none }}'
		);

		$this->editAt( 2, $item, '#REDIRECT [[Dependent item Redirect target]]' );

		$this->assertStringContainsString( 'Dependent item Redirect target', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterAPageBecomesARedirectListsThePagesThatNamedIt(): void {
		$author = $this->getNonexistingTestPage( 'Dependent author' );
		$alias = $this->getNonexistingTestPage( 'Dependent author alias' );
		$book = $this->getNonexistingTestPage( 'Dependent book' );
		$dashboard = $this->getNonexistingTestPage( 'Dependent dashboard Redirect target' );
		$this->editAt( -3, $author, 'Text.' );
		$this->editAt( -3, $alias, 'Text.' );
		$this->editAt( -3, $book, '[[Has dependent author::Dependent author alias]]' );
		$this->createDashboard( $dashboard, '{{#ask: [[Has dependent author::Dependent author]] |format=list }}' );

		$this->editAt( 2, $alias, '#REDIRECT [[Dependent author]]' );

		$this->assertStringContainsString( 'Dependent book', $this->viewAt( 3, $dashboard ) );
	}

	public function testViewAfterARedirectBecomesAPageAgainListsThePage(): void {
		$this->editAt( -3, $this->getNonexistingTestPage( 'Dependent item Unredirect target' ), 'Text.' );
		[ $item, $dashboard ] = $this->createDashboardListing(
			'Unredirect',
			'#REDIRECT [[Dependent item Unredirect target]]',
			'{{#ask: [[Dependent item Unredirect]] |link=none }}'
		);

		$this->editAt( 2, $item, 'Text.' );

		$this->assertMatchesRegularExpression( '/Dependent item Unredirect(?! target)/', $this->viewAt( 3, $dashboard ) );
	}

	/**
	 * @dataProvider newRedirectTargetProvider
	 */
	public function testViewAfterARedirectGetsANewTargetListsTheNewTarget( string $name, string $newTarget ): void {
		$this->editAt( -3, $this->getNonexistingTestPage( "Dependent item $name old" ), 'Text.' );
		$this->editAt( -3, $this->getNonexistingTestPage( "Dependent item $name known" ), 'Text.' );
		[ $item, $dashboard ] = $this->createDashboardListing(
			$name,
			"#REDIRECT [[Dependent item $name old]]",
			"{{#ask: [[Dependent item $name]] |link=none }}"
		);

		$this->editAt( 2, $item, "#REDIRECT [[$newTarget]]" );

		$this->assertStringContainsString( $newTarget, $this->viewAt( 3, $dashboard ) );
	}

	public static function newRedirectTargetProvider(): iterable {
		yield 'page with stored data' => [ 'Retarget', 'Dependent item Retarget known' ];
		yield 'page without stored data' => [ 'Retarget2', 'Dependent item Retarget2 new' ];
	}

	public function testViewAfterAListedPageMovesListsItsNewTitle(): void {
		[ $item, $dashboard ] = $this->createDashboardListing(
			'Move',
			'Text.',
			'{{#ask: [[Dependent item Move]] |link=none }}'
		);

		$this->setClock( 2 );
		$this->getServiceContainer()->getMovePageFactory()
			->newMovePage( $item->getTitle(), Title::newFromText( 'Dependent item Moved' ) )
			->move( $this->getTestSysop()->getUser(), '', true );
		$this->runUpdates();

		$this->assertStringContainsString( 'Dependent item Moved', $this->viewAt( 3, $dashboard ) );
	}

	/**
	 * @return WikiPage[] the item and the page whose query lists it
	 */
	private function createDashboardListing( string $name, string $itemText, string $dashboardText ): array {
		$item = $this->getNonexistingTestPage( "Dependent item $name" );
		$dashboard = $this->getNonexistingTestPage( "Dependent dashboard $name" );

		$this->editAt( -3, $item, $itemText );
		$this->createDashboard( $dashboard, $dashboardText );

		return [ $item, $dashboard ];
	}

	/**
	 * Unlike an edit, leaves the updates alone that wait for the response to be sent
	 */
	private function storeStatus( WikiPage $page, string $status ): void {
		$semanticData = new SemanticData( SmwWikiPage::newFromTitle( $page->getTitle() ) );
		$semanticData->addPropertyObjectValue(
			Property::newFromUserLabel( self::STATUS_PROPERTY ),
			new SmwWikiPage( $status, NS_MAIN )
		);

		$this->getStore()->updateData( $semanticData );
	}

	private function createDashboard( WikiPage $dashboard, string $text ): void {
		$this->editAt( -2, $dashboard, $text );

		// The edit clears the rendering it made
		$this->viewAt( -1, $dashboard );
	}

	private function itemWithStatus( string $status ): string {
		return '[[' . self::STATUS_PROPERTY . '::' . $status . ']]';
	}

	/**
	 * Each listing has a property of its own: a store of data it already holds is skipped, and the tests share
	 * the IDs of entities but not their data.
	 *
	 * @return WikiPage[] the item and the page whose query lists it
	 */
	private function createListingWithOrderedValues( string $name, string ...$authors ): array {
		$this->editAt(
			-3,
			$this->getNonexistingTestPage( Title::makeTitle( SMW_NS_SCHEMA, "Profile:Dependent sequence $name" ) ),
			'{"type":"PROPERTY_PROFILE_SCHEMA","profile":{"sequence_map":true}}'
		);
		$this->editAt(
			-3,
			$this->getNonexistingTestPage( Title::makeTitle( SMW_NS_PROPERTY, "Has dependent authors $name" ) ),
			"[[Has type::Text]] [[Profile schema::Profile:Dependent sequence $name]]"
		);

		return $this->createDashboardListing(
			$name,
			$this->itemWithAuthors( $name, ...$authors ),
			"{{#ask: [[Has dependent authors $name::+]] |?Has dependent authors $name |format=list }}"
		);
	}

	private function itemWithAuthors( string $name, string ...$authors ): string {
		return implode( ' ', array_map( static fn ( string $author ): string => "[[Has dependent authors $name::$author]]", $authors ) );
	}

	private function itemWithTaskStatus( string $status ): string {
		return '[[Category:Dependent project]] {{#subobject:Task|' . self::STATUS_PROPERTY . '=' . $status . '}}';
	}

	private function parsesToViewAt( int $second, WikiPage $page ): int {
		$parses = 0;
		$this->countParses( $parses );

		$this->viewAt( $second, $page );

		return $parses;
	}

	private function viewAt( int $second, WikiPage $page, ?callable $afterResponse = null ): string {
		$this->setClock( $second );

		// A view is a request of its own, which starts without the caches this one filled
		$this->getStore()->clear();
		$this->getServiceContainer()->resetServiceForTesting( 'ParserOutputAccess' );

		$context = new RequestContext();
		$context->setTitle( $page->getTitle() );

		// As in a web request, where updates wait until the response is sent
		$waitingUpdates = DeferredUpdates::preventOpportunisticUpdates();
		Article::newFromTitle( $page->getTitle(), $context )->view();

		if ( $afterResponse !== null ) {
			$afterResponse();
		}

		ScopedCallback::consume( $waitingUpdates );
		DeferredUpdates::doUpdates();

		return $context->getOutput()->getHTML();
	}

}
