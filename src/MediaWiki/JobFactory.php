<?php

namespace SMW\MediaWiki;

use MediaWiki\JobQueue\JobFactory as MwJobFactory;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use RuntimeException;
use SMW\Elastic\Jobs\FileIngestJob;
use SMW\Elastic\Jobs\IndexerRecoveryJob;
use SMW\MediaWiki\Jobs\ChangePropagationClassUpdateJob;
use SMW\MediaWiki\Jobs\ChangePropagationDispatchJob;
use SMW\MediaWiki\Jobs\ChangePropagationUpdateJob;
use SMW\MediaWiki\Jobs\EntityIdDisposerJob;
use SMW\MediaWiki\Jobs\FulltextSearchTableRebuildJob;
use SMW\MediaWiki\Jobs\FulltextSearchTableUpdateJob;
use SMW\MediaWiki\Jobs\NullJob;
use SMW\MediaWiki\Jobs\ParserCachePurgeJob;
use SMW\MediaWiki\Jobs\PropertyStatisticsRebuildJob;
use SMW\MediaWiki\Jobs\RefreshJob;
use SMW\MediaWiki\Jobs\UpdateDispatcherJob;
use SMW\MediaWiki\Jobs\UpdateJob;

/**
 * Typed wrapper around MediaWiki's JobFactory for the SMW job classes.
 *
 * Each `newXxxJob()` method calls `MwJobFactory::newJob()` which resolves the
 * JobClasses ObjectFactory spec, constructing the job with any declared
 * service dependencies. The Title is passed via `namespace`/`title` keys in
 * `$params` so the call matches MW's modern two-argument signature.
 *
 * @license GPL-2.0-or-later
 * @since 2.0
 *
 * @author mwjames
 */
class JobFactory {

	private MwJobFactory $mwJobFactory;

	/**
	 * @since 7.0.0
	 */
	public function __construct( ?MwJobFactory $mwJobFactory = null ) {
		$this->mwJobFactory = $mwJobFactory ?? MediaWikiServices::getInstance()->getJobFactory();
	}

	/**
	 * @since 2.5
	 *
	 * @param array $jobs
	 */
	public function batchInsert( array $jobs ): void {
		Job::batchInsert( $jobs );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $type
	 * @param Title|null $title
	 * @param array $parameters
	 *
	 * @throws RuntimeException
	 */
	public function newByType( $type, ?Title $title = null, array $parameters = [] ): Job {
		if ( $title === null ) {
			return new NullJob( null );
		}

		// Map the typed names exposed by SMW (and a couple of legacy aliases
		// kept for back-compat) to the JobClasses commands.
		$command = match ( $type ) {
			'smw.refresh' => 'smw.refresh',
			'smw.update' => 'smw.update',
			'smw.updateDispatcher' => 'smw.updateDispatcher',
			'smw.parserCachePurge', 'smw.parserCachePurgeJob' => 'smw.parserCachePurgeJob',
			'smw.entityIdDisposer' => 'smw.entityIdDisposer',
			'smw.propertyStatisticsRebuild' => 'smw.propertyStatisticsRebuild',
			'smw.fulltextSearchTableUpdate' => 'smw.fulltextSearchTableUpdate',
			'smw.fulltextSearchTableRebuild' => 'smw.fulltextSearchTableRebuild',
			'smw.changePropagationDispatch' => 'smw.changePropagationDispatch',
			'smw.changePropagationUpdate' => 'smw.changePropagationUpdate',
			'smw.changePropagationClassUpdate' => 'smw.changePropagationClassUpdate',
			'smw.elasticFileIngest' => 'smw.elasticFileIngest',
			'smw.elasticIndexerRecovery' => 'smw.elasticIndexerRecovery',
			default => throw new RuntimeException( "Unable to match $type to a valid Job type" ),
		};

		return $this->newJob( $command, $title, $parameters );
	}

	/**
	 * @since 2.5
	 */
	public function newRefreshJob( Title $title, array $parameters = [] ): RefreshJob {
		return $this->newJob( 'smw.refresh', $title, $parameters );
	}

	/**
	 * @since 2.0
	 */
	public function newUpdateJob( Title $title, array $parameters = [] ): UpdateJob {
		return $this->newJob( 'smw.update', $title, $parameters );
	}

	/**
	 * @since 2.0
	 */
	public function newUpdateDispatcherJob( Title $title, array $parameters = [] ): UpdateDispatcherJob {
		return $this->newJob( 'smw.updateDispatcher', $title, $parameters );
	}

	/**
	 * @since 2.5
	 */
	public function newFulltextSearchTableUpdateJob( Title $title, array $parameters = [] ): FulltextSearchTableUpdateJob {
		return $this->newJob( 'smw.fulltextSearchTableUpdate', $title, $parameters );
	}

	/**
	 * @since 2.5
	 */
	public function newEntityIdDisposerJob( Title $title, array $parameters = [] ): EntityIdDisposerJob {
		return $this->newJob( 'smw.entityIdDisposer', $title, $parameters );
	}

	/**
	 * @since 2.5
	 */
	public function newPropertyStatisticsRebuildJob( Title $title, array $parameters = [] ): PropertyStatisticsRebuildJob {
		return $this->newJob( 'smw.propertyStatisticsRebuild', $title, $parameters );
	}

	/**
	 * @since 2.5
	 */
	public function newFulltextSearchTableRebuildJob( Title $title, array $parameters = [] ): FulltextSearchTableRebuildJob {
		return $this->newJob( 'smw.fulltextSearchTableRebuild', $title, $parameters );
	}

	/**
	 * @since 3.0
	 */
	public function newChangePropagationDispatchJob( Title $title, array $parameters = [] ): ChangePropagationDispatchJob {
		return $this->newJob( 'smw.changePropagationDispatch', $title, $parameters );
	}

	/**
	 * @since 3.0
	 */
	public function newChangePropagationUpdateJob( Title $title, array $parameters = [] ): ChangePropagationUpdateJob {
		return $this->newJob( 'smw.changePropagationUpdate', $title, $parameters );
	}

	/**
	 * @since 3.0
	 */
	public function newChangePropagationClassUpdateJob( Title $title, array $parameters = [] ): ChangePropagationClassUpdateJob {
		return $this->newJob( 'smw.changePropagationClassUpdate', $title, $parameters );
	}

	/**
	 * @since 3.1
	 */
	public function newParserCachePurgeJob( Title $title, array $parameters = [] ): ParserCachePurgeJob {
		return $this->newJob( 'smw.parserCachePurgeJob', $title, $parameters );
	}

	/**
	 * @since 7.0.0
	 */
	public function newFileIngestJob( Title $title, array $parameters = [] ): FileIngestJob {
		return $this->newJob( 'smw.elasticFileIngest', $title, $parameters );
	}

	/**
	 * @since 7.0.0
	 */
	public function newIndexerRecoveryJob( Title $title, array $parameters = [] ): IndexerRecoveryJob {
		return $this->newJob( 'smw.elasticIndexerRecovery', $title, $parameters );
	}

	/**
	 * @return mixed An instance of the class that JobClasses declares for the command. MediaWiki's return type
	 *  is less specific.
	 */
	private function newJob( string $command, Title $title, array $parameters ) {
		return $this->mwJobFactory->newJob(
			$command,
			[ 'namespace' => $title->getNamespace(), 'title' => $title->getDBkey() ] + $parameters
		);
	}

}
