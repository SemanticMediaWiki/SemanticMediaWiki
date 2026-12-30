<?php

namespace SMW\MediaWiki\Specials\SearchByProperty;

use SMW\DataItems\Property;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\DataValues\NumberValue;
use SMW\DataValues\PropertyValue;
use SMW\DataValues\TelephoneUriValue;
use SMW\Encoder;

/**
 * @license GPL-2.0-or-later
 * @since   2.1
 *
 * @author mwjames
 */
class PageRequestOptions {

	private Encoder $urlEncoder;

	/**
	 * @var PropertyValue
	 */
	public $property;

	/**
	 * @var string
	 */
	public $propertyString;

	/**
	 * @var string
	 */
	public $valueString;

	/**
	 * @var DataValue|null
	 */
	public $value;

	/**
	 * @var int
	 */
	public $limit = 20;

	/**
	 * @var int
	 */
	public $offset = 0;

	/**
	 * @var bool
	 */
	public $nearbySearch = false;

	/**
	 * @since 2.1
	 */
	public function __construct(
		private $queryString,
		private array $requestOptions,
	) {
		$this->urlEncoder = new Encoder();
	}

	/**
	 * @since 2.1
	 */
	public function initialize(): void {
		$params = explode( '/', $this->queryString );
		reset( $params );
		$escaped = false;

		// Remove empty elements
		$params = array_filter( $params, 'strlen' );

		$property = $this->requestOptions['property'] ?? current( $params );
		// MediaWiki turns spaces in the subpage into `_` (a literal `_` is escaped as -5F)
		$value = $this->requestOptions['value'] ?? str_replace( '_', ' ', (string)next( $params ) );

		// Auto-generated link is marked with a leading :
		if ( is_string( $property ) && $property !== '' && $property[0] === ':' ) {
			$escaped = true;
			$property = $this->urlEncoder->unescape( ltrim( $property, ':' ) );
		}

		// @phan-suppress-next-line PhanTypeMismatchProperty
		$this->property = DataValueFactory::getInstance()->newPropertyValueByLabel(
			str_replace( [ '_' ], [ ' ' ], $property )
		);

		$dataItem = $this->property->getDataItem();

		if ( !$dataItem instanceof Property ) {
			$this->propertyString = $property;
			$this->value = null;
			$this->valueString = $value;
		} else {
			$this->propertyString = $dataItem->getLabel();
			$this->valueString = $this->getValue( (string)$value, $escaped );
		}

		$this->setLimit();
		$this->setOffset();
		$this->setNearbySearch();
	}

	private function getValue( string $value, bool $escaped ): string {
		$this->value = DataValueFactory::getInstance()->newDataValueByProperty(
			$this->property->getDataItem()
		);

		$value = $this->unescape( $value, $escaped );
		$this->value->setUserValue( $value );

		return $this->value->isValid() ? $this->value->getWikiValue() : $value;
	}

	private function unescape( string $value, bool $escaped ): string {
		if ( $this->value instanceof NumberValue ) {
			$value = $escaped ? str_replace( [ '-20', '-2D' ], [ ' ', '-' ], $value ) : $value;
			// Do not try to decode things like 1.2e-13
			// Signals that we don't want any precision limitation
			$this->value->setOption( NumberValue::NO_DISP_PRECISION_LIMIT, true );
		} elseif ( $this->value instanceof TelephoneUriValue ) {
			$value = $escaped ? str_replace( [ '-20', '-2D' ], [ ' ', '-' ], $value ) : $value;
			// No encoding to avoid turning +1-201-555-0123
			// into +1 1U523 or further obfuscate %2B1-2D201-2D555-2D0123 ...
		} else {
			$value = $escaped ? $this->urlEncoder->unescape( $value ) : $value;
		}

		return $value;
	}

	private function setLimit(): void {
		if ( isset( $this->requestOptions['limit'] ) ) {
			$this->limit = intval( $this->requestOptions['limit'] );
		}
	}

	private function setOffset(): void {
		if ( isset( $this->requestOptions['offset'] ) ) {
			$this->offset = intval( $this->requestOptions['offset'] );
		}
	}

	private function setNearbySearch(): void {
		if ( $this->value === null ) {
			return;
		}

		if ( isset( $this->requestOptions['nearbySearchForType'] ) && is_array( $this->requestOptions['nearbySearchForType'] ) ) {
			$this->nearbySearch = in_array( $this->value->getTypeID(), $this->requestOptions['nearbySearchForType'] );
		}
	}

}
