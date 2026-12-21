<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Title\Title;
use SMW\EntityCache;
use SMW\MediaWiki\Job;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\UpdateJob;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database: a shallow update compares the page's stored data with its current revision, and
 * MediaWiki renders a page again once its page_touched is newer than the cached rendering.
 *
 * @covers \SMW\MediaWiki\Jobs\ChangePropagationUpdateJob
 * @covers \SMW\MediaWiki\Jobs\UpdateJob
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class ShallowUpdateCachedRenderingTest extends SMWIntegrationTestCase {

	private const TOUCHED_LONG_AGO = '20200101000000';

	public function testShallowChangePropagationRendersTheDependentPageAgain(): void {
		$title = $this->newUpToDatePageTouchedLongAgo( 'Shallow_propagation_dependent' );

		$this->runShallowChangePropagation( $title );

		$this->assertGreaterThan( self::TOUCHED_LONG_AGO, $this->touchedOf( $title ) );
	}

	/**
	 * Such a value is the page's factbox, which shows property labels
	 */
	public function testShallowChangePropagationLeavesNoCachedValueOfTheDependentPage(): void {
		$title = $this->newUpToDatePageTouchedLongAgo( 'Shallow_propagation_cached_value' );
		$entityCache = ServicesFactory::getInstance()->getEntityCache();
		$entityCache->getWithSetCallback( $title, 'probe', EntityCache::TTL_HOUR, static fn () => 'cached' );

		$this->runShallowChangePropagation( $title );

		$this->assertFalse( $entityCache->fetch( $title, 'probe' ) );
	}

	public function testShallowRebuildKeepsTheCachedRenderingOfAnUpToDatePage(): void {
		$title = $this->newUpToDatePageTouchedLongAgo( 'Shallow_rebuild_page' );

		$this->runShallowRebuild( $title );

		$this->assertSame( self::TOUCHED_LONG_AGO, $this->touchedOf( $title ) );
	}

	private function newUpToDatePageTouchedLongAgo( string $name ): Title {
		$title = $this->getExistingTestPage( $name )->getTitle();
		DeferredUpdates::doUpdates();

		$this->getDb()->newUpdateQueryBuilder()
			->update( 'page' )
			->set( [ 'page_touched' => $this->getDb()->timestamp( self::TOUCHED_LONG_AGO ) ] )
			->where( [ 'page_id' => $title->getArticleID() ] )
			->caller( __METHOD__ )
			->execute();

		return $title;
	}

	private function runShallowChangePropagation( Title $title ): void {
		$this->runJob( $this->jobFactory()->newChangePropagationUpdateJob( $title, [ UpdateJob::SHALLOW_UPDATE => true ] ) );
	}

	/**
	 * The job rebuildData.php --shallow-update queues for each page
	 */
	private function runShallowRebuild( Title $title ): void {
		$this->runJob( $this->jobFactory()->newUpdateJob( $title, [ UpdateJob::SHALLOW_UPDATE => true ] ) );
	}

	private function jobFactory(): JobFactory {
		return ServicesFactory::getInstance()->getJobFactory();
	}

	private function runJob( Job $job ): void {
		$job->run();
		DeferredUpdates::doUpdates();
	}

	private function touchedOf( Title $title ): string {
		$touched = $this->getDb()->newSelectQueryBuilder()
			->select( 'page_touched' )
			->from( 'page' )
			->where( [ 'page_id' => $title->getArticleID() ] )
			->caller( __METHOD__ )
			->fetchField();

		// wfTimestamp() would turn a missing row into the current time
		$this->assertIsString( $touched );

		return wfTimestamp( TS_MW, $touched );
	}

}
