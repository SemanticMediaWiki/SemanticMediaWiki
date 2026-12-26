<?php

namespace SMW\SQLStore\QueryEngine\Fulltext;

use MediaWiki\SpecialPage\SpecialPage;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\JobFactory;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\PropertyTableDefinition;

/**
 * Updates the index entries of the subjects that refer to an entity whose ID or
 * sort key changed. The index holds the sort key of a page value and the ID of
 * the property, but the data of those subjects is not updated when either
 * changes, so there is no ChangeOp for the TextChangeUpdater.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class ReferenceChangeUpdater {

	/**
	 * Number of subjects updated by one job. Any number of subjects can refer to
	 * an entity, so the update never runs within the one that changed the entity.
	 */
	private const BATCH_SIZE = 100;

	/**
	 * @since 7.5.3
	 */
	public function __construct(
		private readonly Database $connection,
		private readonly SearchTableRebuilder $searchTableRebuilder,
		private readonly JobFactory $jobFactory,
		private readonly EntityIdManager $entityIdManager,
	) {
	}

	/**
	 * @since 7.5.3
	 *
	 * @return int[] IDs of the subjects that have the entity as an indexable value
	 */
	public function findSubjectsByValue( int $id ): array {
		return $this->findSubjects(
			[ 'o_id' => $id ],
			static fn ( PropertyTableDefinition $table ) => $table->getDiType() === DataItem::TYPE_WIKIPAGE
		);
	}

	/**
	 * @since 7.5.3
	 *
	 * @return int[] IDs of the subjects that have an indexable value for the property,
	 *     without fixed properties as their tables do not hold the property ID
	 */
	public function findSubjectsByProperty( int $id ): array {
		return $this->findSubjects(
			[ 'p_id' => $id ],
			static fn ( PropertyTableDefinition $table ) => !$table->isFixedPropertyTable()
		);
	}

	/**
	 * Queues the update of the index entries of the given subjects.
	 *
	 * @since 7.5.3
	 *
	 * @param int[] $subjectIds
	 */
	public function pushUpdates( array $subjectIds ): void {
		if ( !$this->searchTableRebuilder->canRebuild() ) {
			return;
		}

		foreach ( array_chunk( array_unique( $subjectIds ), self::BATCH_SIZE ) as $batch ) {
			$this->jobFactory->newFulltextSearchTableUpdateJob(
				SpecialPage::getTitleFor( 'SMWAdmin' ),
				[ 'subjects' => $batch ]
			)->lazyPush();
		}
	}

	/**
	 * @see FulltextSearchTableUpdateJob::run
	 *
	 * @since 7.5.3
	 *
	 * @param int[] $subjectIds
	 */
	public function updateSubjects( array $subjectIds ): void {
		$ticket = $this->connection->getEmptyTransactionTicket( __METHOD__ );

		foreach ( $subjectIds as $subjectId ) {
			// The rebuild reads from a replica that has to have the change behind this job, and
			// a later edit of the subject, which it would otherwise overwrite with the old text
			$this->connection->commitAndWaitForReplication( __METHOD__, $ticket );
			// A sort key that another process changed after an earlier subject was read
			// would otherwise come from the cache
			$this->entityIdManager->initCache();
			$this->searchTableRebuilder->rebuildChunk( $subjectId, 1 );
		}
	}

	/**
	 * @return int[]
	 */
	private function findSubjects( array $condition, callable $hasField ): array {
		if ( !$this->searchTableRebuilder->canRebuild() ) {
			return [];
		}

		$subjectIds = [];

		foreach ( $this->searchTableRebuilder->getSearchTable()->getPropertyTables() as $propertyTable ) {
			if ( !$hasField( $propertyTable ) || !$this->isIndexed( $propertyTable ) ) {
				continue;
			}

			// From the primary, a replica may not have the latest references yet
			$ids = $this->connection->newPrimarySelectQueryBuilder()
				->select( 's_id' )
				->distinct()
				->from( $propertyTable->getName() )
				->where( $condition )
				->caller( __METHOD__ )
				->fetchFieldValues();

			foreach ( $ids as $subjectId ) {
				$subjectIds[(int)$subjectId] = true;
			}
		}

		return array_keys( $subjectIds );
	}

	private function isIndexed( PropertyTableDefinition $propertyTable ): bool {
		$searchTable = $this->searchTableRebuilder->getSearchTable();

		if ( !$propertyTable->usesIdSubject() || !$searchTable->isValidByType( $propertyTable->getDiType() ) ) {
			return false;
		}

		return !$propertyTable->isFixedPropertyTable() ||
			!$searchTable->isExemptedProperty( new Property( $propertyTable->getFixedProperty() ) );
	}

}
