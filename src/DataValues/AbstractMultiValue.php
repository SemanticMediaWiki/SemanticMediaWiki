<?php

namespace SMW\DataValues;

use SMW\DataItems\Container;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\Services\ServicesFactory as ApplicationFactory;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
abstract class AbstractMultiValue extends DataValue {

	/**
	 * @since 2.5
	 *
	 * @param string $userValue
	 *
	 * @return array
	 */
	abstract public function getValuesFromString( $userValue );

	/**
	 * @since 2.5
	 *
	 * @param Property[] $properties
	 *
	 * @return Property[]|null
	 */
	abstract public function setFieldProperties( array $properties );

	/**
	 * @since 2.5
	 *
	 * @return Property[]|null
	 */
	abstract public function getProperties();

	/**
	 * Return the array (list) of properties that the individual entries of
	 * this datatype consist of.
	 *
	 * @since 2.5
	 *
	 * @return Property[]|null
	 */
	abstract public function getPropertyDataItems();

	/**
	 * Create a list (array with numeric keys) containing the datavalue
	 * objects that this SMWRecordValue object holds. Values that are not
	 * present are set to null. Note that the first index in the array is
	 * 0, not 1.
	 *
	 * @since 2.5
	 *
	 * @return DataItem[]
	 */
	public function getDataItems(): array {
		$container = $this->getDataItem();

		if ( !$container instanceof Container ) {
			return [];
		}

		$dataItems = [];
		$index = 0;

		foreach ( $this->getPropertyDataItems() as $diProperty ) {
			$values = $container->getSemanticData()->getPropertyValues( $diProperty );
			$dataItems[$index] = count( $values ) > 0 ? reset( $values ) : null;
			$index++;
		}

		return $dataItems;
	}

	/**
	 * @note called by ResultArray::loadContent for matching an index as denoted
	 * in |?Foo=Bar|+index=1 OR |?Foo=Bar|+index=Bar
	 *
	 * @see https://www.semantic-mediawiki.org/wiki/Help:Type_Record#Semantic_search
	 *
	 * @since 2.5
	 *
	 * @param string|int $index
	 *
	 * @return DataItem|null
	 */
	public function getDataItemByIndex( $index ) {
		if ( is_numeric( $index ) ) {
			$pos = $index - 1;
			$dataItems = $this->getDataItems();
			return $dataItems[$pos] ?? null;
		}

		$property = $this->getPropertyDataItemByIndex( $index );
		$container = $this->getDataItem();

		if ( $property !== null && $container instanceof Container ) {
			$values = $container->getSemanticData()->getPropertyValues( $property );
			return reset( $values ) ?: null;
		}

		return null;
	}

	/**
	 * @note called by ResultArray::getNextDataValue to match an index
	 * that has been denoted using |?Foo=Bar|+index=1 OR |?Foo=Bar|+index=Bar
	 *
	 * @since 2.5
	 *
	 * @param string|int $index
	 *
	 * @return Property|null
	 */
	public function getPropertyDataItemByIndex( $index ) {
		$properties = $this->getPropertyDataItems();

		if ( is_numeric( $index ) ) {
			$pos = $index - 1;
			return $properties[$pos] ?? null;
		}

		foreach ( $properties as $property ) {
			if ( $property->getLabel() === $index ) {
				return $property;
			}
		}

		return null;
	}

	/**
	 * Return the array (list) of properties that the individual entries of
	 * this datatype consist of.
	 *
	 * @since 2.5
	 *
	 * @param Property|null $property
	 *
	 * @return Property[]|array
	 */
	protected function getFieldProperties( ?Property $property = null ) {
		if ( $property === null || $property->getDiWikiPage() === null ) {
			return [];
		}

		if ( $this->dataValueServiceFactory !== null ) {
			$dataItem = $this->dataValueServiceFactory->getPropertySpecificationLookup()->getFieldListBy( $property );
		} else {
			$dataItem = ApplicationFactory::getInstance()->getPropertySpecificationLookup()->getFieldListBy( $property );
		}

		if ( !$dataItem ) {
			return [];
		}

		$propertyListValue = new PropertyListValue( '__pls' );

		if ( $this->dataValueServiceFactory !== null ) {
			$propertyListValue->setStore( $this->dataValueServiceFactory->getStore() );
		}

		$propertyListValue->setDataItem( $dataItem );

		if ( !$propertyListValue->isValid() ) {
			return [];
		}

		return $propertyListValue->getPropertyDataItems();
	}

}
