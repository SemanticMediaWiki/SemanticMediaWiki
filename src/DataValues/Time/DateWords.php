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
	private ?array $ordinalEndings = null;

	/**
	 * @param string[] $datePatterns ICU's date patterns, such as "d 'de' MMMM 'de' y"
	 * @param string[] $dateFormats MediaWiki's date formats, such as 'j "de" F "de" Y'
	 * @param string[] $ordinals ICU's ordinal numbers, such as "1er"
	 */
	public function __construct(
		private readonly array $datePatterns,
		private readonly array $dateFormats,
		private readonly array $ordinals,
	) {
	}

	public static function newFromLanguage( Language $language ): self {
		$datePatterns = [];
		$ordinals = [];

		foreach ( IcuLocales::ofLanguage( $language ) as $locale ) {
			foreach ( self::DATE_STYLES as $style ) {
				$datePatterns[] = self::findDatePattern( $locale, $style );
			}

			$ordinals = array_merge( $ordinals, self::formatOrdinalDays( $locale ) );
		}

		$dateFormats = [];

		foreach ( array_unique( [ 'default', ...( $language->getDatePreferences() ?: [] ) ] ) as $preference ) {
			$dateFormats[] = $language->getDateFormatString( 'date', $preference );
		}

		return new self( array_filter( $datePatterns ), $dateFormats, $ordinals );
	}

	/**
	 * ICU constructs no formatter for some locales, such as cdo, without reporting
	 * an error: using it then throws.
	 */
	private static function findDatePattern( string $locale, int $style ): ?string {
		try {
			$pattern = IntlDateFormatter::create( "$locale@calendar=gregorian", $style, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::GREGORIAN )?->getPattern();
		} catch ( Error ) {
			return null;
		}

		return is_string( $pattern ) ? $pattern : null;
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
	 * Whether the date formats write $word between the parts of a date, such as "de"
	 * in "5 de noviembre de 2020" or "m" in "2020 m. lapkričio 5 d."
	 */
	public function isFiller( string $word ): bool {
		$this->fillers ??= $this->findFillers();

		return isset( $this->fillers[mb_strtolower( $word )] );
	}

	/**
	 * @return array<string,true>
	 */
	private function findFillers(): array {
		$texts = [];

		foreach ( $this->datePatterns as $pattern ) {
			$texts = array_merge( $texts, self::findIcuText( $pattern ) );
		}

		foreach ( $this->dateFormats as $format ) {
			$texts = array_merge( $texts, self::findMediaWikiText( $format ) );
		}

		$fillers = [];

		foreach ( $texts as $text ) {
			foreach ( TimeValueParser::splitIntoTokens( self::clean( $text ) ) as $token ) {
				if ( preg_match( '/^\p{L}/u', $token ) === 1 ) {
					$fillers[mb_strtolower( $token )] = true;
				}
			}
		}

		return $fillers;
	}

	/**
	 * The text that an ICU pattern writes as it is: quoted text, and anything
	 * outside quotes but ASCII letters, which name the fields of a date
	 *
	 * @return string[]
	 */
	private static function findIcuText( string $pattern ): array {
		preg_match_all( "/'((?:[^']|'')+)'/u", $pattern, $quoted );
		preg_match_all( '/[^\x00-\x7F]+/u', preg_replace( "/'(?:[^']|'')*'/u", ' ', $pattern ), $unquoted );

		return array_merge( str_replace( "''", "'", $quoted[1] ), $unquoted[0] );
	}

	/**
	 * The text that a MediaWiki date format writes as it is: quoted text, escaped
	 * characters, and characters outside ASCII, which name no field of a date. A
	 * format of another calendar writes none of the dates the parser reads.
	 *
	 * @see Language::sprintfDate
	 *
	 * @return string[]
	 */
	private static function findMediaWikiText( string $format ): array {
		preg_match_all( '/"([^"]*)"|((?:\\\\.)+)|([^\x00-\x7F]+)/u', $format, $matches, PREG_SET_ORDER );

		$codes = preg_replace( '/"[^"]*"|\\\\./u', ' ', $format );

		if ( preg_match( self::OTHER_CALENDAR_CODES, $codes ) === 1 ) {
			return [];
		}

		return array_map(
			static fn ( array $match ): string => ( $match[1] ?? '' ) . str_replace( '\\', '', $match[2] ?? '' ) . ( $match[3] ?? '' ),
			$matches
		);
	}

	/**
	 * Whether $word ends an ordinal day, such as "er" in "1er" or "º" in "1.º"
	 */
	public function isOrdinalEnding( string $word ): bool {
		$this->ordinalEndings ??= $this->findOrdinalEndings();

		return isset( $this->ordinalEndings[mb_strtolower( $word )] );
	}

	/**
	 * @return array<string,true>
	 */
	private function findOrdinalEndings(): array {
		$endings = [];

		foreach ( $this->ordinals as $ordinal ) {
			$tokens = TimeValueParser::splitIntoTokens( self::clean( $ordinal ) );

			if ( count( $tokens ) === 2 && ctype_digit( $tokens[0] ) && preg_match( '/^\p{L}/u', $tokens[1] ) === 1 ) {
				$endings[mb_strtolower( $tokens[1] )] = true;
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
