<?php

namespace SMW\Tests\Integration\SQLStore;

use MediaWiki\Title\Title;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;

/**
 * Needs the database because the sizes are added up in SQL.
 *
 * @covers \SMW\SQLStore\Lookup\UsageStatisticsListLookup
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class TotalQuerySizeTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgCacheUsage', [ 'special.statistics' => false ] );
	}

	public function testSizesOfAllQueriesAreAddedUp(): void {
		$sizeOfOtherQueries = $this->getTotalQuerySize();

		$this->savePage( 'Query of size 1', '{{#ask: [[Category:A]] }}' );
		$this->savePage( 'Query of size 3', '{{#ask: [[Category:A]] [[Category:B]] [[Category:C]] }}' );

		$this->assertSame( $sizeOfOtherQueries + 1 + 3, $this->getTotalQuerySize() );
	}

	public function testQueryOfADeletedPageIsLeftOut(): void {
		$sizeOfOtherQueries = $this->getTotalQuerySize();
		$this->savePage( 'Deleted page with a query', '{{#ask: [[Category:A]] }}' );

		$this->deletePage( Title::newFromText( 'Deleted page with a query' )->toPageIdentity() );
		TestEnvironment::executePendingDeferredUpdates();

		$this->assertSame( $sizeOfOtherQueries, $this->getTotalQuerySize() );
	}

	private function savePage( string $title, string $text ): void {
		$this->editPage( $title, $text );
		TestEnvironment::executePendingDeferredUpdates();
	}

	private function getTotalQuerySize(): int {
		return $this->getStore()->getStatistics()['QUERYSIZE'];
	}

}
