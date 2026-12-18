<?php

namespace SMW\DataValues\Time;

use Error;
use IntlCalendar;
use IntlDateFormatter;
use Locale;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageCode;

/**
 * The ICU locales of a language and of the languages it falls back to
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

}
