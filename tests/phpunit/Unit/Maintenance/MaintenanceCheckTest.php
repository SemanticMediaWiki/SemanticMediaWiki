<?php

namespace SMW\Tests\Unit\Maintenance;

use PHPUnit\Framework\TestCase;
use SMW\Maintenance\MaintenanceCheck;

/**
 * @covers \SMW\Maintenance\MaintenanceCheck
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class MaintenanceCheckTest extends TestCase {

	private bool $hadIgnoreUpgradeKeyCheck;
	private mixed $previousIgnoreUpgradeKeyCheck;

	protected function setUp(): void {
		parent::setUp();

		$this->hadIgnoreUpgradeKeyCheck = array_key_exists( 'smwgIgnoreUpgradeKeyCheck', $GLOBALS );
		$this->previousIgnoreUpgradeKeyCheck = $GLOBALS['smwgIgnoreUpgradeKeyCheck'] ?? null;
		$GLOBALS['smwgIgnoreUpgradeKeyCheck'] = false;
	}

	protected function tearDown(): void {
		if ( $this->hadIgnoreUpgradeKeyCheck ) {
			$GLOBALS['smwgIgnoreUpgradeKeyCheck'] = $this->previousIgnoreUpgradeKeyCheck;
		} else {
			unset( $GLOBALS['smwgIgnoreUpgradeKeyCheck'] );
		}

		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			MaintenanceCheck::class,
			new MaintenanceCheck()
		);
	}

	public function testCanExecuteWhenSchemaIsValid() {
		$instance = $this->newMaintenanceCheck( true );

		$this->assertTrue( $instance->canExecute() );
		$this->assertSame( '', $instance->getMessage() );
	}

	/**
	 * Uses a subclass because `SetupFile::isGoodSchema` always returns `true`
	 * under `MW_PHPUNIT_TEST`.
	 */
	private function newMaintenanceCheck( bool $schemaIsValid ): MaintenanceCheck {
		return new class( $schemaIsValid ) extends MaintenanceCheck {
			public function __construct( private readonly bool $schemaIsValid ) {
			}

			protected function isSchemaValid(): bool {
				return $this->schemaIsValid;
			}
		};
	}

	/**
	 * Regression test for issue #6715: setting `$smwgIgnoreUpgradeKeyCheck`
	 * must allow maintenance scripts to run even when the schema is in an
	 * intermediate state — otherwise scripts like `populateHashField.php`
	 * cannot be used to recover a stalled upgrade.
	 */
	public function testCanExecute_HonorsIgnoreUpgradeKeyCheck() {
		$GLOBALS['smwgIgnoreUpgradeKeyCheck'] = true;
		$instance = $this->newMaintenanceCheck( false );

		$this->assertTrue( $instance->canExecute() );
		$this->assertSame( '', $instance->getMessage() );
	}

	public function testCanExecute_BlocksWhenSchemaInvalidAndFlagUnset() {
		$instance = $this->newMaintenanceCheck( false );

		$this->assertFalse( $instance->canExecute() );
		$this->assertStringContainsString(
			"setup of Semantic MediaWiki wasn't finalized",
			$instance->getMessage()
		);
	}

	public function testGetMessage() {
		$instance = new MaintenanceCheck();

		$this->assertIsString(

			$instance->getMessage()
		);
	}

}
