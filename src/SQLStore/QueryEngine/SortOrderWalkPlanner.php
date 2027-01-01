<?php

declare( strict_types = 1 );

namespace SMW\SQLStore\QueryEngine;

use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\SQLStore;
use stdClass;
use Wikimedia\Rdbms\Platform\ISQLPlatform;

/**
 * Decides whether a query matches enough pages for a SortOrderWalk to beat the regular query
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class SortOrderWalkPlanner {

	/**
	 * Matches below which the regular query takes a few milliseconds at most
	 */
	private const MIN_MATCHES = 2000;

	/**
	 * Limits the work lost when the walk finds too few results: checking a candidate costs about as much as the regular
	 * query spends on two matches
	 */
	private const MATCHES_PER_CANDIDATE = 5;

	/**
	 * How many more candidates to check than it takes when matches are spread evenly over the sort order
	 */
	private const SPREAD_MARGIN = 10;
	private const MIN_SPREAD_MARGIN = 2;

	/**
	 * Skips the pages before the first match, such as those of another name prefix, for a small part of what the regular
	 * query costs
	 */
	private const MATCHES_PER_FREE_CANDIDATE = 50;

	/**
	 * Sorting by linked pages starts with collecting every page that the property links to, however few candidates are
	 * checked. That takes longer than the regular query when the property has many more links than there are matches.
	 */
	private const LINKS_PER_MATCH = 2;

	public function __construct(
		private readonly Database $connection,
		private readonly SubqueryQueryBuilder $subqueryQueryBuilder,
	) {
	}

	/**
	 * @return int The number of candidates to check at most, 0 when the regular query has to run
	 */
	public function getCandidateLimit( QuerySegment $root, array $sqlOptions, QuerySegment $sortSegment ): int {
		// Its index only finds all members of a concept, which would be read for every candidate
		if ( str_contains( $root->from, SQLStore::CONCEPT_CACHE_TABLE ) ) {
			return 0;
		}

		$sortsByLinkedPages = $sortSegment->sortLinkField !== null;

		// MySQL's estimates are too far off to tell when this pays off
		if ( $sortsByLinkedPages && !$this->isMariaDB() ) {
			return 0;
		}

		$matches = $this->estimateCollectedMatches( $root, $sqlOptions );

		if ( $matches < self::MIN_MATCHES ) {
			return 0;
		}

		if ( $sortsByLinkedPages && !$this->canCollectLinkedPages( $root, $sortSegment, $matches ) ) {
			return 0;
		}

		$neededResults = $sqlOptions['LIMIT'] + ( $sqlOptions['OFFSET'] ?? 0 );
		$evenlySpread = $neededResults * max( 1, $this->countEntities() / $matches );
		$affordable = intdiv( $matches, self::MATCHES_PER_CANDIDATE );

		if ( $affordable < self::MIN_SPREAD_MARGIN * $evenlySpread ) {
			return 0;
		}

		return (int)min(
			$affordable,
			max( self::SPREAD_MARGIN * $evenlySpread, $matches / self::MATCHES_PER_FREE_CANDIDATE )
		);
	}

	private function canCollectLinkedPages( QuerySegment $root, QuerySegment $sortSegment, int $matches ): bool {
		// The estimate counts all rows that are compared with a pattern as matches. When few of them match, collecting
		// the linked pages takes longer than the regular query.
		if ( str_contains( $root->where, ' LIKE ' ) ) {
			return false;
		}

		$links = $this->estimateRows( $this->subqueryQueryBuilder->buildPropertyRowsSQL( $sortSegment ) );

		return $links <= self::LINKS_PER_MATCH * $matches;
	}

	private function estimateRows( string $sql ): int {
		return (int)( $this->explain( $sql )[0]->rows ?? 0 );
	}

	/**
	 * The matches that the database expects to collect before the regular query can return any, which decide what that
	 * query costs
	 */
	private function estimateCollectedMatches( QuerySegment $root, array $sqlOptions ): int {
		if ( $this->isMariaDB() ) {
			return $this->estimateRows( $this->subqueryQueryBuilder->buildMatchSQL( $root ) );
		}

		$plan = $this->explain( $this->subqueryQueryBuilder->buildMatchingPagesSQL( $root, $sqlOptions ) );

		return $this->sortsMatches( $plan ) ? (int)$plan[0]->rows : 0;
	}

	/**
	 * MariaDB collects all matches for a DISTINCT, even where its plan shows that it reads them in sort order. MySQL
	 * stops at the LIMIT then.
	 */
	private function isMariaDB(): bool {
		$version = implode( ' ', $this->connection->getInfo() );

		return str_contains( $version, 'MariaDB' ) || str_contains( $version, '-maria-' );
	}

	/**
	 * @return stdClass[]
	 */
	private function explain( string $sql ): array {
		return iterator_to_array(
			$this->connection->readQuery( "EXPLAIN $sql", __METHOD__, ISQLPlatform::QUERY_CHANGE_NONE ),
			false
		);
	}

	/**
	 * @param stdClass[] $plan
	 */
	private function sortsMatches( array $plan ): bool {
		foreach ( $plan as $step ) {
			if ( str_contains( $step->Extra ?? '', 'Using filesort' ) ) {
				return true;
			}
		}

		return false;
	}

	private function countEntities(): int {
		return (int)$this->connection->newSelectQueryBuilder()
			->select( 'MAX(smw_id)' )
			->from( SQLStore::ID_TABLE )
			->caller( __METHOD__ )
			->fetchField();
	}

}
