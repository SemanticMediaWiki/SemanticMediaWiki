<?php

namespace SMW\SQLStore\QueryEngine\Fulltext;

use Closure;
use Onoi\MessageReporter\MessageReporter;
use Onoi\MessageReporter\MessageReporterFactory;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\SQLStore;
use SMW\Utils\CliMsgFormatter;
use SMW\Utils\PeriodicStatsFlusher;
use Throwable;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class SearchTableRebuilder {

	/**
	 * @var MessageReporter
	 */
	private $messageReporter;

	private bool $reportVerbose = false;

	private bool $optimization = false;

	private array $skippedTables = [];

	private ?PeriodicStatsFlusher $statsFlusher = null;

	/**
	 * Default number of subject IDs (`s_id`) covered by one chunk.
	 * See rebuildChunk().
	 *
	 * @since 7.4.0
	 */
	public const DEFAULT_BATCH_SIZE = 500;

	public const MAX_BATCH_SIZE = 2000;

	public const MAX_BYTES = 10485760; // 10 * 1024 * 1024

	/**
	 * Property tables that take part in a chunked rebuild,
	 * resolved once per instance. See getChunkTables()
	 */
	private ?array $chunkTables = null;

	/**
	 * @var array<int, bool> Keyed by property ID (`p_id`)
	 */
	private array $exemptedProperties = [];

	/**
	 * @since 2.5
	 */
	public function __construct(
		private readonly Database $connection,
		private readonly SearchTableUpdater $searchTableUpdater,
	) {
		$this->messageReporter = MessageReporterFactory::getInstance()->newNullMessageReporter();
	}

	/**
	 * @since 2.5
	 *
	 * @return SearchTable
	 */
	public function getSearchTable(): SearchTable {
		return $this->searchTableUpdater->getSearchTable();
	}

	/**
	 * @since 2.5
	 *
	 * @param MessageReporter $messageReporter
	 */
	public function setMessageReporter( MessageReporter $messageReporter ): void {
		$this->messageReporter = $messageReporter;
	}

	/**
	 * @since 7.2.0
	 */
	public function setStatsFlusher( PeriodicStatsFlusher $statsFlusher ): void {
		$this->statsFlusher = $statsFlusher;
	}

	/**
	 * @since 2.5
	 *
	 * @param bool $reportVerbose
	 */
	public function reportVerbose( $reportVerbose ): void {
		$this->reportVerbose = (bool)$reportVerbose;
	}

	/**
	 * @since 2.5
	 *
	 * @param bool $optimization
	 */
	public function requestOptimization( $optimization ): void {
		$this->optimization = (bool)$optimization;
	}

	/**
	 * @since 3.2
	 *
	 * @return bool
	 */
	public function canRebuild(): bool {
		return $this->searchTableUpdater->isEnabled();
	}

	/**
	 * @see RebuildFulltextSearchTable::execute
	 *
	 * @since 2.5
	 *
	 * @return bool|null Null if the index cannot be rebuilt
	 */
	public function rebuild(): ?bool {
		if ( !$this->canRebuild() ) {
			return null;
		}

		if ( $this->optimization ) {
			return $this->doOptimize();
		}

		[ , $status ] = $this->rebuildInChunks();

		return $status === 'success';
	}

	/**
	 * Repeatedly runs rebuildChunk(). Optionally, accepts a
	 * maximum time for starting new batches.
	 *
	 * @since 7.4.0
	 * @see RebuildFulltextSearchTable::execute
	 *
	 * @param int $fromSid First subject ID to process (inclusive)
	 * @param int $batchSize Number of subject IDs per chunk
	 * @param int $maxTime Maximum time in seconds, 0 for no limit
	 *     (default), during which further chunks are allowed to be
	 *     started. Because the check is done between batches, a run
	 *     can exceed the runtime by the duration of one chunk/batch.
	 * @return array [<int|null>, <string>] The first item is the
	 *     `$fromSid` with which to resume, or null (if the rebuild has
	 *     been completed or the table updater is disabled); the second
	 *     reports on the status of the rebuild: 'success', 'failure' or
	 *     'cannot rebuild'
	 */
	public function rebuildInChunks(
		int $fromSid = 0,
		int $batchSize = self::DEFAULT_BATCH_SIZE,
		int $maxTime = 0
	): array {
		if ( !$this->canRebuild() ) {
			return [ null, 'cannot rebuild' ];
		}

		// Rebuild
		$status = 'success';
		$batchSize = min( $batchSize, self::MAX_BATCH_SIZE );
		$start = microtime( true );
		$cursor = $fromSid;

		while ( $cursor !== null ) {
			try {
				$cursor = $this->rebuildChunk( $cursor, $batchSize );
			} catch ( Throwable $e ) {
				$this->reportMessage( "\nChunk starting at -s $cursor failed: " . $e->getMessage() . "\n" );
				$status = 'failure';
				break;
			}
			// maxTime
			if ( $cursor !== null && $maxTime > 0 && ( microtime( true ) - $start ) >= $maxTime ) {
				break;
			}
		}

		// Ends the line that rebuildChunk keeps overwriting with
		// its progress
		$this->reportMessage( "\n" );

		if ( $this->reportVerbose ) {
			$this->reportSkippedTables();
		}

		return [ $cursor, $status ];
	}

	private function reportSkippedTables(): void {
		$cliMsgFormatter = new CliMsgFormatter();

		$this->reportMessage( $cliMsgFormatter->section( "Unindexed table(s)", 3, '-', true ) );

		$this->reportMessage(
			"\n" . $cliMsgFormatter->wordwrap( [
				"[INVALID] refers to an invalid `DataItem` type, [FIXED] to a fixed",
				"property without a label, [EXEMPT] is exempted from processing"
			] ) . "\n"
		);

		foreach ( $this->skippedTables as $tableName => $reason ) {
			$this->reportMessage( $cliMsgFormatter->twoCols( "... $tableName", $reason, 3, '.' ) );
		}
	}

	/**
	 * Rebuilds the index for a single chunk of subject IDs
	 * across all indexable property tables.
	 *
	 * A chunk's entries are collected from the property tables
	 * first and then replaced in one run. As a result:
	 * - The rest of the index remains searchable while the rebuild is running.
	 * - A chunk can safely be repeated, e.g. after a timeout, because
	 * old entries are deleted before the new ones are written.
	 *
	 * If indexable content happens to exceed `$max_bytes`, the ID range
	 * is shortened and the next cursor lowered accordingly.
	 *
	 * A caller is expected to keep calling this method with the
	 * returned `$cursor` until it returns null.
	 *
	 * @since 7.4.0
	 *
	 * @param int $fromSid First subject ID of the chunk (inclusive)
	 * @param int $batchSize Number of subject IDs in the chunk
	 *
	 * @throws Throwable
	 * @return int|null The `$fromSid` for the next chunk, or null if the last
	 *     chunk has been processed or the index cannot be rebuilt
	 */
	public function rebuildChunk( int $fromSid = 0, int $batchSize = self::DEFAULT_BATCH_SIZE ): ?int {
		if ( !$this->canRebuild() ) {
			return null;
		}

		$batchSize = min( $batchSize, self::MAX_BATCH_SIZE );
		$fromSid = max( 0, $fromSid );
		// The next subject ID to start from
		$toSid = $fromSid + max( 1, $batchSize );
		$maxSid = $this->getMaxSid();
		$maxBytes = self::MAX_BYTES;

		// Read first, then write

		$textsData = $this->collectTextsWithSize(
			[
				$this->connection->expr( 's_id', '>=', $fromSid ),
				$this->connection->expr( 's_id', '<', $toSid ),
			],
			$this->connection->newSelectQueryBuilder( ... )
		);
		$texts = $textsData['texts'];
		$bytesBySid = $textsData['bytesBySid'];
		$totalBytes = $textsData['totalBytes'];

		if ( $totalBytes <= $maxBytes ) {
			$nextCursor = $toSid > $maxSid ? null : $toSid;
		} else {
			// Too large: cut range and lower the next cursor.
			// Because collectTextsWithSize() will be
			// invoked for the next run, some overhead is expected.
			$splitSid = $this->getByteSplitSid( $toSid, $bytesBySid, $maxBytes );
			$texts = $this->filterTextsBySidRange( $texts, $fromSid, $splitSid );
			$toSid = $nextCursor = $splitSid;
		}

		// Using MW's section transaction methods to prevent possible
		// outages from causing empty or incomplete ranges
		// Period between removing entries from the chunk and
		// repopulation must be kept as short as possible!
		$this->connection->doSectionTransaction(
			__METHOD__,
			fn () => $this->replaceBySidRange( $texts, $fromSid, $toSid )
		);

		if ( $maxSid > 0 ) {
			$cliMsgFormatter = new CliMsgFormatter();
			$done = min( $toSid - 1, $maxSid );

			$this->reportMessage(
				$cliMsgFormatter->twoColsOverride(
					"... s_id " . $fromSid . " - " . max( $fromSid, $done ) . " ...",
					$cliMsgFormatter->progressCompact( $done, $maxSid ),
					3
				)
			);
		}

		return $nextCursor;
	}

	/**
	 * Runs the table updater to replace (delete, insert, update)
	 * indexable content in the specified range of subject IDs.
	 *
	 * @since 7.4.0
	 *
	 * @param array $texts See collectTextsWithSize()
	 * @param int $fromSid (inclusive)
	 * @param int $toSid (exclusive)
	 * @return void
	 */
	private function replaceBySidRange( array $texts, int $fromSid, int $toSid ): void {
		// Period between removing entries from the chunk and
		// repopulation must be kept as short as possible!
		$this->searchTableUpdater->deleteBySidRange( $fromSid, $toSid );
		$this->insertTexts( $texts );
	}

	/**
	 * Replaces the index entries of the given subjects with their stored
	 * values, in one read per indexable property table. Reads from the
	 * primary, so that a job that runs right after an edit indexes what
	 * the edit stored even when a replica lags behind.
	 *
	 * @since 7.5.3
	 *
	 * @param int[] $subjectIds
	 */
	public function rebuildSubjects( array $subjectIds ): void {
		if ( $subjectIds === [] || !$this->canRebuild() ) {
			return;
		}

		$texts = $this->collectTextsWithSize(
			[ 's_id' => $subjectIds ],
			$this->connection->newPrimarySelectQueryBuilder( ... )
		)['texts'];

		$this->connection->doSectionTransaction(
			__METHOD__,
			function () use ( $texts, $subjectIds ) {
				$this->searchTableUpdater->deleteBySids( $subjectIds );
				$this->insertTexts( $texts );
			}
		);
	}

	/**
	 * @param array $texts See collectTextsWithSize()
	 */
	private function insertTexts( array $texts ): void {
		foreach ( $texts as $sid => $props ) {
			foreach ( $props as $pid => $parts ) {
				$this->searchTableUpdater->insert( $sid, $pid );
				$this->searchTableUpdater->update( $sid, $pid, implode( ' ', $parts ) );
			}
		}
	}

	/**
	 * @since 3.0
	 */
	public function flushTable(): void {
		if ( $this->searchTableUpdater->isEnabled() ) {
			$this->searchTableUpdater->flushTable();
		}
	}

	/**
	 * @since 2.5
	 *
	 * @return array
	 */
	public function getQualifiedTableList(): array {
		$tableList = [];

		if ( !$this->searchTableUpdater->isEnabled() ) {
			return $tableList;
		}

		foreach ( $this->searchTableUpdater->getPropertyTables() as $proptable ) {

			if ( !$this->getSearchTable()->isValidByType( $proptable->getDiType() ) ) {
				continue;
			}

			$tableList[] = $proptable->getName();
		}

		return $tableList;
	}

	/**
	 * @since 2.5
	 *
	 * @param string $tableName
	 */
	public function rebuildByTable( $tableName ): void {
		foreach ( $this->searchTableUpdater->getPropertyTables() as $proptable ) {
			if ( $proptable->getName() === $tableName && $this->getSearchTable()->isValidByType( $proptable->getDiType() ) ) {
				$this->doRebuildByPropertyTable( $proptable );
			}
		}
	}

	/**
	 * Runs table optimization and reports to the CLI.
	 *
	 * @return bool
	 */
	private function doOptimize(): bool {
		$cliMsgFormatter = new CliMsgFormatter();

		$this->reportMessage(
			$cliMsgFormatter->section( 'optimization', 3, '-', true )
		);

		$text = [
			"Running table optimization (Depending on the SQL back-end",
			"this operation may lock the table and suspend any inserts or",
			"deletes during the process.)"
		];

		$this->reportMessage(
			"\n" . $cliMsgFormatter->wordwrap( $text ) . "\n"
		);

		if ( $this->searchTableUpdater->optimize() ) {
			$this->reportMessage( "\n   ... optimization has finished.\n" );
		} else {
			$this->reportMessage( "\nThe SQL back-end does not support this operation.\n" );
		}

		return true;
	}

	private function doRebuildByPropertyTable( $proptable ) {
		$searchTable = $this->getSearchTable();

		$table = $proptable->getName();
		$pid = '';

		// Fixed tables don't have a p_id column therefore get it
		// from the ID TABLE
		if ( $proptable->isFixedPropertyTable() ) {
			$property = new Property( $proptable->getFixedProperty() );

			if ( $property->getLabel() === '' ) {
				$this->skippedTables[$table] = '[FIXED]';
				return $this->skippedTables[$table];
			}

			$pid = $searchTable->getIdByProperty(
				$property
			);

			if ( $this->isExemptedProperty( $pid ) ) {
				$this->skippedTables[$table] = '[EXEMPT]';
				return $this->skippedTables[$table];
			}
		}

		$rows = $this->selectValues( $this->connection->newSelectQueryBuilder(), $proptable )
			->caller( __METHOD__ )
			->fetchResultSet();

		if ( !$rows->numRows() ) {
			$this->skippedTables[$table] = '[EMPTY]';
			return $this->skippedTables[$table];
		}

		$this->doRebuildFromRows( $searchTable, $table, $pid, $rows );
	}

	/**
	 * A page value's text is the sort key of the page it points to. Reading it
	 * with the value keeps both on one server, so that a read from the primary
	 * also finds a page that the edit has just added.
	 */
	private function selectValues( SelectQueryBuilder $queryBuilder, PropertyTableDefinition $proptable ): SelectQueryBuilder {
		$queryBuilder
			->select( $this->getFetchFields( $proptable ) )
			->from( $proptable->getName() );

		if ( $proptable->getDiType() === DataItem::TYPE_WIKIPAGE ) {
			$queryBuilder->join( SQLStore::ID_TABLE, null, 'smw_id=o_id' );
		}

		return $queryBuilder;
	}

	/**
	 * Fetches the columns that hold the indexable text,
	 * depending on the DataItem type.
	 *
	 * @since 7.4.0
	 *
	 * @return string[]
	 */
	private function getFetchFields( PropertyTableDefinition $proptable ): array {
		if ( $proptable->getDiType() === DataItem::TYPE_URI ) {
			$fetchFields = [ 's_id', 'p_id', 'o_blob', 'o_serialized' ];
		} elseif ( $proptable->getDiType() === DataItem::TYPE_WIKIPAGE ) {
			$fetchFields = [ 's_id', 'p_id', 'smw_sortkey' ];
		} else {
			$fetchFields = [ 's_id', 'p_id', 'o_blob', 'o_hash' ];
		}

		// Fixed property tables have no `p_id` column
		if ( $proptable->isFixedPropertyTable() ) {
			unset( $fetchFields[1] ); // p_id
		}

		return array_values( $fetchFields );
	}

	/**
	 * Helper function to retrieve the highest subject ID that
	 * can have index entries, i.e. the upper bound for the chunk
	 * cursor. Checks the ID table and the index itself so that
	 * stale index entries beyond the last known ID are cleaned up.
	 *
	 * @since 7.4.0
	 */
	private function getMaxSid(): int {
		$maxIdTable = (int)$this->connection->newSelectQueryBuilder()
			->select( 'MAX(smw_id)' )
			->from( SQLStore::ID_TABLE )
			->caller( __METHOD__ )
			->fetchField();

		$maxIndex = (int)$this->connection->newSelectQueryBuilder()
			->select( 'MAX(s_id)' )
			->from( $this->getSearchTable()->getTableName() )
			->caller( __METHOD__ )
			->fetchField();

		return max( $maxIdTable, $maxIndex );
	}

	private function doRebuildFromRows( SearchTable $searchTable, $table, $pid, $rows ) {
		$cliMsgFormatter = new CliMsgFormatter();

		$i = 0;
		$expected = $rows->numRows();

		if ( $expected == 0 ) {
			$this->skippedTables[$table] = '[EMPTY]';
			return $this->skippedTables[$table];
		}

		foreach ( $rows as $row ) {

			if ( $this->statsFlusher !== null ) {
				$this->statsFlusher->tick();
			}

			$sid = $row->s_id;
			$pid = !isset( $row->p_id ) ? $pid : $row->p_id;

			$indexableText = $this->getIndexableTextFromRow( $row );

			if ( $this->isExemptedProperty( $pid ) ||
				!$searchTable->hasMinTokenLength( $indexableText ) ) {
				continue;
			}

			$progress = $cliMsgFormatter->progressCompact( ++$i, $expected );

			$this->reportMessage(
				$cliMsgFormatter->twoColsOverride( "... {$table} ...", $progress, 7 )
			);

			$text = $this->searchTableUpdater->read( $sid, $pid );

			// Unknown, so let's create the row
			if ( $text === false ) {
				$this->searchTableUpdater->insert( $sid, $pid );
			}

			$this->searchTableUpdater->update( $sid, $pid, trim( $text ?? '' ) . ' ' . $indexableText );
		}

		$this->reportMessage( "\n" );
	}

	/**
	 * Each row asks for its property, but the answer depends on the property
	 * alone, and the lookup behind it can cost a cache or database round trip.
	 */
	private function isExemptedProperty( int|string $pid ): bool {
		$pid = (int)$pid;

		if ( !isset( $this->exemptedProperties[$pid] ) ) {
			$this->exemptedProperties[$pid] = $this->getSearchTable()->isExemptedPropertyById( $pid );
		}

		return $this->exemptedProperties[$pid];
	}

	private function reportMessage( string $message, bool $verbose = true ): void {
		if ( $verbose ) {
			$this->messageReporter->reportMessage( $message );
		}
	}

	/**
	 * Collects the indexable content of (eligible) property tables
	 * for the subject IDs that match the conditions. Returns an array
	 * of texts as well as byte size info
	 *
	 * @since 7.4.0
	 *
	 * @param array $conditions Conditions on `s_id`
	 * @return array{
	 *     texts: array<int, array<int, list<string>>>,
	 *     bytesBySid: array<int, int>,
	 *     totalBytes: int
	 * } The `texts` array is keyed by `s_id`, each sub-array by `p_id`.
	 */
	private function collectTextsWithSize( array $conditions, Closure $newSelectQueryBuilder ): array {
		$texts = [];
		$bytesBySid = [];
		$totalBytes = 0;
		$searchTable = $this->getSearchTable();

		foreach ( $this->getRows( $conditions, $newSelectQueryBuilder ) as [ $sid, $pid, $row ] ) {
			$indexableText = $this->getIndexableTextFromRow( $row );

			// Exclude rows from exempted properties and those
			// with text below the minimum token length
			if ( $this->isExemptedProperty( $pid ) ||
				!$searchTable->hasMinTokenLength( $indexableText ) ) {
				continue;
			}

			$texts[$sid][$pid][] = $indexableText;

			$bytes = strlen( $indexableText );
			$bytesBySid[$sid] = ( $bytesBySid[$sid] ?? 0 ) + $bytes;
			$totalBytes += $bytes;
		}

		return [
			'texts' => $texts,
			'bytesBySid' => $bytesBySid,
			'totalBytes' => $totalBytes,
		];
	}

	/**
	 * Helper function
	 *
	 * @since 7.4.0
	 *
	 * @param array $conditions Conditions on `s_id`
	 * @return array[] Each entry is `[ s_id, p_id, row ]`, one per stored value
	 */
	private function getRows( array $conditions, Closure $newSelectQueryBuilder ): array {
		$allRows = [];

		foreach ( $this->getChunkTables() as $spec ) {
			$rows = $this->selectValues( $newSelectQueryBuilder(), $spec['proptable'] )
				->where( $conditions )
				->caller( __METHOD__ )
				->fetchResultSet();

			foreach ( $rows as $row ) {
				if ( $this->statsFlusher !== null ) {
					$this->statsFlusher->tick();
				}
				// Fixed tables don't have a p_id column
				$allRows[] = [ (int)$row->s_id, (int)( $row->p_id ?? $spec['pid'] ), $row ];
			}
		}
		return $allRows;
	}

	/**
	 * Get the specifications of all property tables that are
	 * eligible for a chunked rebuild.
	 * Any table that's not eligible is recorded in `$skippedTables`.
	 *
	 * @since 7.4.0
	 *
	 * @return array[] Each entry has the keys `proptable` and `pid`,
	 *     where `pid` is the fixed property's ID or an empty string if
	 *     the table has a `p_id` column
	 */
	private function getChunkTables(): array {
		if ( $this->chunkTables !== null ) {
			return $this->chunkTables;
		}

		$this->chunkTables = [];
		$searchTable = $this->getSearchTable();

		foreach ( $this->searchTableUpdater->getPropertyTables() as $proptable ) {
			$table = $proptable->getName() ?? '';

			if ( !$searchTable->isValidByType( $proptable->getDiType() ) ) {
				$this->skippedTables[$table] = '[INVALID]';
				continue;
			}

			$pid = '';

			if ( $proptable->isFixedPropertyTable() ) {
				$property = new Property( $proptable->getFixedProperty() );

				if ( $property->getLabel() === '' ) {
					$this->skippedTables[$table] = '[FIXED]';
					continue;
				}

				$pid = $searchTable->getIdByProperty( $property );

				if ( $this->isExemptedProperty( $pid ) ) {
					$this->skippedTables[$table] = '[EXEMPT]';
					continue;
				}
			}

			$this->chunkTables[] = [
				'proptable' => $proptable,
				'pid' => $pid
			];
		}

		return $this->chunkTables;
	}

	/**
	 * @param mixed $row
	 * @return string
	 */
	private function getIndexableTextFromRow( $row ): string {
		$indexableText = '';

		// Page, Uri, or blob?
		if ( isset( $row->smw_sortkey ) ) {
			// As WikiPage::setSortKey() spells it
			$indexableText = str_replace( '_', ' ', $row->smw_sortkey );
		} elseif ( isset( $row->o_serialized ) ) {
			$indexableText = $row->o_blob === null ? $row->o_serialized : $row->o_blob;
		} elseif ( isset( $row->o_blob ) ) {
			$indexableText = $row->o_blob;
		} elseif ( isset( $row->o_hash ) ) {
			$indexableText = $row->o_hash;
		}

		return trim( $indexableText );
	}

	/**
	 * Returns a subject ID as the upper limit (exclusive) for a
	 * range whose indexable content does not exceed `$maxBytes`.
	 *
	 * @since 7.4.0
	 *
	 * @param int $toSid
	 * @param array<int, int> $bytesBySid See collectTextsWithSize()
	 * @param int $maxBytes
	 * @return int The subject ID to split on
	 */
	private function getByteSplitSid( int $toSid, array $bytesBySid, int $maxBytes ): int {
		ksort( $bytesBySid, SORT_NUMERIC );

		$bytes = 0;
		foreach ( $bytesBySid as $sid => $subjectBytes ) {
			if ( $bytes > 0 &&
				( $bytes + $subjectBytes > $maxBytes )
			) {
				return (int)$sid;
			}
			$bytes += $subjectBytes;
		}

		return $toSid;
	}

	/**
	 * @since 7.4.0
	 *
	 * @param array $texts See collectTextsWithSize()
	 * @param int $fromSid (inclusive)
	 * @param int $toSid (exclusive)
	 * @return array texts
	 */
	private function filterTextsBySidRange( array $texts, int $fromSid, int $toSid ): array {
		return array_filter(
			$texts,
			static fn ( $sid ) => $sid >= $fromSid && $sid < $toSid,
			ARRAY_FILTER_USE_KEY
		);
	}

}
