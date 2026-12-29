<?php

namespace SMW\Tests\Integration\Maintenance;

use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;
use SMW\Maintenance\RebuildData;
use SMW\RequestOptions;
use SMW\Services\ServicesFactory;
use SMW\SQLStore\SQLStore;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\UtilityFactory;

/**
 * Needs the database, as the clean-ups decide what to remove by reading the property and query links tables.
 *
 * @covers \SMW\SQLStore\PropertyTableIdReferenceFinder
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class QueryDependencySurvivesCleanUpTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgEnabledQueryDependencyLinksStore', true );
	}

	public function testRebuildKeepsAnEntityOnlyAQueryDependsOn(): void {
		$category = $this->createQueryForEmptyCategory( 'Rebuild' );

		$this->rebuildEntity( $category );

		$this->assertSame(
			[ 'Shelf Rebuild' ],
			$this->findPagesWithQueriesDependingOn( $category )
		);
	}

	public function testDuplicateRemovalKeepsTheCopyAQueryDependsOn(): void {
		$category = $this->createQueryForDuplicatedCategory( 'Duplicate kept' );

		$this->disposeOfDuplicateEntities();

		$this->assertSame(
			[ 'Shelf Duplicate kept' ],
			$this->findPagesWithQueriesDependingOn( $category )
		);
	}

	public function testDuplicateRemovalRemovesTheCopiesNothingReferences(): void {
		$category = $this->createQueryForDuplicatedCategory( 'Duplicate removed' );

		$this->disposeOfDuplicateEntities();

		$this->assertCount(
			1,
			$this->getStore()->getObjectIds()->findIdsByTitle( $category->getDBkey(), $category->getNamespace(), '' )
		);
	}

	/**
	 * @return WikiPage A category with no page and no members, so that only the query refers to it
	 */
	private function createQueryForEmptyCategory( string $name ): WikiPage {
		$category = "Unwritten books $name";

		// Query links are only stored for a page that exists when its query runs
		UtilityFactory::getInstance()->newPageCreator()
			->createPage( Title::newFromText( "Shelf $name" ) )
			->doEdit( "{{#ask: [[Category:$category]] }}" );

		return WikiPage::newFromTitle( Title::newFromText( $category, NS_CATEGORY ) );
	}

	/**
	 * @return WikiPage A category with three copies in the entity table, of which the query depends on the second
	 */
	private function createQueryForDuplicatedCategory( string $name ): WikiPage {
		$category = $this->createQueryForEmptyCategory( $name );
		$queriedId = $this->getStore()->getObjectIds()->getId( $category );

		$secondCopyId = $this->insertCopyOf( $queriedId );
		$this->insertCopyOf( $queriedId );

		$this->getStore()->getConnection( 'mw.db' )->newUpdateQueryBuilder()
			->update( SQLStore::QUERY_LINKS_TABLE )
			->set( [ 'o_id' => $secondCopyId ] )
			->where( [ 'o_id' => $queriedId ] )
			->caller( __METHOD__ )
			->execute();

		return $category;
	}

	/**
	 * @return int The ID of the copy
	 */
	private function insertCopyOf( int $id ): int {
		$connection = $this->getStore()->getConnection( 'mw.db' );

		$row = $connection->newSelectQueryBuilder()
			->select( [ 'smw_namespace', 'smw_title', 'smw_iw', 'smw_subobject', 'smw_sortkey', 'smw_sort', 'smw_hash' ] )
			->from( SQLStore::ID_TABLE )
			->where( [ 'smw_id' => $id ] )
			->caller( __METHOD__ )
			->fetchRow();

		$connection->newInsertQueryBuilder()
			->insertInto( SQLStore::ID_TABLE )
			->row( (array)$row )
			->caller( __METHOD__ )
			->execute();

		return $connection->insertId();
	}

	private function rebuildEntity( WikiPage $entity ): void {
		$id = $this->getStore()->getObjectIds()->getId( $entity );

		$runner = UtilityFactory::getInstance()->newRunnerFactory()->newMaintenanceRunner(
			RebuildData::class
		);
		$runner->setOptions( [ 's' => $id, 'e' => $id, 'skip-properties' => true, 'skip-dispose' => true ] );
		$runner->setQuiet();
		$runner->run();
	}

	/**
	 * Disposes of the duplicates in the entity table only, so that duplicates elsewhere cannot affect the test
	 */
	private function disposeOfDuplicateEntities(): void {
		$disposer = ServicesFactory::getInstance()->newMaintenanceFactory()->newDuplicateEntitiesDisposer(
			$this->getStore()
		);

		$disposer->verifyAndDispose( [
			SQLStore::ID_TABLE => $disposer->findDuplicates()[SQLStore::ID_TABLE]
		] );
	}

	/**
	 * @return string[]
	 */
	private function findPagesWithQueriesDependingOn( WikiPage $entity ): array {
		// The clean-ups delete IDs that the store may still hold in its cache
		$this->getStore()->clear();

		$requestOptions = new RequestOptions();
		$requestOptions->setLimit( 10 );

		$queries = ServicesFactory::getInstance()->getQueryDependencyLinksStoreFactory()
			->newQueryDependencyLinksStore( $this->getStore() )
			->findDependencyTargetLinksForSubject( $entity, $requestOptions );

		$pages = [];

		foreach ( $queries as $query ) {
			$pages[] = $query->getTitle()->getPrefixedText();
		}

		return $pages;
	}

}
