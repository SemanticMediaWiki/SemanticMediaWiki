<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Hooks\ArticleDelete;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;
use StatusValue;
use Wikimedia\ScopedCallback;

/**
 * Needs the database: the behaviour is what data a page still has once a deletion under its title ended.
 *
 * @covers \SMW\MediaWiki\Hooks\ArticleDelete
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ArticleDeleteDBIntegrationTest extends SMWIntegrationTestCase {

	public function testPageMovedOverItsRedirectKeepsItsData(): void {
		$this->editPage( 'Moved back', '[[Moved back value::Kept]]' );
		$this->movePage( 'Moved back', 'Moved away' );

		$this->movePage( 'Moved away', 'Moved back' );

		$this->assertSame( 'Kept', $this->storedValueOf( 'Moved_back', 'Moved_back_value' ) );
	}

	public function testPageMovedOverAnotherInAWebRequestKeepsItsData(): void {
		$this->editPage( 'Moved page', '[[Moved page value::Kept]]' );
		$this->editPage( 'Overwritten page', '[[Moved page value::Overwritten]]' );

		$this->runAsWebRequest( function (): void {
			$this->deletePage( Title::newFromText( 'Overwritten page' )->toPageIdentity() );
			$this->movePage( 'Moved page', 'Overwritten page', false );
		} );

		$this->assertSame( 'Kept', $this->storedValueOf( 'Overwritten_page', 'Moved_page_value' ) );
	}

	public function testPageMovedOverAnotherInAWebRequestLosesTheDataOfTheOther(): void {
		$this->editPage( 'Moved without the value', 'No annotation' );
		$this->editPage( 'Overwritten with the value', '[[Overwritten value::Gone]]' );

		$this->runAsWebRequest( function (): void {
			$this->deletePage( Title::newFromText( 'Overwritten with the value' )->toPageIdentity() );
			$this->movePage( 'Moved without the value', 'Overwritten with the value', false );
		} );

		$this->assertNull( $this->storedValueOf( 'Overwritten_with_the_value', 'Overwritten_value' ) );
	}

	/**
	 * Approval extensions look approvals up by page ID.
	 */
	public function testPageReplacedByOneWithoutAnApprovedRevisionLosesItsData(): void {
		$this->editPage( 'Moved unapproved', '[[Unapproved value::Unapproved]]' );
		$this->editPage( 'Overwritten by unapproved', '[[Unapproved value::Gone]]' );
		$unapprovedPageId = Title::newFromText( 'Moved unapproved' )->getArticleID();
		$this->setTemporaryHook(
			'SMW::RevisionGuard::IsApprovedRevision',
			static fn ( Title $title ) => $title->getArticleID() !== $unapprovedPageId
		);

		$this->runAsWebRequest( function (): void {
			$this->deletePage( Title::newFromText( 'Overwritten by unapproved' )->toPageIdentity() );
			$this->movePage( 'Moved unapproved', 'Overwritten by unapproved', false );
		} );

		$this->assertNull( $this->storedValueOf( 'Overwritten_by_unapproved', 'Unapproved_value' ) );
	}

	public function testPageMovedOverItsRedirectInAWebRequestKeepsItsData(): void {
		$this->editPage( 'Moved back on the web', '[[Moved back value::Kept]]' );
		$this->movePage( 'Moved back on the web', 'Moved away on the web' );

		$this->runAsWebRequest( function (): void {
			$this->movePage( 'Moved away on the web', 'Moved back on the web' );
		} );

		$this->assertSame( 'Kept', $this->storedValueOf( 'Moved_back_on_the_web', 'Moved_back_value' ) );
	}

	public function testPageRecreatedInTheWebRequestThatDeletedItStoresItsData(): void {
		$this->editPage( 'Recreated on the web', '[[Recreated value::Old]]' );

		$this->runAsWebRequest( function (): void {
			$this->deletePage( Title::newFromText( 'Recreated on the web' )->toPageIdentity() );
			$this->editPage( 'Recreated on the web', '[[Recreated value::New]]' );
		} );

		$this->assertSame( 'New', $this->storedValueOf( 'Recreated_on_the_web', 'Recreated_value' ) );
	}

	public function testPageRecreatedInTheJobThatDeletedItStoresItsData(): void {
		$this->editPage( 'Recreated in a job', '[[Recreated value::Old]]' );

		$this->deletePage( Title::newFromText( 'Recreated in a job' )->toPageIdentity() );
		$this->editPage( 'Recreated in a job', '[[Recreated value::New]]' );

		$this->assertSame( 'New', $this->storedValueOf( 'Recreated_in_a_job', 'Recreated_value' ) );
	}

	public function testPageDeletedAgainInTheSameJobLeavesNoEntity(): void {
		$this->editPage( 'Deleted again', '[[Deleted again value::Old]]' );
		$this->deletePage( Title::newFromText( 'Deleted again' )->toPageIdentity() );
		$this->editPage( 'Deleted again', '[[Deleted again value::New]]' );

		$this->deletePage( Title::newFromText( 'Deleted again' )->toPageIdentity() );

		$this->assertFalse( $this->getStore()->getObjectIds()->exists( new WikiPage( 'Deleted_again', NS_MAIN ) ) );
	}

	public function testSecondCleanupOfADeletedPageLeavesNoEntity(): void {
		$this->editPage( 'Cleaned up twice', '[[Cleaned up twice value::Gone]]' );
		$this->deletePage( Title::newFromText( 'Cleaned up twice' )->toPageIdentity() );

		$this->getServiceContainer()->getService( 'SMW.ArticleDelete' )
			->scheduleDeleteFor( Title::newFromText( 'Cleaned up twice' ) );

		$this->assertFalse( $this->getStore()->getObjectIds()->exists( new WikiPage( 'Cleaned_up_twice', NS_MAIN ) ) );
	}

	public function testDeletedRedirectNoLongerRedirects(): void {
		$this->editPage( 'Deleted redirect', '#REDIRECT [[Redirect target]]' );

		$this->deletePage( Title::newFromText( 'Deleted redirect' )->toPageIdentity() );

		$this->assertEquals(
			new WikiPage( 'Deleted_redirect', NS_MAIN ),
			$this->getStore()->getRedirectTarget( new WikiPage( 'Deleted_redirect', NS_MAIN ) )
		);
	}

	public function testDeletedPageThatHadNoEntityGetsNone(): void {
		$this->editPage( 'Page without data', 'Text', '', NS_TALK );

		$this->deletePage( Title::makeTitle( NS_TALK, 'Page_without_data' )->toPageIdentity() );

		$this->assertFalse( $this->getStore()->getObjectIds()->exists( new WikiPage( 'Page_without_data', NS_TALK ) ) );
	}

	public function testPageKeepsItsDataWhenItsDeletionInAWebRequestIsRolledBack(): void {
		$this->editPage( 'Rolled back deletion', '[[Rolled back deletion value::Kept]]' );
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();

		$scope = DeferredUpdates::preventOpportunisticUpdates();
		$dbw->begin( __METHOD__ );
		$this->newArticleDeleteInAWebRequest()->scheduleDeleteFor( Title::newFromText( 'Rolled back deletion' ) );
		$dbw->rollback( __METHOD__ );
		ScopedCallback::consume( $scope );
		DeferredUpdates::doUpdates();

		$this->assertSame( 'Kept', $this->storedValueOf( 'Rolled_back_deletion', 'Rolled_back_deletion_value' ) );
	}

	public function testPageKeepsItsDataWhenAnotherExtensionRefusesItsDeletion(): void {
		$this->editPage( 'Refused deletion', '[[Refused deletion value::Kept]]' );
		$this->refuseDeletions();

		// From MediaWiki 1.46, deletePage() fails the test when the deletion is refused
		$this->getServiceContainer()->getDeletePageFactory()
			->newDeletePage( Title::newFromText( 'Refused deletion' )->toPageIdentity(), $this->getTestSysop()->getAuthority() )
			->deleteUnsafe( '' );

		$this->assertSame( 'Kept', $this->storedValueOf( 'Refused_deletion', 'Refused_deletion_value' ) );
	}

	public function testPageDeletedInAWebRequestLosesItsDataOnceDeferredUpdatesRun(): void {
		$this->editPage( 'Page deleted on the web', '[[Page deleted on the web value::Gone]]' );

		$scope = DeferredUpdates::preventOpportunisticUpdates();
		$this->newArticleDeleteInAWebRequest()->scheduleDeleteFor( Title::newFromText( 'Page deleted on the web' ) );
		$valueBeforeDeferredUpdatesRun = $this->storedValueOf( 'Page_deleted_on_the_web', 'Page_deleted_on_the_web_value' );
		ScopedCallback::consume( $scope );
		DeferredUpdates::doUpdates();

		$this->assertSame(
			[ 'Gone', null ],
			[ $valueBeforeDeferredUpdatesRun, $this->storedValueOf( 'Page_deleted_on_the_web', 'Page_deleted_on_the_web_value' ) ]
		);
	}

	public function testPageDeletedInAWebRequestLeavesNoEntity(): void {
		$this->editPage( 'Deleted on the web', '[[Deleted on the web value::Gone]]' );

		$this->runAsWebRequest( function (): void {
			$this->deletePage( Title::newFromText( 'Deleted on the web' )->toPageIdentity() );
		} );

		$this->assertFalse( $this->getStore()->getObjectIds()->exists( new WikiPage( 'Deleted_on_the_web', NS_MAIN ) ) );
	}

	public function testPageWhoseDeletionAJobFinishesLosesItsDataOnceTheJobRuns(): void {
		$this->overrideConfigValue( MainConfigNames::DeleteRevisionsBatchSize, 1 );
		$this->editPage( 'Page with many revisions', 'First revision' );
		$this->editPage( 'Page with many revisions', '[[Page with many revisions value::Gone]]' );

		$this->deletePage(
			Title::newFromText( 'Page with many revisions' )->toPageIdentity(),
			'',
			$this->getTestSysop()->getAuthority()
		);
		$valueBeforeTheJobRuns = $this->storedValueOf( 'Page_with_many_revisions', 'Page_with_many_revisions_value' );
		$this->runJobs( [], [ 'type' => 'deletePage' ] );

		$this->assertSame(
			[ 'Gone', null ],
			[ $valueBeforeTheJobRuns, $this->storedValueOf( 'Page_with_many_revisions', 'Page_with_many_revisions_value' ) ]
		);
	}

	/**
	 * MediaWiki runs a request's deferred updates once its main transaction has committed.
	 */
	private function runAsWebRequest( callable $request ): void {
		$this->setTemporaryHook( 'PageDeleteComplete', [ $this->newArticleDeleteInAWebRequest(), 'onPageDeleteComplete' ] );

		$scope = DeferredUpdates::preventOpportunisticUpdates();
		$request();
		DeferredUpdates::doUpdates( DeferredUpdates::PRESEND );
		DeferredUpdates::doUpdates( DeferredUpdates::POSTSEND );
		ScopedCallback::consume( $scope );
	}

	private function refuseDeletions(): void {
		$this->setTemporaryHook(
			'PageDelete',
			static function ( $page, $deleter, $reason, StatusValue $status ): bool {
				$status->fatal( 'delete-hook-aborted' );
				return false;
			},
			false
		);
	}

	private function movePage( string $from, string $to, bool $leaveRedirect = true ): void {
		$status = MediaWikiServices::getInstance()->getMovePageFactory()
			->newMovePage( Title::newFromText( $from ), Title::newFromText( $to ) )
			->move( $this->getTestSysop()->getUser(), null, $leaveRedirect );

		$this->assertStatusGood( $status );
	}

	private function newArticleDeleteInAWebRequest(): ArticleDelete {
		$servicesFactory = ServicesFactory::getInstance();

		return new class(
			$servicesFactory->getStore(),
			$servicesFactory->newJobFactory(),
			$servicesFactory->getEventDispatcher(),
			$servicesFactory->getSerializerFactory(),
			$servicesFactory->getRevisionGuard()
		) extends ArticleDelete {
			protected function isCommandLineMode(): bool {
				return false;
			}
		};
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

}
