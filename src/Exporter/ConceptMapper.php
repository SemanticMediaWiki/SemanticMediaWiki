<?php

namespace SMW\Exporter;

use SMW\DataItems\Concept;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataValueFactory;
use SMW\Export\ExpData;
use SMW\Export\Exporter;
use SMW\Exporter\Element\ExpResource;
use SMW\Query\Language\ClassDescription;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Description;
use SMW\Query\Language\Disjunction;
use SMW\Query\Language\SomeProperty;
use SMW\Query\Language\ThingDescription;
use SMW\Query\Language\ValueDescription;
use SMW\Services\ServicesFactory as ApplicationFactory;

/**
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author Markus Krötzsch
 * @author mwjames
 */
class ConceptMapper implements DataItemMapper {

	/**
	 * @since 2.4
	 */
	public function __construct( private ?Exporter $exporter = null ) {
		if ( $this->exporter === null ) {
			$this->exporter = Exporter::getInstance();
		}
	}

	/**
	 * @since 2.4
	 *
	 * @param DataItem $dataItem
	 *
	 * @return bool
	 */
	public function isMapperFor( DataItem $dataItem ): bool {
		return $dataItem instanceof Concept;
	}

	/**
	 * @since 2.4
	 *
	 * @param DataItem $concept
	 *
	 * @return ExpData|null
	 */
	public function newElement( DataItem $concept ) {
		$dataValue = DataValueFactory::getInstance()->newDataValueByItem(
			$concept
		);

		if ( !$dataValue->isValid() ) {
			return null;
		}

		$description = ApplicationFactory::getInstance()->getQueryFactory()->newQueryParser()->getQueryDescription(
			$dataValue->getWikiValue()
		);

		$exact = true;

		$owlDescription = $this->newExpDataFromDescription(
			$description,
			$exact
		);

		if ( $owlDescription instanceof Element ) {
			$owlDescription = $this->newClassOfValue( $owlDescription, $exact );
		}

		if ( $owlDescription === false || $owlDescription === null ) {
			$result = new ExpData(
				$this->exporter->newExpNsResourceById( 'owl', 'Thing' )
			);

			return $result;
		}

		if ( $exact ) {
			return $owlDescription;
		}

		$result = new ExpData(
			new ExpResource( '' )
		);

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'rdf', 'type' ),
			new ExpData( $this->exporter->newExpNsResourceById( 'owl', 'Class' ) )
		);

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'rdfs', 'subClassOf' ),
			$owlDescription
		);

		return $result;
	}

	/**
	 * @since 2.4
	 *
	 * @param Description $description
	 * @param bool &$exact
	 */
	public function newExpDataFromDescription( Description $description, &$exact ): mixed {
		if ( ( $description instanceof Conjunction ) || ( $description instanceof Disjunction ) ) {
			$expData = $this->mapConjunctionDisjunction( $description, $exact );
		} elseif ( $description instanceof ClassDescription ) {
			$expData = $this->mapClassDescription( $description, $exact );
		} elseif ( $description instanceof ConceptDescription ) {
			$expData = $this->mapConceptDescription( $description, $exact );
		} elseif ( $description instanceof SomeProperty ) {
			$expData = $this->mapSomeProperty( $description, $exact );
		} elseif ( $description instanceof ValueDescription ) {
			$expData = $this->mapValueDescription( $description, $exact );
		} elseif ( $description instanceof ThingDescription ) {
			$expData = false;
		} else {
			$expData = false;
			$exact = false;
		}

		return $expData;
	}

	private function mapValueDescription( ValueDescription $description, &$exact ): Element|false|null {
		if ( $description->getComparator() === SMW_CMP_EQ ) {
			$result = $this->exporter->newExpElement( $description->getDataItem() );
		} else {
			// OWL cannot represent <= and >= ...
			$exact = false;
			$result = false;
		}

		return $result;
	}

	private function mapConceptDescription( ConceptDescription $description, &$exact ): ExpData {
		$result = new ExpData(
			$this->exporter->getResourceElementForWikiPage( $description->getConcept() )
		);

		return $result;
	}

	private function mapSomeProperty( SomeProperty $description, &$exact ): ExpData {
		$result = new ExpData(
			new ExpResource( '' )
		);

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'rdf', 'type' ),
			new ExpData( $this->exporter->newExpNsResourceById( 'owl', 'Restriction' ) )
		);

		$property = $description->getProperty();

		if ( $property->isInverse() ) {
			$property = new Property( $property->getKey() );
		}

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'owl', 'onProperty' ),
			new ExpData(
				$this->exporter->getResourceElementForProperty( $property )
			)
		);

		$innerDescription = $description->getDescription();

		$subdata = $this->newExpDataFromDescription(
			$innerDescription,
			$exact
		);

		if ( ( $innerDescription instanceof ValueDescription ) &&
			 ( $innerDescription->getComparator() === SMW_CMP_EQ ) ) {
			$result->addPropertyObjectValue(
				$this->exporter->newExpNsResourceById( 'owl', 'hasValue' ),
				$subdata
			);
		} else {
			if ( $subdata === false ) {

				$owltype = $this->exporter->getOWLPropertyType(
					$description->getProperty()
				);

				if ( $owltype === Exporter::OWL_OBJECT_PROPERTY ) {
					$subdata = new ExpData(
						$this->exporter->newExpNsResourceById( 'owl', 'Thing' )
					);
				} elseif ( $owltype === Exporter::OWL_DATATYPE_PROPERTY ) {
					$subdata = new ExpData(
						$this->exporter->newExpNsResourceById( 'rdfs', 'Literal' )
					);
				} else { // no restrictions at all with annotation properties ...
					return new ExpData(
						$this->exporter->newExpNsResourceById( 'owl', 'Thing' )
					);
				}
			}

			$result->addPropertyObjectValue(
				$this->exporter->newExpNsResourceById( 'owl', 'someValuesFrom' ),
				$subdata
			);
		}

		return $result;
	}

	private function mapClassDescription( ClassDescription $description, &$exact ): ExpData {
		if ( count( $description->getCategories() ) == 1 ) { // single category
			$categories = $description->getCategories();
			$result = new ExpData(
				$this->exporter->getResourceElementForWikiPage( end( $categories ) )
			);
		} else { // disjunction of categories

			$result = new ExpData(
				new ExpResource( '' )
			);

			$elements = [];

			foreach ( $description->getCategories() as $cat ) {
				$elements[] = new ExpData(
					$this->exporter->getResourceElementForWikiPage( $cat )
				);
			}

			$result->addPropertyObjectValue(
				$this->exporter->newExpNsResourceById( 'owl', 'unionOf' ),
				ExpData::makeCollection( $elements )
			);
		}

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'rdf', 'type' ),
			new ExpData(
				$this->exporter->newExpNsResourceById( 'owl', 'Class' )
			)
		);

		return $result;
	}

	private function mapConjunctionDisjunction( Conjunction|Disjunction $description, &$exact ): ExpData {
		$result = new ExpData(
			new ExpResource( '' )
		);

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'rdf', 'type' ),
			new ExpData(
				$this->exporter->newExpNsResourceById( 'owl', 'Class' )
			)
		);

		$elements = [];

		foreach ( $description->getDescriptions() as $subdesc ) {
			$element = $this->newExpDataFromDescription( $subdesc, $exact );

			if ( $element instanceof Element ) {
				$element = $this->newClassOfValue( $element, $exact );
			}

			if ( $element === false || $element === null ) {
				$element = new ExpData(
					$this->exporter->newExpNsResourceById( 'owl', 'Thing' )
				);
			}

			$elements[] = $element;
		}

		$prop = $description instanceof Conjunction ? 'intersectionOf' : 'unionOf';

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'owl', $prop ),
			ExpData::makeCollection( $elements )
		);

		return $result;
	}

	/**
	 * A query can name a value where OWL needs a class
	 */
	private function newClassOfValue( Element $value, bool &$exact ): ExpData|false {
		if ( $value instanceof ExpData ) {
			return $value;
		}

		if ( !$value instanceof ExpResource ) {
			// OWL classes cannot contain literals
			$exact = false;
			return false;
		}

		$result = new ExpData( new ExpResource( '' ) );

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'rdf', 'type' ),
			new ExpData( $this->exporter->newExpNsResourceById( 'owl', 'Class' ) )
		);

		$result->addPropertyObjectValue(
			$this->exporter->newExpNsResourceById( 'owl', 'oneOf' ),
			ExpData::makeCollection( [ new ExpData( $value ) ] )
		);

		return $result;
	}

}
