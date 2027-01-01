<?php

namespace SMW\DataValues\Time;

use IntlDateFormatter;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageCode;
use SMW\DataItems\Time;

/**
 * Writes dates and times the way ICU does for a language or, where ICU lacks it,
 * for the first language it falls back to, such as "5 de noviembre de 2020" and
 * 2020年11月5日
 *
 * The values come from the date itself, in its own calendar model: ICU's own
 * formatting would convert Julian dates, and write the digits and the calendar
 * that ICU prefers for languages such as Persian.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class IcuDateFormat {

	private readonly string $locale;

	/**
	 * @var array<string,string> by skeleton
	 */
	private array $patterns = [];

	/**
	 * @var array<string,string> by pattern field and month number
	 */
	private array $monthNames = [];

	public function __construct(
		private readonly Language $language,
		private readonly EraCaption $eraCaption,
	) {
		$this->locale = IcuLocales::ofLanguage( $language )[0] ?? 'en';
	}

	/**
	 * @param Time $dataItem
	 * @param string $timezone written with the time, if $dataItem has one
	 */
	public function format( Time $dataItem, string $timezone = '' ): string {
		return preg_replace_callback(
			"/'((?:[^']|'')*)'|([A-Za-z])\\2*/u",
			fn ( array $match ): string => isset( $match[2] )
				? $this->formatField( $match[0], $dataItem, $timezone )
				: self::unquote( $match[1] ),
			$this->getPattern( $this->findSkeleton( $dataItem, $timezone ) )
		);
	}

	private function findSkeleton( Time $dataItem, string $timezone ): string {
		$era = $this->eraCaption->findName( $dataItem ) === null ? '' : 'G';
		$precision = $dataItem->getPrecision();

		if ( $precision < Time::PREC_YM ) {
			return $era . 'y';
		}

		if ( $precision < Time::PREC_YMD ) {
			return $era . 'yMMMM';
		}

		if ( $precision < Time::PREC_YMDT ) {
			return $era . 'yMMMMd';
		}

		return $era . 'yMMMMdHms' . ( $timezone === '' ? '' : 'z' );
	}

	private function getPattern( string $skeleton ): string {
		$this->patterns[$skeleton] ??= IcuLocales::findBestPattern( $this->locale, $skeleton );

		return $this->patterns[$skeleton];
	}

	/**
	 * @param string $field a field of an ICU pattern, such as HH for the hour in two digits
	 * @param Time $dataItem
	 * @param string $timezone
	 */
	private function formatField( string $field, Time $dataItem, string $timezone ): string {
		return match ( $field[0] ) {
			'G' => $this->eraCaption->findName( $dataItem ) ?? '',
			'y' => self::formatNumber( abs( $dataItem->getYear() ), $field ),
			'M', 'L' => $this->formatMonth( $dataItem, $field ),
			'd' => self::formatNumber( $dataItem->getDay(), $field ),
			'H' => self::formatNumber( $dataItem->getHour(), $field ),
			'm' => self::formatNumber( $dataItem->getMinute(), $field ),
			's' => self::formatNumber( (int)$dataItem->getSecond(), $field ),
			'z' => $timezone,
			default => '',
		};
	}

	private static function formatNumber( int $number, string $field ): string {
		return str_pad( (string)$number, strlen( $field ), '0', STR_PAD_LEFT );
	}

	private function formatMonth( Time $dataItem, string $field ): string {
		if ( strlen( $field ) < 3 ) {
			return self::formatNumber( $dataItem->getMonth(), $field );
		}

		$isAfterDay = $dataItem->getPrecision() >= Time::PREC_YMD;
		$key = $field . $dataItem->getMonth() . ( $isAfterDay ? 'd' : '' );

		$this->monthNames[$key] ??= $this->findMonthName( $dataItem->getMonth(), $field, $isAfterDay );

		return $this->monthNames[$key];
	}

	/**
	 * MediaWiki's name of the month. Where ICU has the same name, it is inflected
	 * for ICU's pattern, such as "marraskuuta" in Finnish "5. marraskuuta 2020".
	 * ICU's name also replaces the English one that MediaWiki falls back to for a
	 * language it lacks, such as pt-pt.
	 */
	private function findMonthName( int $number, string $field, bool $isAfterDay ): string {
		$name = $this->language->getMonthName( $number );

		$isIcuLanguage = $this->locale === LanguageCode::bcp47( $this->language->getCode() );

		if ( $isIcuLanguage && in_array( $name, [ $this->findIcuMonthName( $number, 'LLLL' ), Components::$months[$number - 1] ], true ) ) {
			return $this->findIcuMonthName( $number, $field ) ?? $name;
		}

		if ( $isAfterDay && str_contains( $this->language->getDateFormatString( 'date', 'dmy' ), 'xg' ) ) {
			return $this->language->getMonthNameGen( $number );
		}

		return $name;
	}

	private function findIcuMonthName( int $number, string $field ): ?string {
		$name = IcuLocales::newFormatter( $this->locale, IntlDateFormatter::GREGORIAN, $field )
			?->format( gmmktime( 12, 0, 0, $number, 15, 2020 ) );

		return is_string( $name ) ? $name : null;
	}

	private static function unquote( string $text ): string {
		return $text === '' ? "'" : str_replace( "''", "'", $text );
	}

}
