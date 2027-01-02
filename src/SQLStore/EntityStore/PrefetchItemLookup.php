<?php

namespace SMW\SQLStore\EntityStore;

use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SequenceMap;
use SMW\DataTypeRegistry;
use SMW\Exception\DataItemException;
use SMW\MediaWiki\LinkBatch;
use SMW\RequestOptions;
use SMW\SQLStore\EntityStore\Exception\DataItemHandlerException;
use SMW\SQLStore\Lookup\RedirectTargetLookup;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\SQLStore;
use SMW\Store;

/**
 * Prefetch values for a list of known subjects to a specific property to avoid
 * using `Store::getPropertyValues` for each single subject request.
 *
 * It makes use of a "bulk" request by taking advantage of the WHERE IN construct
 * to reduce the amount FETCH (aka SELECT) queries by retrieving values for a
 * specific property and a list of subjects.
 *
 * The raw result list is encoded by a hash and is required to be split by this
 * class to match the correct DataItem representation for a specific subject in
 * list of subjects.
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class PrefetchItemLookup {

	/**
	 * Uses the item hash as index instead of the default ID based index.
	 */
	const HASH_INDEX = 'hash.index';

	/**
	 * @since 3.1
	 *
	 * @param SQLStore $store
	 */
	public function __construct(
		private readonly Store $store,
		private readonly CachingSemanticDataLookup $semanticDataLookup,
		private readonly PropertySubjectsLookup $propertySubjectsLookup,
		private readonly LinkBatch $linkBatch,
		private ?SequenceMap $sequenceMap = null,
	) {
		if ( $this->sequenceMap === null ) {
			$this->sequenceMap = new SequenceMap();
		}
	}

	/**
	 * @since 3.1
	 *
	 * @param array $subjects
	 * @param Property $property
	 * @param RequestOptions $requestOptions
	 *
	 * @return array
	 */
	public function getPropertyValues( array $subjects, Property $property, RequestOptions $requestOptions ) {
		$this->linkBatch->setCaller( __METHOD__ );
		$this->linkBatch->addFromList( $subjects );
		$this->linkBatch->execute();

		if ( $property->isInverse() ) {
			$values = $this->prefetchPropertySubjects( $subjects, $property, $requestOptions );
		} else {
			$values = $this->prefetchSemanticData( $subjects, $property, $requestOptions );
		}

		if ( $requestOptions->getOption( self::HASH_INDEX ) ) {
			return $this->indexByHash( $subjects, $values );
		}

		return $values;
	}

	/**
	 * Fetches properties that share a table with one query.
	 *
	 * @since 7.5.3
	 *
	 * @param WikiPage[] $subjects
	 * @param Property[] $properties Not inverse
	 * @param RequestOptions $requestOptions Without a limit or sort order
	 *
	 * @return array<string,array<int,DataItem[]>> Values by property key, then subject ID
	 */
	public function getValuesByProperty( array $subjects, array $properties, RequestOptions $requestOptions ): array {
		$this->store->getObjectIds()->warmUpCache( $properties );

		$propertyTables = $this->store->getPropertyTables();
		$propertiesByTable = [];

		foreach ( $properties as $property ) {
			$propertiesByTable[$this->store->findPropertyTableID( $property )][] = $property;
		}

		$values = [];

		foreach ( $propertiesByTable as $tableId => $tableProperties ) {
			if ( isset( $propertyTables[$tableId] ) ) {
				$values += $this->prefetchTable( $subjects, $tableProperties, $propertyTables[$tableId], clone $requestOptions );
			}
		}

		return $values;
	}

	/**
	 * Takes the hash from the requested subject, since the store may know it by another one: it keeps a predefined
	 * property under its internal key.
	 *
	 * @param WikiPage[] $subjects
	 * @param array<int,DataItem[]> $valuesById
	 *
	 * @return array<string,DataItem[]>
	 */
	private function indexByHash( array $subjects, array $valuesById ): array {
		$entityIdManager = $this->store->getObjectIds();
		$valuesByHash = [];

		foreach ( $subjects as $subject ) {
			$id = $entityIdManager->findCanonicalId( $subject );

			if ( isset( $valuesById[$id] ) ) {
				$valuesByHash[$subject->getHash()] = $valuesById[$id];
			}
		}

		return $valuesByHash;
	}

	/**
	 * @return array<int,DataItem[]>
	 */
	private function prefetchSemanticData( array $subjects, Property $property, RequestOptions $requestOptions ): array {
		$tableid = $this->store->findPropertyTableID( $property );

		$proptables = $this->store->getPropertyTables();

		if ( $tableid === '' || !isset( $proptables[$tableid] ) ) {
			return [];
		}

		return $this->prefetchTable( $subjects, [ $property ], $proptables[$tableid], $requestOptions )[$property->getKey()];
	}

	/**
	 * @param WikiPage[] $subjects
	 * @param Property[] $properties
	 * @param PropertyTableDefinition $propTable
	 * @param RequestOptions $requestOptions
	 *
	 * @return array<string,array<int,DataItem[]>>
	 */
	private function prefetchTable(
		array $subjects, array $properties, PropertyTableDefinition $propTable, RequestOptions $requestOptions
	): array {
		// In prefetch mode avoid restricting the result due to use of WHERE IN
		$requestOptions->exclude_limit = true;
		$requestOptions->setCaller( __METHOD__ );

		if ( $requestOptions->getLookahead() == 0 ) {
			$requestOptions->setLookahead( 1 );
		}

		$data = $this->semanticDataLookup->prefetchDataFromTable( $subjects, $properties, $propTable, $requestOptions );
		$values = [];

		foreach ( $properties as $property ) {
			$values[$property->getKey()] = $this->buildLists( $data[$property->getKey()], $property, $propTable, $requestOptions );
		}

		return $values;
	}

	/**
	 * @return array<int,DataItem[]>
	 */
	private function buildLists( array $data, Property $property, PropertyTableDefinition $propTable, RequestOptions $requestOptions ): array {
		$entityIdManager = $this->store->getObjectIds();
		$result = [];

		$diHandler = $this->store->getDataItemHandlerForDIType(
			$propTable->getDiType()
		);

		$hasSequenceMap = $this->sequenceMap->hasSequenceMap( $property );

		foreach ( $data as $sid => $itemList ) {
			$sequenceMap = [];

			if ( $hasSequenceMap ) {
				$sequenceMap = $entityIdManager->getSequenceMap(
					$sid,
					$property->getKey()
				);
			}

			$result[$sid] = $this->buildList( $diHandler, $itemList, $requestOptions, $sequenceMap );
		}

		return $result;
	}

	private function prefetchPropertySubjects( array $subjects, Property $property, RequestOptions $requestOptions ) {
		$noninverse = new Property(
			$property->getKey(),
			false
		);

		$type = DataTypeRegistry::getInstance()->getDataItemByType(
			$noninverse->findPropertyValueType()
		);

		$tableid = $this->store->findPropertyTableID( $noninverse );
		$idTable = $this->store->getObjectIds();

		if ( $tableid === '' ) {
			return [];
		}

		$proptables = $this->store->getPropertyTables();
		$ids = [];

		foreach ( $subjects as $subject ) {
			if ( $type !== $subject->getDIType() ) {
				continue;
			}

			$sid = $idTable->findCanonicalId( $subject );

			if ( $sid == 0 ) {
				continue;
			}

			$subject->setId( $sid );
			$ids[] = $sid;
		}

		// In prefetch mode avoid restricting the result due to use of WHERE IN
		$requestOptions->exclude_limit = true;
		$requestOptions->setCaller( __METHOD__ );

		$propTable = $proptables[$tableid];

		return $this->propertySubjectsLookup->prefetchFromTable(
			$ids,
			$property,
			$propTable,
			$requestOptions
		);
	}

	/**
	 * @return mixed[]
	 */
	private function buildList( $diHandler, $itemList, RequestOptions $requestOptions, $sequenceMap ): array {
		$values = [];
		$i = 0;

		$lookahead = $requestOptions->getLookahead();
		$entityIdManager = $this->store->getObjectIds();

		$limit = ( $requestOptions->limit + $requestOptions->offset ) + $lookahead;
		$offset = $requestOptions->offset;

		// Flip the array to get access to the hash keys as lookup index,
		// the array value defines the position of the annotation value
		// in the list
		if ( $sequenceMap !== [] ) {
			$sequenceMap = array_flip( $sequenceMap );
		}

		foreach ( $itemList as $k => $dbkeys ) {

			// When working with a `sequence_map`, first go through all matches
			// without limiting the set to ensure it is ordered before in a second
			// step the limit restriction is applied
			if ( $limit > 0 && $i >= $limit && $sequenceMap === [] ) {
				break;
			}

			try {
				$dataItem = $diHandler->newFromDBKeys( $dbkeys );
			} catch ( DataItemException | DataItemHandlerException ) {
				// maybe type assignment changed since data was stored;
				// don't worry, but we can only drop the data here
				continue;
			}

			$index_hash = md5( $dataItem->getHash() );

			if ( $sequenceMap !== [] && $dataItem instanceof WikiPage ) {

				// Avoid unnecessary DB lookups by relying on `CACHE_ONLY` which
				// should match any item in the list given that
				// `SemanticDataLookup::prefetchDataFromTable` did a cache warming
				// for all relevant items found in the current list.
				$flag = RedirectTargetLookup::CACHE_ONLY;

				// #4669
				//
				// The input source doesn't know anything about a redirect and
				// it shouldn't know anything about it since the source input is
				// independent from a redirect declaration which can occur to an
				// object at any time and may not involve any source editing.
				//
				// The prefetch lookup returns entities with resolved redirect
				// targets and instead of using the target, the source needs to
				// be matched here, if it exists.
				$source = $entityIdManager->findRedirectSource( $dataItem, $flag );

				if ( $source instanceof WikiPage ) {
					$index_hash = md5( $source->getHash() );
				}
			}

			if ( isset( $sequenceMap[$index_hash] ) ) {
				$values[$sequenceMap[$index_hash]] = $dataItem;
			} else {
				$values[$index_hash] = $dataItem;
			}

			$i++;
		}

		// Sort by key to restore the sorting preference that is part of
		// the `sequence_map`
		if ( $sequenceMap !== [] ) {
			ksort( $values );

			// Apply the limit/offset
			if ( $limit > 0 ) {
				$values = array_slice( $values, $offset, $limit, true );
			}
		}

		return $values;
	}

}
