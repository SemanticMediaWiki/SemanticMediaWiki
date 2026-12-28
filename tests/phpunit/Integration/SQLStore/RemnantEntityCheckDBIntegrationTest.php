<?php

namespace SMW\Tests\Integration\SQLStore;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database: remnant rows are rows in a property table that the subject's table
 * hashes do not list.
 *
 * @covers \SMW\SQLStore\PropertyTableRowDiffer
 * @covers \SMW\SQLStore\SQLStoreUpdater
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class RemnantEntityCheckDBIntegrationTest extends SMWIntegrationTestCase {

	private const PROPERTY = 'Has_remnant_check_value';

	public function testUpdateThatChecksForRemnantEntitiesRemovesTheirRowsFromEveryTable(): void {
		$subject = $this->newSubjectWithRemnantRow( __METHOD__ );
		$this->addRemnantCategoryRow( $subject );

		$this->getStore()->updateData( $this->newDataCheckingForRemnantEntities( $subject ) );

		$this->assertSame( 0, $this->countRemnantRows( $subject ) );
	}

	public function testRemnantEntityCheckEndsWithTheUpdateThatAskedForIt(): void {
		$this->getStore()->updateData( $this->newDataCheckingForRemnantEntities( $this->newSubjectWithRemnantRow( __METHOD__ . '-checked' ) ) );
		$subject = $this->newSubjectWithRemnantRow( __METHOD__ . '-unchecked' );

		$this->getStore()->updateData( new SemanticData( $subject ) );

		$this->assertSame( 1, $this->countRemnantRows( $subject ) );
	}

	private function newSubjectWithRemnantRow( string $name ): WikiPage {
		$subject = new WikiPage( str_replace( [ '\\', ':' ], '-', $name ), NS_MAIN );
		$this->getStore()->updateData( new SemanticData( $subject ) );

		$this->getDb()->newInsertQueryBuilder()
			->insertInto( $this->remnantTable() )
			->row( [
				's_id' => $this->idOf( $subject ),
				'p_id' => $this->getStore()->getObjectIds()->makeSMWPropertyID( new Property( self::PROPERTY ) ),
				'o_id' => $this->idOf( $subject )
			] )
			->caller( __METHOD__ )
			->execute();

		return $subject;
	}

	private function addRemnantCategoryRow( WikiPage $subject ): void {
		$this->getDb()->newInsertQueryBuilder()
			->insertInto( $this->categoryTable() )
			->row( [
				's_id' => $this->idOf( $subject ),
				'o_id' => $this->idOf( $subject )
			] )
			->caller( __METHOD__ )
			->execute();
	}

	private function newDataCheckingForRemnantEntities( WikiPage $subject ): SemanticData {
		$semanticData = new SemanticData( $subject );
		$semanticData->setOption( SemanticData::OPT_CHECK_REMNANT_ENTITIES, true );

		return $semanticData;
	}

	private function countRemnantRows( WikiPage $subject ): int {
		return $this->countRowsIn( $this->remnantTable(), $subject ) + $this->countRowsIn( $this->categoryTable(), $subject );
	}

	private function countRowsIn( string $table, WikiPage $subject ): int {
		return $this->getDb()->newSelectQueryBuilder()
			->select( 's_id' )
			->from( $table )
			->where( [ 's_id' => $this->idOf( $subject ) ] )
			->caller( __METHOD__ )
			->fetchRowCount();
	}

	private function remnantTable(): string {
		return $this->getStore()->findPropertyTableID( new Property( self::PROPERTY ) );
	}

	private function categoryTable(): string {
		return $this->getStore()->findPropertyTableID( new Property( '_INST' ) );
	}

	private function idOf( WikiPage $subject ): int {
		return $this->getStore()->getObjectIds()->getSMWPageID(
			$subject->getDBkey(),
			$subject->getNamespace(),
			$subject->getInterwiki(),
			$subject->getSubobjectName()
		);
	}

}
