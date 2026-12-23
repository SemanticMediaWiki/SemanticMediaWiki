<?php

namespace SMW\Tests\Integration\SQLStore\EntityStore;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database: the references are the rows the store writes for a page
 * that uses the moved entity.
 *
 * @covers \SMW\SQLStore\EntityStore\IdChanger
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class IdChangerMoveDBIntegrationTest extends SMWIntegrationTestCase {

	public function testMoveUpdatesReferencesToEntityUsedOnlyAsValue(): void {
		$page = new WikiPage( 'IdChanger_move_value_user', NS_MAIN );
		$value = new WikiPage( 'IdChanger_move_value', NS_MAIN );

		$this->storeValue( $page, new Property( 'IdChanger_move_value_property' ), $value );

		$newId = $this->move( $value );

		$this->assertSame(
			[ $newId ],
			$this->columnValues( 'smw_di_wikipage', 'o_id', $page )
		);
	}

	public function testMoveUpdatesReferencesToCategoryWithMembersOnly(): void {
		$page = new WikiPage( 'IdChanger_move_member', NS_MAIN );
		$category = new WikiPage( 'IdChanger_move_category', NS_CATEGORY );

		$this->storeValue( $page, new Property( '_INST' ), $category );

		$newId = $this->move( $category );

		$this->assertSame(
			[ $newId ],
			$this->columnValues( 'smw_fpt_inst', 'o_id', $page )
		);
	}

	public function testMoveUpdatesReferencesToEntityUsedOnlyAsProperty(): void {
		$page = new WikiPage( 'IdChanger_move_property_user', NS_MAIN );
		$property = new Property( 'IdChanger_move_property' );

		$this->storeValue( $page, $property, new WikiPage( 'IdChanger_move_property_value', NS_MAIN ) );

		$newId = $this->move( $property->getCanonicalDiWikiPage() );

		$this->assertSame(
			[ $newId ],
			$this->columnValues( 'smw_di_wikipage', 'p_id', $page )
		);
	}

	private function storeValue( WikiPage $page, Property $property, WikiPage $value ): void {
		$semanticData = new SemanticData( $page );
		$semanticData->addPropertyObjectValue( $property, $value );

		$this->getStore()->updateData( $semanticData );
	}

	private function move( WikiPage $entity ): int {
		$oldId = $this->idOf( $entity );

		$this->getStore()->getObjectIds()->moveSMWPageID( $oldId );

		$newId = $this->idOf( $entity );
		$this->assertNotSame( $oldId, $newId );

		return $newId;
	}

	private function idOf( WikiPage $page ): int {
		return $this->getStore()->getObjectIds()->getId( $page );
	}

	private function columnValues( string $table, string $column, WikiPage $subject ): array {
		// Read from the primary: the store writes there
		$values = $this->getStore()->getConnection( 'mw.db' )->newPrimarySelectQueryBuilder()
			->select( $column )
			->from( $table )
			->where( [ 's_id' => $this->idOf( $subject ) ] )
			->caller( __METHOD__ )
			->fetchFieldValues();

		return array_map( 'intval', $values );
	}

}
