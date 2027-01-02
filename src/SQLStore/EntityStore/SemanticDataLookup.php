<?php

namespace SMW\SQLStore\EntityStore;

use Psr\Log\LoggerAwareTrait;
use RuntimeException;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataModel\SequenceMap;
use SMW\DataValues\KeywordValue;
use SMW\MediaWiki\Connection\LegacyOptionsApplier;
use SMW\RequestOptions;
use SMW\SQLStore\EntityStore\DataItemHandlers\DIBlobHandler;
use SMW\SQLStore\Lookup\RedirectTargetLookup;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\SQLStore;
use SMW\SQLStore\TableBuilder\FieldType;
use Wikimedia\Rdbms\IResultWrapper;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class SemanticDataLookup {

	use LoggerAwareTrait;

	private string $caller = '';

	/**
	 * @since 3.0
	 */
	public function __construct( private SQLStore $store ) {
	}

	/**
	 * @since 3.0
	 *
	 * @param PropertyTableDefinition $propertyTableDef
	 * @param Property $property
	 * @param RequestOptions|null $requestOptions
	 *
	 * @return RequestOptions|null
	 */
	public function newRequestOptions( PropertyTableDefinition $propertyTableDef, Property $property, ?RequestOptions $requestOptions = null ): ?RequestOptions {
		if ( !$requestOptions || !$requestOptions->conditionConstraint ) {
			return $requestOptions;
		}

		$ropts = new RequestOptions();
		$ropts->setOption( RequestOptions::CONDITION_CONSTRAINT, true );

		$ropts->setLimit( $requestOptions->getLimit() );
		$ropts->setOffset( $requestOptions->getOffset() );
		$ropts->setCaller( $requestOptions->getCaller() );

		if ( $propertyTableDef->isFixedPropertyTable() ) {
			return $ropts;
		}

		$pid = $this->store->getObjectIds()->getSMWPropertyID(
			$property
		);

		if ( $pid > 0 ) {
			$ropts->addExtraCondition( [ 'p_id' => $pid ] );
		}

		return $ropts;
	}

	/**
	 * @since 3.0
	 *
	 * @param WikiPage|SemanticData $object
	 *
	 * @return StubSemanticData
	 * @throws RuntimeException
	 */
	public function newStubSemanticData( $object ): StubSemanticData {
		if ( $object instanceof WikiPage ) {
			return new StubSemanticData( $object, $this->store, false );
		}

		if ( $object instanceof SemanticData ) {
			return StubSemanticData::newFromSemanticData( $object, $this->store );
		}

		throw new RuntimeException( 'Expectd either a DIWikiPage or SemanticData object!' );
	}

	/**
	 * @since 3.0
	 *
	 * @param SemanticData $semanticData
	 *
	 * @return array
	 */
	public function getTableUsageInfo( SemanticData $semanticData ): array {
		$state = [];

		foreach ( $semanticData->getProperties() as $property ) {
			$tableId = $this->store->findPropertyTableID( $property );

			// null = not stored in any property table (e.g. sortkeys);
			// '' = no dedicated table / unregistered type. Neither is a real
			// table id, so skip rather than fabricate a $state[''] bucket.
			if ( $tableId === null || $tableId === '' ) {
				continue;
			}

			$state[$tableId] = true;
		}

		return $state;
	}

	/**
	 * @since 3.0
	 *
	 * @param int $id
	 * @param DataItem|null $dataItem
	 * @param PropertyTableDefinition $propTable
	 * @param RequestOptions|null $requestOptions
	 *
	 * @return StubSemanticData
	 */
	public function getSemanticData( $id, ?DataItem $dataItem, PropertyTableDefinition $propTable, ?RequestOptions $requestOptions = null ): StubSemanticData {
		if ( !$dataItem instanceof WikiPage ) {
			throw new RuntimeException( 'Expected a DIWikiPage instance' );
		}

		$stubSemanticData = $this->newStubSemanticData( $dataItem );
		$matchLimit = false;

		if ( $requestOptions !== null && $requestOptions->limit > 0 ) {
			$matchLimit = true;

			// An external limit was set for a specific property?
			foreach ( $requestOptions->getExtraConditions() as $extraCondition ) {
				if ( isset( $extraCondition['p_id'] ) ) {
					$matchLimit = false;
				}
			}
		}

		// A request has set a limit on how many values should be retrieved, yet
		// without specifying which property the limit is for the entire referenced
		// table (`$propTable`). Make sure to apply the limit to all available
		// properties to an assigned `id` and merge them into the `StubSemanticData`
		if ( $matchLimit && !$propTable->isFixedPropertyTable() && $propTable->usesIdSubject() ) {
			$res = $this->fetchPropertiesFromTable( $id, $propTable );
			$opts = clone $requestOptions;

			foreach ( $res as $row ) {

				$opts->emptyExtraConditions();
				$opts->addExtraCondition( [ 'p_id' => $row->p_id ] );

				$data = $this->fetchSemanticDataFromTable(
					$id,
					$dataItem,
					$propTable,
					$opts
				);

				foreach ( $data as $d ) {
					$stubSemanticData->addPropertyStubValue( reset( $d ), end( $d ) );
				}
			}
		} else {
			$data = $this->fetchSemanticDataFromTable(
				$id,
				$dataItem,
				$propTable,
				$requestOptions
			);

			foreach ( $data as $d ) {
				$stubSemanticData->addPropertyStubValue( reset( $d ), end( $d ) );
			}
		}

		$stubSemanticData->setSequenceMap(
			$id,
			$this->store->getObjectIds()->getSequenceMap( $id )
		);

		return $stubSemanticData;
	}

	/**
	 * #3722
	 *
	 * The prefetch mode is provided as means to reduce the amount of SELECT queries
	 * required for a known subject list. Internally, it makes use of the
	 * `WHERE IN` construct to fetch an entire set of data for specific properties
	 * and a list of subjects.
	 *
	 * The method is not expected to be used by any public accessors except for
	 * `PrefetchItemLookup` (or via `PrefetchCache`) as a specialized return format
	 * is used to represent the result set.
	 *
	 * @since 3.1
	 *
	 * @param array $subjects
	 * @param Property[] $properties Properties that share the table
	 * @param PropertyTableDefinition $propTable
	 * @param RequestOptions $requestOptions
	 *
	 * @return array<string,array> Data by property key, with an entry for each property
	 */
	public function prefetchDataFromTable( array $subjects, array $properties, PropertyTableDefinition $propTable, RequestOptions $requestOptions ): array {
		$ids = [];
		$result = array_fill_keys( array_map( static fn ( Property $property ) => $property->getKey(), $properties ), [] );
		$entityIdManager = $this->store->getObjectIds();

		foreach ( $subjects as $k => $subject ) {

			if ( !$subject instanceof WikiPage ) {
				continue;
			}

			$id = $entityIdManager->findCanonicalId( $subject );

			$subject->setId( $id );
			$ids[$id] = true;
		}

		if ( $ids === [] ) {
			return $result;
		}

		$list = array_keys( $ids );

		// By ID, because a redirected property has the ID, and so the name, of its target
		$keysByPropertyId = [];
		$canMap = false;

		foreach ( $properties as $property ) {
			$keysByPropertyId[$entityIdManager->getSMWPropertyID( $property )][] = $property->getKey();
			$canMap = $canMap || SequenceMap::canMap( $property );
		}

		$this->caller = __METHOD__;

		$requestOptions->setOption(
			'RedirectTargetLookup::PREPARE_CACHE',
			$canMap ? RedirectTargetLookup::PREPARE_CACHE : ''
		);

		$res = $this->fetchSemanticDataFromTableByList(
			$list,
			array_keys( $keysByPropertyId ),
			$propTable,
			$requestOptions
		);

		// Map to the prefetch format, identifying the `s_id` is part of
		// the result set so that the `PrefetchCache/Lookup` can distinguish
		// items by subject during the lazy load
		foreach ( $res as $key => $data ) {
			[ $sid, $i, $hash ] = explode( '#', $key );

			// A table without property IDs belongs to a single property
			$keys = $propTable->isFixedPropertyTable() ? array_keys( $result ) : $keysByPropertyId[$data[0]];

			foreach ( $keys as $propertyKey ) {
				$result[$propertyKey][$sid]["$i#$hash"] = $data[1];
			}
		}

		// Only try to load a sequence map when it is kown that results
		// are available for the list of selected IDs
		if ( $canMap && $res !== [] ) {
			$entityIdManager->loadSequenceMap( $list );
		}

		return $result;
	}

	/**
	 * Helper function for reading all data for from a given property table
	 * (specified by an PropertyTableDefinition dataItem), based on certain
	 * restrictions. The function can filter data based on the subject (1)
	 * or on the property it belongs to (2) -- but one of those must be
	 * done. The Boolean $issubject is true for (1) and false for (2).
	 *
	 * In case (1), the first two parameters are taken to refer to a
	 * subject; in case (2) they are taken to refer to a property. In any
	 * case, the retrieval is limited to the specified $proptable. The
	 * parameters are an internal $id (of a subject or property), and an
	 * $dataItem (being an DIWikiPage or DIProperty). Moreover, when
	 * filtering by property, it is assumed that the given $proptable
	 * belongs to the property: if it is a table with fixed property, it
	 * will not be checked that this is the same property as the one that
	 * was given in $dataItem.
	 *
	 * In case (1), the result in general is an array of pairs (arrays of
	 * size 2) consisting of a property key (string), and DB keys (array if
	 * many, string if one) from which a datvalue dataItem for this value can
	 * be built. It is possible that some of the DB keys are based on
	 * internal dataItems; these will be represented by similar result arrays
	 * of (recursive calls of) fetchSemanticData().
	 *
	 * In case (2), the result is simply an array of DB keys (array)
	 * without the property keys. Container dataItems will be encoded with
	 * nested arrays like in case (1).
	 *
	 * @param int $id
	 * @param DataItem|null $dataItem
	 * @param PropertyTableDefinition $propTable
	 * @param RequestOptions|null $requestOptions
	 *
	 * @return array
	 */
	public function fetchSemanticDataFromTable( $id, ?DataItem $dataItem, PropertyTableDefinition $propTable, ?RequestOptions $requestOptions = null ): array {
		$isSubject = $dataItem instanceof WikiPage || $dataItem === null;

		// stop if there is not enough data:
		// properties always need to be given as dataItem,
		// subjects at least if !$proptable->idsubject
		if ( ( $id == 0 ) ||
			( $dataItem === null && ( !$isSubject || !$propTable->usesIdSubject() ) ) ||
			( $propTable->getDIType() === null ) ) {
			return [];
		}

		$connection = $this->store->getConnection( 'mw.db' );
		$this->caller = __METHOD__;

		// Build something like:
		//
		// SELECT o_id AS id0,o0.smw_title AS v0,o0.smw_namespace AS v1,o0.smw_iw
		// AS v2,o0.smw_sortkey AS v3,o0.smw_subobject AS v4
		// FROM `smw_fpt_sobj`
		// INNER JOIN `smw_object_ids` AS o0 ON o_id=o0.smw_id
		// WHERE s_id='852'
		// LIMIT 4
		//
		// or
		//
		// SELECT p.smw_title as prop,o_blob AS v0,o_hash AS v1 FROM `smw_di_blob`
		// INNER JOIN `smw_object_ids` AS p ON p_id=p.smw_id
		// WHERE s_id='80' AND p.smw_iw!=':smw' AND p.smw_iw!=':smw-delete'

		$qb = $connection->newSelectQueryBuilder()->from( $propTable->getName() );

		// Restrict to property
		if ( !$isSubject && !$propTable->isFixedPropertyTable() ) {
			$qb->where( [ 'p_id' => $id ] );
		}

		// Restrict subject, select property
		if ( $isSubject && $propTable->usesIdSubject() ) {
			$qb->where( [ 's_id' => $id ] );
		} elseif ( $isSubject ) {
			$qb->where( [
				's_title' => $dataItem->getDBkey(),
				's_namespace' => $dataItem->getNamespace(),
			] );
		}

		// Fast path for listing the distinct values of a non-keyword blob
		// property (e.g. Special:PageProperty). The generic DISTINCT over
		// [ o_blob, o_hash ] cannot use the (p_id, o_hash) index because o_blob
		// is a non-indexed MEDIUMBLOB, so a property with many subjects but few
		// distinct values turns into a full partition scan that reads every
		// blob body. For non-keyword blob values o_hash determines the value
		// (it is the value when it fits inline; otherwise a truncated + md5 key
		// mapping to exactly one o_blob), so the distinct set is found with a
		// covering DISTINCT over o_hash and the rare long-value bodies fetched
		// by an indexed point lookup. Keyword properties are excluded because
		// their o_hash is a lossy (lowercased/transliterated) form of a still
		// distinct o_blob, so dedup must remain on the [ o_blob, o_hash ] pair.
		if ( !$isSubject
			&& $propTable->getDIType() === DataItem::TYPE_BLOB
			&& $dataItem instanceof Property
			&& $dataItem->findPropertyValueType() !== KeywordValue::TYPE_ID
		) {
			return $this->fetchDistinctBlobValuesFromTable( $qb, $propTable, $id, $requestOptions );
		}

		return $this->fetchFromTable( $qb, $propTable, $isSubject, $requestOptions );
	}

	/**
	 * Covering fast path for `fetchSemanticDataFromTable` when listing the
	 * distinct values of a non-keyword blob property. See the call site for the
	 * rationale.
	 *
	 * @return array<array{0: string|null, 1: string}> list of [ o_blob, o_hash ]
	 *  pairs in the same shape `fetchFromTable` returns for the non-subject case
	 */
	private function fetchDistinctBlobValuesFromTable( SelectQueryBuilder $qb, PropertyTableDefinition $propTable, $id, ?RequestOptions $requestOptions ): array {
		if ( $requestOptions === null ) {
			$requestOptions = new RequestOptions();
		}

		$diHandler = $this->store->getDataItemHandlerForDIType( $propTable->getDIType() );

		if ( !$diHandler instanceof DIBlobHandler ) {
			throw new RuntimeException( 'Expected a DIBlobHandler, got ' . get_debug_type( $diHandler ) );
		}

		$maxLength = $diHandler->getMaxLength();

		// o_hash is the value, sort and label field for a blob data item.
		$valueField = 'o_hash';

		// A string match (value search) and its sort apply to o_hash, mirroring
		// the non-subject branch of fetchFromTable.
		$explicitOrder = $requestOptions->getStringConditions() !== [] && $requestOptions->sort;

		if ( $explicitOrder ) {
			$sort = $requestOptions->ascending ? 'ASC' : 'DESC';
			$requestOptions->setOption( 'ORDER BY', $valueField . " $sort" );
		}

		$conds = $this->store->getSQLConditions( $requestOptions, $valueField, $valueField, false );

		if ( $conds !== '' ) {
			$qb->andWhere( $conds );
		}

		// Covering DISTINCT over o_hash only.
		$requestOptions->setOption( 'DISTINCT', true );
		$opts = $this->store->getSQLOptions( $requestOptions, $valueField );

		// Preserve a Postgres-specific `DISTINCT ON (...)` value as fetchFromTable does.
		if ( isset( $opts['DISTINCT'] ) && is_string( $opts['DISTINCT'] ) ) {
			$qb->option( 'DISTINCT', $opts['DISTINCT'] );
			unset( $opts['DISTINCT'] );
		}

		if ( $requestOptions->exclude_limit ) {
			unset( $opts['LIMIT'], $opts['OFFSET'] );
		}

		LegacyOptionsApplier::applyTo( $qb, $opts );

		if (
			$requestOptions->getOption( RequestOptions::CONDITION_CONSTRAINT_RESULT, false ) ||
			$requestOptions->getOption( RequestOptions::CONDITION_CONSTRAINT, false ) ) {
			if ( $requestOptions->sort ) {
				$sort = $requestOptions->ascending ? 'ASC' : 'DESC';
				$qb->orderBy( $valueField . " $sort" );
			}
		}

		$qb->select( [ 'v1' => $valueField ] );

		$hashes = [];
		$res = $qb->caller( __METHOD__ )->fetchResultSet();

		foreach ( $res as $row ) {
			$hashes[$row->v1] = true;
		}

		$res->free();

		// Reconstruct [ o_blob, o_hash ]. A value whose o_hash is shorter than
		// the field length is stored inline (o_blob is NULL) and needs no
		// lookup. Only an o_hash at (near) the field length can belong to a
		// truncated long value: makeHash() keeps maxLength-32 bytes plus a
		// 32-byte md5, and multibyte truncation can drop up to 3 bytes, so any
		// o_hash within 3 bytes of the field length may have a stored body.
		//
		// This issues at most one indexed point lookup per distinct long value,
		// i.e. bounded by the request limit, and none for the common case of
		// inline values. The worst case (a property dominated by distinct long
		// values) stays within the same order as the original single-statement
		// scan it replaces, while the common many-subjects/few-values case
		// avoids reading every blob body in the partition.
		$threshold = $maxLength - 3;
		$result = [];

		foreach ( array_keys( $hashes ) as $hash ) {
			$hash = (string)$hash;
			$blob = null;

			if ( strlen( $hash ) >= $threshold ) {
				$blob = $this->fetchBlobByHash( $propTable, $id, $hash );
			}

			$result[] = [ $blob, $hash ];
		}

		// Mirror fetchFromTable: when no explicit ORDER BY was requested, apply
		// a deterministic lexical order so a retrieved range is stable.
		if ( !$explicitOrder ) {
			sort( $result );
		}

		return $result;
	}

	/**
	 * Point lookup for the o_blob body of a single (long) value, reached by the
	 * (p_id, o_hash) index. Returns null when the value is stored inline.
	 *
	 * @return string|null
	 */
	private function fetchBlobByHash( PropertyTableDefinition $propTable, $id, string $hash ) {
		$connection = $this->store->getConnection( 'mw.db' );

		$qb = $connection->newSelectQueryBuilder()
			->from( $propTable->getName() )
			->select( 'o_blob' )
			->where( [ 'o_hash' => $hash ] )
			->limit( 1 );

		if ( !$propTable->isFixedPropertyTable() ) {
			$qb->andWhere( [ 'p_id' => $id ] );
		}

		$blob = $qb->caller( __METHOD__ )->fetchField();

		return $blob === false ? null : $blob;
	}

	/**
	 * @return mixed[]
	 */
	private function fetchSemanticDataFromTableByList( array $list, array $pids, PropertyTableDefinition $propTable, ?RequestOptions $requestOptions ): array {
		if ( $list === [] ) {
			return [];
		}

		$isSubject = true;

		$connection = $this->store->getConnection( 'mw.db' );
		$qb = $connection->newSelectQueryBuilder()->from( $propTable->getName() );

		$seedFields = [];

		if ( !$propTable->isFixedPropertyTable() ) {
			$seedFields[] = 'p_id';
		}

		// Restrict subject, select property
		if ( $propTable->usesIdSubject() ) {
			$qb->where( [ 's_id' => $list ] );
			$seedFields[] = 's_id';
		} else {
			throw new RuntimeException( "Need a table that has an ID subject column (ID: " . implode( ', ', $pids ) . ')!' );
		}

		return $this->fetchFromTable( $qb, $propTable, $isSubject, $requestOptions, '', $seedFields, $pids );
	}

	/**
	 * @return mixed[]
	 */
	private function fetchFromTable( SelectQueryBuilder $qb, PropertyTableDefinition $propTable, bool $isSubject, ?RequestOptions $requestOptions, $field = '', array $selectFields = [], array $pids = [] ): array {
		$result = [];
		$connection = $this->store->getConnection( 'mw.db' );

		// Select property name
		// In case of a fixed property, no select needed
		if ( $isSubject && !$propTable->isFixedPropertyTable() ) {
			$qb->join( SQLStore::ID_TABLE, 'p', 'p_id=p.smw_id' );

			// Equivalent of `$query->field( 'p.smw_title', 'prop' )`.
			$selectFields['prop'] = 'p.smw_title';

			// Avoid displaying any property that has been marked deleted or outdated
			$qb->andWhere( $connection->expr( 'p.smw_iw', '!=', SMW_SQL3_SMWIW_OUTDATED ) )
				->andWhere( $connection->expr( 'p.smw_iw', '!=', SMW_SQL3_SMWDELETEIW ) );
		}

		if ( $requestOptions !== null ) {
			foreach ( $requestOptions->getExtraConditions() as $extraCondition ) {
				if ( isset( $extraCondition['p_id'] ) ) {
					$qb->andWhere( [ 'p_id' => $extraCondition['p_id'] ] );
				}
			}
		} else {
			$requestOptions = new RequestOptions();
		}

		$valueCount = 0;
		$fieldname = '';

		$diHandler = $this->store->getDataItemHandlerForDIType(
			$propTable->getDiType()
		);

		$valueField = $diHandler->getIndexField();
		$sortField = $valueField;
		$labelField = $diHandler->getLabelField();

		$fields = $diHandler->getFetchFields();
		$map = [];

		$this->addFields(
			$qb,
			$selectFields,
			$map,
			$fields,
			$valueField,
			$labelField,
			$valueCount,
			$fieldname
		);

		// Don't use DISTINCT for subject related value match but make sure
		// (#3531) it is used when requesting other values in order to retrieve
		// all available unique values within the range of the limit
		if ( !$isSubject ) {
			$requestOptions->setOption( 'DISTINCT', true );

			// Don't sort, this avoids a SQL `filesort`/`temporary table` usage
			// in combination with DISTINCT, values will be listed as-is instead
			// of a lexical representation but can be compensated by selecting a
			// wider range in case this is used as retrieving "all" values
			// for a property

			// SELECT DISTINCT o_id AS id0, o0.smw_title AS v0, o0.smw_namespace
			// AS v1, o0.smw_iw AS v2, o0.smw_sortkey AS v3, o0.smw_subobject AS
			// v4 FROM `smw_di_wikipage` INNER JOIN `smw_object_ids` AS o0 ON
			// o_id=o0.smw_id WHERE (p_id='x') LIMIT 51
			//
			// 8.6281ms
			//
			// vs.
			//
			// SELECT DISTINCT o_id AS id0, o0.smw_title AS v0, o0.smw_namespace
			// AS v1, o0.smw_iw AS v2, o0.smw_sortkey AS v3, o0.smw_subobject AS
			// v4 FROM `smw_di_wikipage` INNER JOIN `smw_object_ids` AS o0 ON
			// o_id=o0.smw_id WHERE (p_id='x') ORDER BY o_id LIMIT 51
			//
			// 24189.0128ms
			//
			// PS: In case of a `TYPE_WIKIPAGE` entity, sorting by `o_id`
			// wouldn't make much sense as it does not guarantee any lexical order
			$requestOptions->setOption( 'ORDER BY', false );
		}

		// Apply sorting/string matching; only with given property
		if ( !$isSubject ) {

			if (
				$requestOptions->getStringConditions() !== [] &&
				$requestOptions->sort ) {
				$sort = $requestOptions->ascending ? 'ASC' : 'DESC';
				$requestOptions->setOption( 'ORDER BY', $map[$sortField] . " $sort" );
			}

			// Use the `smw_sortkey` when applying a string condition match
			// otherwise the `o_id` is used as match field which doesn't make
			// sense for something like `%foo%`
			if (
				$requestOptions->getStringConditions() !== [] &&
				$propTable->getDiType() === DataItem::TYPE_WIKIPAGE ) {
				$labelField = "smw_sortkey";
			}

			$conds = $this->store->getSQLConditions(
				$requestOptions,
				$valueField,
				$labelField,
				false
			);

			if ( $conds !== '' ) {
				$qb->andWhere( $conds );
			}
		} else {
			$valueField = '';
		}

		if ( $field !== '' ) {
			$selectFields[] = $field;
		}

		$opts = $this->store->getSQLOptions( $requestOptions, $valueField );

		// Preserve Postgres-specific `DISTINCT ON (...)` (a string DISTINCT value),
		// which the legacy options array supports but `->distinct()` does not.
		if ( isset( $opts['DISTINCT'] ) && is_string( $opts['DISTINCT'] ) ) {
			$qb->option( 'DISTINCT', $opts['DISTINCT'] );
			unset( $opts['DISTINCT'] );
		}

		// `exclude_limit` indicates an unrestricted query due to use of `WHERE IN`
		// that is required by the prefetch mode
		if ( $requestOptions->exclude_limit ) {
			unset( $opts['LIMIT'], $opts['OFFSET'] );
		}

		LegacyOptionsApplier::applyTo( $qb, $opts );

		if (
			$requestOptions->getOption( RequestOptions::CONDITION_CONSTRAINT_RESULT, false ) ||
			$requestOptions->getOption( RequestOptions::CONDITION_CONSTRAINT, false ) ) {
			if ( $requestOptions->sort ) {
				$sort = $requestOptions->ascending ? 'ASC' : 'DESC';
				$qb->orderBy( $map[$sortField] . " $sort" );
			}
		}

		$caller = $this->caller;

		if ( strval( $requestOptions->getCaller() ) !== '' ) {
			$caller .= " (for " . $requestOptions->getCaller() . ")";
		}

		$qb->select( $selectFields );

		if ( $pids === [] || $propTable->isFixedPropertyTable() ) {
			$res = $qb->caller( $caller )->fetchResultSet();
		} else {
			$res = $this->fetchForEachProperty( $qb, $pids, $caller );
		}

		$warmupCache = [];

		$params = [
			'fieldMap' => $map,
			'fields' => $fields,
			'fieldName' => $fieldname,
			'valueCount' => $valueCount,
			'isSubject' => $isSubject,
			'propertyKey' => ''
		];

		$resultLimiter = new ResultLimiter();
		$resultLimiter->calcSize( $requestOptions );

		foreach ( $res as $row ) {
			$params['propertyKey'] = '';

			if ( isset( $row->s_id ) && $resultLimiter->canSkip( $row->s_id ) ) {
				continue;
			}

			// Use the predefined property name, or the ID if selected, which redirected properties share with their target
			if ( $isSubject && $propTable->isFixedPropertyTable() ) {
				$params['propertyKey'] = $propTable->getFixedProperty();
			} elseif ( $isSubject ) {
				$params['propertyKey'] = $row->p_id ?? $row->prop;
			}

			[ $hash, $r ] = $this->buildResultFromRow( $row, $params );

			if ( $hash === '' ) {
				continue;
			}

			if ( isset( $result[$hash] ) ) {
				$this->reportDuplicate( [ 'propertyKey' => $row->prop ?? $params['propertyKey'] ] + $params );
			}

			$result[$hash] = $r;

			// Using a short-cut to warmup the cache/linkbatch instance
			if ( $propTable->getDiType() === DataItem::TYPE_WIKIPAGE ) {
				$warmupCache[$row->id0] = WikiPage::newFromText( $row->v0, $row->v1 );
			}
		}

		$res->free();

		// Sorting via PHP for an explicit disabled `ORDER BY` to ensure that
		// the result set has at least a lexical order for range of
		// retrieved values and is hereby deterministic
		if ( $requestOptions->getOption( 'ORDER BY' ) === false ) {
			sort( $result );
		}

		$flag = $requestOptions->getOption( 'RedirectTargetLookup::PREPARE_CACHE' );

		if ( $warmupCache !== [] ) {
			$this->store->getObjectIds()->warmupCache( $warmupCache, $flag );
		}

		return $result;
	}

	private function addFields( SelectQueryBuilder $qb, array &$selectFields, array &$map, $fields, $valueField, $labelField, int &$valueCount, string &$fieldname ): void {
		// Select dataItem column(s)
		foreach ( $fields as $fieldname => $fieldType ) {

			// Get data from ID table
			if ( $fieldType === FieldType::FIELD_ID ) {
				$qb->join( SQLStore::ID_TABLE, "o$valueCount", "$fieldname=o$valueCount.smw_id" );

				$selectFields[ "id$valueCount" ] = $fieldname;
				$selectFields[ "v$valueCount" ] = "o$valueCount.smw_title";
				$selectFields[ 'v' . ( $valueCount + 1 ) ] = "o$valueCount.smw_namespace";
				$selectFields[ 'v' . ( $valueCount + 2 ) ] = "o$valueCount.smw_iw";
				$selectFields[ 'v' . ( $valueCount + 3 ) ] = "o$valueCount.smw_sortkey";
				$map[$fieldname] = "v" . ( $valueCount + 3 );

				// In case of switching the position of v3/v4 (subobject, sortkey/sort)
				// see below the position reassignment of sort
				// Row position is important when building an instance using
				// `DIWikiPageHandler::newDiWikiPage`
				$selectFields[ 'v' . ( $valueCount + 4 ) ] = "o$valueCount.smw_subobject";

				$selectFields[ 'v' . ( $valueCount + 5 ) ] = "o$valueCount.smw_sort";
				$map[$fieldname] = "v" . ( $valueCount + 5 );

				if ( $valueField == $fieldname ) {
					$valueField = "o$valueCount.smw_sortkey";
				}
				if ( $labelField == $fieldname ) {
					$labelField = "o$valueCount.smw_sortkey";
				}

				$valueCount += 5;
			} else {
				$map[$fieldname] = "v$valueCount";
				$selectFields[ "v$valueCount" ] = $fieldname;
			}

			$valueCount += 1;
		}

		// Postgres
		// Function: SMWSQLStore3Readers::fetchSemanticData
		// Error: 42P10 ERROR: for SELECT DISTINCT, ORDER BY expressions must appear in select list
		// Replicates the legacy `Query::hasField()` check by testing whether the
		// field already appears either as a select expression (value) or as an
		// alias (key) in the in-progress select list.
		if ( !in_array( $valueField, $selectFields, true ) && !array_key_exists( $valueField ?? '', $selectFields ) ) {
			$map[$valueField ?? ''] = "v" . ( $valueCount + 1 );
			$selectFields[ 'v' . ( $valueCount + 1 ) ] = $valueField;
		}
	}

	/**
	 * One query with a part for each property, rather than `p_id IN (...)`: given several properties the database may pick
	 * an index that returns the values of a page in another order, or read the entire table.
	 *
	 * @param SelectQueryBuilder $qb
	 * @param int[] $pids
	 * @param string $caller
	 */
	private function fetchForEachProperty( SelectQueryBuilder $qb, array $pids, string $caller ): IResultWrapper {
		if ( count( $pids ) === 1 ) {
			return $qb->andWhere( [ 'p_id' => $pids[0] ] )->caller( $caller )->fetchResultSet();
		}

		$union = $this->store->getConnection( 'mw.db' )->newUnionQueryBuilder()->all();

		foreach ( $pids as $pid ) {
			$union->add( ( clone $qb )->andWhere( [ 'p_id' => $pid ] ) );
		}

		return $union->caller( $caller )->fetchResultSet();
	}

	private function buildResultFromRow( $row, array $params ): array {
		$hash = '';
		$sortField = '';

		if ( isset( $params['fieldMap'][$params['fieldName']] ) ) {
			$sortField = $params['fieldMap'][$params['fieldName']];
		}

		// The separator keeps property 1 with value `23` apart from property 12 with value `3`
		if ( $params['isSubject'] ) {
			$hash = $params['propertyKey'] . '#';
		}

		// Matches the serialization format in the DIHandler for the specific
		// type, @see DataItemHandler::newFromDBKeys
		if ( $params['valueCount'] > 1 ) {
			$db_keys = [];

			// read the value fields from the current row
			for ( $i = 0; $i < $params['valueCount']; $i += 1 ) {
				$fieldname = "v$i";
				$db_keys[] = $row->$fieldname;
			}

			// Switch the `smw_sortkey` with `smw_sort` field to ensure that
			// DIWikiPage::setSortKey uses the `smw_sort` value
			if ( $params['valueCount'] == 6 ) {
				$db_keys[3] = $db_keys[5];
				unset( $db_keys[5] );
				$params['valueCount'] = 5;
			}

		} else {
			$db_keys = $row->v0;
		}

		// #Issue 615
		// If the iw field contains a redirect marker then remove it
		if (
			isset( $db_keys[2] ) && (
			$db_keys[2] === SMW_SQL3_SMWREDIIW ||
			$db_keys[2] === SMW_SQL3_SMWDELETEIW ) ) {
			$db_keys[2] = '';
		}

		// The hash prevents from inserting duplicate entries of the same content
		if ( $params['valueCount'] > 1 ) {
			$hash = md5( $hash . implode( '#', $db_keys ) );
		} else {
			$hash = md5( $hash . (string)$db_keys );
		}

		// Avoid issues with `$row->$sortField` containing other `#` as for
		// example in case of a subobject name
		if ( $sortField !== '' && is_string( $row->$sortField ) ) {
			$hash = mb_substr( str_replace( '#', '|', $row->$sortField ), 0, 32 ) . '#' . $hash;
		}

		// Further distinguish the values by the assigned subject id as in case
		// of the prefetch mode
		if ( isset( $row->s_id ) ) {
			$hash = $row->s_id . '#' . $hash;
		}

		$result = [ '', '' ];

		// Filter out any accidentally retrieved internal things (interwiki
		// starts with ":"):
		if ( $params['valueCount'] < 3 ||
			implode( '', (array)$params['fields'] ) !== FieldType::FIELD_ID ||
			$db_keys[2] === '' ||
			$db_keys[2][0] != ':' ) {

			if ( $params['isSubject'] ) {
				$result = [ $hash, [ $params['propertyKey'], $db_keys ] ];
			} else {
				$result = [ $hash, $db_keys ];
			}
		}

		return $result;
	}

	private function fetchPropertiesFromTable( $id, PropertyTableDefinition $propTable ) {
		$connection = $this->store->getConnection( 'mw.db' );

		return $connection->newSelectQueryBuilder()
			->from( $propTable->getName() )
			->join( SQLStore::ID_TABLE, 'p', 'p_id=p.smw_id' )
			->select( 'p_id' )
			->where( [ 's_id' => $id ] )
			->andWhere( $connection->expr( 'p.smw_iw', '!=', SMW_SQL3_SMWIW_OUTDATED ) )
			->andWhere( $connection->expr( 'p.smw_iw', '!=', SMW_SQL3_SMWDELETEIW ) )
			->distinct()
			->caller( __METHOD__ )
			->fetchResultSet();
	}

	private function reportDuplicate( array $params ): void {
		$this->logger->info(
			"Found duplicate entry for {params}",
			[
				'method' => __METHOD__,
				'role' => 'user',
				'params' => json_encode( $params )
			]
		);
	}

}
