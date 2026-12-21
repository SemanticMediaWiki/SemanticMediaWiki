<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Job;

/**
 * @covers \SMW\MediaWiki\Job
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class JobTest extends TestCase {

	public function testJobsQueuedByDifferentCallersAreDuplicates(): void {
		$this->assertSame(
			$this->newJob( [ 'origin' => 'DataUpdater' ] )->getDeduplicationInfo(),
			$this->newJob( [ 'origin' => 'ChangeTitleUpdate' ] )->getDeduplicationInfo()
		);
	}

	public function testJobsForDifferentQueryReferencesAreNotDuplicates(): void {
		$this->assertNotSame(
			$this->newJob( [ 'ref' => 'query-a' ] )->getDeduplicationInfo(),
			$this->newJob( [ 'ref' => 'query-b' ] )->getDeduplicationInfo()
		);
	}

	private function newJob( array $params ): Job {
		return new class( 'smw.test', Title::makeTitle( NS_MAIN, 'Job_test' ), $params ) extends Job {

			public function run(): bool {
				return true;
			}

		};
	}

}
