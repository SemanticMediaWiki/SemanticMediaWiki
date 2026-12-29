<?php

namespace SMW\Tests\Integration\MediaWiki\Import\Maintenance;

use MediaWiki\MediaWikiServices;
use SMW\DataItems\Property;
use SMW\Maintenance\RebuildData;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\ByPageSemanticDataFinder;
use SMW\Tests\Utils\Runners\MaintenanceRunner;
use SMW\Tests\Utils\UtilityFactory;

/**
 * @group SMW
 * @group SMWExtension
 * @group semantic-mediawiki-import
 * @group mediawiki-database
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 1.9.2
 *
 * @author mwjames
 */
class RebuildDataMaintenanceTest extends SMWIntegrationTestCase {

	private $importedTitles = [];
	private $runnerFactory;
	private $titleValidator;
	private $semanticDataValidator;
	private MaintenanceRunner $maintenanceRunner;
	private ByPageSemanticDataFinder $semanticDataFinder;

	protected function setUp(): void {
		parent::setUp();

		$this->runnerFactory  = UtilityFactory::getInstance()->newRunnerFactory();
		$this->titleValidator = UtilityFactory::getInstance()->newValidatorFactory()->newTitleValidator();
		$this->semanticDataValidator = UtilityFactory::getInstance()->newValidatorFactory()->newSemanticDataValidator();

		$importRunner = $this->runnerFactory->newXmlImportRunner(
			__DIR__ . '/../Fixtures/' . 'GenericLoremIpsumTest-Mw-1-19-7.xml'
		);

		if ( !$importRunner->setVerbose( true )->run() ) {
			$importRunner->reportFailedImport();
			$this->markTestIncomplete( 'Test was marked as incomplete because the data import failed' );
		}
	}

	protected function tearDown(): void {
		$pageDeleter = UtilityFactory::getInstance()->newPageDeleter();
		$pageDeleter->doDeletePoolOfPages( $this->importedTitles );

		parent::tearDown();
	}

	public function testRebuildData() {
		 $this->importedTitles = [
			'Category:Lorem ipsum',
			'Lorem ipsum',
			'Elit Aliquam urna interdum',
			'Platea enim hendrerit',
			'Property:Has Url',
			'Property:Has annotation uri',
			'Property:Has boolean',
			'Property:Has date',
			'Property:Has email',
			'Property:Has number',
			'Property:Has page',
			'Property:Has quantity',
			'Property:Has temperature',
			'Property:Has text'
		 ];

		 $this->titleValidator->assertThatTitleIsKnown( $this->importedTitles );

		 $main = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( 'Lorem ipsum' );

		 $expectedSomeProperties = [
			'properties' => [
				new Property( 'Has boolean' ),
				new Property( 'Has date' ),
				new Property( 'Has email' ),
				new Property( 'Has number' ),
				new Property( 'Has page' ),
				new Property( 'Has quantity' ),
				new Property( 'Has temperature' ),
				new Property( 'Has text' ),
				new Property( 'Has Url' ),
				new Property( 'Has annotation uri' )
			]
		 ];

		 $this->maintenanceRunner = $this->runnerFactory->newMaintenanceRunner( RebuildData::class );
		 $this->maintenanceRunner->setQuiet();

		 $this->semanticDataFinder = new ByPageSemanticDataFinder;
		 $this->semanticDataFinder->setTitle( $main )->setStore( $this->getStore() );

		 $this->assertRunWithoutOptions( $expectedSomeProperties );
		 $this->assertRunWithFullDeleteOption( $expectedSomeProperties );
		 $this->assertRunWithIdRangeOption( $expectedSomeProperties );
// $this->assertRunWithCategoryOption( $expectedSomeProperties );
//		$this->assertRunWithSparqlStoreForPropertyOption( $expectedSomeProperties );
//		$this->assertRunWithSparqlStoreForQueryOption( $expectedSomeProperties );
	}

	public function testRebuildDataWithUseJobEnqueuesUpdateJobs() {
		$this->importedTitles = [
			'Category:Lorem ipsum',
			'Lorem ipsum',
			'Elit Aliquam urna interdum',
			'Platea enim hendrerit',
			'Property:Has Url',
			'Property:Has annotation uri',
			'Property:Has boolean',
			'Property:Has date',
			'Property:Has email',
			'Property:Has number',
			'Property:Has page',
			'Property:Has quantity',
			'Property:Has temperature',
			'Property:Has text'
		];

		$this->titleValidator->assertThatTitleIsKnown( $this->importedTitles );

		$jobQueueGroup = MediaWikiServices::getInstance()->getJobQueueGroup();
		$jobQueueGroup->get( 'smw.update' )->delete();

		$this->maintenanceRunner = $this->runnerFactory->newMaintenanceRunner( RebuildData::class );
		$this->maintenanceRunner->setQuiet();
		$this->maintenanceRunner->setOptions( [ 'use-job' => true, 'quiet' => true ] )->run();

		$this->assertFalse(
			$jobQueueGroup->get( 'smw.update' )->isEmpty(),
			'Expected --use-job to enqueue smw.update jobs'
		);

		// Drain so queued jobs do not leak into sibling tests.
		$jobQueueGroup->get( 'smw.update' )->delete();
	}

	protected function assertRunWithoutOptions( $expectedSomeProperties ) {
		$this->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->maintenanceRunner->run()
		);
	}

	protected function assertRunWithFullDeleteOption( $expectedSomeProperties ) {
		$options = [
			'f' => true,
			'no-cache' => true,
			'debug' => true,
			'report-runtime' => true
		];

		$this->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->maintenanceRunner->setOptions( $options )->run()
		);
	}

	protected function assertRunWithIdRangeOption( $expectedSomeProperties ) {
		$this->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->maintenanceRunner->setOptions( [ 's' => 1, 'e' => 1000 ] )->run()
		);
	}

	protected function assertRunWithCategoryOption( $expectedSomeProperties ) {
		$this->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->maintenanceRunner->setOptions( [ 'c' => true ] )->run()
		);
	}

	protected function assertRunWithSparqlStoreForPropertyOption( $expectedSomeProperties ) {
		$this->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->maintenanceRunner->setOptions( [
				'p' => true,
				'b' => '\SMW\SPARQLStore\SPARQLStore:' ] )->run()
		);
	}

	protected function assertRunWithSparqlStoreForQueryOption( $expectedSomeProperties ) {
		$this->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->maintenanceRunner->setOptions( [
				'query' => '[[Has Url::+]]',
				'b' => '\SMW\SPARQLStore\SPARQLStore:' ] )->run()
		);
	}

	private function assertThatPropertiesAreSet( $expectedSomeProperties, $runner ) {
		$this->assertTrue( $runner );

		$runPropertiesAreSetAssert = $this->semanticDataValidator->assertThatPropertiesAreSet(
			$expectedSomeProperties,
			$this->semanticDataFinder->fetchFromStore()
		);

		$this->assertTrue( $runPropertiesAreSetAssert );
	}

}
