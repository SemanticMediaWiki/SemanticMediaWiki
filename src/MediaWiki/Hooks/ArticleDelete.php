<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\Hook\ArticleDeleteHook;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use SMW\DataItems\WikiPage as DIWikiPage;
use SMW\DataModel\SemanticData;
use SMW\EventDispatcher\EventDispatcher;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\UpdateDispatcherJob;
use SMW\SerializerFactory;
use SMW\Site;
use SMW\Store;
use WikiPage;

/**
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/ArticleDelete
 *
 * @license GPL-2.0-or-later
 * @since 2.0
 *
 * @author mwjames
 */
class ArticleDelete implements ArticleDeleteHook {

	private string $origin = 'ArticleDelete';

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly Store $store,
		private readonly JobFactory $jobFactory,
		private readonly EventDispatcher $eventDispatcher,
		private readonly SerializerFactory $serializerFactory,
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
	 * @since 7.0.0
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
		// On the command line, MediaWiki would run a deferred delete after a page moved over this one has
		// stored its data
		if ( $this->isCommandLineMode() ) {
			$this->doDelete( $title );
			return;
		}

		// Given the connection, MediaWiki drops the update when the page deletion is rolled back
		DeferredUpdates::addCallableUpdate(
			function () use ( $title ): void {
				$this->doDelete( $title );
			},
			DeferredUpdates::POSTSEND,
			MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase()
		);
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
