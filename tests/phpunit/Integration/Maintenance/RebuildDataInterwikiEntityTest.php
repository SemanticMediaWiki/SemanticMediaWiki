<?php

namespace SMW\Tests\Integration\Maintenance;

use SMW\DataItems\Blob;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\SQLStore\SQLStore;
use SMW\SQLStore\TableFieldUpdater;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\FulltextRebuildFixtureTrait;
use Wikimedia\Rdbms\DBError;

/**
 * Needs the database, as the rebuild finds interwiki pages in the entity table.
 *
 * @covers \SMW\SQLStore\Rebuilder\Rebuilder
 * @covers \SMW\SQLStore\PropertyTableIdReferenceDisposer
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class RebuildDataInterwikiEntityTest extends SMWIntegrationTestCase {

	use FulltextRebuildFixtureTrait;

	private const PREFIX = 'iw-test';

	public function testRebuildDoesNotGiveExtensionsAnInterwikiPageToUpdate(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Hook' );
		$updatedPages = [];

		$this->setTemporaryHook(
			'SMW::Store::BeforeDataUpdateComplete',
			static function ( $store, SemanticData $semanticData ) use ( &$updatedPages ): void {
				$updatedPages[] = $semanticData->getSubject()->getSerialization();
			},
			false
		);

		$this->rebuild( $interwikiPage );

		$this->assertNotContains( $interwikiPage->getSerialization(), $updatedPages );
	}

	public function testRebuildRemovesAnInterwikiPageNothingRefersTo(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Unreferenced' );

		$this->rebuild( $interwikiPage );

		$this->assertFalse( $this->isStored( $interwikiPage ) );
	}

	public function testRebuildRemovesAnInterwikiPageAfterTheLocalPageOfTheSameName(): void {
		$localPage = new WikiPage( 'Same_name', NS_MAIN );
		$this->storeText( $localPage );
		$interwikiPage = $this->storeInterwikiPageWithData( 'Same_name' );

		$this->rebuild( $localPage, $interwikiPage );

		$this->assertFalse( $this->isStored( $interwikiPage ) );
	}

	public function testRebuildRemovesOnlyTheDataAboutAnInterwikiPageThatIsAValue(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Value' );
		$annotatedPage = new WikiPage( 'Page_with_interwiki_value', NS_MAIN );
		$this->storeLink( $annotatedPage, $interwikiPage );

		$this->rebuild( $interwikiPage );

		$this->assertSame( [], $this->findTexts( $interwikiPage ) );
		$this->assertSame( [ $interwikiPage->getSerialization() ], $this->findLinks( $annotatedPage ) );
	}

	public function testRebuildRemovesTheFullTextEntriesOfAnInterwikiPageThatIsAValue(): void {
		$this->enableFulltextSearch();
		$interwikiPage = $this->storeInterwikiPageWithData( 'Searchable_value' );
		$this->storeLink( new WikiPage( 'Page_with_searchable_value', NS_MAIN ), $interwikiPage );
		[ $subjectId, $propertyId ] = $this->subjectAndPropertyIds( $interwikiPage, $this->newTextProperty() );
		$this->writeIndexEntry( $subjectId, $propertyId, 'Some text' );

		$this->rebuild( $interwikiPage );

		$this->assertFalse( $this->readIndexEntry( $subjectId, $propertyId ) );
	}

	/**
	 * The ElasticStore removes its document of an entity when this hook runs
	 */
	public function testRebuildAnnouncesTheCleanUpOfAnInterwikiPageThatIsAValue(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Announced_value' );
		$this->storeLink( new WikiPage( 'Page_with_announced_value', NS_MAIN ), $interwikiPage );
		$interwikiPageIds = $this->findIds( $interwikiPage );
		$cleanedUpIds = [];

		$this->setTemporaryHook(
			'SMW::SQLStore::EntityReferenceCleanUpComplete',
			static function ( $store, $id ) use ( &$cleanedUpIds ): void {
				$cleanedUpIds[] = $id;
			},
			false
		);

		$this->rebuild( $interwikiPage );

		$this->assertSame( $interwikiPageIds, $cleanedUpIds );
	}

	public function testCleanUpHookDoesNotGiveExtensionsAnInterwikiPage(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Clean_up_hook' );
		$interwikiPrefixes = [];

		$this->setTemporaryHook(
			'SMW::SQLStore::EntityReferenceCleanUpComplete',
			static function ( $store, $id, WikiPage $subject ) use ( &$interwikiPrefixes ): void {
				$interwikiPrefixes[] = $subject->getInterwiki();
			},
			false
		);

		$this->rebuild( $interwikiPage );

		$this->assertSame( [ '' ], $interwikiPrefixes );
	}

	public function testRebuildReportsTheInterwikiPage(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Reported' );
		$id = $this->findIds( $interwikiPage )[0];
		$rebuilder = $this->getStore()->refreshData( $id, 1, false, false );

		$rebuilder->rebuild( $id );

		$this->assertEquals(
			[ [ 's' => new WikiPage( 'Reported', NS_MAIN, self::PREFIX ) ] ],
			$rebuilder->getDispatchedEntities()
		);
	}

	/**
	 * A cached page renders again when an entity its queries list was touched since
	 */
	public function testRebuildTouchesAnInterwikiPageThatIsAValue(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Touched_value' );
		$this->storeLink( new WikiPage( 'Page_with_touched_value', NS_MAIN ), $interwikiPage );
		$id = $this->findIds( $interwikiPage )[0];
		( new TableFieldUpdater( $this->getStore() ) )->updateTouchedField( $id, '20200101000000' );

		$this->rebuild( $interwikiPage );

		$this->assertGreaterThan( '20200101000000', $this->findTouched( $id ) );
	}

	public function testInterwikiPageCanBecomeAValueLaterInTheSameRun(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Later_value' );
		$annotatedPage = new WikiPage( 'Page_annotated_later', NS_MAIN );

		$this->rebuild( $interwikiPage );
		$this->storeLink( $annotatedPage, $interwikiPage );

		$this->assertSame( [ $interwikiPage->getSerialization() ], $this->findLinks( $annotatedPage ) );
	}

	/**
	 * With --ignore-exceptions, the run goes on with the next entity and commits what is not rolled back
	 */
	public function testFailedRemovalKeepsTheDataAboutAnInterwikiPage(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Failed_removal' );

		$this->failToRemove( $interwikiPage, $this->newStoreWithFailingReferenceCheck() );

		$this->assertSame( [ 'Some text' ], $this->findTexts( $interwikiPage ) );
	}

	public function testInterwikiPageKeepsItsPropertiesInTheRunThatFailedToRemoveIt(): void {
		$interwikiPage = $this->storeInterwikiPageWithData( 'Read_after_failed_removal' );
		$store = $this->newStoreWithFailingReferenceCheck();

		$this->failToRemove( $interwikiPage, $store );

		$this->assertEquals( [ $this->newTextProperty() ], $store->getProperties( $interwikiPage ) );
	}

	public function testRebuildKeepsTheRedirectOfTheLocalPageOfTheSameName(): void {
		$redirect = new WikiPage( 'Same_name_as_redirect', NS_MAIN );
		$target = new WikiPage( 'Local_redirect_target', NS_MAIN );
		$interwikiPage = $this->storeInterwikiPageWithData( 'Same_name_as_redirect' );
		$this->storeRedirect( $redirect, $target );

		$this->rebuild( $interwikiPage );

		$this->getStore()->clear();
		$this->assertSame(
			$target->getSerialization(),
			$this->getStore()->getRedirectTarget( $redirect )->getSerialization()
		);
	}

	private function storeInterwikiPageWithData( string $title ): WikiPage {
		$interwikiPage = new WikiPage( $title, NS_MAIN, self::PREFIX );
		$this->storeText( $interwikiPage );

		$this->assertTrue( $this->isStored( $interwikiPage ) );

		return $interwikiPage;
	}

	private function storeText( WikiPage $subject ): void {
		$this->storeValue( $subject, $this->newTextProperty(), new Blob( 'Some text' ) );
	}

	private function storeLink( WikiPage $subject, WikiPage $value ): void {
		$this->storeValue( $subject, $this->newPageProperty(), $value );
	}

	private function storeRedirect( WikiPage $subject, WikiPage $target ): void {
		$this->storeValue( $subject, new Property( '_REDI' ), $target );
	}

	private function storeValue( WikiPage $subject, Property $property, DataItem $value ): void {
		$semanticData = new SemanticData( $subject );
		$semanticData->addPropertyObjectValue( $property, $value );
		$this->getStore()->updateData( $semanticData );
	}

	/**
	 * Rebuilds the IDs from the first to the last of the given entities in one run
	 */
	private function rebuild( WikiPage ...$entities ): void {
		$ids = array_map( fn ( WikiPage $entity ): int => $this->findIds( $entity )[0], $entities );
		$id = min( $ids );

		$rebuilder = $this->getStore()->refreshData( $id, 1, false, false );

		while ( $id > 0 && $id <= max( $ids ) ) {
			$rebuilder->rebuild( $id );
		}
	}

	private function failToRemove( WikiPage $entity, SQLStore $store ): void {
		$id = $this->findIds( $entity )[0];
		$rebuilder = $store->refreshData( $id, 1, false, false );

		try {
			$rebuilder->rebuild( $id );
		} catch ( DBError ) {
			return;
		}

		$this->fail( 'The rebuild did not report the database error' );
	}

	private function newStoreWithFailingReferenceCheck(): SQLStore {
		$store = $this->getMockBuilder( SQLStore::class )
			->onlyMethods( [ 'getPropertyTableIdReferenceFinder' ] )
			->getMock();
		$store->method( 'getPropertyTableIdReferenceFinder' )->willThrowException(
			new DBError( null, 'Deadlock found when trying to get lock' )
		);

		return $store;
	}

	private function findTouched( int $id ): string {
		$touched = $this->getStore()->getConnection( 'mw.db' )->newSelectQueryBuilder()
			->select( 'smw_touched' )
			->from( SQLStore::ID_TABLE )
			->where( [ 'smw_id' => $id ] )
			->caller( __METHOD__ )
			->fetchField();

		return wfTimestamp( TS_MW, $touched );
	}

	private function isStored( WikiPage $entity ): bool {
		return $this->findIds( $entity ) !== [];
	}

	/**
	 * @return int[]
	 */
	private function findIds( WikiPage $entity ): array {
		return $this->getStore()->getObjectIds()->findIdsByTitle(
			$entity->getDBkey(),
			$entity->getNamespace(),
			$entity->getInterwiki()
		);
	}

	/**
	 * @return string[]
	 */
	private function findTexts( WikiPage $subject ): array {
		return $this->findValues( $subject, $this->newTextProperty() );
	}

	/**
	 * @return string[]
	 */
	private function findLinks( WikiPage $subject ): array {
		return $this->findValues( $subject, $this->newPageProperty() );
	}

	/**
	 * @return string[]
	 */
	private function findValues( WikiPage $subject, Property $property ): array {
		$this->getStore()->clear();

		return array_values( array_map(
			static fn ( $value ): string => $value->getSerialization(),
			$this->getStore()->getPropertyValues( $subject, $property )
		) );
	}

	private function newTextProperty(): Property {
		return new Property( '_ERRT' );
	}

	private function newPageProperty(): Property {
		return new Property( 'Has_interwiki_rebuild_link' );
	}

}
