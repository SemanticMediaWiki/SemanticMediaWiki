<?php

namespace SMW\SQLStore;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Listener\ChangeListener\ChangeRecord;
use SMW\MediaWiki\Jobs\UpdateJob;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Site;
use SMW\SQLStore\EntityStore\CachingSemanticDataLookup;
use SMW\SQLStore\EntityStore\IdChanger;
use SMW\Store;
use SMW\Utils\Flag;

/**
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class RedirectUpdater {

	/**
	 * @var array
	 */
	private array $lookupCache = [];

	private Flag $equalitySupport;

	/**
	 * @since 3.1
	 */
	public function __construct(
		private readonly Store $store,
		private readonly IdChanger $idChanger,
		private readonly TableFieldUpdater $tableFieldUpdater,
		private readonly PropertyTableUpdater $propertyTableUpdater,
	) {
		$this->equalitySupport = new Flag( 0 );
	}

	/**
	 * @since 3.1
	 *
	 * @param int $equalitySupport
	 */
	public function setEqualitySupport( int $equalitySupport ): void {
		$this->equalitySupport = new Flag( $equalitySupport );
	}

	/**
	 * This method applies changes from when the `Settings` change listener
	 * receives change events from `Settings:set`.
	 *
	 * @since 3.2
	 *
	 * @param string $key
	 * @param ChangeRecord $changeRecord
	 */
	public function applyChangesFromListener( string $key, ChangeRecord $changeRecord ): void {
		if ( $key === 'smwgQEqualitySupport' ) {
			$this->setEqualitySupport( $changeRecord->get( $key ) );
		}
	}

	/**
	 * Move all cached information about subobjects.
	 *
	 * @todo This method is neither efficient nor very convincing
	 * architecturally; it should be redesigned.
	 *
	 * @since 1.8
	 *
	 * @param string $source
	 * @param int $oldnamespace
	 * @param string $target
	 * @param int $newnamespace
	 */
	public function moveSubobjects( $source, $oldnamespace, $target, $newnamespace ): void {
		$idTable = $this->store->getObjectIds();

		// Currently we have no way to change title and namespace across all entries.
		// Best we can do is clear the cache to avoid wrong hits:
		if ( $oldnamespace != SMW_NS_PROPERTY || $newnamespace != SMW_NS_PROPERTY ) {
			$idTable->deleteCache( $source, $oldnamespace, '', '' );
			$idTable->deleteCache( $target, $newnamespace, '', '' );
		}
	}

	/**
	 * Implementation of SMWStore::changeTitle(). In contrast to
	 * updateRedirects(), this function does not simply write a redirect
	 * from the old page to the new one, but also deletes all data that may
	 * already be stored for the new title (normally the new title should
	 * belong to an empty page that has no data but at least it could have a
	 * redirect to the old page), and moves all data that exists for the old
	 * title to the new location. Thus, the function executes three steps:
	 * delete data at newtitle, move data from oldtitle to newtitle, and set
	 * redirect from oldtitle to newtitle. In some cases, the goal can be
	 * achieved more efficiently, e.g. if the new title does not occur in SMW
	 * yet: then we can just change the ID records for the titles instead of
	 * changing all data tables
	 *
	 * Note that the implementation ignores the MediaWiki IDs since this
	 * store has its own ID management. Also, the function requires that both
	 * titles are local, i.e. have empty interwiki prefix.
	 *
	 * @todo Currently the sortkey is not moved with the remaining data. It is
	 * not possible to move it reliably in all cases: we cannot distinguish an
	 * unset sortkey from one that was set to the name of oldtitle. Maybe use
	 * update jobs right away?
	 *
	 * @since 1.8
	 *
	 * @param WikiPage $source
	 * @param WikiPage $target
	 * @param array $options
	 */
	public function doUpdate( WikiPage $source, WikiPage $target, array $options ): void {
		$idTable = $this->store->getObjectIds();
		$this->lookupCache = [];

		$this->deleteConceptCache( $source );

		// get IDs but do not resolve redirects:
		$sid = $idTable->getSMWPageID(
			$source->getDBkey(),
			$source->getNamespace(),
			'',
			'',
			false
		);

		$tid = $idTable->getSMWPageID(
			$target->getDBkey(),
			$target->getNamespace(),
			'',
			'',
			false
		);

		$redirectsAreResolved = $this->equalitySupport->not( SMW_EQ_NONE );

		if ( $redirectsAreResolved && $tid == 0 && !$idTable->isRedirect( $source ) ) {
			// Easy case: target not used anywhere yet, just hijack its title for our current id
			$this->updateTarget( $source, $target, $sid );
		} elseif (
			$redirectsAreResolved &&
			( $tid == 0 || ( $this->isResolvedRedirect( $source, $sid ) && !$this->storesPreviousDataFirst( $source ) ) )
		) {
			$this->changeRedirectTarget( $source, $target );
		} else { // General move method: should always be correct
			$this->moveAsRedirect( $source, $target, $sid, $tid, $options );
		}
	}

	/**
	 * A redirect that was stored without equality support has no redirect marker, and pages refer to it unresolved
	 */
	private function isResolvedRedirect( WikiPage $page, int $id ): bool {
		$idTable = $this->store->getObjectIds();
		$redirectIds = $idTable->findIdsByTitle( $page->getDBkey(), $page->getNamespace(), SMW_SQL3_SMWREDIIW );

		return $idTable->isRedirect( $page ) && in_array( $id, $redirectIds );
	}

	/**
	 * An edit of a property or category stores the previous data again and leaves the change to jobs. The target
	 * looks unchanged then, and the general move queues the pages that refer to the redirect all the same.
	 */
	private function storesPreviousDataFirst( WikiPage $redirect ): bool {
		return in_array( $redirect->getNamespace(), [ SMW_NS_PROPERTY, NS_CATEGORY ], true );
	}

	/**
	 * A redirect has no data to move, but the pages that refer to it are stored with its old target. The store
	 * update queues them, and its transaction keeps their jobs from running before the new target is stored.
	 */
	private function changeRedirectTarget( WikiPage $source, WikiPage $target ): void {
		$semanticData = new SemanticData( $source );
		$semanticData->addPropertyObjectValue( new Property( '_REDI' ), $target );

		$this->store->updateData( $semanticData );
	}

	/**
	 * A concept's cached results come from its own definition, so they must not move to the page it
	 * becomes a redirect to.
	 */
	private function deleteConceptCache( WikiPage $source ): void {
		$title = $source->getTitle();

		if ( $title !== null && $source->getNamespace() === SMW_NS_CONCEPT ) {
			$this->store->deleteConceptCache( $title );
		}
	}

	/**
	 * @since 3.1
	 *
	 * @param CachingSemanticDataLookup $semanticDataLookup
	 */
	public function invalidateLookupCache( CachingSemanticDataLookup $semanticDataLookup ): void {
		foreach ( $this->lookupCache as $id ) {
			$semanticDataLookup->invalidateCache( $id );
		}
	}

	/**
	 * @since 3.1
	 *
	 * @param Title $source
	 * @param Title $target
	 * @param array $options
	 */
	public function triggerChangeTitleUpdate( Title $source, Title $target, array $options ): void {
		$oldTitle = $options['redirect_id'] == 0 ? null : $source;
		$titles = $oldTitle !== null ? [ $oldTitle, $target ] : [ $target ];

		$parameters = [
			UpdateJob::FORCED_UPDATE => true,
			'origin' => 'ChangeTitleUpdate',
		];

		$cli = $this->isCommandLineMode();

		// Online with the update-job queue enabled (the default): push
		// deduplicated jobs to the queue so the (potentially heavy) target
		// re-parse runs on a worker instead of synchronously on the webserver.
		// `UpdateJob` sets `removeDuplicates`, so identical jobs collapse while
		// still queued. See #5619.
		if ( !$cli && $this->store->getOption( 'smwgEnableUpdateJobs' ) ) {
			$jobFactory = ApplicationFactory::getInstance()->newJobFactory();

			foreach ( $titles as $title ) {
				$jobFactory->newUpdateJob( $title, $parameters )->lazyPush();
			}

			return;
		}

		// CLI / job-runner, or wikis with the update-job queue disabled: run
		// synchronously as before (immediately in CLI, otherwise post-send) so
		// the #895 redirect cleanup is never silently skipped. `UpdateJob::run()`
		// ignores `smwgEnableUpdateJobs`.
		$update = static function () use ( $titles, $parameters ): void {
			$jobFactory = ApplicationFactory::getInstance()->newJobFactory();

			foreach ( $titles as $title ) {
				$jobFactory->newUpdateJob( $title, $parameters )->run();
			}
		};

		if ( $cli ) {
			$update();
		} else {
			DeferredUpdates::addCallableUpdate( $update );
		}
	}

	/**
	 * Seam over `Site::isCommandLineMode()` so the queue-vs-inline branch in
	 * `triggerChangeTitleUpdate()` is unit-testable; PHPUnit always runs as CLI.
	 */
	protected function isCommandLineMode(): bool {
		return Site::isCommandLineMode();
	}

	/**
	 * @since 3.2
	 *
	 * @param array $redirects
	 *
	 * @return bool
	 */
	public function shouldCleanUpAnnotationsAndRedirects( array $redirects = [] ): bool {
		if ( $redirects === [] ) {
			return false;
		}

		return true;
	}

	/**
	 * @since 3.2
	 *
	 * @param WikiPage $subject
	 * @param array $redirects
	 */
	public function cleanUpAnnotationsAndRedirects( WikiPage $subject, array $redirects ): void {
		$this->updateRedirects( $subject, end( $redirects ) );
	}

	/**
	 * @since 3.2
	 *
	 * @param WikiPage $subject
	 */
	public function discardRemnantRedirects( WikiPage $subject ): void {
		// The lookup ignores the subobject name and would find the redirect of the page
		if ( $subject->getSubobjectName() !== '' ) {
			return;
		}

		$entityIdManager = $this->store->getObjectIds();
		$target_id = 0;

		// Any remanent redirects on a subject that isn't suppose to have one?
		$redirect_id = $entityIdManager->findRedirect(
			$subject->getDBkey(),
			$subject->getNamespace()
		);

		// No changes required!
		if ( $redirect_id == $target_id ) {
			return;
		}

		$this->updateRedirects( $subject );
	}

	/**
	 * Helper method to write information about some redirect. Various updates
	 * can be necessary if redirects are resolved as identities in SMW. The
	 * title and namespace of the affected page and of its updated redirect
	 * target are given. The target can be empty ('') to delete any redirect.
	 * Returns the canonical ID that is now to be used for the subject.
	 *
	 * This method does not change the ids of the affected pages, and thus it
	 * is not concerned with updates of the data that is currently stored for
	 * the subject. Normally, a subject that is a redirect will not have other
	 * data, but this method does not depend on this.
	 *
	 * @note Please make sure you fully understand this code before making any
	 * changes here. Keeping the redirect structure consistent is important,
	 * and errors in this code can go unnoticed for quite some time.
	 *
	 * @note This method merely handles the addition or deletion of a redirect
	 * statement in the wiki. It does not assume that any page contents has
	 * been changed (e.g. moved). See changeTitle() for additional handling in
	 * this case.
	 *
	 * @todo Clean up this code.
	 *
	 * @since 1.8
	 *
	 * @param WikiPage $source
	 * @param WikiPage|null $target
	 *
	 * @return int the new canonical ID of the subject
	 */
	public function updateRedirects( WikiPage $source, ?WikiPage $target = null ) {
		// Track count changes for redi property
		$count = 0;

		$connection = $this->store->getConnection( 'mw.db' );
		$idTable = $this->store->getObjectIds();

		// First get id of subject, old redirect target, and current (new)
		// redirect target
		$sid_sort = '';

		// find real id of subject, if any
		$sid = $idTable->getSMWPageIDandSort(
			$source->getDBkey(),
			$source->getNamespace(),
			'',
			'',
			$sid_sort,
			false
		);

		// NOTE: $sid can be 0 here; this is useful to know since it means that
		// fewer table updates are needed
		if ( $target !== null ) {
			$new_tid = $idTable->makeSMWPageID(
				$target->getDBkey(),
				$target->getNamespace(),
				'',
				'',
				false
			);
		} else {
			// real id of new target, if given
			$new_tid = 0;
		}

		$old_tid = $idTable->findRedirect(
			$source->getDBkey(),
			$source->getNamespace()
		);

		// NOTE: $old_tid and $new_tid both (intentionally) ignore further
		// redirects: no redirect chains

		// No changes required?
		if ( $old_tid == $new_tid ) {
			return ( $new_tid == 0 ) ? $sid : $new_tid;
		}

		// It means $old_tid != $new_tid in all cases below
		// Make relevant changes in property tables (don't write the new
		// redirect yet)
		if ( ( $old_tid == 0 ) && ( $sid != 0 ) && $this->equalitySupport->not( SMW_EQ_NONE ) ) { // new redirect
			$this->deleteConceptCache( $source );

			// $smwgQEqualitySupport requires us to change all tables' page references from $sid to $new_tid.
			// Since references must not be 0, we don't have to do this is $sid == 0.
			$this->idChanger->change(
				$sid,
				$new_tid,
				$source->getNamespace(),
				$target->getNamespace(),
				false,
				true
			);

		} elseif ( $old_tid != 0 ) { // existing redirect is changed or deleted

			$count--;

			$idTable->updateRedirect(
				$old_tid,
				$source->getDBkey(),
				$source->getNamespace()
			);

			// Pages that redirected to each other leave references to the redirect itself
			if ( $new_tid != 0 && $sid != 0 ) {
				$idTable->updateRedirect(
					$sid,
					$source->getDBkey(),
					$source->getNamespace()
				);

				// Pages with a query that names the redirect are rendered again
				$this->propertyTableUpdater->addChangedSubject( $sid );
			}
		}

		// Write the new redirect data

		if ( $new_tid != 0 ) { // record a new redirect
			// Redirecting done right:
			// (1) make a new ID with iw SMW_SQL3_SMWREDIIW or
			//     change iw field of current ID in this way,
			// (2) write smw_fpt_redi table,
			// (3) update canonical cache.
			// This order must be obeyed unless you really understand what you are doing!

			if ( ( $old_tid == 0 ) && $this->equalitySupport->not( SMW_EQ_NONE ) ) {
				// mark subject as redirect (if it was no redirect before)
				if ( $sid == 0 ) { // every redirect page must have an ID
					$sid = $idTable->makeSMWPageID(
						$source->getDBkey(),
						$source->getNamespace(),
						SMW_SQL3_SMWREDIIW,
						'',
						false
					);
				} else {
					$sha1 = $idTable->computeSha1(
						[ $source->getDBkey(), $source->getNamespace(), SMW_SQL3_SMWREDIIW, '' ]
					);

					$this->tableFieldUpdater->updateIwField(
						$sid,
						SMW_SQL3_SMWREDIIW,
						$sha1
					);

					$idTable->setCache(
						$source->getDBkey(),
						$source->getNamespace(),
						'',
						'',
						0,
						''
					);

					$idTable->setCache(
						$source->getDBkey(),
						$source->getNamespace(),
						SMW_SQL3_SMWREDIIW,
						'',
						$sid,
						$sid_sort
					);
				}
			}

			$idTable->addRedirect(
				$new_tid,
				$source->getDBkey(),
				$source->getNamespace()
			);

			$count++;

		} else { // delete old redirect
			// This case implies $old_tid != 0 (or we would have new_tid == old_tid above).
			// Therefore $subject had a redirect, and it must also have an ID.
			// This shows that $sid != 0 here.
			if ( $this->equalitySupport->not( SMW_EQ_NONE ) ) { // mark subject as non-redirect

				$sha1 = $idTable->computeSha1(
					[ $source->getDBkey(), $source->getNamespace(), '', '' ]
				);

				$this->tableFieldUpdater->updateIwField(
					$sid,
					'',
					$sha1
				);

				$idTable->setCache(
					$source->getDBkey(),
					$source->getNamespace(),
					SMW_SQL3_SMWREDIIW,
					'',
					0,
					''
				);

				$idTable->setCache(
					$source->getDBkey(),
					$source->getNamespace(),
					'',
					'',
					$sid,
					$sid_sort
				);
			}
		}

		// Flush some caches to be safe, though they are not essential in runs
		// with redirect updates
		$this->lookupCache = [ $sid, $new_tid, $old_tid ];

		$this->propertyTableUpdater->addToUsageCount(
			$idTable->getSMWPropertyID( new Property( '_REDI' ) ),
			$count
		);

		return ( $new_tid == 0 ) ? $sid : $new_tid;
	}

	private function updateTarget( WikiPage $source, WikiPage $target, &$sid ): void {
		$connection = $this->store->getConnection( 'mw.db' );
		$idTable = $this->store->getObjectIds();

		// This condition may not hold even if $target is
		// currently unused/non-existing since we keep old IDs.
		// If equality support is off, then this simple move
		// does too much; fall back to general case below.
		if ( $sid != 0 ) { // change id entry to refer to the new title
			// Note that this also changes the reference for internal objects (subobjects)
			$connection->newUpdateQueryBuilder()
				->update( SQLStore::ID_TABLE )
				->set( [
					'smw_title' => $target->getDBkey(),
					'smw_namespace' => $target->getNamespace(),
					'smw_iw' => '',
					'smw_touched' => $connection->timestamp(),
				] )
				->where( [
					'smw_title' => $source->getDBkey(),
					'smw_namespace' => $source->getNamespace(),
					'smw_iw' => '',
				] )
				->caller( __METHOD__ )
				->execute();

			$this->moveSubobjects(
				$source->getDBkey(),
				$source->getNamespace(),
				$target->getDBkey(),
				$target->getNamespace()
			);

			$idTable->setCache(
				$source->getDBkey(),
				$source->getNamespace(),
				'',
				'',
				0,
				''
			);

			// We do not know the new sortkey, so just clear the cache:
			$idTable->deleteCache(
				$target->getDBkey(),
				$target->getNamespace(),
				'',
				''
			);

		} else { // make new (target) id for use in redirect table
			$sid = $idTable->makeSMWPageID(
				$target->getDBkey(),
				$target->getNamespace(),
				'',
				''
			);
		}

		// At this point, $sid is the id of the target page (according to the IDs table)
		// make redirect id for source:
		$idTable->makeSMWPageID(
			$source->getDBkey(),
			$source->getNamespace(),
			SMW_SQL3_SMWREDIIW,
			''
		);

		$idTable->addRedirect(
			$sid,
			$source->getDBkey(),
			$source->getNamespace()
		);

		$this->propertyTableUpdater->addToUsageCount(
			$idTable->getSMWPropertyID( new Property( '_REDI' ) ),
			1
		);

		// NOTE: there is the (bad) case that the moved page is a redirect. As chains of
		// redirects are not supported by MW or SMW, the above is maximally correct in this case too.
		// NOTE: this temporarily leaves existing redirects to source point to target as well, which
		// will be lost after the next update. Since double redirects are an error anyway, this is not
		// a bad behavior: everything will continue to work until the existing redirects are updated,
		// which will hopefully be done to fix the double redirect.
	}

	private function moveAsRedirect( WikiPage $source, WikiPage $target, $sid, $tid, array $options ): void {
		$connection = $this->store->getConnection( 'mw.db' );
		$idTable = $this->store->getObjectIds();

		// (equality support respected when updating redirects)
		// Delete any existing data (including redirects) from old title
		$this->store->clearData( $source );

		// Move all data of old title to new position:
		if ( $sid != 0 ) {
			$this->idChanger->change(
				$sid,
				$tid,
				$source->getNamespace(),
				$target->getNamespace(),
				true,
				false
			);
		}

		// Associate internal objects (subobjects) with the new title:
		$connection->newUpdateQueryBuilder()
			->update( SQLStore::ID_TABLE )
			->set( [
				'smw_title' => $target->getDBkey(),
				'smw_namespace' => $target->getNamespace(),
				'smw_iw' => '',
			] )
			->where( [
				'smw_title' => $source->getDBkey(),
				'smw_namespace' => $source->getNamespace(),
				'smw_iw' => '',
				$connection->expr( 'smw_subobject', '!=', '' ),
			] )
			->caller( __METHOD__ )
			->execute();

		$this->moveSubobjects(
			$source->getDBkey(),
			$source->getNamespace(),
			$target->getDBkey(),
			$target->getNamespace()
		);

		// `redirect_id` == 0 means that the source was not supposed to be a redirect
		// (source is delete from the db) but instead of deleting all
		// references we will still copy data from old to new during updateRedirects()
		// and clear the semantic data container for the source instance
		// to ensure that no ghost references exists for an deleted source
		// @see Title::moveTo(), createRedirect
		if ( $options['redirect_id'] == 0 ) {
			// Delete any existing data (including redirects) from old title
			$this->updateRedirects( $source );
		} else {
			// Write a redirect from old title to new one:
			// (this also updates references in other tables as needed.)
			// TODO: may not be optimal for the standard case that target
			// existed and redirected to source (PERFORMANCE)
			$this->updateRedirects( $source, $target );
		}
	}

}
