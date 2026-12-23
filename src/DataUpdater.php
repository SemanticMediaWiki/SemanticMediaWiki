<?php

namespace SMW;

use Exception;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWiki\User\UserIdentity;
use Psr\Log\LoggerAwareTrait;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage as DIWikiPage;
use SMW\DataModel\SemanticData;
use SMW\EventDispatcher\EventDispatcher;
use SMW\MediaWiki\Jobs\UpdateJob;
use SMW\MediaWiki\PageCreator;
use SMW\MediaWiki\RevisionGuardAwareTrait;
use SMW\Property\ChangePropagationNotifier;
use SMW\Services\ServicesFactory as ApplicationFactory;
use Throwable;
use WikiPage;

/**
 * This function takes care of storing the collected semantic data and
 * clearing out any outdated entries for the processed page. It assumes
 * that parsing has happened and that all relevant information are
 * contained and provided for.
 *
 * Optionally, this function also takes care of triggering indirect updates
 * that might be needed for an overall database consistency. If the saved page
 * describes a property or data type, the method checks whether the property
 * type, the data type, the allowed values, or the conversion factors have
 * changed.
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class DataUpdater {

	use RevisionGuardAwareTrait;
	use LoggerAwareTrait;

	private Store $store;

	private SemanticData $semanticData;

	private ChangePropagationNotifier $changePropagationNotifier;

	private PageCreator $pageCreator;

	private EventDispatcher $eventDispatcher;

	private ?bool $canCreateUpdateJob = null;

	/**
	 * @var bool
	 */
	private $processSemantics = false;

	/**
	 * @var bool
	 */
	private $isCommandLineMode = false;

	private bool $isChangeProp = false;

	private bool $isDeferrableUpdate = false;

	/**
	 * @var string|array
	 */
	private $origin = '';

	/**
	 * @since  1.9
	 */
	public function __construct(
		Store $store,
		SemanticData $semanticData,
		ChangePropagationNotifier $changePropagationNotifier,
		PageCreator $pageCreator,
		EventDispatcher $eventDispatcher
	) {
		$this->store = $store;
		$this->semanticData = $semanticData;
		$this->changePropagationNotifier = $changePropagationNotifier;
		$this->pageCreator = $pageCreator;
		$this->eventDispatcher = $eventDispatcher;
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:$wgCommandLineMode
	 * Indicates whether MW is running in command-line mode.
	 *
	 * @since 3.0
	 *
	 * @param bool $isCommandLineMode
	 */
	public function isCommandLineMode( $isCommandLineMode ): void {
		$this->isCommandLineMode = $isCommandLineMode;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $isChangeProp
	 */
	public function isChangeProp( $isChangeProp ): void {
		$this->isChangeProp = (bool)$isChangeProp;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $isDeferrableUpdate
	 */
	public function isDeferrableUpdate( $isDeferrableUpdate ): void {
		$this->isDeferrableUpdate = (bool)$isDeferrableUpdate;
	}

	/**
	 * @since 2.5
	 *
	 * @param string|array $origin
	 */
	public function setOrigin( $origin ): void {
		$this->origin = $origin;
	}

	/**
	 * @since 1.9
	 */
	public function getSubject(): DIWikiPage {
		return $this->semanticData->getSubject();
	}

	/**
	 * @since 1.9
	 *
	 * @param bool $canCreateUpdateJob
	 */
	public function canCreateUpdateJob( $canCreateUpdateJob ): void {
		$this->canCreateUpdateJob = (bool)$canCreateUpdateJob;
	}

	/**
	 * Is the update skippable given that a revision has already been stored in
	 * SMW?
	 *
	 * MW 1.29 made the LinksUpdate a EnqueueableDataUpdate which creates updates
	 * as JobSpecification (refreshLinksPrioritized) and posses a possibility of
	 * running an update more than once for the same RevID.
	 *
	 * @since 3.1
	 */
	public function isSkippable( Title $title, ?int &$latestRevID = null ): bool {
		if ( $this->revisionGuard->isSkippableUpdate( $title, $latestRevID ) ) {
			return true;
		}

		$associatedRev = $this->store->getObjectIds()->findAssociatedRev(
			$title->getDBKey(),
			$title->getNamespace(),
			$title->getInterwiki()
		);

		return $associatedRev === $latestRevID;
	}

	/**
	 * @since 1.9
	 */
	public function doUpdate(): bool {
		if ( !$this->canUpdate() ) {
			return false;
		}

		if ( !$this->isDeferrableUpdate || $this->isCommandLineMode ) {
			return $this->update( null );
		}

		DeferredUpdates::addCallableUpdate(
			function ( string $fname ): void {
				$this->update( $this->store->getConnection( 'mw.db' )->getEmptyTransactionTicket( $fname ) );
			},
			DeferredUpdates::POSTSEND,
			MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase()
		);

		return true;
	}

	private function canUpdate(): bool {
		$title = $this->getSubject()->getTitle();

		// Protect against null and namespace -1 see Bug 50153
		if ( $title === null || $title->isSpecialPage() ) {
			return false;
		}

		return true;
	}

	/**
	 * @deprecated since 7.5.0, use doUpdate()
	 */
	public function runUpdate(): bool {
		return $this->update( null );
	}

	/**
	 * @note Make sure to have a valid revision (null means delete etc.) and
	 * check if semantic data should be processed and displayed for a page in
	 * the given namespace
	 *
	 * @param int|null $transactionTicket Null leaves the commit to the caller's transaction
	 */
	private function update( ?int $transactionTicket ): bool {
		$startTime = microtime( true );
		$applicationFactory = ApplicationFactory::getInstance();

		if ( $this->canCreateUpdateJob === null ) {
			$this->canCreateUpdateJob(
				$applicationFactory->getSettings()->get( 'smwgEnableUpdateJobs' )
			);
		}

		$user = null;
		$title = $this->getSubject()->getTitle();

		$wikiPage = $this->pageCreator->createPage( $title );

		// For example, when using `SemanticApprovedRevs` the guard here ensures
		// that the revision reference is the same that lead to an update during
		// a content parse, the revision for the parsed text and the `smw_rev`
		// reference field should both point to the same revision
		$revision = $this->revisionGuard->getRevision(
			$title,
			$this->revisionGuard->newRevisionFromPage( $wikiPage )
		);

		if ( $revision instanceof RevisionRecord ) {
			$identity = $revision->getUser();
			if ( $identity ) {
				$userFactory = MediaWikiServices::getInstance()->getUserFactory();
				$user = $userFactory->newFromUserIdentity( $identity );
			}
		}

		$this->addAnnotations( $title, $wikiPage, $revision, $user );

		// In case of a restricted update, only the protection update is required
		// hence the process bails-out early to avoid unnecessary DB connections
		// or updates
		if ( $this->checkUpdateEditProtection( $wikiPage, $revision ) === true ) {
			return true;
		}

		$this->checkChangePropagation();

		$connection = $this->store->getConnection( 'mw.db' );

		// An update job doesn't repeat the steps only an edit runs, so a failed store update must not undo them
		$connection->commitAndWaitForReplication( __METHOD__, $transactionTicket, [ 'ifWritesSince' => $startTime ] );

		try {
			$this->updateData();
			$connection->commitAndWaitForReplication( __METHOD__, $transactionTicket );
		} catch ( Throwable $e ) {
			// The ID cache can hold IDs and hashes that the rollback removes, and the retry can run in this process
			$this->store->getObjectIds()->initCache();
			$this->queueRetry( $e );
			throw $e;
		} finally {
			// Also when the update fails, as the store may already have saved the data
			$this->eventDispatcher->dispatch(
				'InvalidatePropertySpecificationLookupCache',
				[ 'context' => 'DataUpdater', 'subject' => $this->getSubject() ]
			);
		}

		return true;
	}

	private function addAnnotations( Title $title, WikiPage $wikiPage, $revision, ?User $user ) {
		$applicationFactory = ApplicationFactory::getInstance();

		if ( $revision !== null ) {
			$this->processSemantics =
				$applicationFactory->getNamespaceExaminer()->isSemanticEnabled(
					$title->getNamespace()
				);
		}

		if ( !$this->processSemantics ) {
			$this->semanticData = new SemanticData( $this->getSubject() );
			return $this->semanticData;
		}

		$pageInfoProvider = $applicationFactory->newMwCollaboratorFactory()->newPageInfoProvider(
			$wikiPage,
			$revision,
			$user
		);

		if ( $revision !== null ) {
			$this->semanticData->setExtensionData( 'revision_id', $revision->getId() );
		}

		$propertyAnnotatorFactory = $applicationFactory->singleton( 'PropertyAnnotatorFactory' );

		$propertyAnnotator = $propertyAnnotatorFactory->newNullPropertyAnnotator(
			$this->semanticData
		);

		$propertyAnnotator = $propertyAnnotatorFactory->newPredefinedPropertyAnnotator(
			$propertyAnnotator,
			$pageInfoProvider
		);

		// Standard text hooks are not run through a JSON content object therefore
		// we attach possible annotations at this point
		if ( $title->getNamespace() === SMW_NS_SCHEMA ) {

			$schemaFactory = $applicationFactory->singleton( 'SchemaFactory' );

			try {
				$schema = $schemaFactory->newSchema(
					$title->getDBKey(),
					$pageInfoProvider->getNativeData()
				);
			} catch ( Exception ) {
				$schema = null;
			}

			$propertyAnnotator = $propertyAnnotatorFactory->newSchemaPropertyAnnotator(
				$propertyAnnotator,
				$schema
			);

			$schemaFactory->pushChangePropagationDispatchJob( $schema );
		}

		$propertyAnnotator->addAnnotation();

		MediaWikiServices::getInstance()
			->getHookContainer()
			->run(
				'SMW::DataUpdater::ContentProcessor',
				[
					$this->semanticData,
					$wikiPage->getContent()
				]
			);
	}

	private function checkUpdateEditProtection( $wikiPage, ?RevisionRecord $revision ) {
		$applicationFactory = ApplicationFactory::getInstance();

		$editProtectionUpdater = $applicationFactory->create(
			'EditProtectionUpdater',
			$wikiPage,
			$this->takeSavedBy( $revision )
		);

		$editProtectionUpdater->doUpdateFrom( $this->semanticData );

		return $editProtectionUpdater->isRestrictedUpdate();
	}

	/**
	 * An `Is edit protected` annotation changes the page's protection only for the user who saved the stored
	 * revision, and only in the store update of that save. Neither the request's user nor the revision's author will
	 * do: a template edit refreshes the pages that use it in jobs, which can run in any user's request, and the latest
	 * revision of a protected page is the protecting admin's. A job runner keeps the record of a save made by one job
	 * while it runs the later ones, so a refresh of the saved revision must not find it.
	 */
	private function takeSavedBy( ?RevisionRecord $revision ): ?UserIdentity {
		$revisionId = $revision?->getId();

		if ( $revisionId === null ) {
			return null;
		}

		return MediaWikiServices::getInstance()->getService( 'SMW.SavedRevisions' )->takeSavedBy( $revisionId );
	}

	/**
	 * @note Comparison must happen *before* the storage update;
	 * even finding uses of a property fails after its type changed.
	 */
	private function checkChangePropagation(): void {
		// canCreateUpdateJob: if it is not enabled there's not much to do here
		// isChangeProp: means the update is part of the ChangePropagationDispatchJob
		// therefore skip
		if ( !$this->canCreateUpdateJob || $this->isChangeProp ) {
			return;
		}

		$this->changePropagationNotifier->checkAndNotify( $this->semanticData );
	}

	private function updateData(): bool {
		$this->store->setOption(
			Store::OPT_CREATE_UPDATE_JOB,
			$this->canCreateUpdateJob
		);

		$semanticData = $this->checkForPossibleRedirectPreUpdate(
			$this->semanticData
		);

		$subject = $semanticData->getSubject();

		if ( $this->processSemantics ) {
			$this->store->updateData( $semanticData );
		} elseif ( $this->store->getObjectIds()->exists( $subject ) ) {
			// Only clear the data where it is know that "exists" is true otherwise
			// an empty entity is created and later being removed by the
			// "PropertyTableOutdatedReferenceDisposer" since it is an entity that is
			// empty == has no reference
			$this->store->clearData( $subject );
		}

		return true;
	}

	/**
	 * Nothing else stores the page's data again once its update failed. Update jobs cannot create
	 * update jobs; one that fails in the job queue is retried by the queue.
	 */
	private function queueRetry( Throwable $e ): void {
		$applicationFactory = ApplicationFactory::getInstance();

		if ( !$this->canCreateUpdateJob || !$applicationFactory->getSettings()->get( 'smwgEnableUpdateJobs' ) ) {
			return;
		}

		$title = $this->getSubject()->getTitle();

		try {
			$applicationFactory->newJobFactory()->newUpdateJob(
				$title,
				[ UpdateJob::FORCED_UPDATE => true, 'origin' => 'DataUpdater' ]
			)->lazyPush();
		} catch ( Throwable $queueError ) {
			// The caller has to see why the update failed, not why queuing its retry failed
			$this->logger->warning(
				'Queuing an update job for {title} failed: {error}',
				[ 'role' => 'production', 'title' => $title->getPrefixedDBkey(), 'error' => $queueError->getMessage() ]
			);
			return;
		}

		$this->logger->info(
			'Queued an update job for {title} ({origin}) because storing its semantic data failed: {error}',
			[
				'role' => 'production',
				'title' => $title->getPrefixedDBkey(),
				'origin' => implode( ', ', (array)$this->origin ),
				'error' => $e->getMessage()
			]
		);
	}

	private function checkForPossibleRedirectPreUpdate(
		SemanticData $semanticData
	): SemanticData {
		$redirects = $semanticData->getPropertyValues(
			new Property( '_REDI' )
		);

		$target = end( $redirects );

		if ( $target === false || $semanticData->getSubject()->equals( $target ) ||
			!$target instanceof DIWikiPage
		) {
			return $semanticData;
		}

		if ( $this->canCreateUpdateJob ) {
			return $this->updateRedirectTarget( $semanticData, $target );
		}

		// Changing the title runs or queues more update jobs, so an update job that did it could repeat without end
		if ( $this->isStoredWithoutRedirect( $semanticData->getSubject() ) ) {
			$this->store->clearData( $semanticData->getSubject() );
		}

		return $this->newRedirectOnlyData( $semanticData, $target );
	}

	private function isStoredWithoutRedirect( DIWikiPage $subject ): bool {
		$entityIdManager = $this->store->getObjectIds();

		return $entityIdManager->exists( $subject ) && !$entityIdManager->isRedirect( $subject );
	}

	private function updateRedirectTarget(
		SemanticData $semanticData,
		DIWikiPage $target
	): SemanticData {
		// #895
		// Force a manual changeTitle before the general update otherwise
		// #redirect can cause an inconsistent data container
		$sourceTitle = $semanticData->getSubject()->getTitle();
		$targetTitle = $target->getTitle();

		$this->store->changeTitle(
			$sourceTitle,
			$targetTitle,
			$sourceTitle->getArticleID(),
			$targetTitle->getArticleID()
		);

		return $this->newRedirectOnlyData( $semanticData, $target );
	}

	private function newRedirectOnlyData(
		SemanticData $semanticData,
		DIWikiPage $target
	): SemanticData {
		// The general rule is that a redirect page is not expected to contain
		// any other annotation other than that of the redirect target.

		// #4336
		// An exception to this rule is when equality support is disabled and
		// `smwgAnnotationSupportForRedirects` was explicitly set to allow
		// annotations to remain on the redirect page.

		// Clear the data and only keep the reference to the traget, using this as
		// safeguard so that even when text contains annotations there are removed
		// from the `Store`.
		$redirectOnlyData = new SemanticData( $semanticData->getSubject() );
		$redirectOnlyData->addPropertyObjectValue( new Property( '_REDI' ), $target );
		$redirectOnlyData->setOption(
			Enum::OPT_SUSPEND_PURGE,
			$semanticData->getOption( Enum::OPT_SUSPEND_PURGE )
		);

		return $redirectOnlyData;
	}

}
