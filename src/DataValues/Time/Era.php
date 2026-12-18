<?php

namespace SMW\DataValues\Time;

use IntlCalendar;
use SMW\DataItems\Time;

/**
 * An era of a calendar that ICU knows, such as 平成 (Heisei) of the Japanese
 * calendar, 民國 of the Republic of China calendar or 西暦 (AD) of the Gregorian
 * calendar
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class Era {

	/**
	 * The day from which a calendar's dates are Gregorian dates, as YYYYMMDD. Japan
	 * adopted the Gregorian calendar on 1 January 1873 and the Republic of China on
	 * 1 January 1912; dates before followed lunisolar calendars.
	 */
	private const GREGORIAN_SINCE = [
		'japanese' => 1873_01_01,
		'roc' => 1912_01_01,
	];

	public function __construct(
		private readonly string $calendar,
		private readonly int $index,
	) {
	}

	/**
	 * Whether this is AD or BC
	 */
	public function isGregorian(): bool {
		return $this->calendar === 'gregorian';
	}

	public function isBeforeChrist(): bool {
		return $this->isGregorian() && $this->index === 0;
	}

	/**
	 * The Gregorian year in which year $year of this era begins
	 */
	public function getGregorianYear( int $year ): int {
		$calendar = $this->newCalendar();
		$calendar->set( IntlCalendar::FIELD_ERA, $this->index );
		$calendar->set( IntlCalendar::FIELD_YEAR, $year );
		$calendar->set( IntlCalendar::FIELD_MONTH, 0 );
		$calendar->set( IntlCalendar::FIELD_DAY_OF_MONTH, 1 );

		$gregorian = self::newGregorianCalendar();
		$gregorian->setTime( $calendar->getTime() );

		return $gregorian->get( IntlCalendar::FIELD_EXTENDED_YEAR );
	}

	/**
	 * Whether year $year of this era includes a day of $date, which spans a month
	 * or a year when it has no day, and $date is from when this era's calendar
	 * had Gregorian dates. ICU turns any era year into a date, so the day is read
	 * back to see whether it belongs to the era year.
	 */
	public function includes( int $year, Time $date ): bool {
		$date = $date->getForCalendarModel( Time::CM_GREGORIAN );
		$month = $date->getPrecision() >= Time::PREC_YM ? $date->getMonth() : null;
		$day = $date->getPrecision() >= Time::PREC_YMD ? $date->getDay() : null;

		$first = [ $date->getYear(), $month ?? 1, $day ?? 1 ];
		$last = [ $date->getYear(), $month ?? 12, $day ?? Time::getDayNumberForMonth( $month ?? 12, $date->getYear(), Time::CM_GREGORIAN ) ];

		if ( $first[0] * 10000 + $first[1] * 100 + $first[2] < ( self::GREGORIAN_SINCE[$this->calendar] ?? PHP_INT_MIN ) ) {
			return false;
		}

		return $this->isInYear( $first, $year ) || $this->isInYear( $last, $year );
	}

	/**
	 * @param int[] $day Gregorian year, month and day
	 */
	private function isInYear( array $day, int $year ): bool {
		$gregorian = self::newGregorianCalendar();
		$gregorian->set( $day[0], $day[1] - 1, $day[2] );

		$calendar = $this->newCalendar();
		$calendar->setTime( $gregorian->getTime() );

		return $calendar->get( IntlCalendar::FIELD_ERA ) === $this->index && $calendar->get( IntlCalendar::FIELD_YEAR ) === $year;
	}

	private function newCalendar(): IntlCalendar {
		$calendar = IntlCalendar::createInstance( 'UTC', '@calendar=' . $this->calendar );
		$calendar->clear();

		return $calendar;
	}

	private static function newGregorianCalendar(): IntlCalendar {
		$calendar = IntlCalendar::createInstance( 'UTC', '@calendar=gregorian' );
		$calendar->clear();

		return $calendar;
	}

}
