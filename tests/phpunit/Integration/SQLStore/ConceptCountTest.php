<?php

namespace SMW\Tests\Integration\SQLStore;

use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\SQLStore\Lookup\UsageStatisticsListLookup;
use SMW\SQLStore\SQLStore;
use SMW\SQLStore\SQLStoreFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\SQLStore\Lookup\UsageStatisticsListLookup
 * @covers \SMW\SQLStore\PropertyTableRowMapper
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ConceptCountTest extends SMWIntegrationTestCase {

	public function testConceptRedirectedToAnExistingPageOutsideTheConceptNamespaceIsNotCounted(): void {
		$target = Title::newFromText( $this->getName( false ) );
		$this->save( $target, '[[Category:Foo]]' );
		$otherConcepts = $this->countConcepts();
		$concept = $this->newCountedConcept( $otherConcepts );

		$this->save( $concept, "#REDIRECT [[{$target->getPrefixedText()}]]" );

		$this->assertSame( $otherConcepts, $this->countConcepts() );
	}

	public function testRowThatAnEarlierVersionStoredForAPageWithoutADefinitionIsNotCounted(): void {
		$otherConcepts = $this->countConcepts();

		$this->getStore()->getConnection( 'mw.db' )->newInsertQueryBuilder()
			->insertInto( SQLStore::CONCEPT_TABLE )
			->row( [ 's_id' => 990001, 'concept_txt' => '', 'concept_size' => -1 ] )
			->caller( __METHOD__ )
			->execute();

		$this->assertSame( $otherConcepts, $this->countConcepts() );
	}

	public function testConceptPageWithoutADefinitionStoresNoConcept(): void {
		$page = Title::newFromText( $this->getName( false ), SMW_NS_CONCEPT );

		$this->save( $page, 'No definition' );

		$this->assertSame(
			[],
			$this->getStore()->getPropertyValues( WikiPage::newFromTitle( $page ), new Property( '_CONC' ) )
		);
	}

	private function newCountedConcept( int $otherConcepts ): Title {
		$concept = Title::newFromText( $this->getName( false ), SMW_NS_CONCEPT );
		$this->save( $concept, '{{#concept: [[Category:Foo]] }}' );
		$this->assertSame( $otherConcepts + 1, $this->countConcepts() );

		return $concept;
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
