<?php

namespace SMW\Tests\Integration\Maintenance;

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

	public function testPageOptionExportsOnlyTheGivenPage() {
		$this->editPage( 'Page to dump', '[[Has target::Page linked from dump]]' );

		$maintenanceRunner = $this->runnerFactory->newMaintenanceRunner(
			'\SMW\Maintenance\dumpRDF'
		);

		$maintenanceRunner->setOptions( [ 'page' => 'Page to dump' ] )->setQuiet()->run();

		$this->assertStringContainsString(
			'<rdfs:label>Page to dump</rdfs:label>',
			$maintenanceRunner->getOutput()
		);

		$this->assertStringNotContainsString(
			'<rdfs:label>Page linked from dump</rdfs:label>',
			$maintenanceRunner->getOutput()
		);
	}

}
