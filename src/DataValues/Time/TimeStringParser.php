<?php

namespace SMW\DataValues\Time;

/**
 * Low-level helpers for parsing time and military-time notation from tokens.
 *
 * These methods are extracted from TimeValueParser because PHPStan's
 * IntegerRangeType inference OOMs when parseMilTimeString's integer range
 * tracking (intval + range guards) coexists with the assembly logic in a
 * single class. Keeping them in a separate file isolates the analysis scope.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.0
 */
class TimeStringParser {

	/**
	 * Up to 14 hours, and in quarters only ahead of UTC, as in Nepal, so that it
	 * takes few ranges of times, such as "10:00-11:45", for an offset
	 */
	private const OFFSET_PATTERN = '(?!-\d{1,2}:?45)([+\-])(0?\d|1[0-4])(?::?(00|30|45))?';

	/**
	 * Joins an offset at the end to its time, as in "18:23 +0200" and "6:23 PM +02:00".
	 * A fraction of a second is left out, as dates with an offset do not keep it.
	 * A lone hour after a minus is not joined: "10:00 -12" can be a range of times,
	 * and "2026 July 12:00 -5" ends with a day.
	 */
	public static function joinOffset( string $string ): string {
		return preg_replace( '/(:[0-5]\d)(?:\.\d+)?(\s*[ap]m)?[\s,]*((?!-\d{1,2}$)' . self::OFFSET_PATTERN . ')$/i', '$1$3$2', $string ) ?? $string;
	}

	/**
	 * Parse an international time string, e.g. "13:45:23-3:30".
	 *
	 * @return array{hours: int, minutes: int|false, seconds: int|false, timeoffset: int|float|false}|false
	 */
	public static function parseTimeString( string $string ): array|false {
		if ( !preg_match( '/^T?([0-2]?[0-9]):([0-5][0-9])(:[0-5][0-9])?(?:' . self::OFFSET_PATTERN . ')?$/', $string, $match ) ) {
			return false;
		}

		$nhours = intval( $match[1] );
		$nminutes = $match[2] ? intval( $match[2] ) : false;

		if ( ( count( $match ) > 3 ) && ( $match[3] !== '' ) ) {
			$nseconds = intval( substr( $match[3], 1 ) );
		} else {
			$nseconds = false;
		}

		if ( ( $nhours < 25 ) && ( ( $nhours < 24 ) || ( $nminutes + $nseconds == 0 ) ) ) {
			$timeoffset = false;
			if ( isset( $match[5] ) ) {
				$timeoffset = intval( $match[5] ) + intval( $match[6] ?? 0 ) / 60;
				$timeoffset = $match[4] === '-' ? -$timeoffset : $timeoffset;
			}

			return [
				'hours' => $nhours,
				'minutes' => $nminutes,
				'seconds' => $nseconds,
				'timeoffset' => $timeoffset,
			];
		}

		return false;
	}

	/**
	 * Parse a military time string, e.g. "134523".
	 *
	 * @return array{hours: int, minutes: int|false, seconds: int|false}|false
	 */
	public static function parseMilTimeString( string $string ): array|false {
		if ( !preg_match( "/^([0-2][0-9])([0-5][0-9])([0-5][0-9])?$/u", $string, $match ) ) {
			return false;
		}

		$nhours = intval( $match[1] );
		$nminutes = $match[2] ? intval( $match[2] ) : false;
		$nseconds = ( ( count( $match ) > 3 ) && $match[3] ) ? intval( $match[3] ) : false;

		if ( ( $nhours < 25 ) && ( ( $nhours < 24 ) || ( $nminutes + $nseconds == 0 ) ) ) {
			return [
				'hours' => $nhours,
				'minutes' => $nminutes,
				'seconds' => $nseconds,
			];
		}

		return false;
	}

}
