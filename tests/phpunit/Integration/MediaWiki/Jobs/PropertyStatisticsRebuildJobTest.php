<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use MediaWiki\MediaWikiServices;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Services\ServicesFactory;
use SMW\SPARQLStore\SPARQLStore;
use SMW\SQLStore\PropertyStatisticsStore;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as the job rebuilds the statistics table from the property tables.
 *
 * @covers \SMW\MediaWiki\Jobs\PropertyStatisticsRebuildJob
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class PropertyStatisticsRebuildJobTest extends SMWIntegrationTestCase {

	private const PROPERTY = 'Has_rebuilt_statistics';

	public function testRebuildsThePropertyStatisticsWhenTheDefaultStoreIsTheSPARQLStore(): void {
		$this->storeValue();
		$this->statisticsStore()->insertUsageCount( $this->propertyId(), 99 );
		$this->useSPARQLStoreAsDefaultStore();

		MediaWikiServices::getInstance()->getJobFactory()->newJob(
			'smw.propertyStatisticsRebuild',
			[ 'namespace' => NS_MAIN, 'title' => 'StatisticsRebuildJob' ]
		)->run();

		$this->assertSame( 1, $this->statisticsStore()->getUsageCount( $this->propertyId() ) );
	}

	private function storeValue(): void {
		$semanticData = new SemanticData( WikiPage::newFromText( 'StatisticsRebuildJobPage' ) );
		$semanticData->addPropertyObjectValue( new Property( self::PROPERTY ), WikiPage::newFromText( 'Value' ) );

		$this->getStore()->updateData( $semanticData );
	}

	private function useSPARQLStoreAsDefaultStore(): void {
		$sparqlStore = new SPARQLStore( $this->getStore() );

		// Drops the test case's Store override, which ServicesFactory returns whichever store class is asked for
		ServicesFactory::clear();
		$this->setService( 'SMW.Store', $sparqlStore );
	}

	private function statisticsStore(): PropertyStatisticsStore {
		return new PropertyStatisticsStore( $this->getStore()->getConnection( 'mw.db' ) );
	}

	private function propertyId(): int {
		return $this->getStore()->getObjectIds()->getSMWPropertyID( new Property( self::PROPERTY ) );
	}

}
