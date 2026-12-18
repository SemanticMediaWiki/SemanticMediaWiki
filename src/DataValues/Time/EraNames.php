<?php

namespace SMW\DataValues\Time;

use Error;
use IntlCalendar;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use Locale;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageCode;
use ResourceBundle;
use SMW\DataValues\ValueParsers\TimeValueParser;
use SMW\Utils\CharArmor;

/**
 * The names ICU gives the eras of the Gregorian, Japanese and Republic of China
 * calendars in a language and the languages it falls back to, such as v. Chr.
 * and 紀元前, 平成 and 民國. ICU's narrow names, such as H for Heisei, are left
 * out: the date parser reads single letters as military time zones.
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class EraNames {

	private const CALENDARS = [ 'japanese', 'roc' ];

	/**
	 * ICU's patterns of abbreviated and full era names
	 */
	private const PATTERNS = [ 'G', 'GGGG' ];

	private const SPACE = '[\s\x{00A0}\x{202F}]';

	/**
	 * @var array<string,Era>|null by lowercase name
	 */
	private ?array $eras = null;

	/**
	 * @var array<string,array{name: string, beforeChrist: bool}>|null names of BC and AD, by normalized name
	 */
	private ?array $gregorianNames = null;

	private ?string $gregorianPattern = null;

	private ?EraCaption $eraCaption = null;

	public function __construct(
		private readonly Language $language,
	) {
	}

	/**
	 * The era of the Japanese or Republic of China calendar that $name names
	 */
	public function findEra( string $name ): ?Era {
		$this->eras ??= $this->findEras();

		return $this->eras[mb_strtolower( $name )] ?? null;
	}

	/**
	 * @return array<string,Era> the language's names first
	 */
	private function findEras(): array {
		$eras = [];

		foreach ( $this->getLocales() as $locale ) {
			foreach ( self::CALENDARS as $calendarName ) {
				foreach ( self::PATTERNS as $pattern ) {
					foreach ( self::formatEras( $locale, $calendarName, $pattern ) as $index => $name ) {
						$eras[mb_strtolower( $name )] ??= new Era( $calendarName, $index );
					}
				}
			}
		}

		return $eras;
	}

	/**
	 * Replaces each name of BC and AD that the parser does not read by itself, such
	 * as "v. Chr." or 紀元前, with what $replacement returns for it. Where names
	 * overlap, the longest wins.
	 *
	 * @since 7.5.0
	 *
	 * @param string $text
	 * @param callable(bool): string $replacement given whether the name is BC
	 */
	public function replaceGregorianNames( string $text, callable $replacement ): string {
		$pattern = $this->getGregorianPattern();

		if ( $pattern === '' ) {
			return $text;
		}

		return preg_replace_callback(
			$pattern,
			function ( array $match ) use ( $replacement ): string {
				$name = $this->getGregorianNames()[self::normalize( $match[0] )] ?? null;

				return $name === null ? $match[0] : $replacement( $name['beforeChrist'] );
			},
			$text
		);
	}

	/**
	 * @return string empty when the language has no names to replace
	 */
	private function getGregorianPattern(): string {
		if ( $this->gregorianPattern !== null ) {
			return $this->gregorianPattern;
		}

		$names = array_column( $this->getGregorianNames(), 'name' );
		usort( $names, static fn ( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		$this->gregorianPattern = $names === [] ? '' : '/(?<![\p{L}\p{M}])(?:' . implode( '|', array_map( self::toPattern( ... ), $names ) ) . ')(?![\p{L}\p{M}])/iu';

		return $this->gregorianPattern;
	}

	/**
	 * Spaces in a name, and after its dots, may be left out or doubled, as in
	 * "v.Chr." for "v. Chr."
	 */
	private static function toPattern( string $name ): string {
		$words = preg_split( '/' . self::SPACE . '+/u', $name );
		$space = self::SPACE . '*';

		return implode( $space, array_map(
			static fn ( string $word ): string => str_replace( '\.', '\.' . $space, preg_quote( $word, '/' ) ),
			$words
		) );
	}

	/**
	 * @return array<string,array{name: string, beforeChrist: bool}>
	 */
	private function getGregorianNames(): array {
		$this->gregorianNames ??= $this->findGregorianNames();

		return $this->gregorianNames;
	}

	/**
	 * Names that the parser reads as one token of its own, such as AD or M for a
	 * military time zone, and names of both BC and AD are left out
	 *
	 * @return array<string,array{name: string, beforeChrist: bool}>
	 */
	private function findGregorianNames(): array {
		$names = [];
		$leftOut = [];

		foreach ( $this->getLocales() as $locale ) {
			foreach ( self::PATTERNS as $pattern ) {
				foreach ( self::formatEras( $locale, 'gregorian', $pattern ) as $index => $name ) {
					$name = self::clean( $name );
					$key = self::normalize( $name );

					if ( isset( $names[$key] ) && $names[$key]['beforeChrist'] !== ( $index === 0 ) ) {
						$leftOut[$key] = true;
					}

					$names[$key] ??= [ 'name' => $name, 'beforeChrist' => $index === 0 ];

					if ( TimeValueParser::countTokens( $name ) === 1 && TimeValueParser::findMonthWord( $name ) === null ) {
						$leftOut[$key] = true;
					}
				}
			}
		}

		return array_diff_key( $names, $leftOut );
	}

	private static function normalize( string $name ): string {
		return mb_strtolower( preg_replace( '/' . self::SPACE . '+/u', '', self::clean( $name ) ) );
	}

	/**
	 * DataValue::setUserValue() removes invisible characters, such as a zero-width
	 * joiner, before the parser reads a value
	 */
	private static function clean( string $name ): string {
		return CharArmor::removeControlChars( CharArmor::removeSpecialChars( $name ) ) ?? '';
	}

	/**
	 * How captions write BC and AD in this language: ICU's abbreviations, or its
	 * full names where the parser would not read the abbreviations back, from the
	 * first language of the fallback chain that ICU has its own names for, else BC
	 * and AD
	 *
	 * @since 7.5.0
	 */
	public function getEraCaption(): EraCaption {
		$this->eraCaption ??= $this->findEraCaption();

		return $this->eraCaption;
	}

	private function findEraCaption(): EraCaption {
		$rootNames = self::findRootNames();

		foreach ( array_unique( [ ...$this->getLocales(), 'en' ] ) as $locale ) {
			foreach ( self::PATTERNS as $pattern ) {
				$names = self::formatEras( $locale, 'gregorian', $pattern );

				if ( $names !== $rootNames && count( $names ) === 2 && $this->readsAs( $names[0] ) === true && $this->readsAs( $names[1] ) === false ) {
					return new EraCaption( $names[0], $names[1], ...self::findPlacement( $locale ) );
				}
			}
		}

		return new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );
	}

	/**
	 * The names of BC and AD in ICU's root locale, BCE and CE, which ICU gives the
	 * languages it has no era names for
	 *
	 * @return string[]
	 */
	private static function findRootNames(): array {
		// @phan-suppress-next-line PhanTypeMismatchArgumentInternalProbablyReal null opens ICU's own data, as PHP documents
		$names = ResourceBundle::create( 'root', null )?->get( 'calendar' )?->get( 'gregorian' )?->get( 'eras' )?->get( 'abbreviated' );

		return $names instanceof ResourceBundle ? iterator_to_array( $names ) : [];
	}

	/**
	 * Whether the parser reads $name as BC (true) or as AD (false)
	 */
	private function readsAs( string $name ): ?bool {
		$era = TimeValueParser::findEra( $name );

		if ( $era !== null ) {
			return $era === '-';
		}

		return $this->getGregorianNames()[self::normalize( $name )]['beforeChrist'] ?? null;
	}

	/**
	 * ICU takes the names of its default locale for a language it has no data for
	 */
	private static function hasNamesFor( string $locale ): bool {
		$calendar = IntlCalendar::createInstance( 'UTC', $locale );

		return $calendar !== null
			&& Locale::getPrimaryLanguage( $calendar->getLocale( Locale::ACTUAL_LOCALE ) ) === Locale::getPrimaryLanguage( $locale );
	}

	/**
	 * Where ICU puts the era in a year of $locale, as in "y G" or "Gy年"
	 *
	 * @return array{beforeYear: bool, space: string}
	 */
	private static function findPlacement( string $locale ): array {
		// @phan-suppress-next-line PhanParamTooManyInternal Phan's signature map lists no parameters for this class
		$pattern = IntlDatePatternGenerator::create( $locale )?->getBestPattern( 'Gy' ) ?: '';
		$pattern = preg_replace( "/'[^']*'/", '', $pattern );

		$era = strpos( $pattern, 'G' );
		$year = strpos( $pattern, 'y' );

		return [
			'beforeYear' => $era !== false && $year !== false && $era < $year,
			'space' => preg_match( '/Gy|yG/', $pattern ) === 1 ? '' : ' ',
		];
	}

	/**
	 * @return string[] the language and those it falls back to that ICU has names for
	 */
	private function getLocales(): array {
		$locales = array_map(
			LanguageCode::bcp47( ... ),
			array_merge( [ $this->language->getCode() ], $this->language->getFallbackLanguages() )
		);

		return array_values( array_filter( $locales, self::hasNamesFor( ... ) ) );
	}

	/**
	 * @return array<int,string> by the index of the era in its calendar
	 */
	private static function formatEras( string $locale, string $calendarName, string $pattern ): array {
		$calendar = IntlCalendar::createInstance( 'UTC', "$locale@calendar=$calendarName" );
		$formatter = $calendar === null ? null : self::newFormatter( "$locale@calendar=$calendarName", $calendar, $pattern );

		if ( $formatter === null ) {
			return [];
		}

		$names = [];

		for ( $index = 0; $index <= $calendar->getMaximum( IntlCalendar::FIELD_ERA ); $index++ ) {
			if ( self::setToDayOfEra( $calendar, $index ) ) {
				$names[$index] = $formatter->format( $calendar );
			}
		}

		return $names;
	}

	/**
	 * ICU constructs no formatter for some locales, such as cdo, without reporting
	 * an error: using it then throws.
	 */
	private static function newFormatter( string $locale, IntlCalendar $calendar, string $pattern ): ?IntlDateFormatter {
		$formatter = IntlDateFormatter::create( $locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', $calendar, $pattern );

		try {
			$formatter?->format( 0 );
		} catch ( Error ) {
			return null;
		}

		return $formatter;
	}

	/**
	 * Sets $calendar to a day in the first year of the era, which may begin late in
	 * that year or end in it
	 */
	private static function setToDayOfEra( IntlCalendar $calendar, int $index ): bool {
		for ( $dayOfYear = 365; $dayOfYear >= 1; $dayOfYear -= 7 ) {
			$calendar->clear();
			$calendar->set( IntlCalendar::FIELD_ERA, $index );
			$calendar->set( IntlCalendar::FIELD_YEAR, 1 );
			$calendar->set( IntlCalendar::FIELD_DAY_OF_YEAR, $dayOfYear );

			if ( $calendar->get( IntlCalendar::FIELD_ERA ) === $index ) {
				return true;
			}
		}

		return false;
	}

}
