<?php

namespace SMW\SQLStore\Lookup;

use MediaWiki\Message\Message;
use RuntimeException;
use SMW\DataItems\DataItem;
use SMW\DataItems\Error;
use SMW\DataItems\Property;
use SMW\Exception\PropertyLabelNotResolvedException;
use SMW\Lookup\ListLookup;
use SMW\RequestOptions;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use Wikimedia\Rdbms\IResultWrapper;

/**
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 * @author Nischay Nahata
 */
class UndeclaredPropertyListLookup implements ListLookup {

	/**
	 * @since 2.2
	 *
	 * @param SQLStore $store
	 */
	public function __construct(
		private readonly Store $store,
		private $defaultPropertyType,
		private readonly ?RequestOptions $requestOptions = null,
	) {
	}

	/**
	 * @since 2.2
	 *
	 * @return array<array{Property|Error, int|string}>
	 * @throws RuntimeException
	 */
	public function fetchList(): array {
		if ( $this->requestOptions === null ) {
			throw new RuntimeException( "Missing requestOptions" );
		}

		if ( $this->isFilteredByUnapproved() ) {
			// A property that the authority mode rejected has no values of its own, it is the
			// value of "Has improper value for"
			return $this->fetchPropertiesFromTable( '_wpp', 'o_id' );
		}

		// Wanted Properties must have the default type
		return $this->fetchPropertiesFromTable( $this->defaultPropertyType, 'p_id' );
	}

	private function isFilteredByUnapproved(): bool {
		foreach ( $this->requestOptions->getExtraConditions() as $extraCondition ) {
			if ( isset( $extraCondition['filter.unapprove'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<array{Property|Error, int|string}>
	 */
	private function fetchPropertiesFromTable( string $type, string $joinField ): array {
		$propertyTable = $this->getPropertyTableForType( $type );

		if ( $propertyTable->isFixedPropertyTable() ) {
			return [];
		}

		return $this->buildPropertyList( $this->selectPropertiesFromTable( $propertyTable, $joinField ) );
	}

	/**
	 * @since 2.2
	 *
	 * @return bool
	 */
	public function isFromCache(): bool {
		return false;
	}

	/**
	 * @since 2.2
	 *
	 * @return false|string
	 */
	public function getTimestamp() {
		return wfTimestamp( TS_UNIX );
	}

	/**
	 * @since 2.2
	 *
	 * @return string
	 */
	public function getHash(): string {
		return __METHOD__ . '#' . ( $this->requestOptions !== null ? $this->requestOptions->getHash() : '' );
	}

	private function selectPropertiesFromTable( PropertyTableDefinition $propertyTable, string $joinField ): IResultWrapper {
		$queryBuilder = $this->store->getConnection( 'mw.db' )->newSelectQueryBuilder()
			->select( [ 'smw_id', 'smw_title', 'COUNT(*) as count' ] )
			->from( $propertyTable->getName() )
			->join( SQLStore::ID_TABLE, null, "$joinField=smw_id" )
			->where( [
				'smw_id > ' . SQLStore::FIXED_PROPERTY_ID_UPPERBOUND,
				'smw_namespace' => SMW_NS_PROPERTY,
				'smw_proptable_hash IS NULL',
				'smw_iw' => '',
				'smw_subobject' => ''
			] )
			// Postgres Error: 42803 ERROR: ...smw_title must appear in the GROUP BY
			// clause or be used in an aggregate function
			->groupBy( [ 'smw_id', 'smw_title' ] )
			// Without the ID, properties with the same count could change places between two pages
			->orderBy( [ 'count DESC', 'smw_id' ] )
			->offset( $this->getOffset() )
			->caller( __METHOD__ );

		// Fetch one extra row to detect whether more results exist
		if ( $this->requestOptions->getLimit() > 0 ) {
			$queryBuilder->limit( $this->requestOptions->getLimit() + 1 );
		}

		return $queryBuilder->fetchResultSet();
	}

	/**
	 * The list is ordered by a computed count that no property ID can stand for, so its cursors are positions
	 * in the list: the number of properties before the page (first) and up to its end (last).
	 */
	private function getOffset(): int {
		$cursorBefore = $this->requestOptions->getCursorBefore();

		if ( $cursorBefore !== null ) {
			return max( $cursorBefore - max( $this->requestOptions->getLimit(), 0 ), 0 );
		}

		return max( $this->requestOptions->getCursorAfter() ?? $this->requestOptions->getOffset(), 0 );
	}

	/**
	 * @return array<array{Property|Error, int|string}>
	 */
	private function buildPropertyList( IResultWrapper $res ): array {
		$result = [];

		foreach ( $res as $row ) {
			$result[] = [ $this->addPropertyFor( $row->smw_title ), $row->count ];
		}

		$limit = $this->requestOptions->getLimit();
		$hasNextPage = $limit > 0 && count( $result ) > $limit;

		if ( $hasNextPage ) {
			array_pop( $result );
		}

		$this->setCursors( count( $result ), $hasNextPage );

		return $result;
	}

	private function setCursors( int $resultCount, bool $hasNextPage ): void {
		$offset = $this->getOffset();
		$isBackward = $this->requestOptions->getCursorBefore() !== null;

		$this->requestOptions->setFirstCursor( $offset );
		$this->requestOptions->setLastCursor( $offset + $resultCount );
		$this->requestOptions->setCursorHasMore( $isBackward ? $offset > 0 : $hasNextPage );
	}

	private function addPropertyFor( $title ): DataItem {
		try {
			$property = new Property( $title );
		} catch ( PropertyLabelNotResolvedException ) {
			$property = new Error( new Message( 'smw_noproperty', [ $title ] ) );
		}

		return $property;
	}

	private function getPropertyTableForType( $type ) {
		$propertyTables = $this->store->getPropertyTables();
		$tableIdForType = $this->store->findTypeTableId( $type );

		if ( isset( $propertyTables[$tableIdForType] ) ) {
			return $propertyTables[$tableIdForType];
		}

		throw new RuntimeException( "Tried to access a table that doesn't exist for {$type}." );
	}

}
