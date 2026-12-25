<?php

namespace SMW\Tests\Integration\SQLStore\EntityStore;

use SMW\SQLStore\SQLStore;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database: what a rolled-back write leaves behind is the behaviour under test.
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @covers \SMW\SQLStore\EntityStore\EntityIdManager
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class RolledBackFieldMapsIntegrationTest extends SMWIntegrationTestCase {

	public function testSequenceMapAfterTheCachesAreResetForARollbackIsTheCommittedOne() {
		$entityIdManager = $this->getStore()->getObjectIds();
		$id = $this->storeSequenceMap( 'Rolled_back_sequence_map', [ 'committed' ] );

		$this->rollBack( static fn () => $entityIdManager->updateFieldMaps( $id, [ 'rolled back' ], [] ) );
		$entityIdManager->initCache();

		$this->assertSame( [ 'committed' ], $entityIdManager->getSequenceMap( $id ) );
	}

	public function testSequenceMapWrittenAfterTheCachesAreResetIsTheOneRead() {
		$entityIdManager = $this->getStore()->getObjectIds();
		$id = $this->storeSequenceMap( 'Sequence_map_after_reset', [ 'first' ] );
		$entityIdManager->initCache();
		$entityIdManager->getSequenceMap( $id );

		$entityIdManager->updateFieldMaps( $id, [ 'second' ], [] );

		$this->assertSame( [ 'second' ], $entityIdManager->getSequenceMap( $id ) );
	}

	private function storeSequenceMap( string $title, array $sequenceMap ): int {
		$entityIdManager = $this->getStore()->getObjectIds();
		$id = $entityIdManager->makeSMWPageID( $title, NS_MAIN, '', '' );
		$entityIdManager->updateFieldMaps( $id, $sequenceMap, [] );

		return $id;
	}

	private function rollBack( callable $write ): void {
		$connection = $this->getStore()->getConnection( 'mw.db' );
		$connection->beginSectionTransaction( SQLStore::UPDATE_TRANSACTION );
		$write();
		$connection->cancelSectionTransaction( SQLStore::UPDATE_TRANSACTION );
	}

}
