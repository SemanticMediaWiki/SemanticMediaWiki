<?php

namespace SMW\Tests\Integration;

use Error;
use JobQueue;
use LogicException;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\DataItems\Number;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\Jobs\UpdateJob;
use SMW\Services\ServicesFactory;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\Tests\SMWIntegrationTestCase;
use Throwable;
use Wikimedia\Rdbms\DBError;
use Wikimedia\ScopedCallback;

/**
 * Needs the database and the job queue: the behaviour is what a page's stored data is once its
 * update failed and was repeated.
 *
 * @covers \SMW\DataUpdater
 * @covers \SMW\SQLStore\SQLStoreUpdater
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class FailedPageUpdateDBIntegrationTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgEnableUpdateJobs', true );
		$this->updateJobQueue()->delete();
	}

	/**
	 * @dataProvider failureProvider
	 */
	public function testDataOfAFailedPageUpdateIsStoredByTheQueuedJob( string $page, Throwable $failure ): void {
		$this->failNextUpdateWith( $page, $failure );
		$this->editPageThatFails( $page, '[[Failed update retry value::Stored later]]', $failure );

		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.update' ] );

		$this->assertSame( 'Stored_later', $this->storedValueOf( $page, 'Failed_update_retry_value' ) );
	}

	public static function failureProvider(): iterable {
		yield 'database error' => [ 'Failed_update_retry', new DBError( null, 'Record has changed since last read' ) ];
		yield 'other error' => [ 'Failed_update_retry_other', new Error( 'Store backend failed' ) ];
	}

	/**
	 * The job runs in the process of the failed update, as it can in a web request that runs jobs.
	 */
	public function testDataOfANewPageWhoseDeferredUpdateFailedAfterTheStoreWriteIsStoredByTheQueuedJob(): void {
		$failure = new Error( 'Hook handler failed' );
		$this->createPageWithoutData( 'Failed_after_store_write' );
		$this->failNextHookAfterTheStoreWriteOf( 'Failed_after_store_write', $failure );
		$this->runDeferredUpdateThatFails( 'Failed_after_store_write', $failure );

		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.update' ] );

		$this->assertSame( 'Value_of_Failed_after_store_write', $this->deferredValueOf( 'Failed_after_store_write' ) );
	}

	/**
	 * The job runs in the process of the failed update, as it can in a web request that runs jobs.
	 */
	public function testDataOfANewPageWhoseDeferredCommitFailedIsStoredByTheQueuedJob(): void {
		$failure = new DBError( null, 'Lost connection to server during query' );
		$this->createPageWithoutData( 'Failed_deferred_commit' );
		$this->failNextCommitOf( 'Failed_deferred_commit', $failure );
		$this->runDeferredUpdateThatFails( 'Failed_deferred_commit', $failure );

		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.update' ] );

		$this->assertSame( 'Value_of_Failed_deferred_commit', $this->deferredValueOf( 'Failed_deferred_commit' ) );
	}

	public function testDeferredPageUpdateThatFailedBeforeTheStoreWriteQueuesNoJob(): void {
		$failure = new Error( 'Annotation handler failed' );
		$this->createPageWithoutData( 'Failed_deferred_annotation' );
		$this->failNextAnnotationOf( 'Failed_deferred_annotation', $failure );
		$this->runDeferredUpdateThatFails( 'Failed_deferred_annotation', $failure );

		$this->assertSame( 0, $this->updateJobQueue()->getSize() );
	}

	public function testWriteOfAContentProcessorHandlerSurvivesAFailedDeferredUpdate(): void {
		$failure = new DBError( null, 'Record has changed since last read' );
		$this->createPageWithoutData( 'Failed_after_handler_write' );
		$this->setTemporaryHook( 'SMW::DataUpdater::ContentProcessor', function (): void {
			$this->getDb()->newInsertQueryBuilder()
				->insertInto( 'updatelog' )
				->row( [ 'ul_key' => 'Written by a handler' ] )
				->caller( self::class )
				->execute();
		}, false );
		$this->failNextUpdateWith( 'Failed_after_handler_write', $failure );
		$this->runDeferredUpdateThatFails( 'Failed_after_handler_write', $failure );

		$this->newSelectQueryBuilder()
			->select( 'ul_key' )
			->from( 'updatelog' )
			->where( [ 'ul_key' => 'Written by a handler' ] )
			->assertFieldValue( 'Written by a handler' );
	}

	public function testDeferredPageUpdateOfARolledBackTransactionStoresNothing(): void {
		$this->createPageWithoutData( 'Rolled_back_deferred_update' );
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();

		$dbw->begin( __METHOD__ );
		$this->deferUpdateOf( 'Rolled_back_deferred_update' );
		$dbw->rollback( __METHOD__ );
		DeferredUpdates::doUpdates();

		$this->assertNull( $this->deferredValueOf( 'Rolled_back_deferred_update' ) );
	}

	public function testTypeChangeOfAPropertyWhoseUpdateFailedBeforeTheStoreWriteReachesItsValuesWithTheNextEdit(): void {
		$this->editPage( 'Property:Failed annotation type', '[[Has type::Text]]' );
		$this->editPage( 'Failed_annotation_type_user', '[[Failed annotation type::123]]' );
		$this->runJobs( [ 'minJobs' => 0 ] );

		$failure = new Error( 'Annotation handler failed' );
		$this->failNextAnnotationOf( 'Failed_annotation_type', $failure );
		$this->editPageThatFails( 'Property:Failed annotation type', '[[Has type::Number]]', $failure );
		$this->runJobs( [ 'minJobs' => 0 ] );
		$this->editPage( 'Property:Failed annotation type', '[[Has type::Number]] Edited again' );
		$this->runJobs( [ 'minJobs' => 0 ] );

		$this->assertSame( 123.0, $this->storedNumberOf( 'Failed_annotation_type_user', 'Failed_annotation_type' ) );
	}

	public function testFailedUpdateJobFailsInsteadOfQueuingAnotherJob(): void {
		$this->editPage( 'Failed_update_job', '[[Failed update job value::Value]]' );
		$this->failNextUpdateOf( 'Failed_update_job' );

		$this->assertSame(
			[ 'failed' => true, 'queued jobs' => 0 ],
			[ 'failed' => $this->runUpdateJobFails( 'Failed_update_job' ), 'queued jobs' => $this->updateJobQueue()->getSize() ]
		);
	}

	public function testRepeatingAFailedUpdateInTheSameProcessStoresItsData(): void {
		$semanticData = new SemanticData( new WikiPage( 'Failed_update_repeated', NS_MAIN ) );
		$semanticData->addPropertyObjectValue(
			new Property( 'Failed_update_repeated_value' ),
			new WikiPage( 'Stored_later', NS_MAIN )
		);

		$this->failNextUpdateOf( 'Failed_update_repeated' );
		$this->updateDataThatFails( $semanticData );
		$this->getStore()->updateData( $semanticData );

		$this->assertSame( 'Stored_later', $this->storedValueOf( 'Failed_update_repeated', 'Failed_update_repeated_value' ) );
	}

	/**
	 * @dataProvider redirectTextProvider
	 */
	public function testPageWhoseUpdateToARedirectFailedIsStoredAsARedirectByTheQueuedJob( string $page, string $text ): void {
		$failure = new Error( 'Store backend failed' );
		$this->editPage( 'Failed_redirect_target', '[[Failed redirect value::Target]]' );
		$this->editPage( $page, '[[Failed redirect value::Old]] {{#subobject:Part|Failed redirect value=Old part}}' );
		$this->failNextUpdateWith( $page, $failure );
		$this->editPageThatFails( $page, $text, $failure );

		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.update' ] );

		$this->assertStoredAsRedirectWithoutValues( $page, 'Failed_redirect_target' );
	}

	public static function redirectTextProvider(): iterable {
		yield 'redirect' => [ 'Failed_redirect', '#REDIRECT [[Failed redirect target]]' ];
		yield 'redirect followed by a subobject' => [
			'Failed_redirect_with_subobject',
			'#REDIRECT [[Failed redirect target]] {{#subobject:New part|Other failed redirect value=New}}'
		];
	}

	/**
	 * The job runs in the process of the failed update, as it can in a web request that runs jobs.
	 */
	public function testPageWhoseDeferredUpdateToARedirectFailedAfterTheStoreWriteIsStoredAsARedirectByTheQueuedJob(): void {
		$page = 'Failed_deferred_redirect';
		$failure = new Error( 'Hook handler failed' );
		$this->editPage( $page, '[[Failed redirect value::Old]]' );
		$this->failNextAnnotationOf( $page, $failure );
		$this->editPageThatFails( $page, '#REDIRECT [[Failed deferred redirect target]]', $failure );

		$semanticData = new SemanticData( new WikiPage( $page, NS_MAIN ) );
		$semanticData->addPropertyObjectValue(
			new Property( '_REDI' ),
			new WikiPage( 'Failed_deferred_redirect_target', NS_MAIN )
		);
		$this->failNextHookAfterTheStoreWriteOf( $page, $failure );
		$this->runDeferredUpdateOfDataThatFails( $semanticData, $failure );

		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.update' ] );

		$this->assertStoredAsRedirectWithoutValues( $page, 'Failed_deferred_redirect_target' );
	}

	public function testPagesThatRedirectToEachOtherAreStoredAsRedirectsByTheirUpdateJobs(): void {
		$failure = new Error( 'Annotation handler failed' );

		foreach ( [ 'Failed_redirect_A' => 'Failed redirect B', 'Failed_redirect_B' => 'Failed redirect A' ] as $page => $target ) {
			$this->editPage( $page, '[[Failed redirect value::Old]]' );
			$this->failNextAnnotationOf( $page, $failure );
			$this->editPageThatFails( $page, "#REDIRECT [[$target]] {{#subobject:Part|Failed redirect value=New}}", $failure );
		}

		$jobFailed = [
			'A' => $this->runUpdateJobFails( 'Failed_redirect_A' ),
			'B' => $this->runUpdateJobFails( 'Failed_redirect_B' )
		];

		$entityIdManager = $this->getStore()->getObjectIds();
		$entityIdManager->initCache();

		$this->assertSame(
			[ 'failed jobs' => [ 'A' => false, 'B' => false ], 'redirects' => [ 'A' => true, 'B' => true ] ],
			[
				'failed jobs' => $jobFailed,
				'redirects' => [
					'A' => $entityIdManager->isRedirect( new WikiPage( 'Failed_redirect_A', NS_MAIN ) ),
					'B' => $entityIdManager->isRedirect( new WikiPage( 'Failed_redirect_B', NS_MAIN ) )
				]
			]
		);
	}

	public function testRedirectWithASubobjectStaysARedirectWhenALaterUpdateJobRuns(): void {
		$page = 'Later_job_redirect';
		$this->editPage( 'Later_job_redirect_target', '[[Failed redirect value::Target]]' );
		$this->editPage( $page, '#REDIRECT [[Later job redirect target]] {{#subobject:Part|Failed redirect value=New part}}' );

		$this->assertFalse( $this->runUpdateJobFails( $page ) );

		$this->assertStoredAsRedirectWithoutValues( $page, 'Later_job_redirect_target' );
	}

	public function testRedirectStaysARedirectWhenAnUpdateJobRemovesASubobjectAnotherPageRefersTo(): void {
		$page = 'Referenced_redirect';
		$this->editPage( 'Referenced_redirect_target', '[[Failed redirect value::Target]]' );
		$this->editPage( $page, '#REDIRECT [[Referenced redirect target]]' );
		$this->editPage( 'Referenced_redirect_user', "[[Failed redirect value::$page#Part]]" );

		$this->assertFalse( $this->runUpdateJobFails( $page ) );

		$this->assertStoredAsRedirectWithoutValues( $page, 'Referenced_redirect_target' );
	}

	private function failNextUpdateOf( string $page ): void {
		$this->failNextUpdateWith( $page, new DBError( null, 'Record has changed since last read' ) );
	}

	private function failNextUpdateWith( string $page, Throwable $failure ): void {
		$failed = false;

		$this->setTemporaryHook(
			'SMW::SQLStore::AfterDataUpdateComplete',
			static function ( SQLStore $store, SemanticData $semanticData ) use ( $page, $failure, &$failed ): void {
				if ( $failed || $semanticData->getSubject()->getDBkey() !== $page ) {
					return;
				}

				// Failing after the update committed would not test a failed update
				if ( !$store->getConnection( 'mw.db' )->inSectionTransaction( SQLStore::UPDATE_TRANSACTION ) ) {
					throw new LogicException( 'The hook no longer runs inside the page update transaction' );
				}

				$failed = true;
				throw $failure;
			},
			false
		);
	}

	private function failNextHookAfterTheStoreWriteOf( string $page, Throwable $failure ): void {
		$failed = false;

		$this->setTemporaryHook(
			'SMW::Store::AfterDataUpdateComplete',
			static function ( Store $store, SemanticData $semanticData ) use ( $page, $failure, &$failed ): void {
				if ( $failed || $semanticData->getSubject()->getDBkey() !== $page ) {
					return;
				}

				$failed = true;
				throw $failure;
			},
			false
		);
	}

	private function failNextCommitOf( string $page, Throwable $failure ): void {
		$failed = false;

		$this->setTemporaryHook(
			'SMW::SQLStore::AfterDataUpdateComplete',
			static function ( SQLStore $store, SemanticData $semanticData ) use ( $page, $failure, &$failed ): void {
				if ( $failed || $semanticData->getSubject()->getDBkey() !== $page ) {
					return;
				}

				$failed = true;
				MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase()->onTransactionPreCommitOrIdle(
					static function () use ( $failure ): void {
						throw $failure;
					},
					self::class
				);
			},
			false
		);
	}

	private function failNextAnnotationOf( string $page, Throwable $failure ): void {
		$failed = false;

		$this->setTemporaryHook(
			'SMW::DataUpdater::ContentProcessor',
			static function ( SemanticData $semanticData ) use ( $page, $failure, &$failed ): void {
				if ( $failed || $semanticData->getSubject()->getDBkey() !== $page ) {
					return;
				}

				$failed = true;
				throw $failure;
			},
			false
		);
	}

	private function editPageThatFails( string $page, string $text, Throwable $failure ): void {
		try {
			$this->editPage( $page, $text );
		} catch ( Throwable $e ) {
			if ( $e !== $failure ) {
				throw $e;
			}

			return;
		}

		$this->fail( 'The edit did not fail' );
	}

	/**
	 * SMW knows neither the page nor its value yet, so the next update creates their IDs.
	 */
	private function createPageWithoutData( string $page ): void {
		$failure = new Error( 'Not stored yet' );
		$this->failNextAnnotationOf( $page, $failure );
		$this->editPageThatFails( $page, "[[Deferred update value::Value of $page]]", $failure );
	}

	private function deferredValueOf( string $page ): ?string {
		return $this->storedValueOf( $page, 'Deferred_update_value' );
	}

	private function deferUpdateOf( string $page ): void {
		$semanticData = new SemanticData( new WikiPage( $page, NS_MAIN ) );
		$semanticData->addPropertyObjectValue(
			new Property( 'Deferred_update_value' ),
			new WikiPage( "Value_of_$page", NS_MAIN )
		);

		$this->deferUpdateOfData( $semanticData );
	}

	private function deferUpdateOfData( SemanticData $semanticData ): void {
		$dataUpdater = ServicesFactory::getInstance()->newDataUpdater( $semanticData );
		$dataUpdater->isCommandLineMode( false );
		$dataUpdater->isDeferrableUpdate( true );

		$scope = DeferredUpdates::preventOpportunisticUpdates();
		$dataUpdater->doUpdate();
		ScopedCallback::consume( $scope );
	}

	/**
	 * As in a web request, the update runs in a transaction round of its own.
	 */
	private function runDeferredUpdateThatFails( string $page, Throwable $failure ): void {
		$this->deferUpdateOf( $page );
		$this->runDeferredUpdatesThatFail( $failure );
	}

	private function runDeferredUpdateOfDataThatFails( SemanticData $semanticData, Throwable $failure ): void {
		$this->deferUpdateOfData( $semanticData );
		$this->runDeferredUpdatesThatFail( $failure );
	}

	private function runDeferredUpdatesThatFail( Throwable $failure ): void {
		try {
			DeferredUpdates::doUpdates();
		} catch ( Throwable $e ) {
			if ( $e !== $failure ) {
				throw $e;
			}

			return;
		}

		$this->fail( 'The deferred update did not fail' );
	}

	private function updateDataThatFails( SemanticData $semanticData ): void {
		try {
			$this->getStore()->updateData( $semanticData );
		} catch ( DBError ) {
			return;
		}

		$this->fail( 'The update did not fail' );
	}

	private function runUpdateJobFails( string $page ): bool {
		$updateJob = ServicesFactory::getInstance()->newJobFactory()->newUpdateJob(
			Title::newFromText( $page ),
			[ UpdateJob::FORCED_UPDATE => true ]
		);

		try {
			$updateJob->run();
		} catch ( DBError ) {
			return true;
		}

		return false;
	}

	/**
	 * Clears the store's in-process cache first, so a cached value cannot hide one missing from the
	 * database.
	 */
	private function storedValueOf( string $page, string $property ): ?string {
		$this->getStore()->clear();
		$values = $this->getStore()->getPropertyValues( new WikiPage( $page, NS_MAIN ), new Property( $property ) );

		return $values === [] ? null : $values[0]->getDBkey();
	}

	private function assertStoredAsRedirectWithoutValues( string $page, string $target ): void {
		$this->getStore()->clear();
		$ids = $this->getDb()->newSelectQueryBuilder()
			->select( 'smw_id' )
			->from( SQLStore::ID_TABLE )
			->where( [ 'smw_title' => $page ] )
			->caller( __METHOD__ )
			->fetchFieldValues();

		$this->assertSame(
			[ 'redirect target' => $target, 'values' => 0 ],
			[
				'redirect target' => $this->getStore()->getRedirectTarget( new WikiPage( $page, NS_MAIN ) )->getDBkey(),
				'values' => $this->getDb()->newSelectQueryBuilder()
					->from( 'smw_di_wikipage' )
					->where( [ 's_id' => $ids ] )
					->caller( __METHOD__ )
					->fetchRowCount()
			]
		);
	}

	private function storedNumberOf( string $page, string $property ): int|float|null {
		$this->getStore()->clear();
		$values = $this->getStore()->getPropertyValues( new WikiPage( $page, NS_MAIN ), new Property( $property ) );
		$value = $values[0] ?? null;

		return $value instanceof Number ? $value->getNumber() : null;
	}

	private function updateJobQueue(): JobQueue {
		return MediaWikiServices::getInstance()->getJobQueueGroup()->get( 'smw.update' );
	}

}
