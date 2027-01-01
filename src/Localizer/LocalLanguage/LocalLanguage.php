<?php

namespace SMW\Localizer\LocalLanguage;

use LocalisationCache;
use MediaWiki\Language\Language;
use MediaWiki\MediaWikiServices;
use SMW\DataValues\Time\DateTokenizer;
use SMW\Services\ServicesFactory;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * The language data Semantic MediaWiki keeps in its own JSON files, such as the
 * names of built-in datatypes and properties
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class LocalLanguage {

	private static ?LocalLanguage $instance = null;

	private string $languageCode = 'en';

	private string $canonicalFallbackLanguageCode = 'en';

	private array $propertyIdByLabelMap = [];

	private array $dateFormatsMap = [];

	private array $monthMap = [];

	private array $months = [];

	/**
	 * @since 2.4
	 */
	public function __construct(
		private readonly LanguageContents $languageContents,
		private readonly LocalisationCache $localisationCache,
		private readonly BagOStuff $cache,
	) {
	}

	/**
	 * @since 2.4
	 */
	public static function getInstance(): LocalLanguage {
		if ( self::$instance !== null ) {
			return self::$instance;
		}

		$services = MediaWikiServices::getInstance();

		self::$instance = new self(
			new LanguageContents(
				new JsonContentsFileReader(),
				new FallbackFinder( $services->getLanguageFallback() )
			),
			$services->getLocalisationCache(),
			ServicesFactory::getInstance()->getObjectCache()
		);

		return self::$instance;
	}

	/**
	 * @since 2.4
	 */
	public static function clear(): void {
		self::$instance = null;
	}

	/**
	 * @since 2.4
	 */
	public function getCode(): string {
		return $this->languageCode;
	}

	/**
	 * @since 2.4
	 */
	public function fetch( string $languageCode ): static {
		$this->languageCode = strtolower( trim( $languageCode ) );
		$this->canonicalFallbackLanguageCode = $this->languageContents->getCanonicalFallbackLanguageCode();

		return $this;
	}

	/**
	 * Return all labels that are available as names for built-in datatypes. Those
	 * are the types that users can access via [[has type::...]] (more built-in
	 * types may exist for internal purposes but the user won't need to
	 * know this). The returned array is indexed by (internal) type ids.
	 *
	 * @since 2.4
	 */
	public function getDatatypeLabels(): array {
		return $this->languageContents->get(
			'datatype.labels',
			$this->languageCode
		);
	}

	/**
	 * @since 2.5
	 */
	public function findDatatypeByLabel( string $label ): string {
		$label = mb_strtolower( $label );

		$datatypeLabels = $this->getDatatypeLabels();
		$datatypeLabels = array_flip( $datatypeLabels );
		$datatypeLabels += $this->getDatatypeAliases();

		foreach ( $datatypeLabels as $key => $id ) {
			if ( mb_strtolower( $key ) === $label ) {
				return $id;
			}
		}

		return '';
	}

	/**
	 * @since 2.4
	 */
	public function getCanonicalDatatypeLabels(): array {
		$datatypeLabels = $this->languageContents->get(
			'datatype.labels',
			$this->canonicalFallbackLanguageCode
		);

		$canonicalPropertyLabels = array_flip( $datatypeLabels );

		return $canonicalPropertyLabels;
	}

	/**
	 * Return an array that maps aliases to internal type ids. All ids used here
	 * should also have a primary label defined in m_DatatypeLabels.
	 *
	 * @since 2.4
	 */
	public function getDatatypeAliases(): array {
		return $this->languageContents->get(
			'datatype.aliases',
			$this->languageCode
		);
	}

	/**
	 * @since 2.4
	 */
	public function getCanonicalPropertyLabels(): array {
		$canonicalPropertyLabels = $this->languageContents->get(
			'property.labels',
			$this->canonicalFallbackLanguageCode
		);

		$canonicalPropertyLabels = array_flip( $canonicalPropertyLabels );

		$canonicalPropertyLabels += $this->languageContents->get(
			'property.aliases',
			$this->canonicalFallbackLanguageCode
		);

		$canonicalPropertyLabels += $this->languageContents->get(
			'datatype.aliases',
			$this->canonicalFallbackLanguageCode
		);

		return $canonicalPropertyLabels;
	}

	/**
	 * Function that returns the labels for predefined properties.
	 *
	 * @since 2.4
	 */
	public function getPropertyLabels(): array {
		return $this->languageContents->get(
			'property.labels',
			$this->languageCode
		);
	}

	/**
	 * Aliases for predefined properties, if any.
	 *
	 * @since 2.4
	 */
	public function getCanonicalPropertyAliases(): array {
		$canonicalPropertyAliases = $this->languageContents->get(
			'property.aliases',
			$this->canonicalFallbackLanguageCode
		);

		// Add standard property lables from the canonical language as
		// aliases
		$propertyLabels = $this->languageContents->get(
			'property.labels',
			$this->canonicalFallbackLanguageCode
		);

		$canonicalPropertyAliases += array_flip( $propertyLabels );

		return $canonicalPropertyAliases;
	}

	/**
	 * Aliases for predefined properties, if any.
	 *
	 * @since 2.4
	 */
	public function getPropertyAliases(): array {
		$propertyAliases = $this->languageContents->get(
			'property.aliases',
			$this->languageCode
		);

		$propertyLabels = $this->languageContents->get(
			'property.labels',
			$this->languageCode
		);

		$propertyAliases += array_flip( $propertyLabels );

		return $propertyAliases;
	}

	/**
	 * Function receives property name (for example, `Modificatino date') and
	 * returns a property id (for example, `_MDAT'). Property name may be
	 * localized one. If property name is not recognized, a null value returned.
	 *
	 * @since 2.4
	 */
	public function getPropertyIdByLabel( $label ): ?string {
		$this->initPropertyIdByLabelMap( $this->languageCode );

		$map = $this->propertyIdByLabelMap[$this->languageCode];

		return $map['label'][$label] ?? $map['alias'][$label] ?? null;
	}

	/**
	 * @deprecated since 7.5.0
	 * @since 3.0
	 */
	public function getPropertyLabelList(): array {
		$this->initPropertyIdByLabelMap( $this->languageCode );

		if ( isset( $this->propertyIdByLabelMap[$this->languageCode] ) ) {
			return $this->propertyIdByLabelMap[$this->languageCode];
		}

		return [];
	}

	/**
	 * Function that returns the preferred date formats
	 *
	 * Preferred interpretations for dates with 1, 2, and 3 components. There
	 * is an array for each case, and the constants define the obvious order
	 * (e.g. SMW_YDM means "first Year, then Day, then Month). Unlisted
	 * combinations will not be accepted at all.
	 *
	 * @since 2.4
	 */
	public function getDateFormats(): array {
		$languageCode = $this->languageCode;

		if ( !isset( $this->dateFormatsMap[$languageCode] ) || $this->dateFormatsMap[$languageCode] === [] ) {
			$this->dateFormatsMap[$languageCode] = $this->getDateFormatsByLanguageCode( $languageCode );
		}

		return $this->dateFormatsMap[$languageCode];
	}

	/**
	 * The English formats in every language
	 *
	 * @deprecated since 7.5.3, use Localizer::getIcuDateFormat()
	 * @since 2.4
	 */
	public function getPreferredDateFormatByPrecision( ?int $precision = null ): string {
		return match ( $precision ) {
			SMW_PREC_Y => 'Y',
			SMW_PREC_YM => 'F Y',
			SMW_PREC_YMD => 'F j, Y',
			SMW_PREC_YMDT => 'H:i:s, j F Y',
			SMW_PREC_YMDTZ => 'H:i:s T, j F Y',
			default => 'd F Y H:i:s',
		};
	}

	/**
	 * Function looks up a month and returns the corresponding number.
	 *
	 * @since 2.4
	 *
	 * @param string $label
	 *
	 * @return false|int
	 */
	public function findMonthNumberByLabel( $label ): int|float|false {
		$label = mb_strtolower( $label );

		foreach ( array_unique( [ $this->languageCode, $this->canonicalFallbackLanguageCode ] ) as $languageCode ) {
			foreach ( $this->getMonths( $languageCode ) as $key => $value ) {
				foreach ( $value as $variant ) {
					if ( mb_strtolower( $variant ) === $label ) {
						return $key + 1; // array starts with 0
					}
				}
			}
		}

		return false;
	}

	/**
	 * The labels of each month from January: the names that MediaWiki ships for the
	 * first language in the fallback chain whose SMW language file has dates, then
	 * those that the file adds, or the English ones where it adds none
	 *
	 * @since 7.5.0
	 *
	 * @return string[][]
	 */
	public function getMonthLabels(): array {
		return $this->getMonths( $this->languageCode );
	}

	/**
	 * As getMonthLabels(), in the canonical fallback language, English
	 *
	 * @since 7.5.0
	 *
	 * @return string[][]
	 */
	public function getCanonicalMonthLabels(): array {
		return $this->getMonths( $this->canonicalFallbackLanguageCode );
	}

	private function getMonths( string $languageCode ): array {
		if ( !isset( $this->months[$languageCode] ) || $this->months[$languageCode] === [] ) {
			$this->months[$languageCode] = $this->findMonths( $languageCode );
		}

		return $this->months[$languageCode];
	}

	private function findMonths( string $languageCode ): array {
		$source = $this->languageContents->findLanguageWithSection( 'date', $languageCode );
		$months = $this->languageContents->get( 'date.months', $source );

		// The English file lists every name
		if ( $source === $this->canonicalFallbackLanguageCode ) {
			return $months;
		}

		// By default, MediaWiki reads each of its messages with a database query of its own
		return $this->cache->getWithSetCallback(
			smwfCacheKey( 'smw:months', [ MW_VERSION, $languageCode, $source, $months ] ),
			BagOStuff::TTL_DAY,
			fn (): array => $this->addMediaWikiMonthNames( $months, $source, $languageCode )
		);
	}

	private function addMediaWikiMonthNames( array $months, string $source, string $languageCode ): array {
		$ownMonths = $this->indexMediaWikiMonthNames( $languageCode );

		foreach ( $months as $index => $labels ) {
			// Kumyk abbreviates November as Май, which is May in Russian, its fallback
			$names = array_filter(
				$this->getMediaWikiMonthNames( $source, $index ),
				static fn ( string $name ): bool => ( $ownMonths[mb_strtolower( $name )] ?? $index ) === $index
			);

			$months[$index] = array_values( array_unique( [ ...$names, ...$labels ] ) );
		}

		return $months;
	}

	/**
	 * @return array<string,int> the index of the first month with the name, by lowercase name
	 */
	private function indexMediaWikiMonthNames( string $languageCode ): array {
		$indexes = [];

		for ( $index = 0; $index < 12; $index++ ) {
			$names = array_map( 'mb_strtolower', $this->getMediaWikiMonthNames( $languageCode, $index ) );
			$indexes += array_fill_keys( $names, $index );
		}

		return $indexes;
	}

	/**
	 * The names as MediaWiki ships them, which a wiki may have replaced in its
	 * MediaWiki namespace, with and without the full stop that the date parser drops
	 *
	 * @return string[]
	 */
	private function getMediaWikiMonthNames( string $languageCode, int $index ): array {
		$names = [];

		foreach ( [ Language::MONTH_MESSAGES, Language::MONTH_GENITIVE_MESSAGES, Language::MONTH_ABBREVIATED_MESSAGES ] as $messages ) {
			$name = DateTokenizer::clean( (string)$this->localisationCache->getSubitem( $languageCode, 'messages', $messages[$index] ) );
			array_push( $names, $name, DateTokenizer::findMonthWord( $name ) ?? $name );
		}

		return array_filter( $names, static fn ( string $name ): bool => $name !== '' );
	}

	/**
	 * Return the name of the month with the given number.
	 *
	 * @since 2.4
	 */
	public function getMonthLabelByNumber( int $number ): string {
		$months = $this->getMonths( $this->languageCode );
		$number = (int)( $number - 1 ); // array starts with 0

		if ( ( ( $number >= 0 ) && ( $number <= 11 ) ) && isset( $months[$number] ) ) {
			return $months[$number][0]; // Long name
		}

		return '';
	}

	private function getDateFormatsByLanguageCode( $languageCode ): array {
		$dateformats = [];

		foreach ( $this->languageContents->get( 'date.format', $languageCode ) as $row ) {
			$internalNumberFormat = [];

			foreach ( $row as $value ) {
				$internalNumberFormat[] = constant( $value );
			}

			$dateformats[] = $internalNumberFormat;
		}

		return $dateformats;
	}

	private function initPropertyIdByLabelMap( $languageCode ): void {
		if ( isset( $this->propertyIdByLabelMap[$languageCode] ) && $this->propertyIdByLabelMap[$languageCode] !== [] ) {
			return;
		}

		$this->propertyIdByLabelMap[$languageCode] = [];

		$propertyLabels = $this->languageContents->get(
			'property.labels',
			$languageCode
		);

		$propertyLabels += $this->languageContents->get(
			'datatype.labels',
			$languageCode
		);

		foreach ( $propertyLabels as $id => $label ) {
			$this->propertyIdByLabelMap[$languageCode]['label'][$label] = $id;
		}

		$propertyAliases = $this->languageContents->get(
			'property.aliases',
			$languageCode
		);

		foreach ( $propertyAliases as $label => $id ) {
			$this->propertyIdByLabelMap[$languageCode]['alias'][$label] = $id;
		}
	}

}
