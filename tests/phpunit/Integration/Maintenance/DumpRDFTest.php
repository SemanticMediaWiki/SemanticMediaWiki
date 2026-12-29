<?php

namespace SMW\Tests\Integration\Maintenance;

use SimpleXMLElement;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;

/**
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class DumpRDFTest extends SMWIntegrationTestCase {

	private $runnerFactory;
	private $spyMessageReporter;

	protected function setUp(): void {
		parent::setUp();

		$this->runnerFactory = TestEnvironment::getUtilityFactory()->newRunnerFactory();
		$this->spyMessageReporter = $this->testEnvironment::getUtilityFactory()->newSpyMessageReporter();
	}

	protected function tearDown(): void {
		parent::tearDown();
	}

	public function testIndividualsOptionLeavesOutCategoriesAndProperties() {
		$this->editPage( 'Category:Fruits', 'All fruits' );
		$this->editPage( 'Concept:Red fruits', 'All red fruits' );
		$this->editPage( 'Property:Has colour', 'The colour' );
		$this->editPage( 'Apple', 'A fruit' );

		$maintenanceRunner = $this->runnerFactory->newMaintenanceRunner(
			'\SMW\Maintenance\dumpRDF'
		);

		$maintenanceRunner->setOptions( [ 'individuals' => true ] )->setQuiet()->run();

		$rdf = new SimpleXMLElement( $maintenanceRunner->getOutput() );

		$this->assertSame(
			[ 'Red fruits', 'Apple' ],
			array_map( 'strval', $rdf->xpath( '//rdfs:label' ) )
		);
	}

	public function testRun() {
		$maintenanceRunner = $this->runnerFactory->newMaintenanceRunner(
			'\SMW\Maintenance\dumpRDF'
		);

		$maintenanceRunner->setMessageReporter(
			$this->spyMessageReporter
		);

		$maintenanceRunner->setQuiet();

		$this->assertTrue(
			$maintenanceRunner->run()
		);

		$this->assertStringContainsString(
			'writting OWL/RDF information',
			$this->spyMessageReporter->getMessagesAsString()
		);
	}

	public function testDumpContainsEachPageOnce() {
		$this->editPage( 'First page to dump', '[[Has target::Second page to dump]]' );
		$this->editPage( 'Second page to dump', '[[Has target::First page to dump]]' );

		$this->assertSame(
			[ 'First page to dump', 'Second page to dump' ],
			$this->getDumpedPages( [] )
		);
	}

	public function testPageOptionExportsOnlyTheGivenPage() {
		$this->editPage( 'Page to dump', '[[Has target::Page linked from dump]]' );

		$this->assertSame(
			[ 'Page to dump' ],
			$this->getDumpedPages( [ 'page' => 'Page to dump' ] )
		);
	}

	/**
	 * @return string[] Titles in the order of the dump
	 */
	private function getDumpedPages( array $options ): array {
		$maintenanceRunner = $this->runnerFactory->newMaintenanceRunner(
			'\SMW\Maintenance\dumpRDF'
		);

		$maintenanceRunner->setOptions( $options )->setQuiet()->run();

		$rdf = new SimpleXMLElement( $maintenanceRunner->getOutput() );

		return array_map( 'strval', $rdf->xpath( '//rdfs:label' ) );
	}

}
