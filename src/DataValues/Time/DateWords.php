<?php

namespace SMW\DataValues\Time;

use Error;
use IntlDateFormatter;
use MediaWiki\Language\Language;
use NumberFormatter;
use SMW\DataValues\ValueParsers\TimeValueParser;
use SMW\Utils\CharArmor;

/**
 * The words, other than names of months and eras, that ICU and MediaWiki write in
 * the dates of a language and the languages it falls back to, which end with
 * English: words between the parts of a date, such as "de" in "5 de noviembre
 * de 2020", and the endings of ordinal days, such as "er" in "1er novembre 2020"
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class DateWords {

	private const DATE_STYLES = [ IntlDateFormatter::FULL, IntlDateFormatter::LONG, IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT ];

	private const TIME_STYLES = [ IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT ];

	/**
	 * ICU's patterns of wide and abbreviated weekday names, in a date and standing alone
	 */
	private const WEEKDAY_PATTERNS = [ 'EEEE', 'EEE', 'cccc', 'ccc' ];

	/**
	 * Codes of MediaWiki's date formats that write a date of another calendar, such
	 * as xkY for the year of the Thai solar calendar
	 */
	private const OTHER_CALENDAR_CODES = '/x[ijkmot]/';

	/**
	 * @var array<string,true>|null by lowercase word
	 */
	private ?array $fillers = null;

	/**
	 * @var array<string,true>|null by lowercase word
	 */
	private ?array $timeWords = null;

	/**
	 * @var array<string,true>|null by lowercase word
	 */
	private ?array $ordinalEndings = null;

	/**
	 * @param string[] $datePatterns ICU's date patterns, such as "d 'de' MMMM 'de' y"
	 * @param string[] $dateFormats MediaWiki's date formats, such as 'j "de" F "de" Y'
	 * @param string[] $weekdayNames such as "Chủ nhật"
	 * @param string[] $dateTimePatterns ICU's patterns of times and of dates with a time, such as "d. MMMM y 'kl'. HH.mm"
	 * @param string[] $dateTimeFormats MediaWiki's formats of times and of dates with a time, such as 'j.n.Y "kello" H.i'
	 * @param string[] $ordinals ICU's ordinal numbers, such as "1er"
	 */
	public function __construct(
		private readonly array $datePatterns = [],
		private readonly array $dateFormats = [],
		private readonly array $weekdayNames = [],
		private readonly array $dateTimePatterns = [],
		private readonly array $dateTimeFormats = [],
		private readonly array $ordinals = [],
	) {
	}

	public static function newFromLanguage( Language $language ): self {
		$datePatterns = [];
		$dateTimePatterns = [];
		$weekdayNames = [];
		$ordinals = [];

		foreach ( IcuLocales::ofLanguage( $language ) as $locale ) {
			foreach ( self::TIME_STYLES as $timeStyle ) {
				$dateTimePatterns[] = self::findPattern( $locale, IntlDateFormatter::NONE, $timeStyle );
			}

			foreach ( self::DATE_STYLES as $dateStyle ) {
				$datePatterns[] = self::findPattern( $locale, $dateStyle, IntlDateFormatter::NONE );

				foreach ( self::TIME_STYLES as $timeStyle ) {
					$dateTimePatterns[] = self::findPattern( $locale, $dateStyle, $timeStyle );
				}
			}

			$weekdayNames = array_merge( $weekdayNames, self::formatWeekdays( $locale ) );
			$ordinals = array_merge( $ordinals, self::formatOrdinalDays( $locale ) );
		}

		$dateFormats = [];
		$dateTimeFormats = [];

		foreach ( array_unique( [ 'default', ...( $language->getDatePreferences() ?: [] ) ] ) as $preference ) {
			$dateFormats[] = $language->getDateFormatString( 'date', $preference );
			$dateTimeFormats[] = $language->getDateFormatString( 'time', $preference );
			$dateTimeFormats[] = $language->getDateFormatString( 'both', $preference );
		}

		for ( $day = 1; $day <= 7; $day++ ) {
			$weekdayNames[] = $language->getWeekdayName( $day );
			$weekdayNames[] = $language->getWeekdayAbbreviation( $day );
		}

		return new self(
			datePatterns: array_filter( $datePatterns ),
			dateFormats: $dateFormats,
			weekdayNames: $weekdayNames,
			dateTimePatterns: array_filter( $dateTimePatterns ),
			dateTimeFormats: $dateTimeFormats,
			ordinals: $ordinals
		);
	}

	/**
	 * ICU constructs no formatter for some locales, such as cdo, without reporting
	 * an error: using it then throws.
	 */
	private static function findPattern( string $locale, int $dateStyle, int $timeStyle ): ?string {
		try {
			$pattern = IntlDateFormatter::create( "$locale@calendar=gregorian", $dateStyle, $timeStyle, 'UTC', IntlDateFormatter::GREGORIAN )?->getPattern();
		} catch ( Error ) {
			return null;
		}

		return is_string( $pattern ) ? $pattern : null;
	}

	/**
	 * @return string[] the wide and abbreviated names of the days of a week
	 */
	private static function formatWeekdays( string $locale ): array {
		$names = [];

		foreach ( self::WEEKDAY_PATTERNS as $pattern ) {
			$formatter = IcuLocales::newFormatter( $locale, IntlDateFormatter::GREGORIAN, $pattern );

			for ( $day = 1; $day <= 7 && $formatter !== null; $day++ ) {
				$names[] = (string)$formatter->format( gmmktime( 0, 0, 0, 1, $day, 2001 ) );
			}
		}

		return $names;
	}

	/**
	 * @return string[]
	 */
	private static function formatOrdinalDays( string $locale ): array {
		$formatter = NumberFormatter::create( "$locale@numbers=latn", NumberFormatter::ORDINAL );
		$ordinals = [];

		for ( $day = 1; $day <= 31; $day++ ) {
			$ordinals[] = $formatter?->format( $day );
		}

		return array_filter( $ordinals, 'is_string' );
	}

	/**
	 * Whether $word is written in dates without being a part of the date: words
	 * that the date formats write between the parts, such as "de" in "5 de
	 * noviembre de 2020" or "m" in "2020 m. lapkričio 5 d.", and the words of
	 * weekday names
	 */
	public function isFiller( string $word ): bool {
		$this->fillers ??= self::findWords( [
			...self::findTextOfPatterns( $this->datePatterns ),
			...self::findTextOfFormats( $this->dateFormats ),
			...$this->weekdayNames,
		] );

		return isset( $this->fillers[mb_strtolower( $word )] );
	}

	/**
	 * Whether $word is written with a time, such as "kl" in Danish "5. november
	 * 2020 kl. 14.30" or "at" in "November 5, 2020 at 2:30 PM"
	 */
	public function isTimeWord( string $word ): bool {
		$this->timeWords ??= self::findWords( [
			...self::findTextOfPatterns( $this->dateTimePatterns ),
			...self::findTextOfFormats( $this->dateTimeFormats ),
		] );

		return isset( $this->timeWords[mb_strtolower( $word )] );
	}

	/**
	 * @param string[] $texts
	 *
	 * @return array<string,true> by lowercase word
	 */
	private static function findWords( array $texts ): array {
		$words = [];

		foreach ( $texts as $text ) {
			foreach ( TimeValueParser::splitIntoTokens( self::clean( $text ) ) as $token ) {
				if ( preg_match( '/^\p{L}/u', $token ) === 1 ) {
					$words[mb_strtolower( $token )] = true;
				}
			}
		}

		return $words;
	}

	/**
	 * The text that ICU patterns write as it is: quoted text, and anything outside
	 * quotes but ASCII letters, which name the fields of a date
	 *
	 * @param string[] $patterns
	 *
	 * @return string[]
	 */
	private static function findTextOfPatterns( array $patterns ): array {
		$texts = [];

		foreach ( $patterns as $pattern ) {
			preg_match_all( "/'((?:[^']|'')+)'/u", $pattern, $quoted );
			preg_match_all( '/[^\x00-\x7F]+/u', preg_replace( "/'(?:[^']|'')*'/u", ' ', $pattern ), $unquoted );

			$texts = array_merge( $texts, str_replace( "''", "'", $quoted[1] ), $unquoted[0] );
		}

		return $texts;
	}

	/**
	 * The text that MediaWiki's date formats write as it is: quoted text, escaped
	 * characters, and characters outside ASCII, which name no field of a date. A
	 * format of another calendar writes none of the dates the parser reads.
	 *
	 * @see Language::sprintfDate
	 *
	 * @param string[] $formats
	 *
	 * @return string[]
	 */
	private static function findTextOfFormats( array $formats ): array {
		$texts = [];

		foreach ( $formats as $format ) {
			if ( preg_match( self::OTHER_CALENDAR_CODES, preg_replace( '/"[^"]*"|\\\\./u', ' ', $format ) ) === 1 ) {
				continue;
			}

			preg_match_all( '/"([^"]*)"|((?:\\\\.)+)|([^\x00-\x7F]+)/u', $format, $matches, PREG_SET_ORDER );

			foreach ( $matches as $match ) {
				$texts[] = ( $match[1] ?? '' ) . str_replace( '\\', '', $match[2] ?? '' ) . ( $match[3] ?? '' );
			}
		}

		return $texts;
	}

	/**
	 * Whether $word ends an ordinal day, such as "er" in "1er", "º" in "1.º" or
	 * "инчи" in Kyrgyz "1'инчи"
	 */
	public function isOrdinalEnding( string $word ): bool {
		$this->ordinalEndings ??= $this->findOrdinalEndings();

		return isset( $this->ordinalEndings[mb_strtolower( $word )] );
	}

	/**
	 * @return array<string,true> by lowercase word
	 */
	private function findOrdinalEndings(): array {
		$endings = [];

		foreach ( $this->ordinals as $ordinal ) {
			$tokens = TimeValueParser::splitIntoTokens( self::clean( $ordinal ) );
			$words = preg_grep( '/^\p{L}/u', $tokens );

			if ( ctype_digit( $tokens[0] ?? '' ) && count( $words ) === 1 && count( preg_grep( '/[0-9]/', $tokens ) ) === 1 ) {
				$endings[mb_strtolower( reset( $words ) )] = true;
			}
		}

		return $endings;
	}

	/**
	 * DataValue::setUserValue() removes invisible characters, such as a zero-width
	 * space, before the parser reads a value
	 */
	private static function clean( string $text ): string {
		return CharArmor::removeControlChars( CharArmor::removeSpecialChars( $text ) ) ?? '';
	}

}
