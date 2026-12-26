<?php

namespace SMW\Tests\Integration\SQLStore\QueryEngine\Fulltext;

use SMW\DataItems\Uri;
use SMW\SQLStore\QueryEngine\Fulltext\SearchTableRebuilder;
use SMW\SQLStore\QueryEngine\FulltextSearchTableFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\FulltextRebuildFixtureTrait;

/**
 * Runs chunked rebuilds against the database, because the chunk bounds are
 * applied in SQL to the property tables and to the index table.
 *
 * @covers \SMW\SQLStore\QueryEngine\Fulltext\SearchTableRebuilder
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class SearchTableRebuilderTest extends SMWIntegrationTestCase {

	use FulltextRebuildFixtureTrait;

	protected function setUp(): void {
		parent::setUp();

		$this->enableFulltextSearch();
	}

	public function testChunkedRebuildIndexesEveryValueOfAMultiValuedProperty() {
		[ $sid, $pid ] = $this->storeTexts( 'ChunkedRebuildMultiValue', 'Has chunked text', [ 'alphaword', 'bravoword', 'charlieword' ] );
		$this->flushIndex();

		$this->newSearchTableRebuilder()->rebuildChunk( $sid, 1 );

		$indexEntry = $this->readIndexEntry( $sid, $pid );
		$this->assertStringContainsString( 'alphaword', $indexEntry );
		$this->assertStringContainsString( 'bravoword', $indexEntry );
		$this->assertStringContainsString( 'charlieword', $indexEntry );
	}

	public function testChunkedRebuildIndexesUrlValues() {
		[ $sid, $pid ] = $this->storeUrl( 'ChunkedRebuildUrl', 'Has chunked url', new Uri( 'http', '//example.org/echopath', '', '' ) );
		$this->flushIndex();

		$this->newSearchTableRebuilder()->rebuildChunk( $sid, 1 );

		$this->assertStringContainsString( 'echopath', $this->readIndexEntry( $sid, $pid ) );
	}

	public function testChunkedRebuildIndexesValuesOfFixedPropertyTables() {
		[ $sid, $pid ] = $this->storeDisplayTitle( 'ChunkedRebuildFixed', 'deltaword' );
		$this->flushIndex();

		$this->newSearchTableRebuilder()->rebuildChunk( $sid, 1 );

		$this->assertStringContainsString( 'deltaword', $this->readIndexEntry( $sid, $pid ) );
	}

	public function testChunkedRebuildContinuesUpToTheLastSubject() {
		[ $firstSid, $pid ] = $this->storeTexts( 'ChunkedRebuildFirst', 'Has chunked text', [ 'alphaword' ] );
		[ $lastSid ] = $this->storeTexts( 'ChunkedRebuildLast', 'Has chunked text', [ 'bravoword' ] );
		$this->flushIndex();
		$this->assertSame( $lastSid, $this->maxSubjectId(), 'Precondition: the last subject ends the rebuild' );

		$this->newSearchTableRebuilder()->rebuildInChunks( $firstSid, 1 );

		$this->assertStringContainsString( 'alphaword', $this->readIndexEntry( $firstSid, $pid ) );
		$this->assertStringContainsString( 'bravoword', $this->readIndexEntry( $lastSid, $pid ) );
	}

	public function testChunkedRebuildRemovesEntriesOfPropertiesTheSubjectNoLongerHas() {
		[ $sid, $pid ] = $this->storeTexts( 'ChunkedRebuildStale', 'Has chunked text', [ 'alphaword' ] );
		$this->writeIndexEntry( $sid, $pid + 100000, 'staleword' );

		$this->newSearchTableRebuilder()->rebuildInChunks( $sid, 1 );

		$this->assertFalse( $this->readIndexEntry( $sid, $pid + 100000 ) );
	}

	public function testChunkedRebuildRemovesEntriesBeyondTheLastSubject() {
		[ , $pid ] = $this->storeTexts( 'ChunkedRebuildStale', 'Has chunked text', [ 'alphaword' ] );
		$staleSid = $this->maxSubjectId() + 1000;
		$this->writeIndexEntry( $staleSid, $pid, 'staleword' );

		$this->newSearchTableRebuilder()->rebuildInChunks( 0, 500 );

		$this->assertFalse( $this->readIndexEntry( $staleSid, $pid ) );
	}

	public function testSubjectRebuildIndexesTheStoredValuesOfEachSubject() {
		[ $firstSid, $pid ] = $this->storeTexts( 'SubjectRebuildFirst', 'Has rebuilt text', [ 'alphaword' ] );
		[ $lastSid ] = $this->storeTexts( 'SubjectRebuildLast', 'Has rebuilt text', [ 'bravoword' ] );
		$this->flushIndex();

		$this->newSearchTableRebuilder()->rebuildSubjects( [ $firstSid, $lastSid ] );

		$this->assertStringContainsString( 'alphaword', $this->readIndexEntry( $firstSid, $pid ) );
		$this->assertStringContainsString( 'bravoword', $this->readIndexEntry( $lastSid, $pid ) );
	}

	public function testSubjectRebuildLeavesTheEntriesOfOtherSubjectsAlone() {
		[ $beforeSid, $pid ] = $this->storeTexts( 'SubjectRebuildBefore', 'Has rebuilt text', [ 'alphaword' ] );
		[ $otherSid ] = $this->storeTexts( 'SubjectRebuildBetween', 'Has rebuilt text', [ 'bravoword' ] );
		[ $afterSid ] = $this->storeTexts( 'SubjectRebuildAfter', 'Has rebuilt text', [ 'charlieword' ] );
		$this->writeIndexEntry( $otherSid, $pid, 'staleword' );

		$this->newSearchTableRebuilder()->rebuildSubjects( [ $beforeSid, $afterSid ] );

		$this->assertSame( 'staleword', trim( $this->readIndexEntry( $otherSid, $pid ) ) );
	}

	public function testSubjectRebuildRemovesEntriesOfPropertiesTheSubjectNoLongerHas() {
		[ $sid, $pid ] = $this->storeTexts( 'SubjectRebuildStale', 'Has rebuilt text', [ 'alphaword' ] );
		$this->writeIndexEntry( $sid, $pid + 100000, 'staleword' );

		$this->newSearchTableRebuilder()->rebuildSubjects( [ $sid ] );

		$this->assertFalse( $this->readIndexEntry( $sid, $pid + 100000 ) );
	}

	public function testSubjectRebuildIndexesAPageValueByTheSortKeyOfItsTarget() {
		$this->enableIndexingOfPageValues();
		$this->storeSortKey( 'SubjectRebuildTarget', 'sortkeyword' );
		[ $sid, $pid ] = $this->storePageValue( 'SubjectRebuildPageValue', 'Has rebuilt page', 'SubjectRebuildTarget' );
		$this->flushIndex();

		$this->newSearchTableRebuilder()->rebuildSubjects( [ $sid ] );

		$this->assertStringContainsString( 'sortkeyword', $this->readIndexEntry( $sid, $pid ) );
	}

	public function testTableRebuildIndexesAPageValueByTheSortKeyOfItsTarget() {
		$this->enableIndexingOfPageValues();
		$this->storeSortKey( 'TableRebuildTarget', 'sortkeyword' );
		[ $sid, $pid ] = $this->storePageValue( 'TableRebuildPageValue', 'Has rebuilt page', 'TableRebuildTarget' );
		$this->flushIndex();

		$this->newSearchTableRebuilder()->rebuildByTable( 'smw_di_wikipage' );

		$this->assertStringContainsString( 'sortkeyword', $this->readIndexEntry( $sid, $pid ) );
	}

	private function enableIndexingOfPageValues(): void {
		$this->testEnvironment->addConfiguration( 'smwgFulltextSearchIndexableDataTypes', [ 'blob', 'uri', 'wikipage' ] );
	}

	private function newSearchTableRebuilder(): SearchTableRebuilder {
		return ( new FulltextSearchTableFactory() )->newSearchTableRebuilder( $this->getStore() );
	}

}
