<?php

namespace SMW\Exporter\ResourceBuilders;

use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataValueFactory;
use SMW\DataValues\MonolingualTextValue;
use SMW\Export\ExpData;
use SMW\Exporter\Element\ExpLiteral;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class PropertyDescriptionValueResourceBuilder extends PropertyValueResourceBuilder {

	/**
	 * @since 2.5
	 *
	 * {@inheritDoc}
	 */
	public function isResourceBuilderFor( Property $property ): bool {
		return $property->getKey() === '_PDESC';
	}

	/**
	 * @since 2.5
	 *
	 * {@inheritDoc}
	 */
	public function addResourceValue( ExpData $expData, Property $property, DataItem $dataItem ): void {
		parent::addResourceValue( $expData, $property, $dataItem );

		$dataValue = DataValueFactory::getInstance()->newDataValueByItem(
			$dataItem,
			$property
		);

		$list = $dataValue instanceof MonolingualTextValue ? $dataValue->toArray() : [];

		if ( !isset( $list['_TEXT'] ) || !isset( $list['_LCODE'] ) ) {
			return;
		}

		// Ussing `skos:scopeNote` instead of `skos:definition` since we can not
		// ensure that the description given by a user is complete.
		//
		// "skos:scopeNote supplies some, possibly partial, information about the
		// intended meaning of a concept ..."
		//
		// "skos:definition supplies a complete explanation of the intended
		// meaning of a concept."
		//
		// According to https://www.w3.org/TR/2009/NOTE-skos-primer-20090818/#secdocumentation

		$expData->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'skos', 'scopeNote' ),
			new ExpLiteral(
				(string)$list['_TEXT'],
				'http://www.w3.org/2001/XMLSchema#string',
				(string)$list['_LCODE'],
				$dataItem
			)
		);
	}

}
