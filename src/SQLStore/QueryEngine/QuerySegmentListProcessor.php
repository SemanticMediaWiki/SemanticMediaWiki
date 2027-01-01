<?php

namespace SMW\SQLStore\QueryEngine;

use RuntimeException;
use SMW\MediaWiki\Connection\Database;
use SMW\Query\Query;
use SMW\SQLStore\TableBuilder\TemporaryTableBuilder;

/**
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author Markus Krötzsch
 * @author Jeroen De Dauw
 * @author mwjames
 */
class QuerySegmentListProcessor {

	/**
	 * Array of arrays of executed queries, indexed by the temporary table names
	 * results were fed into.
	 */
	private array $executedQueries = [];

	/**
	 * Query mode copied from given query. Some submethods act differently when
	 * in Query::MODE_DEBUG.
	 *
	 * @var int
	 */
	private $queryMode = 0;

	private array $querySegmentList = [];

	public function __construct(
		private readonly Database $connection,
		private readonly TemporaryTableBuilder $temporaryTableBuilder,
		private readonly HierarchyTempTableBuilder $hierarchyTempTableBuilder,
	) {
	}

	/**
	 * @since 2.2
	 *
	 * @return array
	 */
	public function getExecutedQueries(): array {
		return $this->executedQueries;
	}

	/**
	 * @since 2.2
	 *
	 * @param &$querySegmentList
	 */
	public function setQuerySegmentList( &$querySegmentList ): void {
		$this->querySegmentList =& $querySegmentList;
	}

	/**
	 * @since 2.2
	 *
	 * @param int $queryMode
	 *
	 * @return void
	 */
	public function setQueryMode( $queryMode ): void {
		$this->queryMode = $queryMode;
	}

	/**
	 * Process stored queries and change store accordingly. The query obj is modified
	 * so that it contains non-recursive description of a select to execute for getting
	 * the actual result.
	 *
	 * @param int $id
	 *
	 * @throws RuntimeException
	 */
	public function process( $id ): void {
		$this->hierarchyTempTableBuilder->emptyHierarchyCache();
		$this->executedQueries = [];

		// Should never happen
		if ( !isset( $this->querySegmentList[$id] ) ) {
			throw new RuntimeException( "$id doesn't exist" );
		}

		$this->segment( $this->querySegmentList[$id] );
	}

	private function segment( QuerySegment &$query ): void {
		switch ( $query->type ) {
			case QuerySegment::Q_TABLE: // .
				$this->table( $query );
				break;
			case QuerySegment::Q_CONJUNCTION:
				$this->conjunction( $query );
				break;
			case QuerySegment::Q_DISJUNCTION:
				$this->disjunction( $query );
				break;
			case QuerySegment::Q_PROP_HIERARCHY:
			case QuerySegment::Q_CLASS_HIERARCHY: // make a saturated hierarchy
				$this->hierarchy( $query );
				break;
			case QuerySegment::Q_VALUE:
				break; // nothing to do
		}
	}

	/**
	 * Resolves normal queries with possible conjunctive subconditions
	 */
	private function table( QuerySegment &$query ): void {
		$query->ownWhere ??= (string)$query->where;

		foreach ( $query->components as $qid => $joinField ) {
			$subQuery = $this->querySegmentList[$qid];
			$this->segment( $subQuery );
			$alias = $subQuery->alias;

			if ( $subQuery->joinTable !== '' ) { // Join with jointable.joinfield
				$op = $subQuery->not ? '!' : '';

				$joinType = $subQuery->joinType ?: 'INNER';
				$t = $this->connection->tableName( $subQuery->joinTable ) . " AS $subQuery->alias";
				// If the alias is the same as the table name and if there is a prefix, MediaWiki does not declare the unprefixed alias
				$joinTable = $subQuery->joinTable === $subQuery->alias ? $this->connection->tableName( $subQuery->joinTable ) : $subQuery->joinTable;

				if ( $subQuery->from ) {
					$t = "($t $subQuery->from)";

					$alias = 'nested' . $subQuery->alias;
					$query->fromTables[$alias] = array_merge( $subQuery->fromTables, [ $subQuery->alias => $joinTable ] );
					$query->joinConditions = array_merge( $query->joinConditions, $subQuery->joinConditions );
				} else {
					$query->fromTables[$alias] = $joinTable;
				}
				$query->joinConditions[$alias] = [ $joinType . ' JOIN', "$joinField$op=" . $subQuery->joinfield ];

				$query->from .= " $joinType JOIN $t ON $joinField$op=" . $subQuery->joinfield;

				if ( $joinType === 'LEFT' ) {
					$query->where .= ( ( $query->where === '' ) ? '' : ' AND ' ) . '(' . $subQuery->joinfield . ' IS NULL)';
				}

			} elseif ( $subQuery->joinfield !== '' ) { // Require joinfield as "value" via WHERE.
				$condition = '';

				if ( $subQuery->null === true ) {
						$condition .= ( $condition ? ' OR ' : '' ) . "$joinField IS NULL";
				} else {
					foreach ( $subQuery->joinfield as $value ) {
						$op = $subQuery->not ? '!' : '';
						$condition .= ( $condition ? ' OR ' : '' ) . "$joinField$op=" . $this->connection->addQuotes( $value );
					}
				}

				if ( count( $subQuery->joinfield ) > 1 ) {
					$condition = "($condition)";
				}

				$query->where .= ( ( $query->where === '' || $subQuery->where === null ) ? '' : ' AND ' ) . $condition;
				$query->ownWhere .= ( $query->ownWhere === '' ? '' : ' AND ' ) . $condition;
				$query->from .= $subQuery->from;
				$query->fromTables = array_merge( $query->fromTables, $subQuery->fromTables );
				$query->joinConditions = array_merge( $query->joinConditions, $subQuery->joinConditions );
			} else { // interpret empty joinfields as impossible condition (empty result)
				$query->joinfield = ''; // make whole query false
				$query->joinTable = '';
				$query->where = '';
				$query->from = '';
				$query->fromTables = [];
				$query->joinConditions = [];
				break;
			}

			if ( $subQuery->where !== '' && $subQuery->where !== null ) {
				if ( $subQuery->joinType === 'LEFT' || $subQuery->joinType == 'LEFT OUTER' ) {
					$query->from .= ' AND (' . $subQuery->where . ')';
					$query->joinConditions[$alias][1] .= ' AND (' . $subQuery->where . ')';
				} else {
					$query->where .= ( ( $query->where === '' ) ? '' : ' AND ' ) . '(' . $subQuery->where . ')';
				}
			}
		}

		$query->components = [];
	}

	private function conjunction( QuerySegment &$query ): void {
		reset( $query->components );

		// Pick one subquery as the anchor that the remaining conjuncts are
		// joined onto. A component that owns a join table is ideal. Otherwise
		// prefer a non-value component: a nested conjunction or disjunction
		// resolves to a real table on its first processing pass, after which
		// the other conjuncts join onto it correctly. A Q_VALUE has no join
		// table and its processing ignores appended components, so anchoring
		// on it silently drops all the other conjuncts, for example a concept
		// combined with a single-page restriction (#6994). Fall back to the
		// last component only when every component is a bare value restriction.
		$key = false;
		$nonValueKey = false;
		$lastKey = false;

		foreach ( $query->components as $qkey => $qid ) {
			$lastKey = $qkey;

			if ( $this->querySegmentList[$qkey]->joinTable !== '' ) {
				$key = $qkey;
				break;
			}

			if ( $nonValueKey === false && $this->querySegmentList[$qkey]->type !== QuerySegment::Q_VALUE ) {
				$nonValueKey = $qkey;
			}
		}

		if ( $key === false ) {
			$key = $nonValueKey !== false ? $nonValueKey : $lastKey;
		}

		$result = $this->querySegmentList[$key];
		unset( $query->components[$key] );

		// Execute it first (may change jointable and joinfield, e.g. when
		// making temporary tables)
		$this->segment( $result );

		// ... and append to this query the remaining queries.
		foreach ( $query->components as $qid => $joinfield ) {
			$result->components[$qid] = $result->joinfield;
		}

		// Second execute, now incorporating remaining conditions.
		$this->segment( $result );
		$query = $result;
	}

	private function disjunction( QuerySegment &$query ): void {
		$execute = $this->queryMode !== Query::MODE_NONE;

		// First, so that cleanUp() also covers a table whose creation failed halfway
		$this->executedQueries[$query->alias] = [];

		if ( $execute ) {
			// TemporaryTableBuilder applies tableName() internally, so pass
			// the bare alias here. The raw INSERT...SELECT below keeps its
			// own tableName() call for the same physical name.
			$this->temporaryTableBuilder->create( $query->alias );
		}

		foreach ( $query->components as $qid => $joinField ) {
			$subQuery = $this->querySegmentList[$qid];
			$this->segment( $subQuery );

			if ( $subQuery->joinTable !== '' ) {
				// Diagnostic log entry: canonical MySQL-style form describing
				// the logical operation. The real execution is a non-locking
				// SELECT followed by literal INSERTs (below); this single line
				// keeps the debug log readable. Emitting a raw
				// "INSERT IGNORE ... SELECT" for execution broke SQLite and
				// PostgreSQL (#6979).
				$this->executedQueries[$query->alias][] = 'INSERT IGNORE INTO ' .
					$this->connection->tableName( $query->alias ) .
					" SELECT $subQuery->joinfield FROM " . $this->connection->tableName( $subQuery->joinTable ) .
					" AS $subQuery->alias $subQuery->from" . ( $subQuery->where ? " WHERE $subQuery->where" : '' );

				if ( $execute ) {
					// Read the disjunct's matching ids with a plain, non-locking
					// SELECT and re-insert them as literals, rather than a
					// locking insertSelect(). insertSelect() routes through
					// core's generic path on web requests (and on CLI unless a
					// native INSERT...SELECT is replication-safe), which appends
					// FOR UPDATE and takes exclusive next-key locks on the
					// *persistent* property tables a leaf disjunct reads
					// (smw_fpt_inst, smw_di_wikipage) merely to fill a
					// session-local temp table; under concurrent writes those
					// surface as Error 1205 lock-wait timeouts / Error 1213
					// deadlocks (#7007). A standalone SELECT is a non-locking
					// snapshot read on every path; this mirrors the
					// HierarchyTempTableBuilder fix (#7004). It runs on the
					// primary because a nested disjunct's source is a
					// session-local temp table that exists only there.
					//
					// The structured $fromTables/$joinConditions (kept in
					// parallel with the raw $from by table()) build portable
					// SQL, matching the insertSelect() they replace (#6987). The
					// source table list mirrors QueryEngine's final SELECT: the
					// anchor table/alias prepended to the accumulated
					// fromTables; rawTables() reproduces insertSelect()'s
					// handling of that array, including nested join groups.
					$ids = $this->connection->newPrimarySelectQueryBuilder()
						->rawTables( array_merge( [ $subQuery->alias => $subQuery->joinTable ], $subQuery->fromTables ) )
						->select( $subQuery->joinfield )
						->where( ( $subQuery->where !== '' && $subQuery->where !== null ) ? $subQuery->where : [] )
						->joinConds( $subQuery->joinConditions )
						->caller( __METHOD__ )
						->fetchFieldValues();

					// A row can be reached under several joins; dedupe so the
					// literal INSERT stays compact (INSERT IGNORE drops the
					// duplicates anyway).
					$ids = array_unique( array_map( 'intval', $ids ) );

					// INSERT the ids as literals in bounded batches so a very
					// large disjunct cannot produce an oversized statement
					// (max_allowed_packet). ignore() emits the platform-correct
					// verb (INSERT IGNORE / INSERT OR IGNORE / ON CONFLICT DO
					// NOTHING).
					foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
						$insertBuilder = $this->connection->newInsertQueryBuilder()
							->insertInto( $query->alias )
							->ignore()
							->caller( __METHOD__ );

						foreach ( $chunk as $id ) {
							$insertBuilder->row( [ 'id' => $id ] );
						}

						$insertBuilder->execute();
					}
				}
			} elseif ( $subQuery->joinfield !== '' ) {
				// NOTE: this works only for single "unconditional" values without further
				// WHERE or FROM. The execution must take care of not creating any others.

				// Diagnostic log entry: canonical form (MW core emits the
				// platform-correct verb — INSERT IGNORE / OR IGNORE /
				// ON CONFLICT DO NOTHING — when ->ignore() is set).
				$values = '';
				foreach ( $subQuery->joinfield as $value ) {
					$values .= ( $values ? ',' : '' ) . '(' . $this->connection->addQuotes( $value ) . ')';
				}
				$this->executedQueries[$query->alias][] =
					'INSERT IGNORE INTO ' . $this->connection->tableName( $query->alias ) . " (id) VALUES $values";

				if ( $execute ) {
					$insertBuilder = $this->connection->newInsertQueryBuilder()
						->insertInto( $query->alias )
						->ignore()
						->caller( __METHOD__ );
					foreach ( $subQuery->joinfield as $value ) {
						$insertBuilder->row( [ 'id' => $value ] );
					}
					$insertBuilder->execute();
				}
			} // else: interpret empty joinfields as impossible condition (empty result), ignore
		}

		$query->type = QuerySegment::Q_TABLE;
		$query->where = '';
		$query->components = [];

		$query->joinTable = $query->alias;
		$query->joinfield = "$query->alias.id";
		$query->sortfields = []; // Make sure we got no sortfields.

		// TODO: currently this eliminates sortkeys, possibly keep them (needs
		// different temp table format though, maybe not such a good thing to do)
	}

	/**
	 * Find subproperties or subcategories. This may require iterative computation,
	 * and temporary tables are used in many cases.
	 *
	 * @param QuerySegment &$query
	 */
	private function hierarchy( QuerySegment &$query ): void {
		$type = '';
		switch ( $query->type ) {
			case QuerySegment::Q_PROP_HIERARCHY:
				$type = 'property';
				break;
			case QuerySegment::Q_CLASS_HIERARCHY:
				$type = 'class';
				break;
		}

		[ $smwtable, $depth ] = $this->hierarchyTempTableBuilder->getTableDefinitionByType(
			$type
		);

		// An individual depth was annotated as part of the query
		if ( $query->depth !== null ) {
			$depth = $query->depth;
		}

		if ( $depth <= 0 ) { // treat as value, no recursion
			$query->type = QuerySegment::Q_VALUE;
			return;
		}

		$values = '';
		$valuecond = '';

		foreach ( $query->joinfield as $value ) {
			$values .= ( $values ? ',' : '' ) . '(' . $this->connection->addQuotes( $value ) . ')';
			$valuecond .= ( $valuecond ? ' OR ' : '' ) . 'o_id=' . $this->connection->addQuotes( $value );
		}

		// Try to save time (SELECT is cheaper than creating/dropping 3 temp tables):
		$row = $this->connection->newSelectQueryBuilder()
			->select( 's_id' )
			->from( $smwtable )
			->where( [ 'o_id' => $query->joinfield ] )
			->caller( __METHOD__ )
			->fetchRow();

		if ( !$row ) { // no subobjects, we are done!
			$query->type = QuerySegment::Q_VALUE;
			return;
		}

		$this->executedQueries[$query->alias] = [
			"Recursively computed hierarchy for element(s) $values.",
			'SELECT s_id FROM ' . $this->connection->tableName( $smwtable ) . " WHERE $valuecond LIMIT 1"
		];

		$query->joinTable = $query->alias;
		$query->joinfield = "$query->alias.id";

		// Pass the bare alias: HierarchyTempTableBuilder routes it through
		// TemporaryTableBuilder (which applies the prefix internally) and
		// MW core's insertSelect() (which also applies the prefix).
		$this->hierarchyTempTableBuilder->fillTempTable(
			$type,
			$query->alias,
			$values,
			$depth
		);
	}

	/**
	 * After querying, make sure no temporary database tables are left.
	 *
	 * @todo I might be better to keep the tables and possibly reuse them later
	 * on. Being temporary, the tables will vanish with the session anyway.
	 */
	public function cleanUp(): void {
		foreach ( $this->executedQueries as $table => $log ) {
			// TemporaryTableBuilder applies tableName() internally; pass the
			// bare alias key.
			$this->temporaryTableBuilder->drop( $table );
		}
	}

}
