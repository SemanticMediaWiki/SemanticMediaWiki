<?php

namespace SMW\Tests\Integration\Maintenance;

use MediaWiki\Maintenance\MaintenanceFatalError;
use SMW\Maintenance\RebuildData;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @covers \SMW\Maintenance\RebuildData
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class RebuildDataFullDeleteTest extends SMWIntegrationTestCase {

	/**
	 * @dataProvider optionThatRebuildsNoPagesProvider
	 */
	public function testFullDeleteIsRefusedWith( array $option ): void {
		$maintenanceRunner = $this->testEnvironment->getUtilityFactory()
			->newRunnerFactory()
			->newMaintenanceRunner( RebuildData::class );

		$maintenanceRunner->setOptions( [ 'f' => true, 'quiet' => true ] + $option );

		$this->expectException( MaintenanceFatalError::class );
		$maintenanceRunner->run();
	}

	public static function optionThatRebuildsNoPagesProvider(): iterable {
		yield 'query' => [ [ 'query' => '[[Foo::+]]' ] ];
		yield 'disposal only' => [ [ 'dispose-outdated' => true ] ];
	}

}
