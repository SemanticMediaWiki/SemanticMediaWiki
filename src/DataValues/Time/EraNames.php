<?php

namespace SMW\DataValues\Time;

use Error;
use IntlCalendar;
use IntlDateFormatter;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageCode;

/**
 * The names ICU gives the eras of the Gregorian, Japanese and Republic of China
 * calendars in a content language and the languages it falls back to, such as
 * 西暦 and 紀元前, 平成 and 民國. ICU's narrow names, such as H for Heisei, are
 * left out: the date parser reads single letters as military time zones.
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class EraNames {

	private const CALENDARS = [ 'gregorian', 'japanese', 'roc' ];

	/**
	 * @var array<string,Era>|null by lowercase name
	 */
	private ?array $eras = null;

	public function __construct(
		private readonly Language $language,
	) {
	}

	public function findEra( string $name ): ?Era {
		$this->eras ??= $this->findEras();

		return $this->eras[mb_strtolower( $name )] ?? null;
	}

	/**
	 * @return array<string,Era> the content language's names first
	 */
	private function findEras(): array {
		$eras = [];

		foreach ( $this->getLocales() as $locale ) {
			foreach ( self::CALENDARS as $calendar ) {
				$eras += $this->findErasOfCalendar( $locale, $calendar );
			}
		}

		return $eras;
	}

	/**
	 * @return string[]
	 */
	private function getLocales(): array {
		return array_map(
			LanguageCode::bcp47( ... ),
			array_merge( [ $this->language->getCode() ], $this->language->getFallbackLanguages() )
		);
	}

	/**
	 * @return array<string,Era>
	 */
	private function findErasOfCalendar( string $locale, string $calendarName ): array {
		$calendar = IntlCalendar::createInstance( 'UTC', "$locale@calendar=$calendarName" );

		if ( $calendar === null ) {
			return [];
		}

		$formatters = array_filter( [
			self::newFormatter( "$locale@calendar=$calendarName", $calendar, 'GGGG' ),
			self::newFormatter( "$locale@calendar=$calendarName", $calendar, 'G' ),
		] );

		$eras = [];

		for ( $index = 0; $index <= $calendar->getMaximum( IntlCalendar::FIELD_ERA ); $index++ ) {
			if ( !$this->setToDayOfEra( $calendar, $index ) ) {
				continue;
			}

			foreach ( $formatters as $formatter ) {
				$eras[mb_strtolower( $formatter->format( $calendar ) )] ??= new Era( $calendarName, $index );
			}
		}

		return $eras;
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
	private function setToDayOfEra( IntlCalendar $calendar, int $index ): bool {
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
