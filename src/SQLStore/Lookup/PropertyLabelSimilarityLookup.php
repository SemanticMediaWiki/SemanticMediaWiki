<?php

namespace SMW\SQLStore\Lookup;

use Exception;
use SMW\DataItems\Property;
use SMW\DataValueFactory;
use SMW\Property\SpecificationLookup;
use SMW\RequestOptions;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\SQLStore;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class PropertyLabelSimilarityLookup {

	/**
	 * Upper bound on the property pool loaded for the comparison. matchLabels()
	 * is O(n^2) over this pool, so it must never grow with the whole property
	 * table; requests for an unbounded or larger pool are clamped to this.
	 */
	private const MAX_LIMIT = 100;

	/**
	 * @var int|float
	 */
	private $threshold = 50;

	/**
	 * @var mixed
	 */
	private $exemptionProperty;

	private int $lookupCount = 0;

	/**
	 * @since 2.5
	 *
	 * @param SQLStore $store
	 */
	public function __construct(
		private readonly Store $store,
		private ?SpecificationLookup $propertySpecificationLookup = null,
	) {
		if ( $this->propertySpecificationLookup === null ) {
			$this->propertySpecificationLookup = ApplicationFactory::getInstance()->getPropertySpecificationLookup();
		}
	}

	/**
	 * @since 2.5
	 *
	 * @param int $threshold
	 *
	 * @return void
	 */
	public function setThreshold( $threshold ): void {
		$this->threshold = $threshold;
	}

	/**
	 * @note A property that when annotated as part of a property specification
	 * will be used as exemption marker during the similarity comparison.
	 *
	 * @since 2.5
	 *
	 * @param string $exemptionProperty
	 */
	public function setExemptionProperty( $exemptionProperty ): void {
		if ( $exemptionProperty === '' ) {
			return;
		}

		$this->exemptionProperty = DataValueFactory::getInstance()->newPropertyValueByLabel( $exemptionProperty )->getDataItem();
	}

	/**
	 * @since 2.5
	 *
	 * @return Property|null
	 */
	public function getExemptionProperty() {
		return $this->exemptionProperty;
	}

	/**
	 * @since 2.5
	 *
	 * @return int
	 */
	public function getLookupCount(): int {
		return $this->lookupCount;
	}

	/**
	 * @since 3.0
	 *
	 * @return int
	 */
	public function getPropertyMaxCount() {
		$statistics = $this->store->getStatistics();

		if ( isset( $statistics['TOTALPROPS'] ) ) {
			return $statistics['TOTALPROPS'];
		}

		return 0;
	}

	/**
	 * The number of properties that are compared at once when $requestedLimit is
	 * asked for. A limit outside 1..MAX_LIMIT, including the unbounded 0 or a
	 * negative value, falls back to MAX_LIMIT so that it can not load the entire
	 * property table into the O(n^2) comparison.
	 *
	 * @since 7.5.3
	 */
	public function getAppliedLimit( int $requestedLimit ): int {
		return $requestedLimit > 0 ? min( $requestedLimit, self::MAX_LIMIT ) : self::MAX_LIMIT;
	}

	/**
	 * @since 2.5
	 *
	 * @param RequestOptions|null $requestOptions
	 *
	 * @return array
	 */
	public function compareAndFindLabels( ?RequestOptions $requestOptions = null ): array {
		$withType = false;
		$propertyList = $this->getPropertyList( $requestOptions );

		if ( $requestOptions !== null ) {
			foreach ( $requestOptions->getExtraConditions() as $extraCondition ) {
				if ( isset( $extraCondition['type'] ) ) {
					$withType = $extraCondition['type'];
				}
			}
		}

		$this->lookupCount = count( $propertyList );
		$similarities = $this->matchLabels( $propertyList, $withType );

		usort( $similarities, static function ( array $a, array $b ): int {
			return $b['similarity'] <=> $a['similarity'];
		} );

		return $similarities;
	}

	/**
	 * @return mixed[]
	 */
	private function matchLabels( array $propertyList, $withType ): array {
		$similarities = [];
		$lookupComplete = [];

		foreach ( $propertyList as $first ) {

			if ( !$first->isUserDefined() ) {
				continue;
			}

			foreach ( $propertyList as $second ) {

				// Was already completed when used as first element
				if ( isset( $lookupComplete[$second->getKey()] ) ) {
					continue;
				}

				if ( $first->getKey() === $second->getKey() || !$second->isUserDefined() ) {
					continue;
				}

				$hash = $this->getHash( $first, $second );

				if ( $this->isExempted( $first, $second ) || isset( $similarities[$hash] ) ) {
					continue;
				}

				$percent = '';

				similar_text( $first->getLabel(), $second->getLabel(), $percent );

				if ( $percent >= $this->threshold ) {
					$similarities[$hash] = $this->getSummary( $first, $second, $percent, $withType );
				}
			}

			$lookupComplete[$first->getKey()] = true;
		}

		return $similarities;
	}

	/**
	 * @since 2.5
	 *
	 * @param Property $first
	 * @param Property $second
	 *
	 * @return bool
	 */
	private function isExempted( Property $first, Property $second ): bool {
		if ( $this->exemptionProperty === null ) {
			return false;
		}

		$definedBy = $this->propertySpecificationLookup->getSpecification(
			$first,
			$this->exemptionProperty
		);

		foreach ( $definedBy as $dataItem ) {
			$wikiPage = $second->getCanonicalDiWikiPage();
			if ( $wikiPage !== null && $dataItem->equals( $wikiPage ) ) {
				return true;
			}
		}

		$definedBy = $this->propertySpecificationLookup->getSpecification(
			$second,
			$this->exemptionProperty
		);

		foreach ( $definedBy as $dataItem ) {
			$wikiPage = $first->getCanonicalDiWikiPage();
			if ( $wikiPage !== null && $dataItem->equals( $wikiPage ) ) {
				return true;
			}
		}

		return false;
	}

	private function getHash( Property $first, Property $second ): string {
		$hashing = [];
		$hashing[] = $first->getKey();
		$hashing[] = $second->getKey();

		sort( $hashing );

		return md5( implode( '', $hashing ) );
	}

	private function getSummary( Property $first, Property $second, float $percent, $withType ): array {
		$summary = [];

		if ( $withType ) {
			$summary[] = [
				'label' => $first->getLabel(),
				'type'  => $first->findPropertyValueType()
			];
		} else {
			$summary[] = $first->getLabel();
		}

		if ( $withType ) {
			$summary[] = [
				'label' => $second->getLabel(),
				'type'  => $second->findPropertyValueType()
			];
		} else {
			$summary[] = $second->getLabel();
		}

		return [
			'property'   => $summary,
			'similarity' => round( $percent, 2 )
		];
	}

	/**
	 * @return Property[]
	 */
	private function getPropertyList( ?RequestOptions $requestOptions = null ): array {
		$propertyList = [];

		$conditions = [
			'smw_namespace' => SMW_NS_PROPERTY,
			'smw_iw' => '',
			'smw_subobject' => ''
		];

		if ( $requestOptions !== null && $requestOptions->getStringConditions() ) {
			$conditions[] = $this->store->getSQLConditions( $requestOptions, '', 'smw_sortkey', false );
		}

		$connection = $this->store->getConnection( 'mw.db' );

		// the query needs to do the filtering of internal properties, else LIMIT is wrong
		$queryBuilder = $connection->newSelectQueryBuilder()
			->select( [ 'smw_id', 'smw_title' ] )
			->from( SQLStore::ID_TABLE )
			->where( $conditions )
			->orderBy( 'smw_sort' )
			->caller( __METHOD__ );

		$queryBuilder->limit( $this->getAppliedLimit( $requestOptions?->getLimit() ?? 0 ) );
		$queryBuilder->offset( max( $requestOptions?->getOffset() ?? 0, 0 ) );

		$res = $queryBuilder->fetchResultSet();

		foreach ( $res as $row ) {

			try {
				$propertyList[] = new Property( str_replace( ' ', '_', $row->smw_title ) );
			} catch ( Exception ) {
				// Do nothing ...
			}
		}

		return $propertyList;
	}

}
