<?php

namespace SMW\SQLStore\QueryDependency;

use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\DataValues\PropertyValue;
use SMW\HierarchyLookup;
use SMW\Query\Language\ClassDescription;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Disjunction;
use SMW\Query\Language\SomeProperty;
use SMW\Query\Language\ThingDescription;
use SMW\Query\Language\ValueDescription;
use SMW\Query\QueryResult;
use SMW\Services\ServicesFactory as ApplicationFactory;

/**
 * @license GPL-2.0-or-later
 * @since 2.3
 *
 * @author mwjames
 */
class QueryResultDependencyListResolver {

	/**
	 * Specifies a list of property keys to be excluded from the detection
	 * process.
	 */
	private array $propertyDependencyExemptionlist = [];

	/**
	 * @since 2.3
	 */
	public function __construct( private readonly HierarchyLookup $hierarchyLookup ) {
	}

	/**
	 * @since 2.3
	 *
	 * @param array $propertyDependencyExemptionlist
	 */
	public function setPropertyDependencyExemptionlist( array $propertyDependencyExemptionlist ): void {
		// Make sure that user defined properties are correctly normalized and flip
		// to build an index based map
		$this->propertyDependencyExemptionlist = array_flip(
			str_replace( ' ', '_', $propertyDependencyExemptionlist )
		);
	}

	/**
	 * At the point where the QueryResult instantiates results by means of the
	 * ResultArray, record the objects with the help of the ResolverJournal.
	 *
	 * When the `... updateDependencies` is executed in deferred mode it allows
	 * a "late" access to track dependencies of column/row entities without having
	 * to resolve the QueryResult object on its own, see
	 * ResultArray::getNextDataValue/ResultArray::getNextDataItem.
	 *
	 * @since 2.4
	 *
	 * @param QueryResult|string $queryResult
	 *
	 * @return WikiPage[]|array
	 */
	public function getDependencyListByLateRetrievalFrom( $queryResult ) {
		if ( !$this->canResolve( $queryResult ) ) {
			return [];
		}

		$itemJournal = $queryResult->getItemJournal();

		$dependencyList = $itemJournal->getEntityList();
		$itemJournal->prune();

		return $dependencyList;
	}

	/**
	 * @since 2.3
	 *
	 * @param QueryResult|string $queryResult
	 *
	 * @return mixed[]
	 */
	public function getDependencyListFrom( $queryResult ): array {
		if ( !$this->canResolve( $queryResult ) ) {
			return [];
		}

		$query = $queryResult->getQuery();
		$description = $query->getDescription();

		$dependencySubjectList = [
			$query->getContextPage()
		];

		// Find entities described by the query
		$this->doResolveDependenciesFromDescription(
			$dependencySubjectList,
			$queryResult->getStore(),
			$description
		);

		$this->doResolveDependenciesFromPrintRequest(
			$dependencySubjectList,
			$description->getPrintRequests()
		);

		$this->doResolveDependenciesFromSortKeys(
			$dependencySubjectList,
			array_keys( $query->getSortKeys() )
		);

		$dependencySubjectList = array_merge(
			$dependencySubjectList,
			$queryResult->getResults()
		);

		$queryResult->reset();

		return $dependencySubjectList;
	}

	/**
	 * Resolving dependencies for non-embedded queries or limit=0 (which only
	 * links to Special:Ask via further results) is not required
	 */
	private function canResolve( $queryResult ): bool {
		return $queryResult instanceof QueryResult &&
			$queryResult->getQuery()->getContextPage() !== null &&
			$queryResult->getQuery()->getLimit() > 0;
	}

	private function doResolveDependenciesFromDescription(
		array &$subjects,
		$store,
		$description
	): void {
		// Ignore entities that use a comparator other than SMW_CMP_EQ
		// [[Has page::~Foo*]] or similar is going to be ignored
		if ( $description instanceof ValueDescription &&
			$description->getDataItem() instanceof WikiPage &&
			$description->getComparator() === SMW_CMP_EQ ) {
			$subjects[] = $description->getDataItem();
		}

		if ( $description instanceof ConceptDescription ) {
			$concept = $description->getConcept();
			if ( !isset( $subjects[$concept->getHash()] ) ) {
				$subjects[$concept->getHash()] = $concept;
				$this->doResolveDependenciesFromDescription(
					$subjects,
					$store,
					$this->getConceptDescription( $store, $concept )
				);
			}
		}

		if ( $description instanceof ClassDescription ) {
			foreach ( $description->getCategories() as $category ) {

				if ( $this->hierarchyLookup->hasSubcategory( $category ) ) {
					$this->doMatchSubcategory( $subjects, $category );
				}

				$subjects[] = $category;
			}
		}

		if ( $description instanceof SomeProperty ) {
			$this->doResolveDependenciesFromDescription( $subjects, $store, $description->getDescription() );
			$this->doMatchProperty( $subjects, $description->getProperty() );
		}

		if ( $description instanceof Conjunction || $description instanceof Disjunction ) {
			foreach ( $description->getDescriptions() as $description ) {
				$this->doResolveDependenciesFromDescription( $subjects, $store, $description );
			}
		}
	}

	private function doMatchProperty( array &$subjects, Property $property ): void {
		$key = $property->getKey();

		if ( $property->isInverse() ) {
			$property = new Property( $key );
		}

		$subject = $property->getCanonicalDiWikiPage();

		if ( $this->hierarchyLookup->hasSubproperty( $property ) ) {
			$this->doMatchSubproperty( $subjects, $subject, $property );
		}

		// Use the key here do match against pre-defined properties (e.g. _MDAT)
		$key = str_replace( ' ', '_', $key );

		if ( !isset( $this->propertyDependencyExemptionlist[$key] ) ) {
			$subjects[$subject->getHash()] = $subject;
		}
	}

	private function doMatchSubcategory( array &$subjects, WikiPage $category ): void {
		$hash = $category->getHash();
		$subcategories = [];

		// #1713
		// Safeguard against a possible category (or redirect thereof) to point
		// to itself by relying on tracking the hash of already inserted objects
		if ( !isset( $subjects[$hash] ) ) {
			$subcategories = $this->hierarchyLookup->getConsecutiveHierarchyList( $category );
		}

		foreach ( $subcategories as $subcategory ) {
			$subjects[$subcategory->getHash()] = $subcategory;

			if ( $this->hierarchyLookup->hasSubcategory( $subcategory ) ) {
				$this->doMatchSubcategory( $subjects, $subcategory );
			}
		}
	}

	private function doMatchSubproperty( array &$subjects, ?WikiPage $subject, Property $property ): void {
		$subproperties = [];

		// Using the DBKey as short-cut, as we don't expect to match sub-properties for
		// pre-defined properties instead it should be sufficient for user-defined
		// properties to rely on the normalized DBKey (e.g Has_page)
		if (
			!isset( $subjects[$subject->getHash()] ) &&
			!isset( $this->propertyDependencyExemptionlist[$subject->getDBKey()] ) ) {
			$subproperties = $this->hierarchyLookup->getConsecutiveHierarchyList( $property );
		}

		foreach ( $subproperties as $subproperty ) {

			if ( isset( $this->propertyDependencyExemptionlist[$subproperty->getKey()] ) ) {
				continue;
			}

			$subject = $subproperty->getCanonicalDiWikiPage();
			$subjects[$subject->getHash()] = $subject;

			$this->doMatchProperty( $subjects, $subproperty );
		}
	}

	private function doResolveDependenciesFromPrintRequest(
		array &$subjects,
		array $printRequests
	): void {
		foreach ( $printRequests as $printRequest ) {
			$data = $printRequest->getData();

			$dataItem = $data instanceof PropertyValue ? $data->getDataItem() : null;

			if ( $dataItem instanceof Property ) {
				$subjects[] = $dataItem->getCanonicalDiWikiPage();
			}

			// Category
			if ( $data instanceof Title ) {
				$subjects[] = WikiPage::newFromTitle( $data );
			}
		}
	}

	/**
	 * A sort value of any page can bring that page into the results, or move a listed one.
	 */
	private function doResolveDependenciesFromSortKeys( array &$subjects, array $sortKeys ): void {
		foreach ( $sortKeys as $sortKey ) {
			// A chain such as "Has parent.Has status" depends on each of its properties
			foreach ( explode( '.', (string)$sortKey ) as $label ) {
				$property = DataValueFactory::getInstance()->newPropertyValueByLabel( $label )->getDataItem();

				// The keys for sorting by page title, '' and '#', name no property
				if ( $property instanceof Property ) {
					$this->doMatchProperty( $subjects, $property );
				}
			}
		}
	}

	private function getConceptDescription( $store, WikiPage $concept ) {
		$value = $store->getPropertyValues(
			$concept,
			new Property( '_CONC' )
		);

		if ( $value === null || $value === [] ) {
			return new ThingDescription();
		}

		$value = end( $value );

		return ApplicationFactory::getInstance()->getQueryFactory()->newQueryParser()->getQueryDescription(
			$value->getConceptQuery()
		);
	}

}
