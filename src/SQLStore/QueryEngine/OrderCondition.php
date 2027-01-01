<?php

namespace SMW\SQLStore\QueryEngine;

use RuntimeException;
use SMW\DataItems\Property;
use SMW\DataValueFactory;
use SMW\DataValues\PropertyChainValue;
use SMW\Query\DescriptionFactory;
use SMW\Query\Language\Description;
use SMW\Query\Language\SomeProperty;

/**
 * Modifies a given query object at $qid to account for all ordering conditions
 * in the Query $query. It is always required that $qid is the id of a query
 * that joins with the SMW ID_TABELE so that the field alias.smw_title is
 * available for default sorting.
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 * @author Markus Krötzsch
 */
class OrderCondition {

	private DescriptionFactory $descriptionFactory;

	/**
	 * Array of sorting requests ("Property_name" => "ASC"/"DESC"). Used during query
	 * processing (where these property names are searched while compiling the query
	 * conditions).
	 *
	 * @var string[]
	 */
	private $sortKeys = [];

	/**
	 * @var bool
	 */
	private $isSupported = true;

	/**
	 * @var bool
	 */
	private $asUnconditional = false;

	/**
	 * @since 2.5
	 */
	public function __construct() {
		$this->descriptionFactory = new DescriptionFactory();
	}

	/**
	 * @since 2.5
	 *
	 * @param array $sortKeys
	 */
	public function setSortKeys( $sortKeys ): void {
		$this->sortKeys = $sortKeys;
	}

	/**
	 * @since 2.5
	 *
	 * @return string[]
	 */
	public function getSortKeys(): array {
		return $this->sortKeys;
	}

	/**
	 * @since 2.5
	 *
	 * @param bool $isSupported
	 */
	public function isSupported( $isSupported ): void {
		$this->isSupported = $isSupported;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $asUnconditional
	 */
	public function asUnconditional( $asUnconditional ): void {
		$this->asUnconditional = $asUnconditional;
	}

	/**
	 * @since 2.5
	 *
	 * @param ConditionBuilder $conditionBuilder
	 * @param int $qid
	 */
	public function addConditions( ConditionBuilder $conditionBuilder, $qid ) {
		if ( !$this->isSupported ) {
			return $conditionBuilder->getQuerySegmentList();
		}

		$querySegment = $conditionBuilder->findQuerySegment(
			$qid
		);

		$extraDescriptions = $this->findDescriptionsFromSortKeys(
			$conditionBuilder,
			$querySegment
		);

		// T:parser-ask-property-chaining
		// Sorting (as in case of property chain members) fields may have changed
		$conditionBuilder->setSortKeys(
			$this->sortKeys
		);

		$this->extendConditions(
			$conditionBuilder,
			$querySegment,
			$extraDescriptions
		);

		$conditionBuilder->getQuerySegmentList();
	}

	/**
	 * @return Description[]
	 */
	private function findDescriptionsFromSortKeys( ConditionBuilder $conditionBuilder, $querySegment ): array {
		$extraDescriptions = [];

		foreach ( $this->sortKeys as $label => $order ) {

			if ( !is_string( $label ) ) {
				throw new RuntimeException( "Expected a string value as sortkey" );
			}

			$description = $this->findDescription( $conditionBuilder, $querySegment, $label, $order );
			if ( $description instanceof Description ) {
				$extraDescriptions[] = $description;
			}
		}

		return $extraDescriptions;
	}

	private function findDescription( ConditionBuilder $conditionBuilder, $querySegment, string $label, $order ): ?SomeProperty {
		$description = null;

		// Is assigned, leave ...
		if ( array_key_exists( $label, $querySegment->sortfields ) ) {
			return $description;
		}

		// Find missing property to sort by.
		if ( $label === '' ) { // Sort by first result column (page titles).
			$querySegment->sortfields[$label] = "$querySegment->alias.smw_sort";
		} elseif ( $label === '#' ) { // Sort by first result column (page titles).
			// PHP7 showed a rather erratic behaviour where in cases
			// the sortkey contains the same string for comparison, the
			// result returned from the DB was mixed in order therefore
			// using # as indicator to search for additional fields if
			// no specific property is given (see test cases in #1534)
			$querySegment->sortfields[$label] = "$querySegment->alias.smw_sort,$querySegment->alias.smw_title,$querySegment->alias.smw_subobject";
		} elseif ( PropertyChainValue::isChained( $label ) ) { // Try to extend query.
			$propertyChainValue = DataValueFactory::getInstance()->newDataValueByType( PropertyChainValue::TYPE_ID );
			$propertyChainValue->setUserValue( $label );

			if ( !$propertyChainValue instanceof PropertyChainValue || !$propertyChainValue->isValid() ) {
				return $description;
			}

			// Bound the chain by the query depth limit. The condition path is
			// pruned against $smwgQMaxDepth, but sort descriptions are added
			// afterwards and would otherwise join one table per hop unbounded.
			$maxDepth = (int)( $GLOBALS['smwgQMaxDepth'] ?? 4 );

			if ( count( $propertyChainValue->getPropertyChainValues() ) + 1 > $maxDepth ) {
				$conditionBuilder->addError( [ 'smw-query-sortkey-depth-exceeded', $maxDepth ] );
				return $description;
			}

			$lastDataItem = $propertyChainValue->getLastPropertyChainValue()->getDataItem();

			if ( !$lastDataItem instanceof Property ) {
				return $description;
			}

			$description = $this->descriptionFactory->newSomeProperty(
				$lastDataItem,
				$this->descriptionFactory->newThingDescription()
			);

			// #2176, Set a different membership in case duplicate detection is
			// enabled, the fingerprint will be distinguishable from a condition
			// with another ThingDescription for the same property that would
			// otherwise create a "Error: 1066 Not unique table/alias: 't3'"
			$description->setMembership( $label );

			foreach ( $propertyChainValue->getPropertyChainValues() as $val ) {
				$property = $val->getDataItem();

				if ( !$property instanceof Property ) {
					return null;
				}

				$description = $this->descriptionFactory->newSomeProperty(
					$property,
					$description
				);
			}

			// Add and replace Foo.Bar=asc with Bar=asc as we ultimately only
			// order to the result of the last element
			$this->sortKeys[$lastDataItem->getKey()] = $order;
			unset( $this->sortKeys[$label] );
		} else { // Try to extend query.
			$sortprop = DataValueFactory::getInstance()->newPropertyValueByLabel( $label );

			$property = $sortprop->getDataItem();
			if ( $sortprop->isValid() && $property instanceof Property ) {
				$description = $this->descriptionFactory->newSomeProperty(
					$property,
					$this->descriptionFactory->newThingDescription()
				);
			}
		}

		return $description;
	}

	private function extendConditions(
		ConditionBuilder $conditionBuilder,
		?QuerySegment $querySegment,
		array $extraDescriptions
	): void {
		if ( $extraDescriptions === [] || $querySegment === null ) {
			return;
		}

		$segmentId = $conditionBuilder->buildFromDescription(
			$this->descriptionFactory->newConjunction( $extraDescriptions )
		);

		// None of the properties can be used in a query (e.g. `_SKEY`, `_REDI`)
		if ( $segmentId < 0 ) {
			return;
		}

		// This is always an QuerySegment::Q_CONJUNCTION ...
		$newQuerySegment = $conditionBuilder->findQuerySegment( $segmentId );

		// ... so just re-wire its dependencies
		foreach ( $newQuerySegment->components as $cid => $field ) {
			$sortSegment = $conditionBuilder->findQuerySegment( $cid );

			// A chain that ends in such a property (e.g. `Foo._SKEY`) has nothing
			// to sort by, joining it would only drop results
			if ( $sortSegment->sortfields === [] ) {
				continue;
			}

			$querySegment->components[$cid] = $querySegment->joinfield;

			if ( $this->asUnconditional ) {
				$sortSegment->joinType = 'LEFT OUTER';
			}

			$querySegment->sortfields = array_merge(
				$querySegment->sortfields,
				$sortSegment->sortfields
			);
		}

		$conditionBuilder->addQuerySegment( $querySegment );
	}

}
