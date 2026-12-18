<?php

namespace SMW\SQLStore\QueryDependency;

use Psr\Log\LoggerAwareTrait;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Connection\Database;
use SMW\SQLStore\SQLStore;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class DependencyLinksTableUpdater {

	use LoggerAwareTrait;

	private static array $updateList = [];

	/**
	 * @since 2.4
	 */
	public function __construct( private Store $store ) {
	}

	/**
	 * @since 2.4
	 *
	 * @return Store
	 */
	public function getStore(): Store {
		return $this->store;
	}

	/**
	 * @since 2.4
	 */
	public function clear(): void {
		self::$updateList = [];
	}

	/**
	 * @since 2.4
	 *
	 * @param int $sid
	 * @param array|null $dependencyList
	 */
	public function addToUpdateList( $sid, ?array $dependencyList = null ) {
		if ( $sid == 0 || $dependencyList === null || $dependencyList === [] ) {
			return null;
		}

		if ( !isset( self::$updateList[$sid] ) ) {
			self::$updateList[$sid] = $dependencyList;
			return self::$updateList[$sid];
		}

		self::$updateList[$sid] = array_merge( self::$updateList[$sid], $dependencyList );
	}

	/**
	 * @since 2.4
	 */
	public function doUpdate(): void {
		foreach ( self::$updateList as $sid => $dependencyList ) {

			if ( $dependencyList === [] ) {
				continue;
			}

			$this->updateDependencyList( $sid, $dependencyList );
			self::$updateList[$sid] = [];
		}
	}

	/**
	 * @since 2.4
	 *
	 * @param array $deleteIdList
	 */
	public function deleteDependenciesFromList( array $deleteIdList ): void {
		$this->logger->info(
			'QueryDependency Delete dependencies: {list}',
			[
				'method' => __METHOD__,
				'role' => 'developer',
				'list' => json_encode( $deleteIdList )
			]
		);

		$connection = $this->store->getConnection( 'mw.db' );
		$connection->beginAtomicTransaction( __METHOD__ );

		$connection->newDeleteQueryBuilder()
			->deleteFrom( SQLStore::QUERY_LINKS_TABLE )
			->where( [ 's_id' => $deleteIdList ] )
			->caller( __METHOD__ )
			->execute();

		$connection->endAtomicTransaction( __METHOD__ );
	}

	/**
	 * @since 2.4
	 *
	 * @param int $sid
	 * @param array $dependencyList
	 *
	 * @return void
	 */
	private function updateDependencyList( int|string $sid, array $dependencyList ): void {
		$connection = $this->store->getConnection( 'mw.db' );
		$connection->beginAtomicTransaction( __METHOD__ );

		$connection->newUpdateQueryBuilder()
			->update( SQLStore::ID_TABLE )
			->set( [ 'smw_touched' => $connection->timestamp() ] )
			->where( [ 'smw_id' => $sid ] )
			->caller( __METHOD__ )
			->execute();

		$this->replaceChangedLinks( $connection, $sid, $dependencyList );

		$connection->endAtomicTransaction( __METHOD__ );
	}

	private function replaceChangedLinks( Database $connection, int|string $sid, array $dependencyList ): void {
		$dependencyIds = $this->getDependencyIds( $dependencyList );
		$storedDependencyIds = $this->getStoredDependencyIds( $connection, $sid );

		if ( $dependencyIds === $storedDependencyIds ) {
			return;
		}

		// A DELETE that matches no rows still locks the index gap the INSERT
		// below writes into, which lets two requests deadlock each other
		if ( $storedDependencyIds !== [] ) {
			$connection->newDeleteQueryBuilder()
				->deleteFrom( SQLStore::QUERY_LINKS_TABLE )
				->where( [ 's_id' => $sid ] )
				->caller( __METHOD__ )
				->execute();
		}

		if ( $dependencyIds === [] ) {
			return;
		}

		$this->logger->info(
			'QueryDependency Table insert: {id} ID',
			[
				'method' => __METHOD__,
				'role' => 'developer',
				'id' => $sid
			]
		);

		$connection->newInsertQueryBuilder()
			->insertInto( SQLStore::QUERY_LINKS_TABLE )
			->ignore()
			->rows( array_map( static fn ( int $oid ) => [ 's_id' => $sid, 'o_id' => $oid ], $dependencyIds ) )
			->caller( __METHOD__ )
			->execute();
	}

	/**
	 * @return int[] sorted, without duplicates
	 */
	private function getDependencyIds( array $dependencyList ): array {
		$dependencyIds = [];

		foreach ( $dependencyList as $dependency ) {

			if ( !$dependency instanceof WikiPage ) {
				continue;
			}

			$oid = $this->getId( $dependency );

			// If the ID_TABLE didn't contained an valid ID then we create one ourselves
			// to ensure that object entities are tracked from the start
			// This can happen when a query is added with object reference that have not
			// yet been referenced as annotation and therefore do not recognized as
			// value annotation
			if ( $oid < 1 ) {
				$oid = $this->createId( $dependency );

				if ( $oid < 1 ) {
					continue;
				}
			}

			$dependencyIds[] = $oid;
		}

		$dependencyIds = array_unique( $dependencyIds );
		sort( $dependencyIds );

		return $dependencyIds;
	}

	/**
	 * Reads without locking, since a locking read would lock the same index gap as a DELETE
	 * that matches no rows. Two requests that store the first links of a query at once can
	 * therefore both insert them. Where the `db-primary-keys` profile gives the table a primary
	 * key, the second INSERT ignores them. Elsewhere the duplicated rows count as a change, so
	 * the next update rewrites them.
	 *
	 * @return int[] sorted, with duplicates kept
	 */
	private function getStoredDependencyIds( Database $connection, int|string $sid ): array {
		$dependencyIds = array_map(
			'intval',
			$connection->newPrimarySelectQueryBuilder()
				->select( 'o_id' )
				->from( SQLStore::QUERY_LINKS_TABLE )
				->where( [ 's_id' => $sid ] )
				->caller( __METHOD__ )
				->fetchFieldValues()
		);

		sort( $dependencyIds );

		return $dependencyIds;
	}

	/**
	 * @since 2.4
	 *
	 * @param WikiPage $subject
	 * @param string $subobjectName
	 *
	 * @return int
	 */
	public function getId( WikiPage $subject, $subobjectName = '' ) {
		if ( $subobjectName !== '' ) {
			$subject = new WikiPage(
				$subject->getDBkey(),
				$subject->getNamespace(),
				$subject->getInterwiki(),
				$subobjectName
			);
		}

		$id = $this->store->getObjectIds()->getId(
			$subject
		);

		return $id;
	}

	/**
	 * @since 2.4
	 *
	 * @param WikiPage $subject
	 * @param string $subobjectName
	 */
	public function createId( WikiPage $subject, string $subobjectName = '' ) {
		$id = $this->store->getObjectIds()->makeSMWPageID(
			$subject->getDBkey(),
			$subject->getNamespace(),
			$subject->getInterwiki(),
			$subobjectName,
			false
		);

		$this->logger->info(
			'QueryDependency Table update: new {id} ID; {origin}',
			[
				'method' => __METHOD__,
				'role' => 'developer',
				'id' => $id,
				'origin' => $subject->getHash() . $subobjectName
			]
		);

		return $id;
	}

}
