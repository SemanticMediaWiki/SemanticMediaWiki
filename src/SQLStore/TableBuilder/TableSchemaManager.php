<?php

namespace SMW\SQLStore\TableBuilder;

use Exception;
use Onoi\MessageReporter\MessageReporter;
use SMW\DataItems\DataItem;
use SMW\SQLStore\SQLStore;

/**
 * @private
 *
 * Database type agnostic table/schema definition manager
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class TableSchemaManager {

	/**
	 * @var MessageReporter
	 */
	private $messageReporter;

	/**
	 * @var Table[]
	 */
	private array $tables = [];

	/**
	 * @var array
	 */
	private array $options = [];

	/**
	 * @var int|false
	 */
	private $featureFlags = false;

	/**
	 * @since 2.5
	 */
	public function __construct( private readonly SQLStore $store ) {
	}

	/**
	 * @since 2.5
	 *
	 * @return string
	 */
	public function getHash(): string {
		$hash = [];

		foreach ( $this->getTables() as $table ) {
			$hash[$table->getName() ?? ''] = $table->getHash();
		}

		// Avoid by-chance sorting with an eventual differing hash
		sort( $hash );

		return md5( json_encode( $hash ) );
	}

	/**
	 * @since 3.0
	 *
	 * @param array $options
	 */
	public function setOptions( array $options ): void {
		$this->options = $options;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 * @param mixed $default
	 *
	 * @return mixed
	 */
	public function getOption( $key, $default = false ) {
		if ( isset( $this->options[$key] ) ) {
			return $this->options[$key];
		}

		return $default;
	}

	/**
	 * @since 3.0
	 *
	 * @param int|false $featureFlags
	 */
	public function setFeatureFlags( $featureFlags ): void {
		$this->featureFlags = $featureFlags;
	}

	/**
	 * @since 3.0
	 *
	 * @param int $feature
	 *
	 * @return bool
	 */
	public function hasFeatureFlag( $feature ): bool {
		return ( (int)$this->featureFlags & $feature ) != 0;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $tableName
	 *
	 * @return Table|null
	 */
	public function findTable( $tableName ) {
		foreach ( $this->getTables() as $table ) {
			if ( $table->getName() === $tableName ) {
				return $table;
			}
		}

		return null;
	}

	/**
	 * @since 2.5
	 *
	 * @return Table[]
	 */
	public function getTables(): array {
		if ( $this->tables !== [] ) {
			return $this->tables;
		}

		$this->addTable( $this->newEntityIdTable() );
		$this->addTable( $this->newEntityAuxiliaryTable() );

		$this->addTable( $this->newConceptCacheTable() );
		$this->addTable( $this->newQueryLinksTable() );
		$this->addTable( $this->newFulltextSearchTable() );

		$this->addTable( $this->newPropertyStatisticsTable() );
		$this->addTable( $this->newMetaTable() );

		foreach ( $this->store->getPropertyTables() as $propertyTable ) {

			// Only extensions that aren't setup correctly can force an exception
			// and to avoid a failure during setup, ensure that standard tables
			// are correctly initialized otherwise SMW can't recover
			try {
				$diHandler = $this->store->getDataItemHandlerForDIType( $propertyTable->getDiType() );
			} catch ( Exception ) {
				continue;
			}

			$this->addTable( $this->newPropertyTable( $propertyTable, $diHandler ) );
		}

		return $this->tables;
	}

	private function newEntityIdTable(): Table {
		$connection = $this->store->getConnection( DB_PRIMARY );

		// ID_TABLE
		$table = new Table( SQLStore::ID_TABLE );

		$table->addColumn( 'smw_id', FieldType::FIELD_ID_PRIMARY );
		$table->addColumn( 'smw_namespace', [ FieldType::FIELD_NAMESPACE, 'NOT NULL' ] );
		$table->addColumn( 'smw_title', [ FieldType::FIELD_TITLE, 'NOT NULL' ] );
		$table->addColumn( 'smw_iw', [ FieldType::FIELD_INTERWIKI, 'NOT NULL' ] );
		$table->addColumn( 'smw_subobject', [ FieldType::FIELD_TITLE, 'NOT NULL' ] );

		$table->addColumn( 'smw_sortkey', [
			$this->hasFeatureFlag( SMW_FIELDT_CHAR_NOCASE ) ? FieldType::TYPE_CHAR_NOCASE : FieldType::FIELD_TITLE,
			'NOT NULL'
		] );

		$table->addColumn( 'smw_sort', [ FieldType::FIELD_TITLE ] );
		$table->addColumn( 'smw_proptable_hash', FieldType::TYPE_BLOB );
		$table->addColumn( 'smw_hash', FieldType::FIELD_HASH );
		$table->addColumn( 'smw_rev', FieldType::FIELD_ID_UNSIGNED );

		$table->addColumn( 'smw_touched', FieldType::TYPE_TIMESTAMP );
		$table->addDefault( 'smw_touched', $connection->timestamp( '1970-01-01 00:00:00' ) );

		$table->setPrimaryKey( 'smw_id' );
		$table->addIndex( 'smw_id,smw_sortkey' );
		$table->addIndex( 'smw_hash,smw_id' );

		// IW match lookup
		$table->addIndex( 'smw_iw' );
		$table->addIndex( 'smw_iw,smw_id' );

		// ID lookup
		$table->addIndex( 'smw_title,smw_namespace,smw_iw,smw_subobject' );

		// InProperty lookup
		// $table->addIndex( 'smw_iw,smw_id,smw_title,smw_sortkey,smw_sort' );

		// Select by sortkey (range queries)
		$table->addIndex( 'smw_sortkey' );

		// Sort related indices, Store::getPropertySubjects (GROUP BY)
		// $table->addIndex( 'smw_sort' );
		$table->addIndex( 'smw_sort,smw_id' );

		// API smwbrowse primary lookup
		// SMW\MediaWiki\Api\Browse\ListLookup::fetchFromTable
		$table->addIndex( 'smw_namespace,smw_sortkey' );

		// Interfered with the API lookup index, couldn't find a use case
		// that would require the this index
		// $table->addIndex( 'smw_sort,smw_id,smw_iw' );

		$table->addIndex( 'smw_rev,smw_id' );
		$table->addIndex( 'smw_touched,smw_id' );

		return $table;
	}

	private function newEntityAuxiliaryTable(): Table {
		// ID_AUXILIARY_TABLE
		$table = new Table( SQLStore::ID_AUXILIARY_TABLE );

		$table->addColumn( 'smw_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );
		$table->addColumn( 'smw_seqmap', FieldType::TYPE_BLOB );
		$table->addColumn( 'smw_countmap', FieldType::TYPE_BLOB );

		// $table->addColumn( 'smw_proptable', FieldType::TYPE_BLOB );

		$table->setPrimaryKey( 'smw_id' );

		return $table;
	}

	private function newConceptCacheTable(): Table {
		// CONCEPT_CACHE_TABLE (member elements (s)->concepts (o) )
		$table = new Table( SQLStore::CONCEPT_CACHE_TABLE );

		$table->addColumn( 's_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );
		$table->addColumn( 'o_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );

		$table->addIndex( 'o_id' );

		return $table;
	}

	private function newQueryLinksTable(): Table {
		// QUERY_LINKS_TABLE
		$table = new Table( SQLStore::QUERY_LINKS_TABLE );

		$table->addColumn( 's_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );
		$table->addColumn( 'o_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );

		// No index on `s_id,o_id`: it sorts a query's links by `o_id`, which lets two requests that
		// replace the links of neighbouring queries deadlock on its gap locks (#7257). `o_id,s_id`
		// keeps DependencyLinksValidator's lookup of a query's link to an entity to one row.
		$table->addIndex( 's_id' );
		$table->addIndex( 'o_id,s_id' );

		return $table;
	}

	private function newFulltextSearchTable(): ?Table {
		// Avoid the creation unless it is enabled hereby avoids issues in
		// regards to the default `MyISAM` storage engine (especially when mixed with
		// InnoDB, transactional mode).Those who enable the full-text need to
		// ensure that `smwgFulltextSearchTableOptions` matches their environment.
		if ( !$this->getOption( 'smwgEnabledFulltextSearch', false ) ) {
			return null;
		}

		// FT_SEARCH_TABLE
		// TEXT and BLOB is stored off the table with the table just having a pointer
		// VARCHAR is stored inline with the table
		$table = new Table( SQLStore::FT_SEARCH_TABLE );

		$table->addColumn( 's_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );
		$table->addColumn( 'p_id', [ FieldType::FIELD_ID, 'NOT NULL' ] );
		$table->addColumn( 'o_text', FieldType::TYPE_TEXT );
		$table->addColumn( 'o_sort', FieldType::FIELD_TITLE );

		$table->addIndex( 's_id' );
		$table->addIndex( 'p_id' );
		$table->addIndex( 'o_sort' );
		$table->addIndex( [ 'o_text', 'FULLTEXT' ] );

		$table->addOption(
			'fulltextSearchTableOptions',
			$this->getOption( 'smwgFulltextSearchTableOptions', [] )
		);

		return $table;
	}

	private function newPropertyStatisticsTable(): Table {
		// PROPERTY_STATISTICS_TABLE
		$table = new Table( SQLStore::PROPERTY_STATISTICS_TABLE );

		$table->addColumn( 'p_id', FieldType::FIELD_ID );
		$table->addColumn( 'usage_count', FieldType::FIELD_USAGE_COUNT );
		$table->addColumn( 'null_count', FieldType::FIELD_USAGE_COUNT );

		$table->addDefault( 'usage_count', 0 );
		$table->addDefault( 'null_count', 0 );

		$table->addIndex( [ 'p_id', 'UNIQUE INDEX' ] );
		$table->addIndex( 'usage_count' );
		$table->addIndex( 'null_count' );

		return $table;
	}

	private function newMetaTable(): Table {
		// META_TABLE: per-key install-state metadata previously stored in
		// `.smw.json`. `meta_key` is a length-bounded binary string so it
		// can serve as the primary key on MySQL/SQLite (where a MEDIUMBLOB
		// would need a key length); `meta_value` holds arbitrary JSON.
		$table = new Table( SQLStore::META_TABLE );

		$table->addColumn( 'meta_key', [ FieldType::TYPE_CHAR_LONG, 'NOT NULL' ] );
		$table->addColumn( 'meta_value', [ FieldType::TYPE_BLOB, 'NOT NULL' ] );

		$table->setPrimaryKey( 'meta_key' );

		return $table;
	}

	private function newPropertyTable( $propertyTable, $diHandler ): Table {
		// Prepare indexes. By default, property-value tables
		// have the following indexes:
		//
		// sp: getPropertyValues(), getSemanticData(), getProperties()
		// po: ask, getPropertySubjects()
		//
		// The "p" component is omitted for tables with fixed property.
		$indexes = [];
		if ( $propertyTable->usesIdSubject() ) {
			$fieldarray = [
				's_id' => [ FieldType::FIELD_ID, 'NOT NULL' ]
			];

			$indexes['sp'] = 's_id';
		} else {
			$fieldarray = [
				's_title' => [ FieldType::FIELD_TITLE, 'NOT NULL' ],
				's_namespace' => [ FieldType::FIELD_NAMESPACE, 'NOT NULL' ]
			];

			$indexes['sp'] = 's_title,s_namespace,o_id';
		}

		$indexes['po'] = $diHandler->getIndexField();

		if ( !$propertyTable->isFixedPropertyTable() ) {
			$fieldarray['p_id'] = [ FieldType::FIELD_ID, 'NOT NULL' ];
			$indexes['sp'] .= ',p_id';
		}

		// TODO Special handling; concepts should be handled differently
		// in the future. See comments in SMW_DIHandler_Concept.php.
		if ( $propertyTable->getDiType() === DataItem::TYPE_CONCEPT ) {
			unset( $indexes['po'] );
		}

		foreach ( $diHandler->getTableIndexes() as $value ) {

			// For an array, the first defines the column, the second the type
			// (e.g. `[ 'p_id,s_id,o_hash', 'PRIMARY KEY' ]`)
			$val = is_array( $value ) ? $value[0] : $value;

			// The table of a single property has no `p_id`, but its lookups by page and text need an index too
			if ( $val === 's_id,p_id,o_hash' && $propertyTable->isFixedPropertyTable() ) {
				$val = $value = 's_id,o_hash';
			}

			// Unique?
			if ( array_search( $val, $indexes ) !== false ) {
				continue;
			}

			// Test that a selected index can actually be created given it field
			// constraints
			if ( strpos( $val, 'p_id' ) !== false && $propertyTable->isFixedPropertyTable() ) {
				continue;
			}

			if ( strpos( $val, 'o_id' ) !== false && !$propertyTable->usesIdSubject() ) {
				continue;
			}

			if ( strpos( $val, 's_id' ) !== false && !$propertyTable->usesIdSubject() ) {
				continue;
			}

			$indexes = array_merge( $indexes, [ $value ] );
		}

		// Drop the auto-generated single-column object index ("po") when a
		// declared composite index already begins with that same column. In
		// that case the standalone index is a redundant left-prefix: the
		// optimizer satisfies every lookup from the composite, which also
		// covers the trailing column, so keeping it only adds write and storage
		// overhead. This affects the wikipage data-item tables, whose handler
		// declares (o_id,s_id) and (o_id,p_id,s_id). See issue #6559.
		if ( isset( $indexes['po'] ) ) {
			$objectFieldPrefix = $indexes['po'] . ',';

			foreach ( $indexes as $key => $index ) {
				$columns = is_array( $index ) ? $index[0] : $index;

				if ( $key !== 'po' && str_starts_with( $columns, $objectFieldPrefix ) ) {
					unset( $indexes['po'] );
					break;
				}
			}
		}

		foreach ( $diHandler->getTableFields() as $fieldname => $fieldType ) {
			$fieldarray[$fieldname] = $fieldType;
		}

		$table = new Table(
			$propertyTable->getName(),
			$propertyTable->isTableType( $propertyTable::TYPE_CORE )
		);

		foreach ( $fieldarray as $fieldName => $fieldType ) {
			$table->addColumn( $fieldName, $fieldType );
		}

		foreach ( $indexes as $key => $index ) {
			$table->addIndex( $index, $key );
		}

		return $table;
	}

	private function addTable( ?Table $table = null ): void {
		if ( $table === null ) {
			return;
		}

		$this->tables[$table->getName() ?? ''] = $table;
	}

}
