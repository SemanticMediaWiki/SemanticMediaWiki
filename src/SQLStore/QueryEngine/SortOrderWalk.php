<?php

declare( strict_types = 1 );

namespace SMW\SQLStore\QueryEngine;

use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\SQLStore;
use Wikimedia\Rdbms\IResultWrapper;
use Wikimedia\Rdbms\Platform\ISQLPlatform;

/**
 * Answers queries that match a large share of the wiki without collecting all matches: it checks pages in sort order
 * until it has enough results
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class SortOrderWalk {

	public function __construct(
		private readonly Database $connection,
		private readonly SubqueryQueryBuilder $subqueryQueryBuilder,
		private readonly SortOrderWalkPlanner $planner,
	) {
	}

	/**
	 * @param QuerySegment $root
	 * @param array $sqlOptions
	 * @param QuerySegment[] $querySegmentList
	 *
	 * @return IResultWrapper|null null when the regular query has to run
	 */
	public function fetchResults( QuerySegment $root, array $sqlOptions, array $querySegmentList ): ?IResultWrapper {
		$sql = $this->buildSQL( $root, $sqlOptions, $querySegmentList );

		return $sql === null ? null : $this->run( $sql, $sqlOptions['LIMIT'] );
	}

	private function run( string $sql, int $limit ): ?IResultWrapper {
		$results = $this->connection->readQuery( $sql, __METHOD__, ISQLPlatform::QUERY_CHANGE_NONE );

		return $results->numRows() === $limit ? $results : null;
	}

	/**
	 * Runs the walk, as only its results tell whether it answers the query
	 *
	 * @param QuerySegment $root
	 * @param array $sqlOptions
	 * @param QuerySegment[] $querySegmentList
	 *
	 * @return string|null null when the regular query has to run
	 */
	public function findAnsweringSQL( QuerySegment $root, array $sqlOptions, array $querySegmentList ): ?string {
		$sql = $this->buildSQL( $root, $sqlOptions, $querySegmentList );

		return $sql === null || $this->run( $sql, $sqlOptions['LIMIT'] ) === null ? null : $sql;
	}

	/**
	 * @param QuerySegment $root
	 * @param array $sqlOptions
	 * @param QuerySegment[] $querySegmentList
	 */
	private function buildSQL( QuerySegment $root, array $sqlOptions, array $querySegmentList ): ?string {
		if ( !$this->connection->isType( 'mysql' ) || $root->joinTable !== SQLStore::ID_TABLE || $root->from === '' ) {
			return null;
		}

		$sortSegment = $this->findSortSegment( $root, trim( $sqlOptions['ORDER BY'] ?? '' ), $querySegmentList );

		if ( $sortSegment === null ) {
			return null;
		}

		$candidateLimit = $this->planner->getCandidateLimit( $root, $sqlOptions, $sortSegment );

		if ( $candidateLimit === 0 ) {
			return null;
		}

		return $this->subqueryQueryBuilder->buildSortOrderWalkSQL( $root, $sqlOptions, $sortSegment, $candidateLimit );
	}

	/**
	 * @param QuerySegment $root
	 * @param string $orderBy
	 * @param QuerySegment[] $querySegmentList
	 */
	private function findSortSegment( QuerySegment $root, string $orderBy, array $querySegmentList ): ?QuerySegment {
		if ( preg_match( '/^(?:ids)?(t\d+)\.(\w+) (?:ASC|DESC)$/', $orderBy, $matches ) !== 1 ) {
			return null;
		}

		[ , $alias, $column ] = $matches;

		if ( $alias === $root->alias ) {
			return $column === 'smw_sort' ? $root : null;
		}

		foreach ( $querySegmentList as $segment ) {
			if ( $segment->alias === $alias ) {
				return $this->hasCandidates( $root, $segment ) ? $segment : null;
			}
		}

		return null;
	}

	private function hasCandidates( QuerySegment $root, QuerySegment $segment ): bool {
		return $segment->type === QuerySegment::Q_TABLE &&
			$segment->joinType === '' &&
			!$segment->not &&
			$this->selectsOneProperty( $root, $segment ) &&
			!$this->hasConditionOnLinkedPage( $root, $segment ) &&
			$this->describesResultPages( $root, $segment->alias );
	}

	/**
	 * Whether the candidates are rows of the sort property only. Built-in properties such as Modification date have a
	 * table of their own. The subproperties of a property are in another table, which the candidates are not joined with.
	 */
	private function selectsOneProperty( QuerySegment $root, QuerySegment $segment ): bool {
		return (string)$segment->ownWhere !== '' || !str_contains( $root->from, " ON {$segment->alias}.p_id=" );
	}

	/**
	 * Such a condition is often about the very names that the query sorts by, so that the matches come last
	 */
	private function hasConditionOnLinkedPage( QuerySegment $root, QuerySegment $segment ): bool {
		return $segment->sortLinkField !== null &&
			str_contains( $root->from, " ON {$segment->alias}.{$segment->sortLinkField}=" );
	}

	/**
	 * Whether the rows of a table belong to the pages that the query returns. Those of a property chain belong to the
	 * pages that these link to.
	 */
	private function describesResultPages( QuerySegment $root, string $alias ): bool {
		if ( str_contains( $root->from, " ON {$root->alias}.smw_id=$alias.s_id" ) ) {
			return true;
		}

		return preg_match( "/ ON (t\\d+)\\.s_id=$alias\\.s_id\\b/", $root->from, $matches ) === 1 &&
			$this->describesResultPages( $root, $matches[1] );
	}

}
