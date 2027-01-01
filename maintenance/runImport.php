<?php

namespace SMW\Maintenance;

use MediaWiki\Maintenance\Maintenance;
use Onoi\MessageReporter\CallbackMessageReporter;
use Onoi\MessageReporter\MessageReporter;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Utils\CliMsgFormatter;

/**
 * Load the required class
 */
// @codeCoverageIgnoreStart
if ( getenv( 'MW_INSTALL_PATH' ) !== false ) {
	require_once getenv( 'MW_INSTALL_PATH' ) . '/maintenance/Maintenance.php';
} else {
	require_once __DIR__ . '/../../../maintenance/Maintenance.php';
}
// @codeCoverageIgnoreEnd

/**
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class RunImport extends Maintenance {

	/**
	 * @var MessageReporter
	 */
	private $messageReporter;

	/**
	 * @since 3.2
	 */
	public function __construct() {
		parent::__construct();
		$this->requireExtension( 'SemanticMediaWiki' );
		$this->addDescription( "Populate and import selected auto-discovered content." );
	}

	/**
	 * @since 3.2
	 */
	public function setMessageReporter( MessageReporter $messageReporter ) {
		$this->messageReporter = $messageReporter;
	}

	/**
	 * @since 3.2
	 *
	 * @param string $message
	 */
	public function reportMessage( $message ) {
		$this->output( $message );
	}

	/**
	 * @see Maintenance::execute
	 */
	public function execute() {
		$maintenanceCheck = new MaintenanceCheck();
		if ( !$maintenanceCheck->canExecute() ) {
			exit( $maintenanceCheck->getMessage() );
		}

		$applicationFactory = ApplicationFactory::getInstance();
		$settings = $applicationFactory->getSettings();
		$importerServiceFactory = $applicationFactory->create( 'ImporterServiceFactory' );

		if ( $this->messageReporter === null ) {
			$this->messageReporter = new CallbackMessageReporter( [ $this, 'reportMessage' ] );
		}

		$cliMsgFormatter = new CliMsgFormatter();

		$this->messageReporter->reportMessage(
			"\n" . $cliMsgFormatter->head()
		);

		$this->messageReporter->reportMessage(
			$cliMsgFormatter->section( 'About' )
		);

		$text = [
			"This script runs an import of auto-discovered content from directories",
			"listed in `smwgImportFileDirs`."
		];

		$this->messageReporter->reportMessage(
			"\n" . $cliMsgFormatter->wordwrap( $text ) . "\n"
		);

		$this->messageReporter->reportMessage(
			$cliMsgFormatter->section( 'Import task(s)' ) . "\n"
		);

		$this->messageReporter->reportMessage(
			$cliMsgFormatter->oneCol( 'Running auto-discovery from ...' )
		);

		foreach ( $settings->get( 'smwgImportFileDirs' ) as $key => $dir ) {
			$this->messageReporter->reportMessage(
				$cliMsgFormatter->twoCols( '... ' . str_replace( [ '\\', '//', '/' ], DIRECTORY_SEPARATOR, $dir ), "($key)", 3 )
			);
		}

		$contentIterator = $importerServiceFactory->newJsonContentIterator(
			$settings->get( 'smwgImportFileDirs' )
		);

		$importer = $importerServiceFactory->newImporter(
			$contentIterator
		);

		$importer->setReqVersion(
			$settings->get( 'smwgImportReqVersion' )
		);

		$importer->setMessageReporter( $this->messageReporter );
		$importer->runImport();

		return true;
	}

}

// @codeCoverageIgnoreStart
$maintClass = RunImport::class;
require_once RUN_MAINTENANCE_IF_MAIN;
// @codeCoverageIgnoreEnd
