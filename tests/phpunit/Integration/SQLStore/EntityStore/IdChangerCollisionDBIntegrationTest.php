<?php

namespace SMW\Tests\Integration\SQLStore\EntityStore;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\SQLStore\EntityStore\IdChanger;
use SMW\SQLStore\TableFieldUpdater;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Rdbms\IDatabase;

/**
 * Needs the database: the behaviour is how a unique key reacts when an id is
 * moved onto an id that already holds the same value. Wikis that load the
 * `db-primary-keys` profile have such keys on every property table.
 *
 * @covers \SMW\SQLStore\EntityStore\IdChanger
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class IdChangerCollisionDBIntegrationTest extends SMWIntegrationTestCase {

	private const UNIQUE_KEYS = [
		'smw_fpt_inst' => 's_id,o_id',
		'smw_di_wikipage' => 's_id,p_id,o_id',
	];

	protected function setUp(): void {
		parent::setUp();

		$this->skipTestForDatabase(
			'postgres',
			'PostgreSQL has no UPDATE IGNORE, so a collision still fails there'
		);

		foreach ( self::UNIQUE_KEYS as $table => $columns ) {
			$this->getDb()->query(
				'CREATE UNIQUE INDEX ' . $this->indexName( $table ) .
				' ON ' . $this->getDb()->tableName( $table ) . " ($columns)",
				__METHOD__,
				IDatabase::QUERY_CHANGE_SCHEMA
			);
		}
	}

	protected function tearDown(): void {
		$db = $this->getDb();

		try {
			foreach ( array_keys( self::UNIQUE_KEYS ) as $table ) {
				if ( $db->indexExists( $table, $this->indexName( $table ), __METHOD__ ) ) {
					$db->query(
						$db->getType() === 'mysql'
							? 'DROP INDEX ' . $this->indexName( $table ) . ' ON ' . $db->tableName( $table )
							: 'DROP INDEX ' . $this->indexName( $table ),
						__METHOD__,
						IDatabase::QUERY_CHANGE_SCHEMA
					);
				}
			}
		} finally {
			parent::tearDown();
		}
	}

	public function testChangeKeepsOneMembershipWhenPageIsInBothCategories(): void {
		$page = new WikiPage( 'IdChanger_collision_member', NS_MAIN );
		$source = new WikiPage( 'IdChanger_collision_source', NS_CATEGORY );
		$target = new WikiPage( 'IdChanger_collision_target', NS_CATEGORY );

		$this->putInCategories( $page, $source, $target );

		$this->redirectCategory( $source, $target );

		$this->assertSame(
			[ $this->idOf( $target ) ],
			$this->columnValues( 'smw_fpt_inst', 'o_id', [ 's_id' => $this->idOf( $page ) ] )
		);
	}

	public function testChangeMovesMembershipTheTargetLacks(): void {
		$page = new WikiPage( 'IdChanger_collision_source_member', NS_MAIN );
		$source = new WikiPage( 'IdChanger_collision_source', NS_CATEGORY );
		$target = new WikiPage( 'IdChanger_collision_target', NS_CATEGORY );

		$this->putInCategories( $page, $source );
		$this->putInCategories( new WikiPage( 'IdChanger_collision_target_member', NS_MAIN ), $target );

		$this->redirectCategory( $source, $target );

		$this->assertSame(
			[ $this->idOf( $target ) ],
			$this->columnValues( 'smw_fpt_inst', 'o_id', [ 's_id' => $this->idOf( $page ) ] )
		);
	}

	public function testChangeKeepsOneValueWhenTargetAlreadyHasIt(): void {
		$property = new Property( 'IdChanger_collision_property' );
		$value = new WikiPage( 'IdChanger_collision_value', NS_MAIN );
		$source = new WikiPage( 'IdChanger_collision_subject_source', NS_MAIN );
		$target = new WikiPage( 'IdChanger_collision_subject_target', NS_MAIN );

		foreach ( [ $source, $target ] as $subject ) {
			$semanticData = new SemanticData( $subject );
			$semanticData->addPropertyObjectValue( $property, $value );
			$this->getStore()->updateData( $semanticData );
		}

		$this->newIdChanger()->change(
			$this->idOf( $source ),
			$this->idOf( $target ),
			NS_MAIN,
			NS_MAIN,
			true,
			false
		);

		$propertyId = $this->getStore()->getObjectIds()->getSMWPropertyID( $property );

		$this->assertSame(
			[ $this->idOf( $target ) ],
			$this->columnValues( 'smw_di_wikipage', 's_id', [ 'p_id' => $propertyId ] )
		);
	}

	private function putInCategories( WikiPage $page, WikiPage ...$categories ): void {
		$semanticData = new SemanticData( $page );

		foreach ( $categories as $category ) {
			$semanticData->addPropertyObjectValue( new Property( '_INST' ), $category );
		}

		$this->getStore()->updateData( $semanticData );
	}

	private function redirectCategory( WikiPage $source, WikiPage $target ): void {
		$this->newIdChanger()->change(
			$this->idOf( $source ),
			$this->idOf( $target ),
			NS_CATEGORY,
			NS_CATEGORY,
			false,
			true
		);
	}

	private function newIdChanger(): IdChanger {
		return new IdChanger( $this->getStore(), new TableFieldUpdater( $this->getStore() ) );
	}

	private function idOf( WikiPage $page ): int {
		return $this->getStore()->getObjectIds()->getId( $page );
	}

	private function columnValues( string $table, string $column, array $conditions ): array {
		// Read from the primary: the store writes there
		$values = $this->getStore()->getConnection( 'mw.db' )->newPrimarySelectQueryBuilder()
			->select( $column )
			->from( $table )
			->where( $conditions )
			->caller( __METHOD__ )
			->fetchFieldValues();

		return array_map( 'intval', $values );
	}

	private function indexName( string $table ): string {
		return $table . '_idchanger_collision_test';
	}

}
