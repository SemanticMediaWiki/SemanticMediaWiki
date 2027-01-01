<?php

namespace SMW\DataValues\Time;

use Error;
use IntlCalendar;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use Locale;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageCode;

/**
 * The ICU locales of a language and of the languages it falls back to, and the
 * formatters, patterns and era names ICU has for them
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class IcuLocales {

	/**
	 * @return string[] the language and those it falls back to that ICU has data for
	 */
	public static function ofLanguage( Language $language ): array {
		$locales = array_map(
			LanguageCode::bcp47( ... ),
			array_merge( [ $language->getCode() ], $language->getFallbackLanguages() )
		);

		return array_values( array_filter( $locales, self::hasDataFor( ... ) ) );
	}

	/**
	 * ICU takes the data of its default locale for a language it has no data for
	 */
	private static function hasDataFor( string $locale ): bool {
		$calendar = IntlCalendar::createInstance( 'UTC', $locale );

		return $calendar !== null
			&& Locale::getPrimaryLanguage( $calendar->getLocale( Locale::ACTUAL_LOCALE ) ) === Locale::getPrimaryLanguage( $locale );
	}

	/**
	 * Null for a locale such as cdo, for which ICU constructs no formatter without
	 * reporting an error: using it then throws
	 */
	public static function newFormatter( string $locale, IntlCalendar|int $calendar, string $pattern ): ?IntlDateFormatter {
		$formatter = IntlDateFormatter::create( $locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', $calendar, $pattern );

		try {
			$formatter?->format( 0 );
		} catch ( Error ) {
			return null;
		}

		return $formatter;
	}

	/**
	 * The Gregorian pattern of ICU's date and time styles for $locale, such as
	 * "d 'de' MMMM 'de' y" for es with IntlDateFormatter::LONG and NONE, or null
	 * where ICU has no formatter for $locale, as for newFormatter()
	 */
	public static function findPattern( string $locale, int $dateStyle, int $timeStyle ): ?string {
		try {
			$pattern = IntlDateFormatter::create( "$locale@calendar=gregorian", $dateStyle, $timeStyle, 'UTC', IntlDateFormatter::GREGORIAN )?->getPattern();
		} catch ( Error ) {
			return null;
		}

		return is_string( $pattern ) ? $pattern : null;
	}

	/**
	 * ICU's Gregorian pattern for the fields of $skeleton in $locale, such as
	 * "d 'de' MMMM 'de' y" for es and yMMMMd
	 *
	 * @since 7.5.3
	 */
	public static function findBestPattern( string $locale, string $skeleton ): string {
		// @phan-suppress-next-line PhanParamTooManyInternal Phan's signature map lists no parameters for this class
		return IntlDatePatternGenerator::create( "$locale@calendar=gregorian" )?->getBestPattern( $skeleton ) ?: '';
	}

	/**
	 * ICU's names of the eras of a calendar in $locale, such as 平成 for the
	 * Japanese calendar in ja
	 *
	 * @return array<int,string> by the index of the era in its calendar
	 */
	public static function formatEras( string $locale, string $calendarName, string $pattern ): array {
		$calendar = IntlCalendar::createInstance( 'UTC', "$locale@calendar=$calendarName" );

		if ( $calendar === null ) {
			return [];
		}

		$formatter = self::newFormatter( "$locale@calendar=$calendarName", $calendar, $pattern );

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
