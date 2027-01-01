<?php

namespace SMW\DataValues\Time;

use DateTime;
use MediaWiki\Language\Language;
use SMW\DataItems\Time;
use SMW\Localizer\Localizer;
use SMW\MediaWiki\ExtendedDateTime;

/**
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class IntlTimeFormatter {

	const LOCL_DEFAULT = 0;
	const LOCL_TIMEZONE = 0x2;
	const LOCL_TIMEOFFSET = 0x4;
	const LOCL_WIKI_TIMEOFFSET = 0x8;

	private bool $hasLocalTimeCorrection = false;

	/**
	 * @since 2.4
	 */
	public function __construct(
		private readonly Time $dataItem,
		private ?Language $language = null,
	) {
		if ( $this->language === null ) {
			$this->language = Localizer::getInstance()->getContentLanguage();
		}
	}

	/**
	 * @since 3.0
	 */
	public function hasLocalTimeCorrection(): bool {
		return $this->hasLocalTimeCorrection;
	}

	/**
	 * The date as ICU writes it in the language
	 *
	 * @since 2.4
	 *
	 * @param int $formatFlag
	 */
	public function getLocalizedFormat( $formatFlag = self::LOCL_DEFAULT ): string {
		$this->hasLocalTimeCorrection = false;

		$localizer = Localizer::getInstance();
		$dateFormat = $localizer->getIcuDateFormat( $this->language->getCode() );

		if ( $formatFlag === self::LOCL_DEFAULT ) {
			return $dateFormat->format( $this->dataItem );
		}

		$dateTime = $this->newGregorianDateTime();
		$timezone = '';

		if ( ( self::LOCL_WIKI_TIMEOFFSET & $formatFlag ) != 0 ) {
			$dateTime = $localizer->getWikiLocalTime( $dateTime );
			$this->hasLocalTimeCorrection = $dateTime->hasLocalTimeCorrection;
		} elseif ( ( self::LOCL_TIMEOFFSET & $formatFlag ) != 0 ) {
			$dateTime = $localizer->getLocalTime( $dateTime );
			$this->hasLocalTimeCorrection = $dateTime->hasLocalTimeCorrection;
		}

		if ( ( self::LOCL_TIMEZONE & $formatFlag ) != 0 ) {
			$timezone = $this->dataItem->getTimezone();
			$dateTime = Timezone::getModifiedTime( $dateTime, $timezone );
		}

		return $dateFormat->format(
			$this->newDataItemFromGregorian( $dateTime ),
			(string)$timezone
		);
	}

	/**
	 * DateTime only knows the Gregorian calendar, and counts 1 BC as year 0
	 */
	private function newGregorianDateTime(): ExtendedDateTime {
		$day = new Time( $this->dataItem->getCalendarModel(), $this->dataItem->getYear(), $this->dataItem->getMonth(), $this->dataItem->getDay() );
		$day = $day->getForCalendarModel( Time::CM_GREGORIAN );
		$year = $day->getYear();

		$dateTime = $this->dataItem->asDateTime();
		$dateTime->setDate( $year < 0 ? $year + 1 : $year, $day->getMonth(), $day->getDay() );

		return $dateTime;
	}

	/**
	 * $dateTime in the calendar model and precision of the formatted date, with
	 * its stated era
	 */
	private function newDataItemFromGregorian( DateTime $dateTime ): Time {
		$year = (int)$dateTime->format( 'Y' );

		$day = new Time( Time::CM_GREGORIAN, $year < 1 ? $year - 1 : $year, (int)$dateTime->format( 'n' ), (int)$dateTime->format( 'j' ) );
		$day = $day->getForCalendarModel( $this->dataItem->getCalendarModel() );

		$year = $day->getYear();
		$precision = $this->dataItem->getPrecision();
		$hasTime = $precision >= Time::PREC_YMDT;

		return new Time(
			$this->dataItem->getCalendarModel(),
			$year > 0 && $this->dataItem->getEra() > 0 ? "+$year" : $year,
			$precision >= Time::PREC_YM ? $day->getMonth() : false,
			$precision >= Time::PREC_YMD ? $day->getDay() : false,
			$hasTime ? (int)$dateTime->format( 'G' ) : false,
			$hasTime ? (int)$dateTime->format( 'i' ) : false,
			$hasTime ? (int)$dateTime->format( 's' ) : false
		);
	}

	/**
	 * Permitted formatting options are specified by http://php.net/manual/en/function.date.php
	 *
	 * @since 2.4
	 *
	 * @param string $format
	 */
	public function format( $format ): string {
		$dateTime = $this->dataItem->asDateTime();

		$output = $this->formatWithLocalizedTextReplacement(
			$dateTime,
			$format
		);

		return $output;
	}

	/**
	 * @since 2.4
	 *
	 * @param string $format
	 *
	 * @return bool
	 */
	public function containsValidDateFormatRule( $format ): bool {
		foreach ( str_split( $format ) as $value ) {
			if ( in_array( $value, [ 'd', 'D', 'j', 'l', 'N', 'w', 'W', 'F', 'M', 'm', 'n', 't', 'L', 'o', 'Y', 'y', "c", 'r' ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * DateTime generally outputs English textual representation
	 *
	 * - D	A textual representation of a day, three letters
	 * - l (lowercase 'L'), A full textual representation of the day of the week
	 * - F	A full textual representation of a month, such as January or March
	 * - M	A short textual representation of a month, three letters
	 * - a	Lowercase Ante meridiem and Post meridiem am or pm
	 * - A	Uppercase Ante meridiem and Post meridiem
	 */
	private function formatWithLocalizedTextReplacement( DateTime|ExtendedDateTime $dateTime, $format ): string {
		$output = $dateTime->format( $format );

		// (n) DateTime => 1 through 12
		$monthNumber = (int)$dateTime->format( 'n' );

		// (N) DateTime => 1 (for Monday) through 7 (for Sunday)
		// (w) DateTime => 0 (for Sunday) through 6 (for Saturday)
		// MW => 1 (for Sunday) through 7 (for Saturday)
		$dayNumber = (int)$dateTime->format( 'w' ) + 1;

		if ( strpos( $format, 'F' ) !== false ) {
			$output = str_replace(
				$dateTime->format( 'F' ),
				$this->language->getMonthName( $monthNumber ),
				$output
			);
		}

		if ( strpos( $format, 'M' ) !== false ) {
			$output = str_replace(
				$dateTime->format( 'M' ),
				$this->language->getMonthAbbreviation( $monthNumber ),
				$output
			);
		}

		if ( strpos( $format, 'l' ) !== false ) {
			$output = str_replace(
				$dateTime->format( 'l' ),
				$this->language->getWeekdayName( $dayNumber ),
				$output
			);
		}

		if ( strpos( $format, 'D' ) !== false ) {
			$output = str_replace(
				$dateTime->format( 'D' ),
				$this->language->getWeekdayAbbreviation( $dayNumber ),
				$output
			);
		}

		return $output;
	}

}
