<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use SMW\DataItems\Blob;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataModel\Subobject;
use SMW\Services\ServicesFactory as ApplicationFactory;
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

	public function testJobIndexesStoredTextWhenTheCacheIsEmpty() {
		$subject = WikiPage::newFromText( 'UpdateJobEmptyCache' );

		[ $sid, $pid ] = $this->storeTexts( 'UpdateJobEmptyCache', 'Has fresh text', [ 'freshword' ] );

		// As for a job runner that cannot read the cache of the web server
		$this->testEnvironment->addConfiguration( 'smwgMainCacheType', CACHE_NONE );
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

	/**
	 * @dataProvider pageProvider
	 */
	public function testJobUpdatesThePageWhetherStoredUnderItsTitleOrAPropertyKey( WikiPage $subject ) {
		$property = $this->storeTypedProperty( 'Has fresh text', '_txt' );

		$semanticData = new SemanticData( $subject );
		$semanticData->addPropertyObjectValue( $property, new Blob( 'freshword' ) );
		$this->getStore()->updateData( $semanticData );

		[ $sid, $pid ] = $this->subjectAndPropertyIds( $subject, $property );
		$this->writeIndexEntry( $sid, $pid, 'staleword' );

		$this->runUpdateJob( $subject );

		$this->assertSame( 'freshword', trim( $this->readIndexEntry( $sid, $pid ) ) );
	}

	public static function pageProvider(): iterable {
		yield 'predefined property' => [ WikiPage::newFromText( 'Modification date', SMW_NS_PROPERTY ) ];
		yield 'page named like a predefined property' => [ WikiPage::newFromText( 'Modification date' ) ];
	}

	private function runUpdateJob( WikiPage $subject ): void {
		ApplicationFactory::getInstance()->newJobFactory()->newFulltextSearchTableUpdateJob(
			$subject->getTitle(),
			[ 'slot:id' => $subject->getHash() ]
		)->run();
	}

}
