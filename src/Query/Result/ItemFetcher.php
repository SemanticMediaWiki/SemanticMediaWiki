<?php

namespace SMW\Query\Result;

use Iterator;
use SMW\DataItems\Blob;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataTypeRegistry;
use SMW\Parser\InTextAnnotationParser;
use SMW\Query\PrintRequest;
use SMW\Query\QueryToken;
use SMW\RequestOptions;
use SMW\SQLStore\EntityStore\PrefetchCache;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class ItemFetcher {

	/**
	 * @var PrefetchCache
	 */
	private $prefetchCache;

	private ?PrintRequest $printRequest = null;

	private ?QueryToken $queryToken = null;

	private bool $prefetch = true;

	/**
	 * @var array<string,Property>
	 */
	private array $plainProperties = [];

	/**
	 * @since 3.1
	 *
	 * @param Store $store
	 * @param WikiPage[] $dataItems Pages of the result
	 * @param PrintRequest[] $printRequests All printouts of the result; the values of the plain ones are fetched together
	 */
	public function __construct(
		private readonly Store $store,
		private readonly array $dataItems = [],
		array $printRequests = [],
	) {
		foreach ( $printRequests as $printRequest ) {
			$property = $this->findPlainProperty( $printRequest );

			if ( $property !== null ) {
				$this->plainProperties[$property->getKey()] = $property;
			}
		}
	}

	/**
	 * @since 3.1
	 *
	 * @param int $features
	 */
	public function setPrefetchFlag( $features ): void {
		$this->prefetch = ( (int)$features & SMW_QUERYRESULT_PREFETCH ) != 0;
	}

	/**
	 * @since 3.1
	 *
	 * @param PrintRequest $printRequest
	 */
	public function setPrintRequest( PrintRequest $printRequest ): void {
		$this->printRequest = $printRequest;
	}

	/**
	 * @since 3.1
	 *
	 * @param QueryToken|null $queryToken
	 */
	public function setQueryToken( ?QueryToken $queryToken = null ): void {
		$this->queryToken = $queryToken;
	}

	/**
	 * @since 3.1
	 *
	 * @param DataItem|null|false $dataItem
	 */
	public function highlightTokens( $dataItem ): DataItem|false|null|Blob {
		if ( !$dataItem instanceof Blob || !$this->printRequest instanceof PrintRequest ) {
			return $dataItem;
		}

		$type = $this->printRequest->getTypeID();

		// Avoid `_cod`, `_eid` or similar types that use the Blob as storage
		// object
		if (
			$type !== '_txt' &&
			!DataTypeRegistry::getInstance()->isRecordType( $type ) ) {
			return $dataItem;
		}

		$outputFormat = $this->printRequest->getOutputFormat();

		// #2325
		// Output format marked with -raw are allowed to retain a possible [[ :: ]]
		// annotation
		// '-ia' is deprecated use `-raw`
		if ( strpos( $outputFormat, '-raw' ) !== false || strpos( $outputFormat, '-ia' ) !== false ) {
			return $dataItem;
		}

		// #1314
		$string = InTextAnnotationParser::removeAnnotation(
			$dataItem->getString()
		);

		// #2253
		if ( $this->queryToken !== null ) {
			$string = $this->queryToken->highlight( $string );
		}

		return new Blob( $string );
	}

	/**
	 * @since 3.1
	 *
	 * @param array $dataItems
	 * @param Property $property
	 * @param RequestOptions $requestOptions
	 *
	 * @return array
	 */
	public function fetch( array $dataItems, Property $property, RequestOptions $requestOptions ): array {
		if ( !$this->prefetch ) {
			return $this->legacyFetch( $dataItems, $property, $requestOptions );
		}

		if ( $this->prefetchCache === null ) {
			$this->prefetchCache = $this->store->service( 'PrefetchCache' );
		}

		$propertyValues = [];
		$prop = $property->getKey();

		// In prefetch mode avoid restriting the result due to use of WHERE IN
		$requestOptions->exclude_limit = true;

		// Later chain elements traverse the values of each row, so they need a
		// prefetch per row; anything else prefetches the entire result once
		$isLaterChainElement = $requestOptions->isChain && !( $requestOptions->isFirstChain ?? false );

		if ( $isLaterChainElement ) {
			$this->prefetchCache->prefetch( $dataItems, $property, $requestOptions );
		} elseif ( !$this->prefetchCache->isCached( $property, $requestOptions ) ) {
			if ( count( $this->plainProperties ) > 1 && $this->findPlainProperty( $this->printRequest ) !== null ) {
				$this->prefetchCache->prefetchProperties( $this->dataItems, $this->plainProperties, $requestOptions );
			} else {
				$this->prefetchCache->prefetch( $this->dataItems, $property, $requestOptions );
			}
		}

		foreach ( $dataItems as $subject ) {

			if ( !$subject instanceof WikiPage ) {
				continue;
			}

			$pv = $this->prefetchCache->getPropertyValues(
				$subject,
				$property,
				$requestOptions
			);

			if ( $pv === [] ) {
				continue;
			}

			$propertyValues = array_merge( $propertyValues, $pv );
			unset( $pv );
		}

		array_walk( $propertyValues, function ( &$dataItem ): void {
			$dataItem = $this->highlightTokens( $dataItem );
		} );

		return $propertyValues;
	}

	private function findPlainProperty( PrintRequest $printRequest ): ?Property {
		if (
			!$printRequest->isMode( PrintRequest::PRINT_PROP ) ||
			$printRequest->getParameter( 'limit' ) !== false ||
			$printRequest->getParameter( 'order' ) !== false ) {
			return null;
		}

		$property = $printRequest->getProperty();

		return $property === null || $property->isInverse() ? null : $property;
	}

	/**
	 * @return mixed[]
	 */
	private function legacyFetch( array $dataItems, Property $property, RequestOptions $requestOptions ): array {
		$propertyValues = [];
		$requestOptions->setOption( RequestOptions::CONDITION_CONSTRAINT_RESULT, false );
		$requestOptions->setCaller( __METHOD__ );

		foreach ( $dataItems as $dataItem ) {

			if ( !$dataItem instanceof WikiPage ) {
				continue;
			}

			$pv = $this->store->getPropertyValues(
				$dataItem,
				$property,
				$requestOptions
			);

			if ( $pv instanceof Iterator ) {
				$pv = iterator_to_array( $pv );
			}

			$propertyValues = array_merge( $propertyValues, $pv );
			unset( $pv );
		}

		array_walk( $propertyValues, function ( &$dataItem ): void {
			$dataItem = $this->highlightTokens( $dataItem );
		} );

		return $propertyValues;
	}

}
