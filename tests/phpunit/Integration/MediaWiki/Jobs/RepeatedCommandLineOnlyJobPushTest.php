<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use JobQueueDB;
use JobSpecification;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use Onoi\MessageReporter\MessageReporterFactory;
use SMW\Constraint\ConstraintCheckRunner;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\DataValues\ValueValidators\ConstraintSchemaValueValidator;
use SMW\Elastic\Jobs\FileIngestJob;
use SMW\MediaWiki\Api\Tasks\InsertJobTask;
use SMW\MediaWiki\Jobs\DeferredConstraintCheckUpdateJob;
use SMW\MediaWiki\Jobs\EntityIdDisposerJob;
use SMW\MediaWiki\Jobs\FulltextSearchTableRebuildJob;
use SMW\MediaWiki\Jobs\PropertyStatisticsRebuildJob;
use SMW\Schema\SchemaFinder;
use SMW\Schema\SchemaList;
use SMW\Services\ServicesFactory;
use SMW\SetupFile;
use SMW\SQLStore\Installer;
use SMW\SQLStore\Installer\TableOptimizer;
use SMW\SQLStore\Installer\VersionExaminer;
use SMW\SQLStore\TableBuilder\TableBuilder;
use SMW\SQLStore\TableBuilder\TableBuildExaminer;
use SMW\SQLStore\TableBuilder\TableSchemaManager;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * Uses the database job queue: in the in-memory queue that integration tests default to, a job superseded by a
 * newer root job never pops as a no-op.
 *
 * @covers \SMW\MediaWiki\Job
 * @covers \SMW\SQLStore\Installer
 * @covers \SMW\DataValues\ValueValidators\ConstraintSchemaValueValidator
 * @covers \SMW\MediaWiki\Jobs\DeferredConstraintCheckUpdateJob
 * @covers \SMW\Elastic\Jobs\FileIngestJob
 * @covers \SMW\MediaWiki\Jobs\FulltextSearchTableRebuildJob
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class RepeatedCommandLineOnlyJobPushTest extends SMWIntegrationTestCase {

	private const COMMAND_LINE_ONLY = ' (command line only)';

	protected function setUp(): void {
		parent::setUp();

		$this->overrideConfigValue( MainConfigNames::JobTypeConf, [ 'default' => [ 'class' => JobQueueDB::class ] ] );
	}

	public function testRepeatedInstallerRunLeavesOneCommandLineOnlyJobOfEachSupplementType(): void {
		$this->pushTwice( fn () => $this->runInstallerWithSupplementJobs() );

		$this->assertOneCommandLineOnlyJob( PropertyStatisticsRebuildJob::class, 'smw.propertyStatisticsRebuild' );
		$this->assertOneCommandLineOnlyJob( EntityIdDisposerJob::class, 'smw.entityIdDisposer' );
	}

	public function testRepeatedDeferredConstraintCheckLeavesOneCommandLineOnlyJob(): void {
		$this->pushTwice( fn () => $this->validateValueWithDeferredConstraint() );

		$this->assertOneCommandLineOnlyJob( DeferredConstraintCheckUpdateJob::class, 'smw.deferredConstraintCheckUpdateJob' );
	}

	public function testRepeatedConstraintCheckJobPushLeavesOneCommandLineOnlyJob(): void {
		$this->pushTwice(
			static fn () => DeferredConstraintCheckUpdateJob::pushJob( Title::makeTitle( NS_MAIN, 'Constraint_check_page' ) )
		);

		$this->assertOneCommandLineOnlyJob( DeferredConstraintCheckUpdateJob::class, 'smw.deferredConstraintCheckUpdateJob' );
	}

	public function testRepeatedFileIngestLeavesOneCommandLineOnlyJob(): void {
		$this->pushTwice( static fn () => FileIngestJob::pushIngestJob( Title::makeTitle( NS_FILE, 'Ingested.pdf' ) ) );

		$this->assertOneCommandLineOnlyJob( FileIngestJob::class, 'smw.elasticFileIngest' );
	}

	public function testCommandLineOnlyJobQueuedBeforeTheUpgradeStillRuns(): void {
		$this->pushTwice( fn () => $this->queueAsBeforeTheUpgrade( 'smw.entityIdDisposer' ) );

		$this->assertOneCommandLineOnlyJob( EntityIdDisposerJob::class, 'smw.entityIdDisposer' );
	}

	public function testRepeatedFulltextRebuildRequestLeavesOneCommandLineOnlyJob(): void {
		$this->pushTwice( fn () => $this->requestJobFromSpecialPage( 'smw.fulltextSearchTableRebuild' ) );

		$this->assertOneCommandLineOnlyJob( FulltextSearchTableRebuildJob::class, 'smw.fulltextSearchTableRebuild' );
	}

	/**
	 * The second push gets a later timestamp, as it would in a later request.
	 */
	private function pushTwice( callable $push ): void {
		ConvertibleTimestamp::setFakeTime( '20261220120000' );
		$push();

		ConvertibleTimestamp::setFakeTime( '20261220120001' );
		$push();
	}

	/**
	 * A job superseded by a newer root job pops as a no-op of another class.
	 */
	private function assertOneCommandLineOnlyJob( string $class, string $type ): void {
		$this->assertSame( [ $class . self::COMMAND_LINE_ONLY ], $this->popJobs( $type ) );
	}

	/**
	 * @return string[] The class of each job a job runner would get, marked when the job waits for the command line
	 */
	private function popJobs( string $type ): array {
		$queue = MediaWikiServices::getInstance()->getJobQueueGroup()->get( $type );
		$jobs = [];

		$job = $queue->pop();

		while ( $job ) {
			$jobs[] = get_class( $job ) . ( isset( $job->getParams()['waitOnCommandLine'] ) ? self::COMMAND_LINE_ONLY : '' );
			$queue->ack( $job );
			$job = $queue->pop();
		}

		return $jobs;
	}

	/**
	 * As earlier versions put a job back in the queue: with root job parameters and a count of put-backs
	 */
	private function queueAsBeforeTheUpgrade( string $type ): void {
		MediaWikiServices::getInstance()->getJobQueueGroup()->push( new JobSpecification(
			$type,
			[
				'waitOnCommandLine' => 2,
				'rootJobIsSelf' => true,
				'rootJobSignature' => sha1( $type ),
				'rootJobTimestamp' => wfTimestampNow(),
			],
			[ 'removeDuplicates' => true ],
			Title::makeTitle( NS_MAIN, 'SMW\\SQLStore\\Installer' )
		) );
	}

	private function runInstallerWithSupplementJobs(): void {
		$tableSchemaManager = $this->createMock( TableSchemaManager::class );
		$tableSchemaManager->method( 'getTables' )->willReturn( [] );

		$versionExaminer = $this->createMock( VersionExaminer::class );
		$versionExaminer->method( 'meetsVersionMinRequirement' )->willReturn( true );

		$installer = new Installer(
			$tableSchemaManager,
			$this->createMock( TableBuilder::class ),
			$this->createMock( TableBuildExaminer::class ),
			$versionExaminer,
			$this->createMock( TableOptimizer::class ),
			MediaWikiServices::getInstance()->getTitleFactory(),
			MediaWikiServices::getInstance()->getJobFactory()
		);

		$installer->setHookContainer( $this->createMock( HookContainer::class ) );
		$installer->setMessageReporter( MessageReporterFactory::getInstance()->newNullMessageReporter() );
		$installer->setSetupFile( $this->createMock( SetupFile::class ) );
		$installer->setOptions( [ Installer::OPT_SUPPLEMENT_JOBS => true ] );

		$installer->install( false );
	}

	/**
	 * As the maintenance buttons on Special:SemanticMediaWiki do
	 */
	private function requestJobFromSpecialPage( string $type ): void {
		$insertJobTask = new InsertJobTask( ServicesFactory::getInstance()->newJobFactory() );

		$insertJobTask->process( [
			'subject' => WikiPage::newFromTitle( SpecialPage::getTitleFor( 'SMWAdmin' ) )->getHash(),
			'job' => $type,
			'parameters' => [ 'waitOnCommandLine' => true, 'mode' => 'chunked' ],
		] );
	}

	private function validateValueWithDeferredConstraint(): void {
		$constraintCheckRunner = $this->createMock( ConstraintCheckRunner::class );
		$constraintCheckRunner->method( 'hasDeferrableConstraint' )->willReturn( true );

		$schemaFinder = $this->createMock( SchemaFinder::class );
		$schemaFinder->method( 'getConstraintSchema' )->willReturn( $this->createMock( SchemaList::class ) );

		$validator = new ConstraintSchemaValueValidator(
			$constraintCheckRunner,
			$schemaFinder,
			ServicesFactory::getInstance()->getJobQueue()
		);

		$dataValue = DataValueFactory::getInstance()->newDataValueByProperty( new Property( 'Has_deferred_constraint' ) );
		$dataValue->setContextPage( WikiPage::newFromText( 'Deferred_constraint_page' ) );

		$validator->validate( $dataValue );
	}

}
