<?php

namespace SMW\SQLStore;

use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\MediaWiki\Connection\Database;
use SMW\NamespaceExaminer;
use SMW\Services\ServicesFactory as ApplicationFactory;
use stdClass;

/**
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class PropertyTableIdReferenceFinder {

	/**
	 * @var Database
	 */
	private $connection;

	private NamespaceExaminer $namespaceExaminer;

	/**
	 * @var bool
	 */
	private $isCapitalLinks = true;

	/**
	 * @since 2.4
	 */
	public function __construct( private readonly SQLStore $store ) {
		$this->connection = $this->store->getConnection( 'mw.db' );
		$this->namespaceExaminer = ApplicationFactory::getInstance()->getNamespaceExaminer();
	}

	/**
	 * @note If $wgCapitalLinks is set false then it will avoid forcing the first
	 * letter of page titles (including included pages, images and categories)
	 * to capitals
	 *
	 * @since 2.4
	 *
	 * @param bool $isCapitalLinks
	 */
	public function isCapitalLinks( $isCapitalLinks ): void {
		$this->isCapitalLinks = $isCapitalLinks;
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 *
	 * @return DataItem|false
	 */
	public function tryToFindAtLeastOneReferenceForProperty( Property $property ) {
		$dataItem = $property->getDiWikiPage();

		$sid = $this->store->getObjectIds()->getSMWPageID(
			$dataItem->getDBkey(),
			$dataItem->getNamespace(),
			$dataItem->getInterwiki(),
			''
		);

		// Lets see if we have some lower/upper case matching for
		// when wgCapitalLinks setting was involved
		if ( !$this->isCapitalLinks && $sid == 0 ) {
			$sid = $this->store->getObjectIds()->getSMWPageID(
				lcfirst( $dataItem->getDBkey() ),
				$dataItem->getNamespace(),
				$dataItem->getInterwiki(),
				''
			);
		}

		return $this->findAtLeastOneActiveReferenceById( $sid );
	}

	/**
	 * @since 3.0
	 *
	 * @param int $id
	 *
	 * @return bool
	 */
	public function hasResidualPropertyTableReference( $id ): bool {
		if ( $id == SQLStore::FIXED_PROPERTY_ID_UPPERBOUND ) {
			return true;
		}

		return (bool)$this->findAtLeastOneActiveReferenceById( $id, false );
	}

	/**
	 * @since 2.4
	 *
	 * @param int $id
	 *
	 * @return bool
	 */
	public function hasResidualReferenceForId( $id ): bool {
		if ( $id == SQLStore::FIXED_PROPERTY_ID_UPPERBOUND ) {
			return true;
		}

		return (bool)$this->findAtLeastOneActiveReferenceById( $id );
	}

	/**
	 * @since 2.5
	 *
	 * @param int $id
	 *
	 * @return array
	 */
	public function searchAllTablesToFindAtLeastOneReferenceById( $id ): array {
		$references = [];

		foreach ( $this->store->getPropertyTables() as $proptable ) {
			$reference = false;

			$reference = $this->findReferenceByPropertyTable( $proptable, $id, false );
			if ( $reference !== false ) {
				$references[$proptable->getName()] = $reference;
			}
		}

		$reference = $this->findQueryLinksTableReferenceById( $id );
		if ( $reference !== false ) {
			$references[SQLStore::QUERY_LINKS_TABLE] = $reference;
		}

		return $references;
	}

	/**
	 * @since 2.4
	 *
	 * @param int $id
	 * @param bool $secondary_ref
	 *
	 * @return DataItem|false
	 */
	public function findAtLeastOneActiveReferenceById( $id, $secondary_ref = true ): DataItem|false {
		foreach ( $this->store->getPropertyTables() as $proptable ) {

			$reference = $this->findReferenceByPropertyTable( $proptable, $id, true );

			if ( $reference !== false ) {
				$reference = $this->store->getObjectIds()->getDataItemById( $reference->s_id );
			}

			if ( $reference instanceof DataItem ) {
				return $reference;
			}
		}

		if ( !$secondary_ref ) {
			return false;
		}

		$row = $this->findQueryLinksTableReferenceById( $id );

		if ( $row === false ) {
			return false;
		}

		return $this->store->getObjectIds()->getDataItemById( $row->s_id ) ?? false;
	}

	/**
	 * @param PropertyTableDefinition $proptable
	 * @param int $id
	 * @param bool $activeOnly Whether to ignore subjects without an entity or in a namespace without semantics.
	 * Redirects always count, so that none is left pointing at a removed entity.
	 */
	private function findReferenceByPropertyTable( $proptable, $id, bool $activeOnly ): stdClass|false {
		$row = false;

		if ( $proptable->usesIdSubject() ) {
			$row = $this->findSubject( $proptable, 's_id', $id, $activeOnly );
		}

		if ( $row !== false ) {
			return $row;
		}

		$fields = $proptable->getFields( $this->store );

		// Check whether an object reference exists or not
		if ( isset( $fields['o_id'] ) ) {
			$row = $proptable->usesIdSubject() ?
				$this->findSubject( $proptable, 'o_id', $id, $activeOnly ) :
				$this->findRedirectTo( $proptable, $id );
		}

		// If the property table is not a fixed table (== assigns a whole
		// table to a specific property with the p_id column being suppressed)
		// then check for the p_id field
		if ( $row === false && !$proptable->isFixedPropertyTable() ) {
			$row = $this->findSubject( $proptable, 'p_id', $id, $activeOnly );
		}

		return $row;
	}

	private function findSubject( $proptable, string $field, $id, bool $activeOnly ): stdClass|false {
		$queryBuilder = $this->connection->newSelectQueryBuilder()
			->select( [ 's_id' ] )
			->from( $proptable->getName() )
			->where( [ $field => $id ] )
			->caller( __METHOD__ );

		if ( $activeOnly ) {
			$namespaces = $this->namespaceExaminer->getSemanticNamespaces();

			if ( $namespaces === [] ) {
				return false;
			}

			$queryBuilder
				->join( SQLStore::ID_TABLE, null, 'smw_id = s_id' )
				->andWhere( [ 'smw_namespace' => $namespaces ] );
		}

		return $queryBuilder->fetchRow();
	}

	private function findRedirectTo( $proptable, $id ): stdClass|false {
		$row = $this->connection->newSelectQueryBuilder()
			->select( [ 's_title', 's_namespace' ] )
			->from( $proptable->getName() )
			->where( [ 'o_id' => $id ] )
			->caller( __METHOD__ )
			->fetchRow();

		if ( $row !== false ) {
			$row->s_id = $this->store->getObjectIds()->findRedirect( $row->s_title, $row->s_namespace );
		}

		return $row;
	}

	private function findQueryLinksTableReferenceById( $id ) {
		// If the query table contains a reference then we keep the object (could
		// be a subject, property, or printrequest) where in case the query is
		// removed the object will also loose its reference
		$row = $this->connection->newSelectQueryBuilder()
			->select( [ 's_id' ] )
			->from( SQLStore::QUERY_LINKS_TABLE )
			->where( [ 'o_id' => $id ] )
			->caller( __METHOD__ )
			->fetchRow();

		return $row;
	}

}
