<?php

namespace SMW\MediaWiki;

use MediaWiki\Parser\ParserOutput;
use SMW\DataItems\Concept;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValues\PropertyChainValue;
use SMW\Enum;
use SMW\ParserData;
use SMW\Query\Language\ClassDescription;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Description;
use SMW\Query\Language\Disjunction;
use SMW\Query\Language\SomeProperty;
use SMW\Query\Language\ValueDescription;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\Services\ServicesFactory;
use SMW\Store;

/**
 * A rendering of a page, as far as the page's stored data goes. Only its queries read that data, so a change of the
 * data alters the rendering only if it is a change they can show.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class PageRendering {

	private const QUERIED_PROPERTIES = 'smw-queried-properties';

	// No property has an empty key, so this records a query that names none
	private const QUERY = '';

	// No property key contains a #, so this records a query that searches the text of pages
	private const TEXT = '#text';

	/**
	 * @param array<int|string> $queried the keys of the properties that the queries name, and QUERY and TEXT
	 */
	private function __construct( private readonly array $queried ) {
	}

	public static function addQuery( ParserOutput $parserOutput, Query $query, Store $store ): void {
		foreach ( [ self::QUERY, ...self::namedKeys( $query, $store ) ] as $key ) {
			$parserOutput->appendExtensionData( self::QUERIED_PROPERTIES, $key );
		}
	}

	/**
	 * @return array<int|string>
	 */
	private static function namedKeys( Query $query, Store $store ): array {
		$description = $query->getDescription();
		$concepts = [];
		$keys = $description === null ? [] : self::conditionKeys( $description, $store, $concepts );

		foreach ( $description?->getPrintRequests() ?? [] as $printRequest ) {
			$data = $printRequest->getData();

			if ( $data instanceof PropertyChainValue ) {
				foreach ( $data->getPropertyChainValues() as $propertyValue ) {
					$property = $propertyValue->getDataItem();
					$keys[] = $property instanceof Property ? $property->getKey() : null;
				}
			}

			if ( in_array( $printRequest->getMode(), [ PrintRequest::PRINT_CATS, PrintRequest::PRINT_CCAT ], true ) ) {
				$keys[] = Property::TYPE_CATEGORY;
			}

			$keys[] = $printRequest->getProperty()?->getKey();
		}

		return array_filter(
			[ ...$keys, ...array_keys( $query->getSortKeys() ) ],
			static fn ( $key ): bool => $key !== null
		);
	}

	/**
	 * @param Description $description
	 * @param Store $store
	 * @param string[] &$concepts the hashes of the concepts read so far, which the query reads only once
	 *
	 * @return string[]
	 */
	private static function conditionKeys( Description $description, Store $store, array &$concepts ): array {
		if ( $description instanceof SomeProperty ) {
			return [
				$description->getProperty()->getKey(),
				...self::conditionKeys( $description->getDescription(), $store, $concepts )
			];
		}

		if ( $description instanceof Conjunction || $description instanceof Disjunction ) {
			$keys = [];

			foreach ( $description->getDescriptions() as $part ) {
				array_push( $keys, ...self::conditionKeys( $part, $store, $concepts ) );
			}

			return $keys;
		}

		if ( $description instanceof ClassDescription ) {
			return [ Property::TYPE_CATEGORY ];
		}

		if ( $description instanceof ConceptDescription ) {
			return self::conceptKeys( $description->getConcept(), $store, $concepts );
		}

		if ( $description instanceof ValueDescription && self::searchesText( $description ) ) {
			return [ self::TEXT ];
		}

		return [];
	}

	/**
	 * @param WikiPage $concept
	 * @param Store $store
	 * @param string[] &$concepts
	 *
	 * @return string[]
	 */
	private static function conceptKeys( WikiPage $concept, Store $store, array &$concepts ): array {
		if ( in_array( $concept->getHash(), $concepts, true ) ) {
			return [];
		}

		$concepts[] = $concept->getHash();
		$definitions = $store->getPropertyValues( $concept, new Property( '_CONC' ) );
		$definition = end( $definitions );

		if ( !$definition instanceof Concept ) {
			return [];
		}

		return self::conditionKeys(
			ServicesFactory::getInstance()->getQueryFactory()->newQueryParser()->getQueryDescription(
				$definition->getConceptQuery()
			),
			$store,
			$concepts
		);
	}

	/**
	 * [[in:...]], [[phrase:...]], [[not:...]] and [[~~...]] search what the store indexed of a page, which can be its
	 * text
	 */
	private static function searchesText( ValueDescription $description ): bool {
		return $description->getProperty() === null &&
			in_array( $description->getComparator(), [ SMW_CMP_LIKE, SMW_CMP_NLKE ], true ) &&
			str_starts_with( $description->getDataItem()->getSerialization(), '~' );
	}

	public static function fromParserOutput( ParserOutput $parserOutput ): self {
		return new self( array_keys( $parserOutput->getExtensionData( self::QUERIED_PROPERTIES ) ?? [] ) );
	}

	/**
	 * While a page renders, only its queries read its stored data, except on a property page, which shows its own
	 * specification
	 *
	 * @param ParserData $parserData the data of this rendering, for the store update that would purge it
	 * @param string[] $exemptPropertyKeys properties whose changes count only where a query names them
	 */
	public function purgeOnlyForShownChanges( ParserData $parserData, array $exemptPropertyKeys ): void {
		if ( $parserData->getTitle()->getNamespace() === SMW_NS_PROPERTY ) {
			$parserData->getSemanticData()->setOption( Enum::OPT_UNSHOWN_PROPERTIES, [] );
			return;
		}

		if ( $this->queried === [] ) {
			$parserData->setOption( Enum::OPT_SUSPEND_PURGE, true );
			return;
		}

		$parserData->getSemanticData()->setOption(
			Enum::OPT_UNSHOWN_PROPERTIES,
			$this->unshownPropertyKeys( $exemptPropertyKeys )
		);
	}

	/**
	 * @param string[] $exemptPropertyKeys properties whose changes count only where a query names them
	 *
	 * @return string[] the keys of the exempt properties whose changes the queries cannot show
	 */
	private function unshownPropertyKeys( array $exemptPropertyKeys ): array {
		if ( in_array( self::TEXT, $this->queried, true ) ) {
			return [];
		}

		return array_values( array_diff( str_replace( ' ', '_', $exemptPropertyKeys ), $this->queried ) );
	}

}
