<?php

namespace SMW\Tests\Integration\Maintenance;

use SMW\DataItems\Blob;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Maintenance\DisposeOutdatedEntities;
use SMW\SQLStore\SQLStore;
use SMW\StoreFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\FulltextRebuildFixtureTrait;

/**
 * Needs the database, as the script compares the entity table with the property tables.
 *
 * @covers \SMW\Maintenance\DisposeOutdatedEntities
 * @covers \SMW\SQLStore\PropertyTableIdReferenceDisposer
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class DisposeOutdatedEntitiesTest extends SMWIntegrationTestCase {

	use FulltextRebuildFixtureTrait;

	private $runnerFactory;
	private $spyMessageReporter;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgImportReqVersion', 1 );
		$this->testEnvironment->addConfiguration( 'smwgEnabledFulltextSearch', false );

		$this->runnerFactory  = $this->testEnvironment::getUtilityFactory()->newRunnerFactory();
		$this->spyMessageReporter = $this->testEnvironment::getUtilityFactory()->newSpyMessageReporter();
	}

	protected function tearDown(): void {
		parent::tearDown();
	}

	public function testRun() {
		$this->assertTrue( $this->disposeOutdatedEntities() );

		$this->assertStringContainsString(
			'Removing outdated and invalid entities',
			$this->spyMessageReporter->getMessagesAsString()
		);

		$this->assertStringContainsString(
			'Removing query links',
			$this->spyMessageReporter->getMessagesAsString()
		);
	}

	public function testRemovesThePropertyRowsOfASubjectWithoutAnEntity(): void {
		$id = $this->storePageWithText( 'Page_without_entity' );
		$this->deleteEntity( $id );

		$this->disposeOutdatedEntities();

		$this->assertSame( 0, $this->countTextRows( $id ) );
	}

	public function testKeepsThePropertyRowsOfASubjectWithAnEntity(): void {
		$id = $this->storePageWithText( 'Page_with_entity' );

		$this->disposeOutdatedEntities();

		$this->assertSame( 1, $this->countTextRows( $id ) );
	}

	public function testRemovesTheRowsOfMoreSubjectsThanOneBatchHolds(): void {
		$ids = range( 900001, 900201 );
		$this->insertTextRows( $ids );

		$this->disposeOutdatedEntities();

		$this->assertSame( 0, $this->countTextRows( $ids ) );
		$this->assertStringContainsString( '201 (removed)', $this->spyMessageReporter->getMessagesAsString() );
	}

	public function testKeepsTheRowsOfAPredefinedPropertyWithoutAnEntity(): void {
		$id = SQLStore::FIXED_PROPERTY_ID_UPPERBOUND - 1;
		$this->insertTextRows( [ $id ] );

		$this->disposeOutdatedEntities();

		$this->assertSame( 1, $this->countTextRows( $id ) );
	}

	public function testKeepsARowWhoseValueHasNoEntity(): void {
		$property = new Property( 'Has_disposed_link' );
		$value = new WikiPage( 'Value_without_entity', NS_MAIN );
		$this->storeValues( 'Page linking to it', $property, [ $value ] );
		$valueId = $this->getStore()->getObjectIds()->getId( $value );
		$this->deleteEntity( $valueId );

		$this->disposeOutdatedEntities();

		$this->assertSame( 1, $this->countRows( $property, 'o_id', $valueId ) );
	}

	public function testRemovesTheFullTextEntriesOfASubjectWithoutAnEntity(): void {
		$this->enableFulltextSearch();
		StoreFactory::clear();
		[ $subjectId, $propertyId ] = $this->storeValues( 'Searchable page', $this->newTextProperty(), [ new Blob( 'Some text' ) ] );
		$this->writeIndexEntry( $subjectId, $propertyId, 'Some text' );
		$this->deleteEntity( $subjectId );

		$this->disposeOutdatedEntities();

		$this->assertFalse( $this->readIndexEntry( $subjectId, $propertyId ) );
	}

	private function disposeOutdatedEntities(): bool {
		$maintenanceRunner = $this->runnerFactory->newMaintenanceRunner( DisposeOutdatedEntities::class );
		$maintenanceRunner->setMessageReporter( $this->spyMessageReporter );

		return $maintenanceRunner->run();
	}

	private function storePageWithText( string $title ): int {
		return $this->storeValues( $title, $this->newTextProperty(), [ new Blob( 'Some text' ) ] )[0];
	}

	/**
	 * @param int[] $subjectIds
	 */
	private function insertTextRows( array $subjectIds ): void {
		$propertyId = $this->getStore()->getObjectIds()->getSMWPropertyID( $this->newTextProperty() );

		$this->getDb()->newInsertQueryBuilder()
			->insertInto( $this->getStore()->findPropertyTableID( $this->newTextProperty() ) )
			->rows( array_map( static fn ( int $id ): array => [ 's_id' => $id, 'p_id' => $propertyId ], $subjectIds ) )
			->caller( __METHOD__ )
			->execute();
	}

	private function deleteEntity( int $id ): void {
		$this->getDb()->newDeleteQueryBuilder()
			->deleteFrom( SQLStore::ID_TABLE )
			->where( [ 'smw_id' => $id ] )
			->caller( __METHOD__ )
			->execute();
	}

	/**
	 * @param int|int[] $subjectIds
	 */
	private function countTextRows( int|array $subjectIds ): int {
		return $this->countRows( $this->newTextProperty(), 's_id', $subjectIds );
	}

	/**
	 * @param Property $property
	 * @param string $field
	 * @param int|int[] $ids
	 */
	private function countRows( Property $property, string $field, int|array $ids ): int {
		return $this->getDb()->newSelectQueryBuilder()
			->select( $field )
			->from( $this->getStore()->findPropertyTableID( $property ) )
			->where( [ $field => $ids ] )
			->caller( __METHOD__ )
			->fetchRowCount();
	}

	private function newTextProperty(): Property {
		return new Property( '_ERRT' );
	}

}
