<?php

namespace SMW\SQLStore;

use Psr\Log\LoggerInterface;
use SMW\DataItems\Property;
use SMW\Exception\PredefinedPropertyLabelMismatchException;
use SMW\Exception\PropertyLabelNotResolvedException;
use SMW\Listener\ChangeListener\ChangeListeners\PropertyChangeListener;
use SMW\Parameters;
use SMW\SQLStore\Exception\TableMissingIdFieldException;
use SMW\Store;
use Wikimedia\Rdbms\DBError;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class PropertyTableUpdater {

	private ?PropertyChangeListener $propertyChangeListener = null;

	/**
	 * @var int[] Usage count changes by property ID
	 */
	private array $usageCountChanges = [];

	/**
	 * @var true[] IDs of the properties and categories to touch, as keys
	 */
	private array $sharedIds = [];

	/**
	 * @var true[] IDs of the subjects to touch when the update of their page ends, as keys
	 */
	private array $changedSubjectIds = [];

	/**
	 * @var true[]|null IDs of the properties in $queryDependencyPropertyExemptionList, as keys
	 */
	private ?array $exemptPropertyIds = null;

	/**
	 * @since 3.0
	 *
	 * @param Store $store
	 * @param PropertyStatisticsStore $propertyStatisticsStore
	 * @param LoggerInterface $logger
	 * @param string[] $queryDependencyPropertyExemptionList
	 */
	public function __construct(
		private readonly Store $store,
		private readonly PropertyStatisticsStore $propertyStatisticsStore,
		private readonly LoggerInterface $logger,
		private readonly array $queryDependencyPropertyExemptionList,
	) {
	}

	/**
	 * @since 3.2
	 *
	 * @param PropertyChangeListener $propertyChangeListener
	 */
	public function setPropertyChangeListener( PropertyChangeListener $propertyChangeListener ): void {
		$this->propertyChangeListener = $propertyChangeListener;
	}

	/**
	 * Update all property tables and any dependent data (hashes, etc.) by
	 * inserting/deleting the given values. The ID of the page that is
	 * updated, and the hashes of the properties must be given explicitly
	 * (the hashes could not be computed from the insert and delete data
	 * alone anyway). The usage counts and touched fields of the properties
	 * and categories involved are written by writeSharedRowsOnCommit(), the
	 * touched fields of the changed subjects by touchChangedSubjects().
	 *
	 * @since 3.0
	 *
	 * @param int $id
	 * @param Parameters $parameters
	 */
	public function update( $id, Parameters $parameters ): void {
		$insert_rows = $parameters->get( 'insert_rows' );
		$delete_rows = $parameters->get( 'delete_rows' );

		$this->doUpdate( $insert_rows, $delete_rows );
		$new_hashes = $parameters->get( 'new_hashes' );

		// If only rows are marked for deletion then modify hashs to ensure that
		// any inbalance can be corrected by the next insert operation for which
		// the new_hashes are computed (seen in connection with redirects)
		if ( $insert_rows === [] && $delete_rows !== [] ) {
			foreach ( $new_hashes as $key => $hash ) {
				$new_hashes[$key] = $hash . '.d';
			}
		}

		if ( $insert_rows !== [] || $delete_rows !== [] ) {
			$this->store->getObjectIds()->setPropertyTableHashes( $id, $new_hashes );
		}
	}

	/**
	 * Records a change of the subject that changed no row, such as a new order of its values.
	 *
	 * @since 7.5.3
	 */
	public function addChangedSubject( int $id ): void {
		$this->changedSubjectIds[$id] = true;
	}

	/**
	 * Touches the subjects whose data changed since the last call, and their page when any did. A page whose
	 * queries run while the update is open reads the data from before it, so the touch comes last.
	 *
	 * @since 7.5.3
	 *
	 * @param int $pageId the page the changed subjects and their subobjects belong to
	 */
	public function touchChangedSubjects( int $pageId ): void {
		if ( $this->changedSubjectIds === [] ) {
			return;
		}

		$this->changedSubjectIds[$pageId] = true;
		$ids = array_keys( $this->changedSubjectIds );
		$this->changedSubjectIds = [];

		$this->update_touched( $ids );
	}

	/**
	 * Writes the usage counts and touched fields of the properties and categories that update()
	 * and addToUsageCount() changed once the open transaction commits, in one transaction of
	 * their own, and drops them if it rolls back. Every page using a property or category shares
	 * these rows, so writing them inside a page update's transaction makes concurrent updates
	 * conflict and roll back each other's data.
	 *
	 * @since 7.4.1
	 */
	public function writeSharedRowsOnCommit(): void {
		$usageCountChanges = array_filter( $this->usageCountChanges );
		$sharedIds = array_keys( $this->sharedIds );
		$this->usageCountChanges = [];
		$this->sharedIds = [];

		if ( $usageCountChanges === [] && $sharedIds === [] ) {
			return;
		}

		// Concurrent writers then lock the rows in the same order and cannot deadlock
		ksort( $usageCountChanges );
		sort( $sharedIds );

		$this->store->getConnection( 'mw.db' )->onTransactionCommitOrIdle(
			fn () => $this->writeSharedRows( $usageCountChanges, $sharedIds )
		);
	}

	private function writeSharedRows( array $usageCountChanges, array $sharedIds ): void {
		try {
			$this->store->getConnection( 'mw.db' )->doSectionTransaction(
				__METHOD__,
				function () use ( $usageCountChanges, $sharedIds ): void {
					$this->propertyStatisticsStore->addToUsageCounts( $usageCountChanges );
					$this->update_touched( $sharedIds );
				}
			);
		} catch ( DBError $e ) {
			// The page's data has committed, so the update has not failed
			$this->logger->warning(
				'Writing the usage counts and touched fields of properties and categories failed: {error}',
				[ 'error' => $e->getMessage(), 'exception' => $e ]
			);
		}
	}

	/**
	 * Adds a usage count change for writeSharedRowsOnCommit() to write.
	 *
	 * @since 7.4.1
	 */
	public function addToUsageCount( int $pid, int $change ): void {
		$this->usageCountChanges[$pid] = ( $this->usageCountChanges[$pid] ?? 0 ) + $change;
	}

	/**
	 * Drops what is left to write of the updates since the last writes, as when they roll back.
	 *
	 * @since 7.4.1
	 */
	public function discardSharedRows(): void {
		$this->usageCountChanges = [];
		$this->sharedIds = [];
		$this->changedSubjectIds = [];
	}

	/**
	 * It is assumed and required that the tables mentioned in
	 * $tablesInsertRows and $tablesDeleteRows are the same, and that all
	 * $rows in these datasets refer to the same subject ID.
	 *
	 * @param array $insert_rows
	 * @param array $delete_rows
	 */
	private function doUpdate( array $insert_rows, array $delete_rows ): void {
		$propertyTables = $this->store->getPropertyTables();

		// Note: by construction, the inserts and deletes have the same table keys.
		// Note: by construction, the inserts and deletes are currently disjoint;
		// yet we delete first to make the method more robust/versatile.
		foreach ( $insert_rows as $tableName => $insertRows ) {

			$propertyTable = $propertyTables[$tableName];

			// Should not occur, but let's be strict
			if ( !$propertyTable->usesIdSubject() ) {
				throw new TableMissingIdFieldException( $propertyTable->getName() );
			}

			// Delete
			$this->update_rows( $propertyTable, $delete_rows[$tableName], false );

			// Insert
			$this->update_rows( $propertyTable, $insertRows, true );

			$this->aggregate_ids( $this->changedSubjectIds, $propertyTable, $insertRows );
			$this->aggregate_ids( $this->changedSubjectIds, $propertyTable, $delete_rows[$tableName] );
		}
	}

	/**
	 * Update one property table by inserting or deleting rows, and compute
	 * the changes that this entails for the property usage counts. The
	 * given rows are inserted into the table if $insert is true; otherwise
	 * they are deleted. The property usage counts are recorded in the
	 * call-by-ref parameter $propertyUseIncrements.
	 *
	 * The method assumes that all of the given rows are about the same
	 * subject. This is ensured by callers.
	 *
	 * @param PropertyTableDefinition $propertyTable
	 * @param array $rows array of rows to insert/delete
	 * @param bool $insert
	 */
	private function update_rows( PropertyTableDefinition $propertyTable, array $rows, bool $insert ): void {
		if ( $rows === [] ) {
			return;
		}

		if ( $insert ) {
			$this->insert( $propertyTable, $rows );
		} else {
			$this->delete( $propertyTable, $rows );
		}

		if ( $propertyTable->isFixedPropertyTable() ) {

			$property = new Property(
				$propertyTable->getFixedProperty()
			);

			$pid = $this->store->getObjectIds()->makeSMWPropertyID( $property );
		}

		foreach ( $rows as $row ) {

			if ( !$propertyTable->isFixedPropertyTable() ) {
				$pid = $row['p_id'];
			}

			if ( !isset( $pid ) ) {
				continue;
			}

			$this->propertyChangeListener->recordChange(
				$pid,
				[ 'row' => $row ]
			);

			$this->addToUsageCount( $pid, $insert ? 1 : -1 );
		}
	}

	private function insert( PropertyTableDefinition $propertyTable, array $rows ): void {
		$connection = $this->store->getConnection( 'mw.db' );
		$tableName = $propertyTable->getName();

		$connection->newInsertQueryBuilder()
			->insertInto( $tableName )
			->rows( $rows )
			->caller( __METHOD__ . "-$tableName" )
			->execute();
	}

	private function delete( PropertyTableDefinition $propertyTable, array $rows ): void {
		$condition = '';
		$connection = $this->store->getConnection( 'mw.db' );

		// We build a condition that mentions s_id only once,
		// since it must be the same for all rows. This should
		// help the DBMS in selecting the rows (it would not be
		// easy for to detect that all tuples share one s_id).
		$sid = false;
		$tableName = $propertyTable->getName();

		foreach ( $rows as $row ) {
			if ( $sid === false ) {
				if ( !array_key_exists( 's_id', (array)$row ) ) {
					// FIXME: The assumption that s_id is present does not hold.
					// This return is there to prevent fatal errors, but does
					// not fix the issue of this code being broken
					return;
				}

				// 's_id' exists for all tables with $propertyTable->usesIdSubject()
				$sid = $row['s_id'];
			}

			unset( $row['s_id'] );

			if ( $condition != '' ) {
				$condition .= ' OR ';
			}

			$condition .= '(' . $connection->makeList( $row, LIST_AND ) . ')';
		}

		$condition = "s_id=" . $connection->addQuotes( $sid ) . " AND ($condition)";

		$connection->newDeleteQueryBuilder()
			->deleteFrom( $tableName )
			->where( $condition )
			->caller( __METHOD__ . "-$tableName" )
			->execute();
	}

	private function aggregate_ids( array &$ids, $propertyTable, $rows ): void {
		if ( $rows === [] ) {
			return;
		}

		$isCategory = false;
		$pid = null;

		if ( $propertyTable->isFixedPropertyTable() ) {

			$property = new Property(
				$propertyTable->getFixedProperty()
			);

			$pid = $this->store->getObjectIds()->makeSMWPropertyID( $property );
			$isCategory = $property->getKey() === '_INST';
			$this->sharedIds[$pid] = true;
		}

		foreach ( $rows as $row ) {
			if ( $isCategory ) {
				$this->sharedIds[$row['o_id']] = true;
			}

			if ( $this->countsForQueryDependencies( (int)( $pid ?? $row['p_id'] ) ) ) {
				$ids[$row['s_id']] = true;
			}

			// Individual pid for non-fixed tables
			if ( isset( $row['p_id'] ) ) {
				$this->sharedIds[$row['p_id']] = true;
			}
		}
	}

	private function countsForQueryDependencies( int $pid ): bool {
		$this->exemptPropertyIds ??= $this->findExemptPropertyIds();

		return !isset( $this->exemptPropertyIds[$pid] );
	}

	/**
	 * @return true[] the IDs as keys
	 */
	private function findExemptPropertyIds(): array {
		$ids = [];

		foreach ( $this->queryDependencyPropertyExemptionList as $key ) {
			try {
				$property = new Property( str_replace( ' ', '_', $key ) );
			} catch ( PropertyLabelNotResolvedException | PredefinedPropertyLabelMismatchException ) {
				// A stale entry, such as a property of an extension no longer installed, must not stop the update
				continue;
			}

			$ids[$this->store->getObjectIds()->getSMWPropertyID( $property )] = true;
		}

		return $ids;
	}

	private function update_touched( array $ids ): void {
		if ( $ids === [] ) {
			return;
		}

		$connection = $this->store->getConnection( 'mw.db' );
		$touched = $connection->timestamp();

		$connection->newUpdateQueryBuilder()
			->update( SQLStore::ID_TABLE )
			->set( [ 'smw_touched' => $touched ] )
			->where( [ 'smw_id' => $ids ] )
			->caller( __METHOD__ )
			->execute();
	}

}
