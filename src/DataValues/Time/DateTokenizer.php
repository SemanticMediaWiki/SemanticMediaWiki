<?php

namespace SMW\DataValues\Time;

use SMW\Utils\CharArmor;

/**
 * How the date parser reads text: the tokens it splits a date into, and the
 * kinds of token it recognises before it looks for month names
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class DateTokenizer {

	public const TYPE_SPACE = 'space';
	public const TYPE_DASH = 'dash';
	public const TYPE_NUMBER = 'number';
	public const TYPE_ERA = 'era';
	public const TYPE_CALENDAR_MODEL = 'calendar_model';
	public const TYPE_AMPM = 'ampm';
	public const TYPE_TIME = 'time';
	public const TYPE_MILITARY_TZ = 'military_tz';
	public const TYPE_TIMEZONE = 'timezone';
	public const TYPE_MONTH = 'month';
	public const TYPE_YEAR = 'year';
	public const TYPE_ORDINAL_SUFFIX = 'ordinal_suffix';
	public const TYPE_TIME_WORD = 'time_word';
	public const TYPE_OTHER = 'other';

	public const ERA_POSITIVE = [ 'AD', 'CE' ];
	public const ERA_NEGATIVE = [ 'BC', 'BCE' ];

	private const CALENDAR_MODELS = [ 'Gr', 'GR', 'He', 'Jl', 'JL', 'MJD', 'JD', 'OS' ];

	/**
	 * $text without the invisible characters that DataValue::setUserValue()
	 * removes before the parser reads a value, such as a zero-width space
	 */
	public static function clean( string $text ): string {
		return CharArmor::removeControlChars( CharArmor::removeSpecialChars( $text ) ) ?? '';
	}

	/**
	 * The word the parser looks up as a month name when it reads $text alone,
	 * or null when it reads $text as several tokens or as another kind of token.
	 * A word spelled like a time zone may still be a month: the rest of the date decides.
	 */
	public static function findMonthWord( string $text ): ?string {
		$tokens = self::tokenizeWithoutSpaces( $text );

		if ( count( $tokens ) !== 1 ) {
			return null;
		}

		$classified = self::classifyBeforeMonth( $tokens[0] );

		if ( $classified !== null && $classified['type'] !== self::TYPE_TIMEZONE ) {
			return null;
		}

		return $tokens[0];
	}

	/**
	 * The month that $text names as a number followed by a month marker, such
	 * as 11月, or null when the parser reads $text otherwise
	 */
	public static function findNumberedMonth( string $text ): ?int {
		$tokens = self::tokenizeWithoutSpaces( $text );

		if ( count( $tokens ) !== 1 ) {
			return null;
		}

		$number = self::findNumberBeforeMonthMarker( $tokens[0] );

		return $number !== null && $number >= 1 && $number <= 12 ? $number : null;
	}

	/**
	 * The era, + for AD or - for BC, that the parser reads $text alone as, or null
	 */
	public static function findEra( string $text ): ?string {
		$tokens = self::tokenizeWithoutSpaces( $text );
		$classified = count( $tokens ) === 1 ? self::classifyBeforeMonth( $tokens[0] ) : null;

		return $classified !== null && $classified['type'] === self::TYPE_ERA ? $classified['value'] : null;
	}

	/**
	 * @return string[] the tokens, other than spaces, the parser reads $text as
	 */
	public static function tokenizeWithoutSpaces( string $text ): array {
		return array_values( array_diff( self::tokenize( $text ), [ ' ' ] ) );
	}

	/**
	 * @return string[]
	 */
	public static function tokenize( string $string ): array {
		// Normalize date separation characters
		$parsevalue = str_replace(
			[ '/', '.', '&nbsp;', ',', '日', '時', '分' ],
			[ '-', ' ', ' ', ' ', ' ', ':', ' ' ],
			$string
		);

		// After a number, 年 and 년 mark a year and 月 and 월 a month, while 일, 號
		// and 号 end a day as 日 does. Elsewhere 年 and 月 separate the parts of a
		// date, except in 元年, the first year of an era.
		$parsevalue = preg_replace( [ '/(?<![0-9元])年|(?<![0-9])月/u', '/(?<=[0-9])[일號号]/u' ], ' ', $parsevalue );

		// A word ends where 元年 begins, as in 令和元年 or R元年
		$regex = "/([T]?[0-2]?[0-9]:[\:0-9]+[+\-]?[0-2]?[0-9\:]+|[0-9]+[年년月월]|元年|\p{L}(?:(?!元年)[\p{L}\p{M}])*|[0-9]+|[ ])/u";

		return preg_split( $regex, $parsevalue, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * Classify the kinds of token that take precedence over month names.
	 *
	 * @return array{type: string, value: string}|null
	 */
	public static function classifyBeforeMonth( string $token ): ?array {
		if ( $token === ' ' ) {
			return [ 'type' => self::TYPE_SPACE, 'value' => $token ];
		}

		if ( $token === '-' ) {
			return [ 'type' => self::TYPE_DASH, 'value' => $token ];
		}

		if ( is_numeric( $token ) ) {
			return [ 'type' => self::TYPE_NUMBER, 'value' => $token ];
		}

		if ( preg_match( '/^([0-9]+)[年년]$/u', $token, $match ) === 1 ) {
			return [ 'type' => self::TYPE_YEAR, 'value' => 'y' . $match[1] ];
		}

		$number = self::findNumberBeforeMonthMarker( $token );

		if ( $number !== null ) {
			// A number that names no month, as in 13月, leaves a part no date format accepts
			return [ 'type' => self::TYPE_MONTH, 'value' => Components::$monthsShort[$number - 1] ?? $token ];
		}

		if ( in_array( $token, self::ERA_POSITIVE, true ) ) {
			return [ 'type' => self::TYPE_ERA, 'value' => '+' ];
		}

		if ( in_array( $token, self::ERA_NEGATIVE, true ) ) {
			return [ 'type' => self::TYPE_ERA, 'value' => '-' ];
		}

		if ( in_array( $token, self::CALENDAR_MODELS, true ) ) {
			return [ 'type' => self::TYPE_CALENDAR_MODEL, 'value' => $token ];
		}

		$lower = strtolower( $token );
		if ( $lower === 'am' || $lower === 'pm' ) {
			return [ 'type' => self::TYPE_AMPM, 'value' => $lower ];
		}

		if ( TimeStringParser::parseTimeString( $token ) !== false ) {
			return [ 'type' => self::TYPE_TIME, 'value' => $token ];
		}

		if ( Timezone::isMilitary( $token ) ) {
			return [ 'type' => self::TYPE_MILITARY_TZ, 'value' => $token ];
		}

		if ( Timezone::isValid( $token ) ) {
			return [ 'type' => self::TYPE_TIMEZONE, 'value' => $token ];
		}

		return null;
	}

	/**
	 * The number before a month marker, as in 11月, whether or not it names a month
	 */
	private static function findNumberBeforeMonthMarker( string $token ): ?int {
		if ( preg_match( '/^([0-9]+)[月월]$/u', $token, $match ) !== 1 ) {
			return null;
		}

		return (int)$match[1];
	}

}
