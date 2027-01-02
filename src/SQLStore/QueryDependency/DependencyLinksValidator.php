<?php

namespace SMW\SQLStore\QueryDependency;

use Psr\Log\LoggerAwareTrait;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\SQLStore\SQLStore;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class DependencyLinksValidator {

	use LoggerAwareTrait;

	private bool $checkDependencies = false;

	/**
	 * @var array
	 */
	private array $checkedDependencies = [];

	/**
	 * @since 3.1
	 */
	public function __construct( private Store $store ) {
	}

	/**
	 * @since 3.1
	 *
	 * @param bool $checkDependencies
	 */
	public function setCheckDependencies( $checkDependencies ): void {
		$this->checkDependencies = (bool)$checkDependencies;
	}

	/**
	 * @since 3.1
	 *
	 * @return bool
	 */
	public function canCheckDependencies(): bool {
		return $this->checkDependencies;
	}

	/**
	 * @since 3.1
	 *
	 * @return array
	 */
	public function getCheckedDependencies(): array {
		return $this->checkedDependencies;
	}

	/**
	 * The question to be answered by this method is whether any embedded query
	 * for subject X contains dependencies (those entities that are part of a query
	 * either as result subject, property, condition, or printrequest) that were
	 * updated recently or not . "Updated recently" refers to those entities that
	 * have a more recent `smw_touched` than the query that holds the reference.
	 *
	 * Subject X
	 *   -> contains Query Y (last touched 12:00)
	 *      -> contains result subject Foo (last touched 12:05)
	 *         -> since Foo is "younger" it could contain new/altered assignments
	 *            (e.g. display title changed, sortkey altered, was deleted etc.)
	 *             -> represents a likelihood of being outdated therefore it is
	 *                categorized as a archaic dependency to X/Y
	 *
	 * @since 3.1
	 *
	 * @param WikiPage $subject
	 *
	 * @return bool
	 */
	public function hasArchaicDependencies( WikiPage $subject ): bool {
		$this->checkedDependencies = [];

		if ( !$this->checkDependencies ) {
			return false;
		}

		$proptables = $this->store->getPropertyTables();
		$propertyTableInfoFetcher = $this->store->getPropertyTableInfoFetcher();

		$tableid = $propertyTableInfoFetcher->findTableIdForProperty(
			new Property( '_ASK' )
		);

		if ( !isset( $proptables[$tableid] ) ) {
			return false;
		}

		$connection = $this->store->getConnection( 'mw.db' );

		// Find queries related to the subject, and its touched
		//
		// SELECT v.smw_id,v.smw_touched FROM "smw_fpt_ask"
		// INNER JOIN smw_object_ids AS p ON ((s_id=p.smw_id))
		// INNER JOIN smw_object_ids AS v ON ((o_id=v.smw_id))
		// WHERE p.smw_hash = 'xxx' AND (p.smw_iw!=':smw') AND (p.smw_iw!=':smw-delete')
		$rows = $connection->newSelectQueryBuilder()
			->select( [ 'v.smw_id', 'v.smw_subobject', 'v.smw_touched' ] )
			->from( $proptables[$tableid]->getName() )
			->join( SQLStore::ID_TABLE, 'p', [ 's_id=p.smw_id' ] )
			->join( SQLStore::ID_TABLE, 'v', [ 'o_id=v.smw_id' ] )
			->where( [
				'p.smw_hash' => $connection->escape_bytea( $subject->getSha1() ),
				$connection->expr( 'p.smw_iw', '!=', SMW_SQL3_SMWIW_OUTDATED ),
				$connection->expr( 'p.smw_iw', '!=', SMW_SQL3_SMWDELETEIW ),
			] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$list = [];
		$touched = 0;

		// Find the latest touched and related IDs
		foreach ( $rows as $k => $row ) {

			if ( $row->smw_touched > $touched ) {
				$touched = $row->smw_touched;
			}

			$list[] = $row->smw_id;
			$this->checkedDependencies[] = $row->smw_subobject;
		}

		if ( $list === [] ) {
			return false;
		}

		// Check the links table for a list of entities associated with selected
		// queries for any reference object that has a more recent touched than
		// the query (meaning something changed an entity reference with the com
		// current query is holding an outdated reference === containing an
		// "older" view of the data)
		//
		// SELECT smw_id FROM "smw_object_ids"
		// INNER JOIN smw_query_links AS p ON ((p.o_id=smw_id))
		// WHERE p.s_id = '18341' AND (smw_touched > '2019-01-08 17:45:03')
		// LIMIT 1
		$conditions = [
			'p.s_id' => $list,
			'smw_touched > ' . $connection->addQuotes( $touched ),
		];

		if ( $this->clearsItsOwnRenderings( $subject ) ) {
			$conditions[] = $connection->expr( 'smw_title', '!=', $subject->getDBkey() )
				->or( 'smw_namespace', '!=', $subject->getNamespace() );
		}

		$row = $connection->newSelectQueryBuilder()
			->select( [ 'smw_id' ] )
			->from( SQLStore::ID_TABLE )
			->join( SQLStore::QUERY_LINKS_TABLE, 'p', [ 'p.o_id=smw_id' ] )
			->where( $conditions )
			->caller( __METHOD__ )
			->fetchRow();

		// Something matched? If yes, an outdated reference was detected and we
		// use this as a decision parameter to declare a "archaic" dependency (or
		// staleness) state for the subject in question (the actual state of any
		// particular entity is unimportant, only the likelihood of being outdated
		// is enough) to force queries to be re-evaluated by signaling the parser
		// cache to be evicted so that embedded queries are refreshed together
		// with the links table and their outdated dependencies.
		//
		// We don't have any interest in any specific entities that may have been
		// the trigger only that there is a significant probability.
		return $row !== false;
	}

	/**
	 * Storing the data of a page follows its rendering, and clears the parser cache when its queries can show the
	 * change, unless smwgAutoRefreshSubject is off. Other pages that use a property or a category change it as well,
	 * and clear only their own renderings.
	 */
	private function clearsItsOwnRenderings( WikiPage $subject ): bool {
		return $this->store->getOption( 'smwgAutoRefreshSubject' ) &&
			!in_array( $subject->getNamespace(), [ SMW_NS_PROPERTY, NS_CATEGORY ] );
	}

}
