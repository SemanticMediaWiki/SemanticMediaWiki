<?php

namespace SMW\Property;

use RuntimeException;
use SMW\DataItems\Blob;
use SMW\DataItems\Boolean;
use SMW\DataItems\DataItem;
use SMW\DataItems\Number;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\DisplayTitleFinder;
use SMW\EntityCache;
use SMW\Localizer\Message;
use SMW\PropertyRegistry;
use SMW\Services\Exception\ServiceNotFoundException;
use SMW\Store;

/**
 * This class should be accessed via ApplicationFactory::getPropertySpecificationLookup
 * to ensure a singleton instance.
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 * @author thomas-topway-it for KM-A
 */
class SpecificationLookup {

	/**
	 * Identifies types used as part of the generate key to distinguish between
	 * instances that would create the same entity key
	 */
	const CACHE_NS_KEY_SPECIFICATIONLOOKUP = ':propertyspecificationlookup';
	const CACHE_NS_KEY_SPECIFICATIONLOOKUP_PREFERREDLABEL = ':propertyspecificationlookup:preferredlabel';
	const CACHE_NS_KEY_SPECIFICATIONLOOKUP_DESCRIPTION = ':propertyspecificationlookup:description';

	/**
	 * @var EntityCache
	 */
	private $entityCache;

	/**
	 * @var string
	 */
	private $languageCode = 'en';

	/**
	 * @var bool
	 */
	private $skipCache = false;

	/**
	 * @since 2.4
	 */
	public function __construct(
		private readonly Store $store,
		EntityCache $entityCache,
	) {
		$this->entityCache = $entityCache;
	}

	/**
	 * @since 3.1
	 *
	 * @param bool $skipCache
	 */
	public function skipCache( $skipCache = true ): void {
		$this->skipCache = $skipCache;
	}

	/**
	 * @since 3.1
	 *
	 * @param string $languageCode
	 */
	public function setLanguageCode( $languageCode ): void {
		$this->languageCode = $languageCode;
	}

	/**
	 * @since 2.4
	 *
	 * @param WikiPage $subject
	 */
	public function invalidateCache( WikiPage $subject ): void {
		$this->entityCache->invalidate( $subject );
	}

	/**
	 * Loads what displaying values of the properties needs to know about them
	 * with one request to the cache.
	 *
	 * @since 7.5.3
	 *
	 * @param Property[] $properties
	 */
	public function prefetchForDisplay( array $properties, string $languageCode ): void {
		$subjects = [];

		foreach ( $properties as $property ) {
			$subject = $property->getCanonicalDiWikiPage();

			$subjects[Store::makeRedirectCacheKey( $this->entityCache, $subject )] = $subject;
			$subjects[DisplayTitleFinder::makeCacheKey( $this->entityCache, $subject )] = $subject;
			$subjects[$this->makePreferredLabelKey( $subject, $languageCode )] = $subject;
			$subjects[$this->makeDescriptionKey( $subject, $languageCode, true )] = $subject;

			foreach ( [ '_TYPE', '_PROFILE_SCHEMA', '_PREC' ] as $target ) {
				$subjects[$this->makeSpecificationKey( $subject, $target )] = $subject;
			}
		}

		$this->entityCache->prefetch( $subjects );
	}

	private function makeSpecificationKey( WikiPage $subject, string $target ): string {
		return $this->entityCache->makeKey( self::CACHE_NS_KEY_SPECIFICATIONLOOKUP, $subject, $target );
	}

	private function makePreferredLabelKey( WikiPage $subject, string $languageCode ): string {
		return $this->entityCache->makeKey( self::CACHE_NS_KEY_SPECIFICATIONLOOKUP_PREFERREDLABEL, $subject, $languageCode );
	}

	private function makeDescriptionKey( WikiPage $subject, string $languageCode, bool $parsed ): string {
		return $this->entityCache->makeKey(
			self::CACHE_NS_KEY_SPECIFICATIONLOOKUP_DESCRIPTION,
			$subject,
			$languageCode . ':' . ( $parsed ? '1' : '0' )
		);
	}

	/**
	 * @since 2.5
	 *
	 * @param Property|WikiPage $source
	 * @param Property $target
	 *
	 * @return bool|array|DataItem[]
	 */
	public function getSpecification( $source, Property $target ) {
		if ( $source instanceof Property ) {
			$subject = $source->getCanonicalDiWikiPage();
		} elseif ( $source instanceof WikiPage ) {
			$subject = $source;
		} else {
			throw new RuntimeException( "Invalid request instance type" );
		}

		if ( $subject === null ) {
			return [];
		}

		if ( $this->skipCache ) {
			return $this->findSpecification( $subject, $target );
		}

		return $this->entityCache->getWithSetCallback(
			$subject,
			$this->makeSpecificationKey( $subject, $target->getKey() ),
			EntityCache::TTL_WEEK,
			fn () => $this->findSpecification( $subject, $target )
		);
	}

	/**
	 * @return DataItem[]
	 */
	private function findSpecification( WikiPage $subject, Property $target ): array {
		$dataItems = $this->store->getPropertyValues(
			$subject,
			$target
		);

		if ( !is_array( $dataItems ) ) {
			$dataItems = [];
		}

		return $dataItems;
	}

	/**
	 * @since 2.5
	 *
	 * @param Property $property
	 *
	 * @return false|DataItem
	 */
	public function getFieldListBy( Property $property ): DataItem|false {
		$fieldList = false;
		$dataItems = $this->getSpecification( $property, new Property( '_LIST' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {
			$fieldList = end( $dataItems );
		}

		return $fieldList;
	}

	/**
	 * @since 2.5
	 *
	 * @param Property $property
	 * @param string $languageCode
	 *
	 * @return string
	 */
	public function getPreferredPropertyLabelByLanguageCode( Property $property, $languageCode = '' ) {
		$subject = $property->getCanonicalDiWikiPage();
		if ( $subject === null ) {
			return '';
		}

		return $this->entityCache->getWithSetCallback(
			$subject,
			$this->makePreferredLabelKey( $subject, $languageCode ),
			EntityCache::TTL_WEEK,
			fn () => $this->getTextByLanguageCode(
				$subject,
				new Property( '_PPLB' ),
				$languageCode
			)
		);
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 *
	 * @return bool
	 */
	public function hasUniquenessConstraint( Property $property ): bool {
		$hasUniquenessConstraint = false;
		$dataItems = $this->getSpecification( $property, new Property( '_PVUC' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {
			$dataItem = end( $dataItems );
			$hasUniquenessConstraint = $dataItem instanceof Boolean && $dataItem->getBoolean();
		}

		return $hasUniquenessConstraint;
	}

	/**
	 * @since 3.0
	 *
	 * @param Property $property
	 *
	 * @return DataItem|null
	 */
	public function getPropertyGroup( Property $property ): ?DataItem {
		$dataItem = null;
		$dataItems = $this->getSpecification( $property, new Property( '_INST' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {

			foreach ( $dataItems as $dataItem ) {
				$pv = $this->store->getPropertyValues(
					$dataItem,
					new Property( '_PPGR' )
				);

				$di = end( $pv );

				if ( $di instanceof Boolean && $di->getBoolean() ) {
					return $dataItem;
				}
			}
		}

		return null;
	}

	/**
	 * @since 2.5
	 *
	 * @param Property $property
	 *
	 * @return DataItem|null
	 */
	public function getExternalFormatterUri( Property $property ): ?DataItem {
		$dataItem = null;
		$dataItems = $this->getSpecification( $property, new Property( '_PEFU' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {
			$dataItem = end( $dataItems );
		}

		return $dataItem;
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 *
	 * @return string
	 */
	public function getAllowedPatternBy( Property $property ): string {
		$allowsPattern = '';
		$dataItems = $this->getSpecification( $property, new Property( '_PVAP' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {
			$dataItem = end( $dataItems );

			if ( $dataItem instanceof Blob ) {
				$allowsPattern = $dataItem->getString();
			}
		}

		return $allowsPattern;
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 *
	 * @return array
	 */
	public function getAllowedValues( Property $property ): array {
		$allowsValues = [];
		$dataItems = $this->getSpecification( $property, new Property( '_PVAL' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {
			$allowsValues = $dataItems;
		}

		return $allowsValues;
	}

	/**
	 * @since 2.5
	 *
	 * @param Property $property
	 *
	 * @return array
	 */
	public function getAllowedListValues( Property $property ): array {
		$allowsListValue = [];
		$dataItems = $this->getSpecification( $property, new Property( '_PVALI' ) );

		if ( is_array( $dataItems ) && $dataItems !== [] ) {
			$allowsListValue = $dataItems;
		}

		return $allowsListValue;
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 *
	 * @return int|false
	 */
	public function getDisplayPrecision( Property $property ): int|false {
		$displayPrecision = false;
		$dataItems = $this->getSpecification( $property, new Property( '_PREC' ) );

		if ( $dataItems !== false && $dataItems !== [] ) {
			$dataItem = end( $dataItems );

			if ( $dataItem instanceof Number ) {
				$displayPrecision = abs( (int)$dataItem->getNumber() );
			}
		}

		return $displayPrecision;
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 *
	 * @return array
	 */
	public function getDisplayUnits( Property $property ): array {
		$units = [];
		$dataItems = $this->getSpecification( $property, new Property( '_UNIT' ) );

		if ( $dataItems !== false && $dataItems !== [] ) {
			foreach ( $dataItems as $dataItem ) {
				if ( $dataItem instanceof Blob ) {
					$units = array_merge( $units, preg_split( '/\s*,\s*/u', $dataItem->getString() ) );
				}
			}
		}

		return $units;
	}

	/**
	 * @since 2.4
	 *
	 * @param Property $property
	 * @param string $languageCode
	 * @param mixed|null $linker
	 *
	 * @return string
	 */
	public function getPropertyDescriptionByLanguageCode( Property $property, string $languageCode = '', $linker = null ): string {
		return $this->findPropertyDescription( $property, $languageCode, $linker !== null );
	}

	/**
	 * The description as HTML, whichever of the two sources it comes from: a
	 * description defined on the property page is stored as wikitext and is
	 * parsed here, a predefined description comes from a system message and is
	 * requested in its parsed form.
	 *
	 * @since 7.3.0
	 */
	public function getPropertyDescriptionAsHtml( Property $property, string $languageCode = '' ): string {
		return $this->findPropertyDescription( $property, $languageCode, true );
	}

	private function findPropertyDescription( Property $property, string $languageCode, bool $parsed ): string {
		$subject = $property->getCanonicalDiWikiPage();
		if ( $subject === null ) {
			return '';
		}

		return (string)$this->entityCache->getWithSetCallback(
			$subject,
			$this->makeDescriptionKey( $subject, $languageCode, $parsed ),
			EntityCache::TTL_WEEK,
			fn () => $this->buildPropertyDescription( $property, $subject, $languageCode, $parsed )
		);
	}

	private function buildPropertyDescription( Property $property, WikiPage $subject, string $languageCode, bool $parsed ): string {
		$text = trim( $this->getTextByLanguageCode(
			$subject,
			new Property( '_PDESC' ),
			$languageCode
		) ?? '' );

		if ( $text !== '' ) {
			// A description defined on the property page is stored as wikitext,
			// so a caller that displays it as HTML has to have it parsed (#5494)
			$text = $parsed ? $this->parse( $text, $languageCode ) : $text;
		} elseif ( !$property->isUserDefined() ) {
			// If a local property description wasn't available for a predefined property
			// the try to find a system translation
			$text = $this->getPredefinedPropertyDescription( $property, $languageCode, $parsed );
		}

		return trim( $text );
	}

	private function parse( string $text, string $languageCode ): string {
		// trim: the parse can leave a trailing newline, which an attribute
		// encoder would turn into a visible character reference
		return trim( Message::get( [ 'smw-parse', $text ], Message::PARSE, $languageCode ) );
	}

	private function getPredefinedPropertyDescription( Property $property, string $languageCode, bool $parsed ): string {
		$description = '';
		$key = $property->getKey();

		$msgKey = PropertyRegistry::getInstance()->findPropertyDescriptionMsgKeyById( $key );
		if ( $msgKey === '' ) {
			$msgKey = 'smw-property-predefined' . str_replace( '_', '-', strtolower( $key ) );
		}

		if ( !Message::exists( $msgKey ) ) {
			return $description;
		}

		$dataValue = DataValueFactory::getInstance()->newPropertyValueByItem(
			$property
		);

		$label = $dataValue->getFormattedLabel();

		$message = Message::get(
			[ $msgKey, $label ],
			$parsed ? Message::PARSE : Message::ESCAPED,
			$languageCode
		);

		return $message;
	}

	/**
	 * @param WikiPage|null $subject
	 * @param Property $property
	 * @param string $languageCode
	 *
	 * @return string
	 */
	private function getTextByLanguageCode( ?WikiPage $subject, Property $property, $languageCode ) {
		// @TODO move in the constructor ?
		try {
			$monolingualTextLookup = $this->store->service( 'MonolingualTextLookup' );
		} catch ( ServiceNotFoundException ) {
			return '';
		}

		if ( $monolingualTextLookup === null ) {
			return '';
		}

		$dataValue = $monolingualTextLookup->newDataValue(
			$subject,
			$property,
			$languageCode
		);

		if ( $dataValue === null ) {
			$languageFalldownAndInverse = new LanguageFalldownAndInverse( $monolingualTextLookup, $subject, $property, $languageCode );

			// @see https://github.com/SemanticMediaWiki/SemanticMediaWiki/issues/5342
			[ $dataValue, $languageCode ] = $languageFalldownAndInverse->tryout();

			if ( $dataValue === null ) {
				return '';
			}
		}

		$dv = $dataValue->getTextValueByLanguageCode(
			$languageCode
		);

		return $dv->getShortWikiText();
	}

}
