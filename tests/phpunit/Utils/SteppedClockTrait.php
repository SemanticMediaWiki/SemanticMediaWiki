<?php

namespace SMW\Tests\Utils;

use MediaWiki\Deferred\DeferredUpdates;
use Wikimedia\Timestamp\ConvertibleTimestamp;
use WikiPage;

/**
 * MediaWiki's clock stands still, so that each step of a test lands in a second of its own: touched times count whole
 * seconds. It runs ahead of the real one, past the cache epoch the test case sets to its start, and stays before 2038,
 * where TIMESTAMP columns end on MySQL and on MariaDB before 11.5.
 *
 * For integration tests that extend SMWIntegrationTestCase
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
trait SteppedClockTrait {

	private function setClock( int $second ): void {
		ConvertibleTimestamp::setFakeTime( $this->timeAt( $second ) );
	}

	private function timeAt( int $second ): string {
		return gmdate( 'YmdHis', gmmktime( 0, 0, $second, 1, 1, 2037 ) );
	}

	private function editAt( int $second, WikiPage $page, string $text ): void {
		$this->setClock( $second );
		$this->editPage( $page, $text );
		$this->runUpdates();
	}

	private function runUpdates(): void {
		DeferredUpdates::doUpdates();
		$this->runJobs( [ 'minJobs' => 0 ] );
	}

}
