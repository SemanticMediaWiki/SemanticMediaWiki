<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use SMW\DataItems\Blob;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataModel\Subobject;
use SMW\MediaWiki\Jobs\FulltextSearchTableUpdateJob;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\ChangeOp\ChangeDiff;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\FulltextRebuildFixtureTrait;

/**
 * @covers \SMW\MediaWiki\Jobs\FulltextSearchTableUpdateJob
 * @covers \SMW\SQLStore\QueryEngine\Fulltext\TextChangeUpdater
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class FulltextSearchTableUpdateJobTest extends SMWIntegrationTestCase {

	use FulltextRebuildFixtureTrait;

	protected function setUp(): void {
		parent::setUp();

		$this->enableFulltextSearch();
	}

	public function testJobRemovesWordsRemovedByAnEarlierEdit() {
		$subject = WikiPage::newFromText( 'UpdateJobEarlierEdit' );

		[ $sid, $oldPid ] = $this->storeTexts( 'UpdateJobEarlierEdit', 'Has old text', [ 'oldword' ] );
		$this->getStore()->updateData( new SemanticData( $subject ) );
		[ , $otherPid ] = $this->storeTexts( 'UpdateJobEarlierEdit', 'Has other text', [ 'otherword' ] );

		$this->writeIndexEntry( $sid, $oldPid, 'oldword' );

		$this->runUpdateJob( $subject );

		$this->assertFalse( $this->readIndexEntry( $sid, $oldPid ) );
		$this->assertStringContainsString( 'otherword', $this->readIndexEntry( $sid, $otherPid ) );
	}

	public function testJobUpdatesTheIndexWithoutACachedDiff() {
		$subject = WikiPage::newFromText( 'UpdateJobNoCachedDiff' );

		[ $sid, $pid ] = $this->storeTexts( 'UpdateJobNoCachedDiff', 'Has fresh text', [ 'freshword' ] );

		ApplicationFactory::getInstance()->getObjectCache()->delete(
			smwfCacheKey( ChangeDiff::CACHE_NAMESPACE, $subject->getHash() )
		);
		$this->writeIndexEntry( $sid, $pid, 'staleword' );

		$this->runUpdateJob( $subject );

		$this->assertSame( 'freshword', trim( $this->readIndexEntry( $sid, $pid ) ) );
	}

	public function testJobRemovesWordsOfARemovedSubobject() {
		$subject = WikiPage::newFromText( 'UpdateJobSubobject' );
		$property = $this->storeTypedProperty( 'Has part text', '_txt' );

		$subobject = new Subobject( $subject->getTitle() );
		$subobject->setEmptyContainerForId( 'Part' );
		$subobject->getSemanticData()->addPropertyObjectValue( $property, new Blob( 'partword' ) );

		$semanticData = new SemanticData( $subject );
		$semanticData->addSubobject( $subobject );
		$this->getStore()->updateData( $semanticData );

		$partSid = $this->getStore()->getObjectIds()->getId( $subobject->getSubject() );
		$pid = $this->getStore()->getObjectIds()->getSMWPropertyID( $property );

		$this->getStore()->updateData( new SemanticData( $subject ) );
		$this->storeTexts( 'UpdateJobSubobject', 'Has other text', [ 'otherword' ] );

		$this->writeIndexEntry( $partSid, $pid, 'partword' );

		$this->runUpdateJob( $subject );

		$this->assertFalse( $this->readIndexEntry( $partSid, $pid ) );
	}

	public function testJobUpdatesThePageOfAPredefinedProperty() {
		// Stored under the key `_MDAT`, not under the label
		$subject = WikiPage::newFromText( 'Modification date', SMW_NS_PROPERTY );
		$property = $this->storeTypedProperty( 'Has fresh text', '_txt' );

		$semanticData = new SemanticData( $subject );
		$semanticData->addPropertyObjectValue( $property, new Blob( 'freshword' ) );
		$this->getStore()->updateData( $semanticData );

		$sid = $this->getStore()->getObjectIds()->getId( $subject );
		$pid = $this->getStore()->getObjectIds()->getSMWPropertyID( $property );

		$this->writeIndexEntry( $sid, $pid, 'staleword' );

		$this->runUpdateJob( $subject );

		$this->assertSame( 'freshword', trim( $this->readIndexEntry( $sid, $pid ) ) );
	}

	private function runUpdateJob( WikiPage $subject ): void {
		/** @var FulltextSearchTableUpdateJob $job */
		$job = ApplicationFactory::getInstance()->newJobFactory()->newFulltextSearchTableUpdateJob(
			$subject->getTitle(),
			[ 'slot:id' => $subject->getHash() ]
		);

		$job->run();
	}

}
