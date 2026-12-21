<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Title\Title;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Rdbms\IDBAccessObject;

/**
 * Needs the database and the job queue, as the job parses the page, updates the store and touches the page row.
 *
 * @covers \SMW\MediaWiki\Jobs\UpdateJob
 * @covers \SMW\Store
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class UpdateJobParserCacheTest extends SMWIntegrationTestCase {

	public function testInvalidatesTheParserCacheOfAPageItParses(): void {
		$earlier = '20200101000000';
		$title = $this->newPageTouchedAt( $earlier );
		// The store of integration tests gets none of the options that the SMW.Store service sets
		$this->getStore()->setOption( 'smwgAutoRefreshSubject', true );

		$this->runUpdateJob( $title );

		$this->assertGreaterThan( $earlier, $title->getTouched( IDBAccessObject::READ_LATEST ) );
	}

	/**
	 * MediaWiki only moves the touched time of a page forward, and the page was saved moments ago.
	 * The updates its save left run first, so that only the job can move the time later.
	 */
	private function newPageTouchedAt( string $timestamp ): Title {
		$title = $this->getExistingTestPage( 'UpdateJobParserCachePage' )->getTitle();
		DeferredUpdates::doUpdates();

		$this->getDb()->newUpdateQueryBuilder()
			->update( 'page' )
			->set( [ 'page_touched' => $this->getDb()->timestamp( $timestamp ) ] )
			->where( [ 'page_id' => $title->getArticleID() ] )
			->caller( __METHOD__ )
			->execute();

		return $title;
	}

	private function runUpdateJob( Title $title ): void {
		$this->getServiceContainer()->getJobQueueGroup()->push(
			ServicesFactory::getInstance()->newJobFactory()->newUpdateJob( $title )
		);

		$this->runJobs( [], [ 'type' => 'smw.update' ] );
	}

}
