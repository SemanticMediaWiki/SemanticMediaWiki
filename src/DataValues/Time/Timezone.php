<?php

namespace SMW\DataValues\Time;

use DateTime;
use DateTimeZone;
use SMW\DataItems\Time;
use SMW\MediaWiki\ExtendedDateTime;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class Timezone {

	/**
	 * A new TZ is expected to be added at the end of the list without changing
	 * existing ID's (those are used as internal serialization identifier).
	 *
	 * The associated offsets are in seconds.
	 *
	 * 'FOO' => array( ID, OffsetInSeconds, isMilitary )
	 */
	private static array $shortList = [
		"UTC" => [ 0, 0, false ],
		"Z" => [ 1, 0, true ],
		"A" => [ 2, 3600, true ],
		"ACDT" => [ 3, 37800, false ],
		"ACST" => [ 4, 34200, false ],
		"ADT" => [ 5, -10800, false ],
		"AEDT" => [ 6, 39600, false ],
		"AEST" => [ 7, 36000, false ],
		"AKDT" => [ 8, -28800, false ],
		"AKST" => [ 9, -32400, false ],
		"AST" => [ 10, -14400, false ],
		"AWDT" => [ 11, 32400, false ],
		"AWST" => [ 12, 28800, false ],
		"B" => [ 13, 7200, true ],
		"BST" => [ 14, 3600, false ],
		"C" => [ 15, 10800, true ],
		"CDT" => [ 16, -18000, false ],
		"CEDT" => [ 17, 7200, false ],
		"CEST" => [ 18, 7200, false ],
		"CET" => [ 19, 3600, false ],
		"CST" => [ 20, -21600, false ],
		"CXT" => [ 21, 25200, false ],
		"D" => [ 22, 14400, true ],
		"E" => [ 23, 18000, true ],
		"EDT" => [ 24, -14400, false ],
		"EEDT" => [ 25, 10800, false ],
		"EEST" => [ 26, 10800, false ],
		"EET" => [ 27, 7200, false ],
		"EST" => [ 28, -18000, false ],
		"F" => [ 29, 21600, true ],
		"G" => [ 30, 25200, true ],
		"GMT" => [ 31, 0, false ],
		"H" => [ 32, 28800, true ],
		"HAA" => [ 33, -10800, false ],
		"HAC" => [ 34, -18000, false ],
		"HADT" => [ 35, -32400, false ],
		"HAE" => [ 36, -14400, false ],
		"HAP" => [ 37, -25200, false ],
		"HAR" => [ 38, -21600, false ],
		"HAST" => [ 39, -36000, false ],
		"HAT" => [ 40, -9000, false ],
		"HAY" => [ 41, -28800, false ],
		"HNA" => [ 42, -14400, false ],
		"HNC" => [ 43, -21600, false ],
		"HNE" => [ 44, -18000, false ],
		"HNP" => [ 45, -28800, false ],
		"HNR" => [ 46, -25200, false ],
		"HNT" => [ 47, -12600, false ],
		"HNY" => [ 48, -32400, false ],
		"I" => [ 49, 32400, true ],
		"IST" => [ 50, 3600, false ],
		"K" => [ 51, 36000, true ],
		"L" => [ 52, 39600, true ],
		"M" => [ 53, 43200, true ],
		"MDT" => [ 54, -21600, false ],
		"MESZ" => [ 55, 7200, false ],
		"MEZ" => [ 56, 3600, false ],
		"MSD" => [ 57, 14400, false ],
		"MSK" => [ 58, 10800, false ],
		"MST" => [ 59, -25200, false ],
		"N" => [ 60, -3600, true ],
		"NDT" => [ 61, -9000, false ],
		"NFT" => [ 62, 41400, false ],
		"NST" => [ 63, -12600, false ],
		"O" => [ 64, -7200, true ],
		"P" => [ 65, -10800, true ],
		"PDT" => [ 66, -25200, false ],
		"PST" => [ 67, -28800, false ],
		"Q" => [ 68, -14400, true ],
		"R" => [ 69, -18000, true ],
		"S" => [ 70, -21600, true ],
		"T" => [ 71, -25200, true ],
		"U" => [ 72, -28800, true ],
		"V" => [ 73, -32400, true ],
		"W" => [ 74, -36000, true ],
		"WDT" => [ 75, 32400, false ],
		"WEDT" => [ 76, 3600, false ],
		"WEST" => [ 77, 3600, false ],
		"WET" => [ 78, 0, false ],
		"WST" => [ 79, 28800, false ],
		"X" => [ 80, -39600, true ],
		"Y" => [ 81, -43200, true ],
	];

	/**
	 * Generated from the DateTimeZone::listAbbreviations and contains "Area/Location",
	 * e.g. "America/New_York".
	 *
	 * Citing https://en.wikipedia.org/wiki/Tz_database which describes that " ...
	 * The underscore character is used in place of spaces. Hyphens are used
	 * where they appear in the name of a location ...  names have a maximum
	 * length of 14 characters ..."
	 */
	private static array $dateTimeZoneList = [];

	/**
	 * @since 2.5
	 */
	public static function listShortAbbreviations(): array {
		return array_keys( self::$shortList );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $identifer
	 *
	 * @return bool
	 */
	public static function isValid( $identifer ): bool {
		$identifer = str_replace( ' ', '_', $identifer );

		if ( isset( self::$shortList[strtoupper( $identifer )] ) ) {
			return true;
		}

		$dateTimeZoneList = self::getDateTimeZoneList();

		if ( isset( $dateTimeZoneList[$identifer] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @since 2.5
	 */
	public static function isMilitary( string $abbreviation ): bool {
		$abbreviation = strtoupper( $abbreviation );

		if ( isset( self::$shortList[$abbreviation] ) ) {
			return self::$shortList[$abbreviation][2];
		}

		return false;
	}

	/**
	 * @since 2.5
	 *
	 * @return false|int
	 */
	public static function getIdByAbbreviation( string $identifer ) {
		if ( isset( self::$shortList[strtoupper( $identifer )] ) ) {
			return self::$shortList[strtoupper( $identifer )][0];
		}

		$identifer = str_replace( ' ', '_', $identifer );
		$dateTimeZoneList = self::getDateTimeZoneList();

		if ( isset( $dateTimeZoneList[$identifer] ) ) {
			return $dateTimeZoneList[$identifer];
		}

		return false;
	}

	/**
	 * @since 2.5
	 */
	public static function getTimezoneLiteralById(
		string|int|false $identifer
	): string|false {
		foreach ( self::$shortList as $abbreviation => $value ) {
			if ( is_numeric( $identifer ) && $value[0] == $identifer ) {
				return $abbreviation;
			}
		}

		$dateTimeZoneList = self::getDateTimeZoneList();

		$abbreviation = array_search( $identifer, $dateTimeZoneList );
		if ( $abbreviation !== false ) {
			return $abbreviation;
		}

		return false;
	}

	/**
	 * The seconds that the clocks of a short name such as "EST" are ahead of UTC.
	 * Other time zones have no fixed offset: see getOffsetAtLocalTime().
	 *
	 * @since 2.5
	 */
	public static function getOffsetByAbbreviation( string $abbreviation ): int|false {
		return self::$shortList[strtoupper( $abbreviation )][1] ?? false;
	}

	/**
	 * Whether $identifier names an "Area/Location" time zone, whose offset from
	 * UTC depends on the date
	 *
	 * @since 7.6.0
	 */
	public static function isLocation( string|int|false $identifier ): bool {
		return $identifier !== false && isset( self::getDateTimeZoneList()[$identifier] );
	}

	/**
	 * The seconds that the clocks of an "Area/Location" time zone are ahead of UTC
	 * when they show $localTime. A time that a clock change skips has the offset
	 * before the change, and a time that a clock change repeats is the first one.
	 *
	 * @since 7.6.0
	 */
	public static function getOffsetAtLocalTime( string $location, Time $localTime ): int {
		$timezone = new DateTimeZone( $location );
		$clock = self::newGregorianDateTime( $localTime );

		$dayBefore = self::getOffsetBefore( $clock, 86400, $timezone );
		$offset = self::getOffsetBefore( $clock, $dayBefore, $timezone );

		// Of a skipped time, no offset leads back to the same clock
		return self::getOffsetBefore( $clock, $offset, $timezone ) === $offset ? $offset : $dayBefore;
	}

	private static function getOffsetBefore( DateTime $dateTime, int $seconds, DateTimeZone $timezone ): int {
		$before = clone $dateTime;
		$before->modify( -$seconds . ' seconds' );

		return $timezone->getOffset( $before );
	}

	/**
	 * The UTC date and time of $dataItem, without fractions of a second. DateTime
	 * only knows the Gregorian calendar, and counts 1 BC as year 0.
	 *
	 * @since 7.6.0
	 */
	public static function newGregorianDateTime( Time $dataItem ): ExtendedDateTime {
		$day = new Time( $dataItem->getCalendarModel(), $dataItem->getYear(), $dataItem->getMonth(), $dataItem->getDay() );
		$day = $day->getForCalendarModel( Time::CM_GREGORIAN );
		$year = $day->getYear();

		$dateTime = new ExtendedDateTime( 'now', new DateTimeZone( 'UTC' ) );
		$dateTime->setDate( $year < 0 ? $year + 1 : $year, $day->getMonth(), $day->getDay() );
		$dateTime->setTime( $dataItem->getHour(), $dataItem->getMinute(), (int)$dataItem->getSecond() );

		return $dateTime;
	}

	/**
	 * @since 2.5
	 *
	 * @param string $identifier a short name or an "Area/Location" time zone
	 */
	public static function newDateTimeZone( string $identifier ): DateTimeZone {
		$offset = self::getOffsetByAbbreviation( $identifier );

		// PHP lacks some of the short names, and gives others another offset
		if ( $offset !== false ) {
			$identifier = ( $offset < 0 ? '-' : '+' ) . gmdate( 'H:i', abs( $offset ) );
		}

		return new DateTimeZone( $identifier );
	}

	/**
	 * Generated from the DateTimeZone::listAbbreviations
	 *
	 * @since 2.5
	 */
	public static function getDateTimeZoneList(): array {
		if ( self::$dateTimeZoneList !== [] ) {
			return self::$dateTimeZoneList;
		}

		$list = DateTimeZone::listIdentifiers();

		foreach ( $list as $identifier ) {
			self::$dateTimeZoneList[$identifier] = $identifier;
		}

		return self::$dateTimeZoneList;
	}

}
