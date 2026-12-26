<?php

namespace SMW\Tests\Utils;

use SMW\DataItems\Blob;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\Uri;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataValues\TypesValue;
use SMW\SQLStore\QueryEngine\Fulltext\SearchTableUpdater;
use SMW\SQLStore\QueryEngine\FulltextSearchTableFactory;
use SMW\SQLStore\SQLStore;

/**
 * Stores property values and reads the full-text index and the queued rebuild
 * chunks, for tests that run against the store of an `SMWIntegrationTestCase`.
 *
 * @license GPL-2.0-or-later
 */
trait FulltextRebuildFixtureTrait {

	/**
	 * Earlier tests in the suite can switch full-text search off or drop its table,
	 * which the store setup run once per test class then does not recreate.
	 */
	private function enableFulltextSearch(): void {
		$this->testEnvironment->addConfiguration( 'smwgEnabledFulltextSearch', true );

		if ( !$this->getStore()->getConnection( 'mw.db' )->tableExists( SQLStore::FT_SEARCH_TABLE, __METHOD__ ) ) {
			$this->getStore()->setup( false );
		}
	}

	/**
	 * @param string $page
	 * @param string $propertyLabel
	 * @param string[] $texts
	 *
	 * @return int[] The subject ID and the property ID
	 */
	private function storeTexts( string $page, string $propertyLabel, array $texts ): array {
		return $this->storeValues(
			$page,
			$this->storeTypedProperty( $propertyLabel, '_txt' ),
			array_map( static fn ( string $text ) => new Blob( $text ), $texts )
		);
	}

	/**
	 * @return int[] The subject ID and the property ID
	 */
	private function storeUrl( string $page, string $propertyLabel, Uri $url ): array {
		return $this->storeValues( $page, $this->storeTypedProperty( $propertyLabel, '_uri' ), [ $url ] );
	}

	/**
	 * @return int[] The subject ID and the property ID
	 */
	private function storePageValue( string $page, string $propertyLabel, string $targetPage ): array {
		return $this->storeValues(
			$page,
			$this->storeTypedProperty( $propertyLabel, '_wpg' ),
			[ WikiPage::newFromText( $targetPage ) ]
		);
	}

	private function storeSortKey( string $page, string $sortKey ): void {
		$this->storeValues( $page, new Property( '_SKEY' ), [ new Blob( $sortKey ) ] );
	}

	/**
	 * @param string $page
	 * @param Property $property
	 * @param DataItem[] $dataItems
	 *
	 * @return int[] The subject ID and the property ID
	 */
	private function storeValues( string $page, Property $property, array $dataItems ): array {
		$subject = WikiPage::newFromText( $page );
		$semanticData = new SemanticData( $subject );

		foreach ( $dataItems as $dataItem ) {
			$semanticData->addPropertyObjectValue( $property, $dataItem );
		}

		$this->getStore()->updateData( $semanticData );

		return $this->subjectAndPropertyIds( $subject, $property );
	}

	/**
	 * Display titles are stored in a fixed-property table, which has no `p_id` column.
	 *
	 * @return int[] The subject ID and the property ID
	 */
	private function storeDisplayTitle( string $page, string $text ): array {
		return $this->storeValues( $page, new Property( '_DTITLE' ), [ new Blob( $text ) ] );
	}

	/**
	 * @return int[]
	 */
	private function subjectAndPropertyIds( WikiPage $subject, Property $property ): array {
		return [
			$this->getStore()->getObjectIds()->getId( $subject ),
			$this->getStore()->getObjectIds()->getSMWPropertyID( $property )
		];
	}

	/**
	 * Without a stored type the index treats the property as exempted.
	 */
	private function storeTypedProperty( string $label, string $typeId ): Property {
		$property = Property::newFromUserLabel( $label )->setPropertyValueType( $typeId );

		$semanticData = new SemanticData( $property->getDiWikiPage() );
		$semanticData->addPropertyObjectValue(
			new Property( '_TYPE' ),
			TypesValue::newFromTypeId( $typeId )->getDataItem()
		);

		$this->getStore()->updateData( $semanticData );

		return $property;
	}

	private function writeIndexEntry( int $sid, int $pid, string $text ): void {
		$searchTableUpdater = $this->newSearchTableUpdater();
		$searchTableUpdater->insert( $sid, $pid );
		$searchTableUpdater->update( $sid, $pid, $text );
	}

	private function readIndexEntry( int $sid, int $pid ): false|string {
		return $this->newSearchTableUpdater()->read( $sid, $pid );
	}

	private function readIndexSortKey( int $sid, int $pid ): false|string {
		return $this->getStore()->getConnection( 'mw.db' )->newSelectQueryBuilder()
			->select( 'o_sort' )
			->from( SQLStore::FT_SEARCH_TABLE )
			->where( [ 's_id' => $sid, 'p_id' => $pid ] )
			->caller( __METHOD__ )
			->fetchField();
	}

	private function flushIndex(): void {
		$this->newSearchTableUpdater()->flushTable();
	}

	private function maxSubjectId(): int {
		return (int)$this->getStore()->getConnection( 'mw.db' )->newSelectQueryBuilder()
			->select( 'MAX(smw_id)' )
			->from( SQLStore::ID_TABLE )
			->caller( __METHOD__ )
			->fetchField();
	}

	private function clearQueuedChunks(): void {
		$this->getServiceContainer()->getJobQueueGroup()->get( 'smw.fulltextSearchTableRebuild' )->delete();
	}

	/**
	 * @return array[] The `s` and `n` parameters of each queued rebuild job
	 */
	private function queuedChunks(): array {
		$jobQueue = $this->getServiceContainer()->getJobQueueGroup()->get( 'smw.fulltextSearchTableRebuild' );
		$chunks = [];

		foreach ( $jobQueue->getAllQueuedJobs() as $job ) {
			$chunks[] = [ 's' => $job->getParams()['s'], 'n' => $job->getParams()['n'] ];
		}

		return $chunks;
	}

	private function newSearchTableUpdater(): SearchTableUpdater {
		return ( new FulltextSearchTableFactory() )->newSearchTableUpdater( $this->getStore() );
	}

}
