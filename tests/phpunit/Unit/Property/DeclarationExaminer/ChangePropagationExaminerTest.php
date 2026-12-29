<?php

namespace SMW\Tests\Unit\Property\DeclarationExaminer;

use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\JobQueue;
use SMW\Property\DeclarationExaminer;
use SMW\Property\DeclarationExaminer\ChangePropagationExaminer;
use SMW\Store;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\Property\DeclarationExaminer\ChangePropagationExaminer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class ChangePropagationExaminerTest extends TestCase {

	private $declarationExaminer;
	private $store;
	private $semanticData;
	private $testEnvironment;
	private $jobQueue;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->jobQueue = $this->getMockBuilder( JobQueue::class )
			->disableOriginalConstructor()
			->getMock();

		$this->declarationExaminer = $this->getMockBuilder( DeclarationExaminer::class )
			->disableOriginalConstructor()
			->getMock();

		$this->declarationExaminer->expects( $this->any() )
			->method( 'getMessages' )
			->willReturn( [] );

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		$this->testEnvironment->registerObject( 'JobQueue', $this->jobQueue );
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ChangePropagationExaminer::class,
			new ChangePropagationExaminer( $this->declarationExaminer, $this->store, $this->semanticData )
		);
	}

	public function testIsChangePropagation() {
		$dataItemFactory = new DataItemFactory();
		$subject = $dataItemFactory->newDIWikiPage( 'Test', NS_MAIN );

		$semanticData = new SemanticData(
			$subject
		);

		$semanticData->addPropertyObjectValue(
			$dataItemFactory->newDIProperty( '_CHGPRO' ),
			$dataItemFactory->newDIBlob( '...' )
		);

		$this->store->expects( $this->any() )
			->method( 'getSemanticData' )
			->willReturn( $semanticData );

		$this->jobQueue->expects( $this->any() )
			->method( 'hasPendingJob' )
			->willReturn( true );

		$instance = new ChangePropagationExaminer(
			$this->declarationExaminer,
			$this->store,
			$this->semanticData
		);

		$instance->check(
			$dataItemFactory->newDIProperty( 'Bar' )
		);

		$this->assertStringContainsString(
			'["error","smw-property-req-violation-change-propagation-locked-error","Bar"]',
			$instance->getMessagesAsString()
		);

		$this->assertTrue(
			$instance->isLocked()
		);
	}

	public function testStaleChangePropagationMarkerIsNotLocked() {
		$dataItemFactory = new DataItemFactory();
		$subject = $dataItemFactory->newDIWikiPage( 'Test', NS_MAIN );

		$semanticData = new SemanticData(
			$subject
		);

		$semanticData->addPropertyObjectValue(
			$dataItemFactory->newDIProperty( '_CHGPRO' ),
			$dataItemFactory->newDIBlob( '...' )
		);

		$this->store->expects( $this->any() )
			->method( 'getSemanticData' )
			->willReturn( $semanticData );

		// #4344: the `_CHGPRO` marker lingers but no dispatch job is pending, so
		// the page must not be reported as locked.
		$this->jobQueue->expects( $this->any() )
			->method( 'hasPendingJob' )
			->willReturn( false );

		$this->jobQueue->expects( $this->any() )
			->method( 'getQueueSize' )
			->willReturn( 0 );

		$instance = new ChangePropagationExaminer(
			$this->declarationExaminer,
			$this->store,
			$this->semanticData
		);

		$instance->check(
			$dataItemFactory->newDIProperty( 'Bar' )
		);

		$this->assertFalse(
			$instance->isLocked()
		);

		$this->assertStringNotContainsString(
			'change-propagation-locked',
			$instance->getMessagesAsString()
		);
	}

	public function testPendingJob() {
		$dataItemFactory = new DataItemFactory();
		$subject = $dataItemFactory->newDIWikiPage( 'Test', NS_MAIN );

		$this->store->expects( $this->any() )
			->method( 'getSemanticData' )
			->willReturn( $this->semanticData );

		$this->jobQueue->expects( $this->any() )
			->method( 'hasPendingJob' )
			->willReturn( true );

		$this->jobQueue->expects( $this->any() )
			->method( 'getQueueSize' )
			->willReturnOnConsecutiveCalls( 2, 4 );

		$instance = new ChangePropagationExaminer(
			$this->declarationExaminer,
			$this->store
		);

		$instance->check(
			$dataItemFactory->newDIProperty( 'Bar' )
		);

		$this->assertStringContainsString(
			'["warning","smw-property-req-violation-change-propagation-pending",6]',
			$instance->getMessagesAsString()
		);

		$this->assertFalse(
			$instance->isLocked()
		);
	}

}
