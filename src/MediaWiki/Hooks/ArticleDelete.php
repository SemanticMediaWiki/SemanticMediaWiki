<?php

namespace SMW\MediaWiki\Hooks;

use ManualLogEntry;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\Hook\PageDeleteCompleteHook;
use MediaWiki\Page\PageIdentityValue;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Permissions\Authority;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use SMW\DataItems\WikiPage as DIWikiPage;
use SMW\DataModel\SemanticData;
use SMW\EventDispatcher\EventDispatcher;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\UpdateDispatcherJob;
use SMW\MediaWiki\RevisionGuard;
use SMW\SerializerFactory;
use SMW\Site;
use SMW\Store;
use WikiPage;

/**
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/PageDeleteComplete
 *
 * @license GPL-2.0-or-later
 * @since 2.0
 *
 * @author mwjames
 */
class ArticleDelete implements PageDeleteCompleteHook {

	private string $origin = 'ArticleDelete';

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly Store $store,
		private readonly JobFactory $jobFactory,
		private readonly EventDispatcher $eventDispatcher,
		private readonly SerializerFactory $serializerFactory,
		private readonly RevisionGuard $revisionGuard,
	) {
	}

	/**
	 * @since 3.2
	 *
	 * @param string $origin
	 */
	public function setOrigin( string $origin ): void {
		$this->origin = $origin;
	}

	/**
	 * @since 7.6.0
	 */
	public function onPageDeleteComplete(
		ProperPageIdentity $page,
		Authority $deleter,
		string $reason,
		int $pageID,
		RevisionRecord $deletedRev,
		ManualLogEntry $logEntry,
		int $archivedRevisionCount
	) {
		$this->scheduleDeleteFor( Title::newFromPageIdentity( $page ) );
	}

	/**
	 * @since 7.0.0
	 * @deprecated since 7.6.0, SMW handles PageDeleteComplete instead
	 */
	public function onArticleDelete( WikiPage $wikiPage, User $user, &$reason, &$error, Status &$status, $suppress ) {
		$this->scheduleDeleteFor( $wikiPage->getTitle() );

		return true;
	}

	/**
	 * Schedule the SMW-side cleanup for a deleted (or about-to-be-deleted) page.
	 *
	 * @since 7.0.0
	 */
	public function scheduleDeleteFor( Title $title ): void {
		if ( $this->isCommandLineMode() ) {
			$this->doDelete( $title );
			return;
		}

		$scheduledPageId = $this->findPageId( $title );

		// Given the connection, MediaWiki drops the update when the page deletion is rolled back
		DeferredUpdates::addCallableUpdate(
			function () use ( $title, $scheduledPageId ): void {
				if ( !$this->anotherPageReplacesTheData( $title, $scheduledPageId ) ) {
					$this->doDelete( $title );
				}
			},
			DeferredUpdates::POSTSEND,
			MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase()
		);
	}

	private function anotherPageReplacesTheData( Title $title, int $scheduledPageId ): bool {
		$pageId = $this->findPageId( $title );

		// A page that already held the title loses its data too, like a user page UserMerge leaves before DeleteAccount
		if ( $pageId === 0 || $pageId === $scheduledPageId ) {
			return false;
		}

		// Approval extensions look the page up by its ID, and the deleted page's Title still holds the old one
		$page = Title::newFromPageIdentity(
			PageIdentityValue::localIdentity( $pageId, $title->getNamespace(), $title->getDBkey() )
		);

		return !$this->revisionGuard->isSkippableUpdate( $page );
	}

	/**
	 * Reads the primary database: a replica or the link cache can still have the deleted page.
	 *
	 * @return int 0 if there is no page
	 */
	private function findPageId( Title $title ): int {
		return (int)MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase()
			->newSelectQueryBuilder()
			->select( 'page_id' )
			->from( 'page' )
			->where( [ 'page_namespace' => $title->getNamespace(), 'page_title' => $title->getDBkey() ] )
			->caller( __METHOD__ )
			->fetchField();
	}

	/**
	 * Seam over `Site::isCommandLineMode()`, as PHPUnit always runs on the command line.
	 */
	protected function isCommandLineMode(): bool {
		return Site::isCommandLineMode();
	}

	/**
	 * @since 3.0
	 *
	 * @param Title $title
	 */
	public function doDelete( Title $title ): void {
		$subject = DIWikiPage::newFromTitle( $title );

		$semanticDataSerializer = $this->serializerFactory->newSemanticDataSerializer();

		// Instead of Store::getSemanticData, construct the SemanticData by
		// attaching only the incoming properties indicating which entities
		// carry an actual reference to this subject
		$semanticData = new SemanticData(
			$subject
		);

		$properties = $this->store->getInProperties( $subject );

		foreach ( $properties as $property ) {
			// Avoid doing $propertySubjects = $store->getPropertySubjects( $property, $subject );
			// as it may produce a too large pool of entities and ultimately
			// block the delete transaction
			// Use the subject as dataItem with the UpdateDispatcherJob because
			// Store::getAllPropertySubjects is only scanning the property
			$semanticData->addPropertyObjectValue( $property, $subject );
		}

		$parameters = [];
		$parameters['semanticData'] = $semanticDataSerializer->serialize(
			$semanticData
		);

		$parameters['origin'] = $this->origin;

		// Fetch the ID before the delete process marks it as outdated to help
		// run a dispatch process on secondary tables
		$parameters['_id'] = $this->store->getObjectIds()->getId(
			$subject
		);

		// Restricted to the available SemanticData
		$parameters[UpdateDispatcherJob::RESTRICTED_DISPATCH_POOL] = true;

		$updateDispatcherJob = $this->jobFactory->newUpdateDispatcherJob( $title, $parameters );
		$updateDispatcherJob->insert();

		$this->store->deleteSubject( $title );

		$context = [
			'context' => $this->origin,
			'title' => $title,
			'subject' => $subject
		];

		$this->eventDispatcher->dispatch( 'InvalidateResultCache', $context );
		$this->eventDispatcher->dispatch( 'InvalidateEntityCache', $context );
	}

}
