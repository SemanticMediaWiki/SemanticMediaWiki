<?php

namespace SMW\Tests\Integration\SQLStore;

use MediaWiki\Title\Title;
use SMW\SQLStore\Lookup\UsageStatisticsListLookup;
use SMW\SQLStore\SQLStoreFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;

/**
 * Saves pages and counts the stored concepts, so it needs the database.
 *
 * @covers \SMW\SQLStore\EntityStore\IdChanger
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ConceptRedirectTest extends SMWIntegrationTestCase {

	public function testConceptRedirectedToAnExistingPageOutsideTheConceptNamespaceIsNotCounted(): void {
		$target = Title::newFromText( $this->getName( false ) );
		$this->save( $target, '[[Category:Foo]]' );
		$otherConcepts = $this->countConcepts();

		$concept = Title::newFromText( $this->getName( false ), SMW_NS_CONCEPT );
		$this->save( $concept, '{{#concept: [[Category:Foo]] }}' );
		$this->assertSame( $otherConcepts + 1, $this->countConcepts() );

		$this->save( $concept, "#REDIRECT [[{$target->getPrefixedText()}]]" );

		$this->assertSame( $otherConcepts, $this->countConcepts() );
	}

	private function save( Title $page, string $text ): void {
		$this->editPage( $page, $text );
		TestEnvironment::executePendingDeferredUpdates();
	}

	private function countConcepts(): int {
		$lookup = new UsageStatisticsListLookup(
			$this->getStore(),
			( new SQLStoreFactory( $this->getStore() ) )->newPropertyStatisticsStore()
		);

		return $lookup->getConceptCount();
	}

}
