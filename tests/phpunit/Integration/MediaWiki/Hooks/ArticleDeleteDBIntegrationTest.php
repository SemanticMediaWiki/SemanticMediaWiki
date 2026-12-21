<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Hooks\ArticleDelete;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;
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

	private function movePage( string $from, string $to ): void {
		$status = MediaWikiServices::getInstance()->getMovePageFactory()
			->newMovePage( Title::newFromText( $from ), Title::newFromText( $to ) )
			->move( $this->getTestSysop()->getUser() );

		$this->assertStatusGood( $status );
	}

	private function newArticleDeleteInAWebRequest(): ArticleDelete {
		$servicesFactory = ServicesFactory::getInstance();

		return new class(
			$servicesFactory->getStore(),
			$servicesFactory->newJobFactory(),
			$servicesFactory->getEventDispatcher(),
			$servicesFactory->getSerializerFactory()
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
