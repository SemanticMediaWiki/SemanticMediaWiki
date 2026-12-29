<?php

namespace SMW\Tests\Unit\Updater;

use MediaWiki\Content\Content;
use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Deferred\DeferredUpdatesScopeMediaWikiStack;
use MediaWiki\Deferred\DeferredUpdatesScopeStack;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\Permissions\RestrictionStore;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataUpdater;
use SMW\EventDispatcher\EventDispatcher;
use SMW\Listener\EventListener\EventListeners\InvalidatePropertySpecificationLookupCacheEventListener;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\PageCreator;
use SMW\MediaWiki\RevisionGuard;
use SMW\Property\ChangePropagationNotifier;
use SMW\Property\SpecificationLookup;
use SMW\Protection\SavedRevisions;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use stdClass;
use WikiPage as MediaWikiPage;

/**
 * @covers \SMW\DataUpdater
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class DataUpdaterTest extends TestCase {

	private $testEnvironment;
	private $semanticDataFactory;
	private $spyLogger;
	private $store;
	private $changePropagationNotifier;
	private $eventDispatcher;
	private $revisionGuard;
	private SpecificationLookup $propertySpecificationLookup;
	private $pageCreator;
	private $revision;
	private $restoreUser;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment( [
			'smwgPageSpecialProperties'       => [],
			'smwgEnableUpdateJobs'            => false,
			'smwgNamespacesWithSemanticLinks' => [ NS_MAIN => true, SMW_NS_SCHEMA => true ]
		] );

		$this->spyLogger = $this->testEnvironment->newSpyLogger();

		$this->revision = $this->getMockBuilder( RevisionRecord::class )
			->disableOriginalConstructor()
			->getMock();

		$this->eventDispatcher = $this->getMockBuilder( EventDispatcher::class )
			->disableOriginalConstructor()
			->getMock();

		$this->revisionGuard = $this->getMockBuilder( RevisionGuard::class )
			->disableOriginalConstructor()
			->getMock();

		$this->propertySpecificationLookup = $this->getMockBuilder( SpecificationLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->changePropagationNotifier = $this->getMockBuilder( ChangePropagationNotifier::class )
			->disableOriginalConstructor()
			->getMock();

		$this->pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();

		$idTable = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'exists' ] )
			->getMock();

		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getObjectIds', 'getConnection', 'getPropertyValues', 'updateData' ] )
			->getMock();

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $idTable );

		$this->store->expects( $this->any() )
			->method( 'getConnection' )
			->willReturn( $connection );

		$this->store->setLogger( $this->spyLogger );

		$this->testEnvironment->registerObject( 'PropertySpecificationLookup', $this->propertySpecificationLookup );

		$this->semanticDataFactory = $this->testEnvironment->getUtilityFactory()->newSemanticDataFactory();

		$this->restoreUser = RequestContext::getMain()->getUser();
	}

	protected function tearDown(): void {
		DeferredUpdates::setScopeStack( new DeferredUpdatesScopeMediaWikiStack() );
		RequestContext::getMain()->setUser( $this->restoreUser );
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		$this->assertInstanceOf(
			DataUpdater::class,
			new DataUpdater( $this->store, $semanticData, $this->changePropagationNotifier, $this->pageCreator, $this->eventDispatcher )
		);
	}

	public function testDoUpdateForDefaultSettings() {
		$this->revisionGuard->expects( $this->any() )
			->method( 'getRevision' )
			->willReturn( $this->revision );

		$this->eventDispatcher->expects( $this->once() )
			->method( 'dispatch' )
			->with( InvalidatePropertySpecificationLookupCacheEventListener::EVENT_ID );

		$semanticData = $this->semanticDataFactory->newEmptySemanticData( __METHOD__ );

		$instance = new DataUpdater(
			$this->store,
			$semanticData,
			$this->changePropagationNotifier,
			$this->pageCreator,
			$this->eventDispatcher
		);

		$instance->setRevisionGuard(
			$this->revisionGuard
		);

		$this->assertTrue(
			$instance->doUpdate()
		);
	}

	public function testEditProtectionIsNotChangedWithoutASaveOfTheStoredRevisionInThisRequest() {
		$this->runEditProtectionUpdate( [], [ 'RequestUser', 'ProtectionAuthor' ], false );
	}

	public function testEditProtectionIsChangedWhenTheUserWhoSavedTheStoredRevisionHoldsTheRight() {
		$this->runEditProtectionUpdate( [ 42 => 'SavingUser' ], [ 'SavingUser' ], true );
	}

	public function testEditProtectionIsNotChangedWhenTheUserWhoSavedTheStoredRevisionLacksTheRight() {
		$this->runEditProtectionUpdate( [ 42 => 'SavingUser' ], [ 'RequestUser', 'ProtectionAuthor' ], false );
	}

	public function testEditProtectionIsNotChangedWhenAUserWithTheRightSavedAnotherRevision() {
		$this->runEditProtectionUpdate( [ 41 => 'SavingUser', 43 => 'SavingUser' ], [ 'SavingUser' ], false );
	}

	/**
	 * @param string[] $savesInThisRequest user names by revision ID; the stored revision is 42
	 * @param string[] $usersWithTheRight
	 */
	private function runEditProtectionUpdate(
		array $savesInThisRequest,
		array $usersWithTheRight,
		bool $expectProtectionApplied
	): void {
		$this->testEnvironment->addConfiguration( 'smwgEditProtectionRight', 'smw-pageedit' );

		$this->revision->method( 'getId' )->willReturn( 42 );
		$this->revision->method( 'getUser' )->willReturn( User::newFromName( 'ProtectionAuthor' ) );
		$this->revisionGuard->method( 'getRevision' )->willReturn( $this->revision );

		// Setting the request user resets MediaWiki's service instances, so the
		// service overrides below must follow it.
		RequestContext::getMain()->setUser( User::newFromName( 'RequestUser' ) );

		$savedRevisions = new SavedRevisions();
		foreach ( $savesInThisRequest as $revisionId => $userName ) {
			$savedRevisions->add( $revisionId, User::newFromName( $userName ) );
		}
		$this->testEnvironment->redefineMediaWikiService( 'SMW.SavedRevisions', static fn () => $savedRevisions );

		$this->testEnvironment->redefineMediaWikiService( 'PermissionManager', function () use ( $usersWithTheRight ) {
			$permissionManager = $this->createMock( PermissionManager::class );
			$permissionManager->method( 'userHasRight' )->willReturnCallback(
				static fn ( $user, $right ): bool => in_array( $user->getName(), $usersWithTheRight, true )
			);
			return $permissionManager;
		} );

		$this->testEnvironment->redefineMediaWikiService( 'RestrictionStore', function () {
			$restrictionStore = $this->createMock( RestrictionStore::class );
			$restrictionStore->method( 'isProtected' )->willReturn( false );
			$restrictionStore->method( 'getRestrictions' )->willReturn( [] );
			return $restrictionStore;
		} );

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage->method( 'getTitle' )->willReturn( Title::newFromText( 'ProtectedPage' ) );
		$wikiPage->expects( $expectProtectionApplied ? $this->once() : $this->never() )
			->method( 'doUpdateRestrictions' );

		$this->pageCreator->method( 'createPage' )->willReturn( $wikiPage );

		$dataItemFactory = new DataItemFactory();
		$semanticData = $this->semanticDataFactory->newEmptySemanticData( 'ProtectedPage' );
		$semanticData->addPropertyObjectValue(
			new Property( '_EDIP' ),
			$dataItemFactory->newDIBoolean( true )
		);

		$instance = new DataUpdater(
			$this->store,
			$semanticData,
			$this->changePropagationNotifier,
			$this->pageCreator,
			$this->eventDispatcher
		);

		$instance->setRevisionGuard( $this->revisionGuard );
		$instance->doUpdate();
	}

	public function testDeferredUpdateStoresTheDataWhenDeferredUpdatesRun() {
		$updates = 0;
		$instance = $this->newDeferrableDataUpdaterCounting( $updates );

		$instance->doUpdate();
		$updatesBeforeDeferredUpdatesRun = $updates;
		DeferredUpdates::doUpdates();

		$this->assertSame( [ 0, 1 ], [ $updatesBeforeDeferredUpdatesRun, $updates ] );
	}

	public function testUpdateOnTheCommandLineIsNotDeferred(): void {
		$updates = 0;
		$instance = $this->newDeferrableDataUpdaterCounting( $updates );
		$instance->isCommandLineMode( true );

		$instance->doUpdate();

		$this->assertSame( 1, $updates );
	}

	/**
	 * Its deferred updates run without transaction rounds, and never at once.
	 */
	private function newDeferrableDataUpdaterCounting( int &$updates ): DataUpdater {
		$this->revisionGuard->method( 'getRevision' )->willReturn( $this->revision );
		$this->store->method( 'updateData' )->willReturnCallback( static function () use ( &$updates ): void {
			$updates++;
		} );
		DeferredUpdates::setScopeStack( new DeferredUpdatesScopeStack() );

		$instance = new DataUpdater(
			$this->store,
			$this->semanticDataFactory->newEmptySemanticData( __METHOD__ ),
			$this->changePropagationNotifier,
			$this->pageCreator,
			$this->eventDispatcher
		);
		$instance->setRevisionGuard( $this->revisionGuard );
		$instance->isDeferrableUpdate( true );

		return $instance;
	}

	/**
	 * @dataProvider updateJobStatusProvider
	 */
	public function testDoUpdateForValidRevision( $updateJobStatus ) {
		$semanticData = $this->semanticDataFactory->newEmptySemanticData( __METHOD__ );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->setMethods( [ 'updateData' ] )
			->getMockForAbstractClass();

		$store->expects( $this->once() )
			->method( 'updateData' );

		$revision = $this->getMockBuilder( RevisionRecord::class )
			->disableOriginalConstructor()
			->getMock();

		$content = $this->getMockBuilder( Content::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage->expects( $this->atLeastOnce() )
			->method( 'getContent' )
			->willReturn( $content );

		$pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();

		$pageCreator->expects( $this->atLeastOnce() )
			->method( 'createPage' )
			->willReturn( $wikiPage );

		$this->revisionGuard->expects( $this->any() )
			->method( 'newRevisionFromPage' )
			->willReturn( $revision );

		$this->revisionGuard->expects( $this->any() )
			->method( 'getRevision' )
			->willReturn( $revision );

		$instance = new DataUpdater(
			$store,
			$semanticData,
			$this->changePropagationNotifier,
			$pageCreator,
			$this->eventDispatcher
		);

		$instance->setRevisionGuard(
			$this->revisionGuard
		);

		$instance->canCreateUpdateJob(
			$updateJobStatus
		);

		$this->assertTrue(
			$instance->doUpdate()
		);
	}

	/**
	 * @dataProvider updateJobStatusProvider
	 */
	public function testDoUpdateForNullRevision( $updateJobStatus ) {
		$semanticData = $this->semanticDataFactory->newEmptySemanticData( __METHOD__ );

		$idTable = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'exists' ] )
			->getMock();

		$idTable->expects( $this->atLeastOnce() )
			->method( 'exists' )
			->willReturn( true );

		$store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->setMethods( [ 'clearData', 'getObjectIds' ] )
			->getMock();

		$store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $idTable );

		$store->expects( $this->once() )
			->method( 'clearData' )
			->with( $semanticData->getSubject() );

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();

		$pageCreator->expects( $this->atLeastOnce() )
			->method( 'createPage' )
			->willReturn( $wikiPage );

		$this->revisionGuard->expects( $this->any() )
			->method( 'getRevision' )
			->willReturn( null );

		$instance = new DataUpdater(
			$store,
			$semanticData,
			$this->changePropagationNotifier,
			$pageCreator,
			$this->eventDispatcher
		);

		$instance->canCreateUpdateJob(
			$updateJobStatus
		);

		$instance->setRevisionGuard(
			$this->revisionGuard
		);

		$this->assertTrue(
			$instance->doUpdate()
		);
	}

	public function testDoUpdateForTitleInUnknownNs() {
		$wikiPage = new WikiPage(
			'Foo',
			-32768, // This namespace does not exist
			''
		);

		$semanticData = $this->semanticDataFactory->setSubject( $wikiPage )->newEmptySemanticData();

		$instance = new DataUpdater(
			$this->store,
			$semanticData,
			$this->changePropagationNotifier,
			$this->pageCreator,
			$this->eventDispatcher
		);

		$this->assertIsBool(

			$instance->doUpdate()
		);
	}

	public function testDoUpdateForSpecialPage() {
		$wikiPage = new WikiPage(
			'Foo',
			NS_SPECIAL,
			''
		);

		$semanticData = $this->semanticDataFactory->setSubject( $wikiPage )->newEmptySemanticData();

		$instance = new DataUpdater(
			$this->store,
			$semanticData,
			$this->changePropagationNotifier,
			$this->pageCreator,
			$this->eventDispatcher
		);

		$this->assertFalse(
			$instance->doUpdate()
		);
	}

	public function testDoUpdateForSchema() {
		$wikiPage = new WikiPage(
			'Foo',
			SMW_NS_SCHEMA,
			''
		);

		$semanticData = $this->semanticDataFactory->setSubject( $wikiPage )->newEmptySemanticData();

		$idTable = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'exists' ] )
			->getMock();

		$store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->setMethods( [ 'updateData' ] )
			->getMock();

		$store->expects( $this->once() )
			->method( 'updateData' );

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$revision = $this->getMockBuilder( RevisionRecord::class )
			->disableOriginalConstructor()
			->getMock();

		$content = $this->getMockBuilder( Content::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage->expects( $this->atLeastOnce() )
			->method( 'getContent' )
			->willReturn( $content );

		$pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();

		$pageCreator->expects( $this->atLeastOnce() )
			->method( 'createPage' )
			->willReturn( $wikiPage );

		$this->revisionGuard->expects( $this->any() )
			->method( 'getRevision' )
			->willReturn( $revision );

		$instance = new DataUpdater(
			$store,
			$semanticData,
			$this->changePropagationNotifier,
			$pageCreator,
			$this->eventDispatcher
		);

		$instance->setRevisionGuard(
			$this->revisionGuard
		);

		$instance->canCreateUpdateJob(
			true
		);

		$this->assertTrue(
			$instance->doUpdate()
		);
	}

	public function testForYetUnknownRedirectTarget() {
		$revision = $this->getMockBuilder( RevisionRecord::class )
			->disableOriginalConstructor()
			->getMock();

		$content = $this->getMockBuilder( Content::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage->expects( $this->atLeastOnce() )
			->method( 'getContent' )
			->willReturn( $content );

		$pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();

		$pageCreator->expects( $this->atLeastOnce() )
			->method( 'createPage' )
			->willReturn( $wikiPage );

		$this->revisionGuard->expects( $this->any() )
			->method( 'getRevision' )
			->willReturn( $revision );

		$source = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$subject = new WikiPage(
			'Foo',
			NS_MAIN
		);

		$target = new WikiPage(
			'Bar',
			NS_MAIN
		);

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$store->expects( $this->once() )
			->method( 'changeTitle' );

		$store->setOption( 'smwgAutoRefreshSubject', true );

		$store->setLogger( $this->spyLogger );

		$semanticData = new SemanticData( $subject );

		$semanticData->addPropertyObjectValue(
			new Property( '_REDI' ),
			$target
		);

		$instance = new DataUpdater(
			$store,
			$semanticData,
			$this->changePropagationNotifier,
			$pageCreator,
			$this->eventDispatcher
		);

		$instance->setRevisionGuard(
			$this->revisionGuard
		);

		$instance->canCreateUpdateJob( true );
		$instance->doUpdate();
	}

	/**
	 * @dataProvider storedRedirectStateProvider
	 */
	public function testUpdateJobOfARedirectStartsNoFurtherJobsAndClearsOnlyAPageStoredWithoutItsRedirect(
		bool $exists, bool $isRedirect, array $expectedCalls
	): void {
		$calls = [];
		$stored = null;

		$this->runUpdateJobOfRedirect(
			$this->newStoreRecordingRedirectUpdate( $exists, $isRedirect, $calls, $stored ),
			$this->newRedirectData()
		);

		$this->assertSame( $expectedCalls, $calls );
	}

	public static function storedRedirectStateProvider(): iterable {
		yield 'stored without its redirect' => [ true, false, [ 'clearData', 'updateData' ] ];
		yield 'stored as a redirect' => [ true, true, [ 'updateData' ] ];
		yield 'not stored yet' => [ false, false, [ 'updateData' ] ];
	}

	public function testUpdateJobStoresOnlyTheRedirectOfARedirectWithASubobject(): void {
		$calls = [];
		$stored = null;
		$semanticData = $this->newRedirectData();
		$semanticData->addSubSemanticData( new SemanticData( new WikiPage( 'Foo', NS_MAIN, '', 'Part' ) ) );

		$this->runUpdateJobOfRedirect(
			$this->newStoreRecordingRedirectUpdate( true, true, $calls, $stored ),
			$semanticData
		);

		$this->assertSame(
			[ 'properties' => [ '_REDI' ], 'subobjects' => [] ],
			[ 'properties' => array_keys( $stored->getProperties() ), 'subobjects' => $stored->getSubSemanticData() ]
		);
	}

	private function newRedirectData(): SemanticData {
		$semanticData = new SemanticData( new WikiPage( 'Foo', NS_MAIN ) );
		$semanticData->addPropertyObjectValue( new Property( '_REDI' ), new WikiPage( 'Bar', NS_MAIN ) );

		return $semanticData;
	}

	private function newStoreRecordingRedirectUpdate(
		bool $exists, bool $isRedirect, array &$calls, ?SemanticData &$stored
	): Store {
		$idTable = $this->createMock( EntityIdManager::class );
		$idTable->method( 'exists' )->willReturn( $exists );
		$idTable->method( 'isRedirect' )->willReturn( $isRedirect );

		$store = $this->createMock( SQLStore::class );
		$store->method( 'getObjectIds' )->willReturn( $idTable );
		$store->method( 'getConnection' )->willReturn( $this->createMock( Database::class ) );

		foreach ( [ 'changeTitle', 'clearData' ] as $method ) {
			$store->method( $method )->willReturnCallback( static function () use ( $method, &$calls ): void {
				$calls[] = $method;
			} );
		}

		$store->method( 'updateData' )->willReturnCallback(
			static function ( SemanticData $semanticData ) use ( &$calls, &$stored ): void {
				$calls[] = 'updateData';
				$stored = $semanticData;
			}
		);

		return $store;
	}

	private function runUpdateJobOfRedirect( Store $store, SemanticData $semanticData ): void {
		$this->revisionGuard->method( 'getRevision' )->willReturn( $this->revision );

		$instance = new DataUpdater(
			$store,
			$semanticData,
			$this->changePropagationNotifier,
			$this->pageCreator,
			$this->eventDispatcher
		);

		$instance->setRevisionGuard( $this->revisionGuard );
		$instance->canCreateUpdateJob( false );
		$instance->doUpdate();
	}

	public function updateJobStatusProvider() {
		$provider = [
			[ true ],
			[ false ]
		];

		return $provider;
	}

}
