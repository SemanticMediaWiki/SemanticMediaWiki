<?php

namespace SMW\DataValues\Time;

use IntlCalendar;
use IntlDatePatternGenerator;
use MediaWiki\Language\Language;
use ResourceBundle;

/**
 * The names ICU gives the eras of the Gregorian, Japanese and Republic of China
 * calendars in a language and the languages it falls back to, such as v. Chr.
 * and 紀元前, 平成 and 民國. ICU's narrow names, such as H for Heisei, count only
 * where they are joined to the year, as in H31年: elsewhere the date parser reads
 * single letters as military time zones.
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

	private const NARROW_PATTERN = 'GGGGG';

	/**
	 * @var array<string,Era>|null by lowercase name
	 */
	private ?array $eras = null;

	/**
	 * @var array<string,Era>|null by lowercase narrow name
	 */
	private ?array $narrowEras = null;

	/**
	 * @var array<string,array{name: string, beforeChrist: bool}>|null names of BC and AD, by normalized name
	 */
	private ?array $gregorianNames = null;

	/**
	 * @var array<string,array{PhrasePattern, array<string,bool>}> the pattern of the
	 *  names of BC and AD in this language and others, and whether each is BC, by
	 *  the others' language codes
	 */
	private array $gregorianReplacements = [];

	/**
	 * @var string[]|null
	 */
	private ?array $locales = null;

	private ?EraCaption $eraCaption = null;

	public function __construct(
		private readonly Language $language,
	) {
	}

	/**
	 * The era of the Japanese or Republic of China calendar that $name names
	 */
	public function findEra( string $name ): ?Era {
		$this->eras ??= $this->findEras( self::PATTERNS );

		return $this->eras[mb_strtolower( $name )] ?? null;
	}

	/**
	 * The era that $name names where it is joined to the year, as in H31年: there
	 * ICU's narrow names, such as H for Heisei, count as well
	 *
	 * @since 7.5.0
	 */
	public function findEraJoinedToYear( string $name ): ?Era {
		$this->narrowEras ??= $this->findEras( [ self::NARROW_PATTERN ] );

		return $this->findEra( $name ) ?? $this->narrowEras[mb_strtolower( $name )] ?? null;
	}

	/**
	 * @param string[] $patterns
	 *
	 * @return array<string,Era> the language's names first
	 */
	private function findEras( array $patterns ): array {
		$eras = [];

		foreach ( $this->getLocales() as $locale ) {
			foreach ( self::CALENDARS as $calendarName ) {
				foreach ( $patterns as $pattern ) {
					foreach ( self::formatEras( $locale, $calendarName, $pattern ) as $index => $name ) {
						$eras[mb_strtolower( $name )] ??= new Era( $calendarName, $index );
					}
				}
			}
		}

		return $eras;
	}

	/**
	 * Replaces each name of BC and AD in this language and the languages of
	 * $others that the parser does not read by itself, such as "v. Chr." or 紀元前,
	 * with what $replacement returns for it. Where names overlap, the longest wins,
	 * also across languages: Belarusian "да н.э." (BC) holds Russian "н.э." (AD).
	 * Where a name is BC in one language and AD in another, the first language's
	 * applies.
	 *
	 * @since 7.5.0
	 *
	 * @param string $text
	 * @param callable(bool): string $replacement given whether the name is BC
	 * @param EraNames ...$others
	 */
	public function replaceGregorianNames( string $text, callable $replacement, EraNames ...$others ): string {
		[ $pattern, $beforeChrist ] = $this->getGregorianReplacement( $others );

		return $pattern->replace( $text, static function ( string $match ) use ( $beforeChrist, $replacement ): ?string {
			$key = self::normalize( $match );

			return isset( $beforeChrist[$key] ) ? $replacement( $beforeChrist[$key] ) : null;
		} );
	}

	/**
	 * @param EraNames[] $others
	 *
	 * @return array{PhrasePattern, array<string,bool>}
	 */
	private function getGregorianReplacement( array $others ): array {
		$key = implode( '|', array_map( static fn ( EraNames $eraNames ): string => $eraNames->language->getCode(), $others ) );
		$this->gregorianReplacements[$key] ??= self::newGregorianReplacement( [ $this, ...$others ] );

		return $this->gregorianReplacements[$key];
	}

	/**
	 * @param EraNames[] $allEraNames
	 *
	 * @return array{PhrasePattern, array<string,bool>} the pattern of the names,
	 *  and whether each is BC, by normalized name
	 */
	private static function newGregorianReplacement( array $allEraNames ): array {
		$names = [];
		$beforeChrist = [];

		foreach ( $allEraNames as $eraNames ) {
			foreach ( $eraNames->getGregorianNames() as $key => $name ) {
				$names[] = $name['name'];
				$beforeChrist[$key] ??= $name['beforeChrist'];
			}
		}

		return [ new PhrasePattern( $names, spacesMayBeLeftOut: true, mayBeJoinedToNumbers: true ), $beforeChrist ];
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
					$name = DateTokenizer::clean( $name );
					$key = self::normalize( $name );

					if ( isset( $names[$key] ) && $names[$key]['beforeChrist'] !== ( $index === 0 ) ) {
						$leftOut[$key] = true;
					}

					$names[$key] ??= [ 'name' => $name, 'beforeChrist' => $index === 0 ];

					if ( count( DateTokenizer::tokenizeWithoutSpaces( $name ) ) === 1 && DateTokenizer::findMonthWord( $name ) === null ) {
						$leftOut[$key] = true;
					}
				}
			}
		}

		return array_diff_key( $names, $leftOut );
	}

	private static function normalize( string $name ): string {
		return mb_strtolower( preg_replace( '/\s+/u', '', DateTokenizer::clean( $name ) ) );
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
		$era = DateTokenizer::findEra( $name );

		if ( $era !== null ) {
			return $era === '-';
		}

		return $this->getGregorianNames()[self::normalize( $name )]['beforeChrist'] ?? null;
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
	 * @return string[]
	 */
	private function getLocales(): array {
		$this->locales ??= IcuLocales::ofLanguage( $this->language );

		return $this->locales;
	}

	/**
	 * @return array<int,string> by the index of the era in its calendar
	 */
	private static function formatEras( string $locale, string $calendarName, string $pattern ): array {
		$calendar = IntlCalendar::createInstance( 'UTC', "$locale@calendar=$calendarName" );
		$formatter = $calendar === null ? null : IcuLocales::newFormatter( "$locale@calendar=$calendarName", $calendar, $pattern );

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
