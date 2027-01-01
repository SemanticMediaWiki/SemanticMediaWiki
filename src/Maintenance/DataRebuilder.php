<?php

namespace SMW\Maintenance;

use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use Onoi\MessageReporter\MessageReporter;
use Onoi\MessageReporter\MessageReporterFactory;
use SMW\DataItems\WikiPage;
use SMW\Maintenance\DataRebuilder\OutdatedDisposer;
use SMW\MediaWiki\JobFactory;
use SMW\Options;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SPARQLStore\SPARQLStore;
use SMW\SQLStore\Rebuilder\Rebuilder;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\Utils\CliMsgFormatter;
use SMW\Utils\PeriodicStatsFlusher;
use Throwable;

/**
 * Is part of the `rebuildData.php` maintenance script to rebuild existing data
 * for the store
 *
 * @note This is an internal class and should not be used outside of smw-core
 *
 * @license GPL-2.0-or-later
 * @since 1.9.2
 *
 * @author mwjames
 */
class DataRebuilder {

	const AUTO_RECOVERY_ID = 'ar_id';
	const AUTO_RECOVERY_LAST_START = 'ar_last_start';

	/**
	 * IDs between two auto-recovery checkpoints, each a separate commit; a resumed
	 * run repeats at most this many
	 */
	private const AUTO_RECOVERY_INTERVAL = 100;

	/**
	 * IDs dispatched per step with `--use-job`, so that each step queues its jobs in one insert
	 */
	private const USE_JOB_DISPATCH_RANGE = 100;

	private ?Options $options = null;

	/**
	 * @var MessageReporter
	 */
	private $reporter;

	private ?AutoRecovery $autoRecovery = null;

	private ?PeriodicStatsFlusher $statsFlusher = null;

	private DistinctEntityDataRebuilder $distinctEntityDataRebuilder;

	private ExceptionFileLogger $exceptionFileLogger;

	private CliMsgFormatter $cliMsgFormatter;

	/**
	 * @var int
	 */
	private $rebuildCount = 0;

	private int $exceptionCount = 0;

	private $delay = false;
	private bool $canWriteToIdFile = false;
	private $start = 1;
	private $end = false;

	/**
	 * @var int[]
	 */
	private array $filters = [];
	private bool $verbose = false;
	private $startIdFile = false;
	private Rebuilder $entityRebuildDispatcher;

	/**
	 * @since 1.9.2
	 */
	public function __construct(
		private readonly Store $store,
		private readonly TitleFactory $titleFactory,
		private readonly JobFactory $jobFactory,
	) {
		$this->reporter = MessageReporterFactory::getInstance()->newNullMessageReporter();
		$this->distinctEntityDataRebuilder = new DistinctEntityDataRebuilder( $this->store, $this->titleFactory, $this->jobFactory );
		$this->exceptionFileLogger = new ExceptionFileLogger( 'rebuilddata' );
		$this->cliMsgFormatter = new CliMsgFormatter();
	}

	/**
	 * @since 2.1
	 *
	 * @param MessageReporter $reporter
	 */
	public function setMessageReporter( MessageReporter $reporter ): void {
		$this->reporter = $reporter;
	}

	/**
	 * @since 3.1
	 *
	 * @param AutoRecovery $autoRecovery
	 */
	public function setAutoRecovery( AutoRecovery $autoRecovery ): void {
		$this->autoRecovery = $autoRecovery;
	}

	/**
	 * @since 7.2.0
	 */
	public function setStatsFlusher( PeriodicStatsFlusher $statsFlusher ): void {
		$this->statsFlusher = $statsFlusher;
		$this->distinctEntityDataRebuilder->setStatsFlusher( $statsFlusher );
	}

	/**
	 * @since 1.9.2
	 *
	 * @param Options $options
	 */
	public function setOptions( Options $options ): void {
		$this->options = $options;

		if ( $options->has( 'server' ) ) {
			$GLOBALS['wgServer'] = $options->get( 'server' );
		}

		if ( $options->has( 'd' ) ) {
			$this->delay = intval( $options->get( 'd' ) ) * 1000; // convert milliseconds to microseconds
		}

		if ( $options->has( 's' ) ) {
			$this->start = max( 1, intval( $options->get( 's' ) ) );
		} elseif ( $options->has( 'startidfile' ) ) {

			$this->canWriteToIdFile = $this->is_writable( $options->get( 'startidfile' ) );
			$this->startIdFile = $options->get( 'startidfile' );

			if ( is_readable( $options->get( 'startidfile' ) ) ) {
				$this->start = max( 1, intval( file_get_contents( $options->get( 'startidfile' ) ) ) );
			}
		}

		// Note: this might reasonably be larger than the page count
		if ( $options->has( 'e' ) ) {
			$this->end = intval( $options->get( 'e' ) );
		} elseif ( $options->has( 'n' ) ) {
			$this->end = $this->start + intval( $options->get( 'n' ) );
		}

		$this->verbose = $options->has( 'v' );
		$this->exceptionFileLogger->setOptions( $options );

		$this->setFiltersFromOptions( $options );
	}

	/**
	 * @since 1.9.2
	 *
	 * @return bool
	 */
	public function rebuild(): bool {
		$this->reportMessage(
			$this->cliMsgFormatter->section( 'Notice' )
		);

		$text = [
			'Long-running scripts may cause memory leaks, if a deteriorating rebuild',
			'process is detected (after many pages, typically more than 10000),',
			'please abort with CTRL-C and resume this script at the last processed',
			'ID using the parameter -s. Continue this until all pages have been',
			'refreshed.',
			"\n\n",
			'Using the --auto-recovery option should help with unexpected events or',
			'disruptions (CTRL-C, exceptions etc.) during the rebuild process to',
			'recover and restart from the last successful processed ID.',
			"\n\n",
			'Any progress displayed is an estimation and is self-adjusting',
			'during the maintenance process.'
		];

		$this->reportMessage(
			"\n" . $this->cliMsgFormatter->wordwrap( $text ) . "\n"
		);

		if ( $this->options->has( 'f' ) ) {
			$this->performFullDelete();
		}

		$this->reportMessage(
			$this->cliMsgFormatter->section( 'Data rebuild' )
		);

		$this->reportMessage( "\n" );

		$this->reportMessage(
			$this->cliMsgFormatter->twoCols( 'Storage engine:', $GLOBALS['smwgDefaultStore'] )
		);

		if ( $this->hasSelection() ) {

			if ( $this->options->safeGet( 'use-job', false ) ) {
				$this->reportMessage(
					"\nNote: --use-job applies to full rebuilds only; the selected pages are processed inline.\n"
				);
			}

			$rebuilt = $this->rebuildFromSelection();
		} else {
			$rebuilt = $this->rebuildAll();
		}

		if ( $this->options->has( 'f' ) ) {
			$this->reportSecondRunReminder();
		}

		return $rebuilt;
	}

	private function hasSelection(): bool {
		return $this->options->has( 'page' ) ||
			$this->options->has( 'query' ) ||
			$this->filters !== [] ||
			$this->options->has( 'redirects' );
	}

	/**
	 * @since 1.9.2
	 *
	 * @return int
	 */
	public function getRebuildCount(): int {
		return $this->rebuildCount;
	}

	/**
	 * @since 3.0
	 *
	 * @return int
	 */
	public function getExceptionCount(): int {
		return $this->exceptionCount;
	}

	private function rebuildFromSelection( array $params = [] ): bool {
		if ( $params !== [] ) {
			foreach ( $params as $key => $value ) {
				$this->options->set( $key, $value );
			}
		}

		$this->distinctEntityDataRebuilder->setOptions(
			$this->options
		);

		$this->distinctEntityDataRebuilder->setMessageReporter(
			$this->reporter
		);

		$this->distinctEntityDataRebuilder->setExceptionFileLogger(
			$this->exceptionFileLogger
		);

		$this->distinctEntityDataRebuilder->doRebuild();

		$this->rebuildCount = $this->distinctEntityDataRebuilder->getRebuildCount();

		if ( $this->options->has( 'ignore-exceptions' ) && $this->exceptionFileLogger->getExceptionCount() > 0 ) {
			$count = $this->exceptionFileLogger->getExceptionCount();
			$this->exceptionFileLogger->doWrite();

			$path_parts = pathinfo(
				str_replace( [ '\\', '/' ], DIRECTORY_SEPARATOR, $this->exceptionFileLogger->getExceptionFile() )
			);

			$this->reportMessage( "\nException log ..." );
			$this->reportMessage( "\n   ... counted $count exceptions" );
			$this->reportMessage( "\n   ... written to ... " . $path_parts['basename'] );
			$this->reportMessage( "\n   ... done.\n" );

			$this->exceptionCount += $count;
		}

		return true;
	}

	private function rebuildAll(): bool {
		$this->entityRebuildDispatcher = $this->store->refreshData(
			$this->start,
			1
		);

		$this->entityRebuildDispatcher->setOptions(
			[
				'shallow-update' => $this->options->safeGet( 'shallow-update', false ),
				'force-update' => $this->options->safeGet( 'force-update', false ),
				'revision-mode' => $this->options->safeGet( 'revision-mode', false ),
				'use-job' => $this->options->safeGet( 'use-job', false )
			]
		);

		// By default we expect the disposal action to take place whenever the
		// script is run; --skip-dispose opts out so disposal can be run separately
		// (e.g. sharded) without colliding with parallel ranged rebuilds.
		$skipDispose = $this->options->safeGet( 'skip-dispose', false );

		if ( $this->options->has( 'dispose-outdated' ) ) {
			if ( $skipDispose ) {
				$this->reportMessage(
					"\nNote: --skip-dispose with --dispose-outdated does nothing; no disposal performed.\n"
				);
				return true;
			}

			$this->runOutdatedDisposer();
			return true;
		}

		if ( !$skipDispose ) {
			$this->runOutdatedDisposer();
		}

		if ( !$this->options->has( 'skip-properties' ) ) {
			$this->rebuildFromSelection( [ 'p' => true ] );
		}

		$this->reportMessage(
			$this->cliMsgFormatter->section( 'Rebuild (data)', 3, '-', true ) . "\n"
		);

		if ( $this->autoRecovery !== null && $this->autoRecovery->has( self::AUTO_RECOVERY_ID ) ) {
			// The stored ID less the safety margin can be below the first ID
			$this->start = max( 1, $this->autoRecovery->get( self::AUTO_RECOVERY_ID ) );

			$this->reportMessage( "Detecting an incomplete rebuild run ...\n" );

			$last_start = $this->autoRecovery->get( self::AUTO_RECOVERY_LAST_START );
			if ( $last_start ) {
				$this->reportMessage(
					$this->cliMsgFormatter->twoCols( '   ... rebuild record from', $last_start )
				);
			}

			$this->reportMessage(
				$this->cliMsgFormatter->twoCols( '   ... starting with ID', $this->start )
			);

			$this->reportMessage( "\n" );
		}

		$this->store->clear();

		// Rebuilt property pages may declare a type for a fixed property that
		// differs from the one its table was created with (#6833)
		$sqlStore = $this->store instanceof SPARQLStore ? $this->store->baseStore : $this->store;

		if ( $sqlStore instanceof SQLStore ) {
			$sqlStore->updateFixedPropertyTables();
		}

		$maxId = $this->entityRebuildDispatcher->getMaxId();

		if ( $this->start > 1 && $this->end === false ) {
			$this->end = $maxId;
		}

		if ( $this->end && $this->end - $this->start > 0 ) {
			$total = $this->end - $this->start;
		} else {
			$total = $maxId;
		}

		$id = $this->start;

		$this->reportMessage(
			"Rebuilding semantic data ..."
		);

		$this->reportMessage(
			"\n   ... selecting $this->start to " .
			( $this->end ? "$this->end" : $maxId ) . " IDs ...\n"
		);

		$this->rebuildCount = $this->start;
		$progress = 0;
		$skipped_update = 0;
		$nextCheckpointId = $id;
		$last_id = 0;
		$endId = $this->end ?: $maxId;
		$max = $endId;

		// Snapshot the exception count so the data-step failures can be
		// distinguished from any logged during the preceding property rebuild.
		$exceptionsBefore = $this->exceptionFileLogger->getExceptionCount();

		while ( ( ( !$this->end ) || ( $id <= $this->end ) ) && ( $id > 0 ) ) {

			if ( $this->autoRecovery !== null && $id >= $nextCheckpointId ) {
				$this->autoRecovery->set( self::AUTO_RECOVERY_ID, (int)$id );
				$nextCheckpointId = $id + self::AUTO_RECOVERY_INTERVAL;
			}

			$current_id = $id;
			$range = $this->getDispatchRange( $id, $endId );

			// Changes the ID to next target!
			$this->doUpdateById( $id, $range );
			$last_id = $current_id + $range - 1;

			// IDs created during the run extend it
			if ( !$this->end && $last_id > $max ) {
				$max = $this->entityRebuildDispatcher->getMaxId();
			}

			$progress = $this->cliMsgFormatter->progressCompact( $last_id, $max );

			foreach ( $this->entityRebuildDispatcher->getDispatchedEntities() as $value ) {

				if ( isset( $value['skipped'] ) ) {
					$skipped_update++;
					continue;
				}

				$text = $this->getHumanReadableTextFrom( $current_id, $value );

				$this->reportMessage(
					sprintf( "%-16s%s\n", "   ... updating", sprintf( "%-10s%s", $text[0], $text[1] ) ),
					$this->options->has( 'v' )
				);
			}

			if ( !$this->options->has( 'v' ) && $id > 0 ) {
				$this->reportMessage(
					$this->cliMsgFormatter->twoColsOverride( '   ... updating ...', $progress )
				);
			}
		}

		if ( !$this->options->has( 'v' ) ) {
			$progress = $this->cliMsgFormatter->progressCompact( $last_id, $max );

			$this->reportMessage(
				$this->cliMsgFormatter->twoColsOverride( '   ... updating ...', $progress )
			);

			$this->reportMessage( "\n" );
		}

		if ( $this->autoRecovery !== null ) {
			$this->autoRecovery->set( self::AUTO_RECOVERY_ID, false );
			$this->autoRecovery->set( self::AUTO_RECOVERY_LAST_START, false );
		}

		$this->write_to_file( $id );

		$failed = $this->exceptionFileLogger->getExceptionCount() - $exceptionsBefore;

		$this->reportMessage(
			$this->cliMsgFormatter->twoCols( '   ... refreshed (IDs)', sprintf( "%s", ( $this->rebuildCount - $this->start ) - $failed ) )
		);

		$this->reportMessage(
			$this->cliMsgFormatter->twoCols( '   ... skipped (IDs)', sprintf( "%s", $skipped_update ) )
		);

		if ( $failed > 0 ) {
			$this->reportMessage(
				$this->cliMsgFormatter->twoCols( '   ... failed (IDs)', sprintf( "%s", $failed ) )
			);

			$this->reportMessage( "   ... completed with errors.\n" );
		} else {
			$this->reportMessage( "   ... done.\n" );
		}

		if ( $this->options->safeGet( 'use-job', false ) ) {
			$text = [
				'Update jobs have been queued instead of run inline.',
				"\n\n",
				'Process them in parallel with the MediaWiki job runner, for example:',
				"\n\n",
				'   php maintenance/runJobs.php --type smw.update --procs <N>',
				"\n\n",
				'Tune <N> to what your database can absorb; more workers is not always',
				'faster because all workers write the same tables.'
			];

			$this->reportMessage(
				"\n" . $this->cliMsgFormatter->wordwrap( $text ) . "\n"
			);
		}

		if ( $this->options->has( 'ignore-exceptions' ) && $this->exceptionFileLogger->getExceptionCount() > 0 ) {
			$this->reportMessage(
				$this->cliMsgFormatter->section( 'Exception log' )
			);

			$this->exceptionCount += $this->exceptionFileLogger->getExceptionCount();
			$this->exceptionFileLogger->doWrite();

			$path_parts = pathinfo(
				str_replace( [ '\\', '/' ], DIRECTORY_SEPARATOR, $this->exceptionFileLogger->getExceptionFile() )
			);

			$this->reportMessage( "\nReport exceptions ..." );
			$this->reportMessage( "\n   ... counted $this->exceptionCount exceptions" );
			$this->reportMessage( "\n   ... written to ... " . $path_parts['basename'] );
			$this->reportMessage( "\n   ... done.\n" );
		}

		return true;
	}

	private function getDispatchRange( int $id, int $endId ): int {
		// --ignore-exceptions skips the whole step that failed, and -d waits after each
		// step, so both need steps of one ID
		$canBatch = $this->options->safeGet( 'use-job', false ) &&
			!$this->options->has( 'ignore-exceptions' ) &&
			$this->delay === false;

		if ( !$canBatch ) {
			return 1;
		}

		// IDs created after the run started are dispatched one at a time
		return max( 1, min( self::USE_JOB_DISPATCH_RANGE, $endId - $id + 1 ) );
	}

	private function doUpdateById( &$id, int $range ): void {
		$this->entityRebuildDispatcher->setDispatchRangeLimit( $range );

		if ( !$this->options->has( 'ignore-exceptions' ) ) {
			$this->entityRebuildDispatcher->rebuild( $id );
		} else {

			try {
				$this->entityRebuildDispatcher->rebuild( $id );
			} catch ( Throwable $e ) {
				$this->exceptionFileLogger->recordException( $id, $e );

				// Rebuilder::rebuild() advances $id only after running its jobs, so skip the failed step
				$id += $range;
			}
		}

		if ( $this->delay !== false ) {
			usleep( $this->delay );
		}

		$this->rebuildCount += $range;

		if ( $this->hasCountPassedMultipleOf( 100, $range ) ) {
			MediaWikiServices::getInstance()->getLinkCache()->clear(); // avoid memory leaks
		}

		if ( $this->statsFlusher !== null ) {
			$this->statsFlusher->tick();
		}
	}

	/**
	 * Whether the rebuild count, just advanced by $range, passed a multiple of $interval
	 */
	private function hasCountPassedMultipleOf( int $interval, int $range ): bool {
		return intdiv( $this->rebuildCount, $interval ) > intdiv( $this->rebuildCount - $range, $interval );
	}

	private function getHumanReadableTextFrom( $id, array $entities ): array {
		if ( !$this->options->has( 'v' ) ) {
			return [ '', '' ];
		}

		// Indicates whether this is a MW page (*) or SMW's object table
		$text = $id;

		$prefix = isset( $entities['t'] ) ? 'T:' : 'S:';
		$entity = end( $entities );

		if ( $entity instanceof Title ) {
			return [ $text, "[$prefix " . $entity->getPrefixedDBKey() . ']' ];
		}

		if ( $entity instanceof WikiPage ) {
			return [ $text, "[$prefix " . $entity->getHash() . ']' ];
		}

		return [ $text, "[$prefix " . ( is_string( $entity ) && $entity !== '' ? $entity : 'N/A' ) . ']' ];
	}

	private function performFullDelete(): bool {
		$this->reportMessage(
			$this->cliMsgFormatter->section( 'Delete data' )
		);

		$text = [
			'Deleting all stored data completely and rebuilding it again later!',
			"\n\n",
			'Semantic data in the wiki might be incomplete for some time while',
			'this operation runs.',
			"\n\n",
			'NOTE: It is usually necessary to run this script ONE MORE TIME,',
			'without -f, once all pages have been rebuilt.',
		];

		$this->reportMessage(
			"\n" . $this->cliMsgFormatter->wordwrap( $text ) . "\n"
		);

		if ( $this->leavesPagesOut() ) {
			$text = [
				'WARNING: The options used leave out some pages, which will have no',
				'semantic data until they have been rebuilt as well, without -f!'
			];

			$this->reportMessage(
				"\n" . $this->cliMsgFormatter->wordwrap( $text ) . "\n"
			);
		}

		$this->reportMessage( "\n" );

		$obLevel = ob_get_level();

		if ( !$this->options->has( 'quiet' ) ) {
			$this->reportMessage(
				(string)$this->cliMsgFormatter->countDown( 'Abort with control-c in the next five seconds ...  ', 6 )
			);
		}

		$this->reportMessage( "\nDeleting all data ...\n" );

		$this->reportMessage(
			$this->cliMsgFormatter->firstCol( '   ... dropping tables ...' )
		);

		$this->store->drop( $this->verbose );

		$this->reportMessage(
			$this->cliMsgFormatter->secondCol( '✓' )
		);

		$this->reportMessage(
			$this->cliMsgFormatter->firstCol( '   ... creating tables ...' )
		);

		$this->store->setup( $this->verbose );

		$this->reportMessage(
			$this->cliMsgFormatter->secondCol( '✓' )
		);

		$this->reportMessage( "   ... done.\n" );

		// Be sure to have some buffer, otherwise some PHPs complain
		while ( ob_get_level() > $obLevel ) {
			ob_end_flush();
		}

		$this->reportMessage( "\nAll storage structures have been deleted and recreated.\n" );

		return true;
	}

	private function leavesPagesOut(): bool {
		return $this->hasSelection() ||
			$this->start > 1 ||
			$this->end !== false;
	}

	private function reportSecondRunReminder(): void {
		$this->reportMessage(
			$this->cliMsgFormatter->section( 'Second run' )
		);

		$text = [
			'This run deleted all semantic data first, so some pages may have been',
			'processed before the data they query was stored again. They can lack,',
			'for example, a category that a template adds based on a query.',
			"\n\n",
			'Once all pages have been rebuilt, including any queued update jobs,',
			'run rebuildData ONE MORE TIME, without -f or any option that skips pages.',
			"\n\n",
			'Pages edited during the rebuild, directly or through a template, may',
			'also be missing from their category pages. If so, run the MediaWiki',
			'script refreshLinks.php after the second run.'
		];

		$this->reportMessage(
			"\n" . $this->cliMsgFormatter->wordwrap( $text ) . "\n"
		);
	}

	private function runOutdatedDisposer(): void {
		$this->reportMessage(
			$this->cliMsgFormatter->section( 'Disposal (outdated)', 3, '-', true ) . "\n"
		);

		$title = MediaWikiServices::getInstance()->getTitleFactory()->makeTitle( NS_MAIN, __METHOD__ );

		$outdatedDisposer = new OutdatedDisposer(
			$this->jobFactory->newEntityIdDisposerJob( $title ),
			ApplicationFactory::getInstance()->getIteratorFactory()
		);

		$outdatedDisposer->setMessageReporter( $this->reporter );

		if ( $this->statsFlusher !== null ) {
			$outdatedDisposer->setStatsFlusher( $this->statsFlusher );
		}

		$outdatedDisposer->run();
	}

	private function is_writable( $startIdFile ): bool {
		if ( !is_writable( file_exists( $startIdFile ) ? $startIdFile : dirname( $startIdFile ) ) ) {
			die( "Cannot use a startidfile that we can't write to.\n" );
		}

		return true;
	}

	private function write_to_file( $id ): void {
		if ( $this->canWriteToIdFile ) {
			file_put_contents( $this->startIdFile, "$id" );
		}
	}

	private function setFiltersFromOptions( Options $options ): void {
		$this->filters = [];

		if ( $options->has( 'categories' ) ) {
			$this->filters[] = NS_CATEGORY;
		}

		if ( $options->has( 'namespace' ) ) {
			$this->filters[] = constant( $options->get( 'namespace' ) );
		}

		if ( $options->has( 'p' ) ) {
			$this->filters[] = SMW_NS_PROPERTY;
		}
	}

	private function reportMessage( $message, bool $output = true ): void {
		if ( $output ) {
			$this->reporter->reportMessage( $message );
		}
	}

}
