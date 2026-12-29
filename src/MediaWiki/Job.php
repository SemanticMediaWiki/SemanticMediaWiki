<?php

namespace SMW\MediaWiki;

use Job as MediaWikiJob;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use Psr\Log\LoggerAwareTrait;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Site;
use SMW\Store;

/**
 * @ingroup SMW
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
abstract class Job extends MediaWikiJob {

	use LoggerAwareTrait;

	protected bool $isEnabledJobQueue = true;

	protected ?JobQueue $jobQueue = null;

	/** @var array<int|string, mixed> */
	protected array $jobs = [];

	protected ?Store $store = null;

	/**
	 * @since 2.1
	 */
	public function setStore( Store $store ): void {
		$this->store = $store;
	}

	/**
	 * Whether to insert jobs into the JobQueue is enabled or not
	 *
	 * @since 1.9
	 */
	public function isEnabledJobQueue( bool $enableJobQueue = true ): static {
		$this->isEnabledJobQueue = $enableJobQueue;
		return $this;
	}

	/**
	 * @note Job::batchInsert was deprecated in MW 1.21
	 * JobQueueGroup::singleton()->push( $job ) was deprecated in MW 1.37;
	 * MediaWikiServices::getInstance()->getJobQueueGroup()
	 *
	 * @since 1.9
	 */
	public function pushToJobQueue(): void {
		$this->isEnabledJobQueue ? self::batchInsert( $this->jobs ) : null;
	}

	/**
	 * @note Job::getType was introduced with MW 1.21
	 */
	public function getType(): string {
		return $this->command;
	}

	/**
	 * @since  2.0
	 */
	public function getJobCount(): int {
		return count( $this->jobs );
	}

	/**
	 * @since  1.9
	 */
	public function hasParameter( string $key ): bool {
		if ( !is_array( $this->params ) ) {
			return false;
		}

		return isset( $this->params[$key] ) || array_key_exists( $key, $this->params );
	}

	/**
	 * @since  1.9
	 *
	 * @return mixed
	 */
	public function getParameter( string $key, $default = false ) {
		return $this->hasParameter( $key ) ? $this->params[$key] : $default;
	}

	/**
	 * @since  3.0
	 */
	public function setParameter( string $key, mixed $value ): void {
		$this->params[$key] = $value;
	}

	/**
	 * @see https://gerrit.wikimedia.org/r/#/c/162009
	 */
	public static function batchInsert( array $jobs ): void {
		ApplicationFactory::getInstance()->getJobQueue()->push( $jobs );
	}

	/**
	 * @see Job::insert
	 */
	public function insert(): void {
		if ( $this->isEnabledJobQueue ) {
			self::batchInsert( [ $this ] );
		}
	}

	/**
	 * @see JobQueueGroup::lazyPush
	 *
	 * @note Registered jobs are pushed using JobQueueGroup::pushLazyJobs at the
	 * end of MediaWiki::restInPeace
	 *
	 * @since 3.0
	 */
	public function lazyPush(): void {
		if ( $this->isEnabledJobQueue ) {
			$this->getJobQueue()->lazyPush( $this );
		}
	}

	/**
	 * @see Translate::TTMServerMessageUpdateJob
	 * @since 3.0
	 */
	public function setDelay( int $delay ): void {
		$isDelayedJobsEnabled = $this->getJobQueue()->isDelayedJobsEnabled(
			$this->getType()
		);

		if ( !$delay || !$isDelayedJobsEnabled ) {
			return;
		}

		$oldTime = $this->getReleaseTimestamp();
		$newTime = time() + $delay;

		if ( $oldTime !== null && $oldTime >= $newTime ) {
			return;
		}

		$this->params['jobReleaseTimestamp'] = $newTime;
	}

	/**
	 * @see Job::newRootJobParams
	 * @since 3.0
	 * @deprecated since 7.5.0, SMW jobs don't use root job deduplication
	 *
	 * @param string $key
	 * @param string|Title $title
	 */
	public static function newRootJobParams( $key = '', $title = '' ) {
		if ( $title instanceof Title ) {
			$title = $title->getPrefixedDBkey();
		}

		return parent::newRootJobParams( "job:{$key}:root:{$title}" );
	}

	/**
	 * SMW jobs ignore root job parameters, including those of jobs queued by earlier versions: a newer job with the
	 * same root job signature would turn a waiting one into a no-op, even when the queue dropped the newer one as its
	 * duplicate or the two jobs differ.
	 */
	public function hasRootJobParams(): bool {
		return false;
	}

	public function getDeduplicationInfo() {
		$info = parent::getDeduplicationInfo();

		// 'origin' only names the caller for logging
		unset( $info['params']['origin'] );

		return $info;
	}

	/**
	 * Only run the job via commandLine or the cronJob and avoid execution via
	 * Special:RunJobs as it can cause the script to timeout.
	 */
	public function waitOnCommandLineMode(): bool {
		if ( !$this->hasParameter( 'waitOnCommandLine' ) || Site::isCommandLineMode() ) {
			return false;
		}

		// Jobs queued by earlier versions carry root job parameters. Leave them out of the copy: they keep it from
		// merging with a newly queued job, and EventBus reads them from the parameters.
		$params = array_diff_key(
			$this->params,
			[ 'rootJobIsSelf' => true, 'rootJobSignature' => true, 'rootJobTimestamp' => true ]
		);

		// Re-enqueue through MediaWiki's JobFactory so service dependencies
		// declared in the JobClasses ObjectFactory spec are wired in. The
		// resolved class is always an `SMW\MediaWiki\Job` subclass.
		$job = MediaWikiServices::getInstance()->getJobFactory()->newJob(
			$this->command,
			[ 'namespace' => $this->title->getNamespace(), 'title' => $this->title->getDBkey() ] + $params
		);
		'@phan-var self $job';
		$job->insert();

		return true;
	}

	protected function getJobQueue() {
		if ( $this->jobQueue === null ) {
			$this->jobQueue = ApplicationFactory::getInstance()->getJobQueue();
		}

		return $this->jobQueue;
	}

}
