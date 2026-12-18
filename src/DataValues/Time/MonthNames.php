<?php

namespace SMW\DataValues\Time;

use IntlDateFormatter;
use MediaWiki\Language\Language;
use SMW\DataValues\ValueParsers\TimeValueParser;
use SMW\Localizer\LocalLanguage\LocalLanguage;
use SMW\Utils\CharArmor;

/**
 * The month names of a content language, for reading dates and writing their captions.
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class MonthNames {

	/**
	 * The year and day markers that go with a month marker, and the space
	 * between the parts of a date, as in 2020年11月5日 and 2020년 11월 5일
	 */
	private const DATE_MARKERS = [
		'月' => [ 'year' => '年', 'day' => '日', 'space' => '' ],
		'월' => [ 'year' => '년', 'day' => '일', 'space' => ' ' ],
	];

	/**
	 * The day markers that the date parser reads and MediaWiki's date formats may
	 * use instead, as 號 in Y年n月j號
	 */
	private const DAY_MARKERS = '日號号일';

	/**
	 * ICU's month names: wide and abbreviated, in a date and standing alone
	 */
	private const ICU_PATTERNS = [ 'MMMM', 'MMM', 'LLLL', 'LLL' ];

	/**
	 * @var array{numbers: array<string,int>, phrases: string[], pattern: string}|null
	 */
	private ?array $mediaWikiNames = null;

	/**
	 * @var array{numbers: array<string,int>, phrases: string[], pattern: string}|null
	 */
	private ?array $icuNames = null;

	/**
	 * @var array<string,string[]|null> by Language method
	 */
	private array $readableNames = [];

	/**
	 * @var array{year: string, day: string, space: string}|false|null false until found
	 */
	private array|false|null $dateMarkers = false;

	public function __construct(
		private readonly Language $language,
		private readonly LocalLanguage $localLanguage,
	) {
	}

	/**
	 * Labels from SMW's language file and the English names take precedence over
	 * MediaWiki's names, which give some of them another month.
	 */
	public function findMonthNumber( string $label ): int|false {
		$number = $this->getLocalLanguage()->findMonthNumberByLabel( $label );

		if ( $number !== false ) {
			return (int)$number;
		}

		$index = array_search( $label, Components::$months, true );

		if ( $index === false ) {
			$index = array_search( $label, Components::$monthsShort, true );
		}

		if ( $index !== false ) {
			return $index + 1;
		}

		return $this->getMediaWikiNames()['numbers'][self::normalize( $label )] ?? false;
	}

	/**
	 * @return array{numbers: array<string,int>, phrases: string[], pattern: string}
	 */
	private function getMediaWikiNames(): array {
		if ( $this->mediaWikiNames === null ) {
			$forms = [];

			for ( $number = 1; $number <= 12; $number++ ) {
				$forms[$number] = $this->getMediaWikiForms( $number );
			}

			$this->mediaWikiNames = self::indexNames( [ $forms ] );
		}

		return $this->mediaWikiNames;
	}

	/**
	 * ICU's names of the months in the language and the languages it falls back
	 * to, which the date parser reads after the names findMonthNumber() reads
	 *
	 * @since 7.5.0
	 */
	public function findIcuMonthNumber( string $label ): int|false {
		return $this->getIcuNames()['numbers'][self::normalize( $label )] ?? false;
	}

	/**
	 * @return array{numbers: array<string,int>, phrases: string[], pattern: string}
	 */
	private function getIcuNames(): array {
		$this->icuNames ??= self::indexNames( array_map( self::findIcuForms( ... ), IcuLocales::ofLanguage( $this->language ) ) );

		return $this->icuNames;
	}

	/**
	 * @return array<int,string[]> by month number
	 */
	private static function findIcuForms( string $locale ): array {
		$forms = [];

		foreach ( self::ICU_PATTERNS as $pattern ) {
			$formatter = IcuLocales::newFormatter( $locale, IntlDateFormatter::GREGORIAN, $pattern );

			for ( $number = 1; $number <= 12 && $formatter !== null; $number++ ) {
				$forms[$number][] = self::clean( (string)$formatter->format( gmmktime( 12, 0, 0, $number, 15, 2020 ) ) );
			}
		}

		return $forms;
	}

	/**
	 * A form that names two months in one source is no month name. A form of an
	 * earlier source takes precedence over the same form of a later one.
	 *
	 * @param array<int,array<int,string[]>> $sources forms by month number
	 *
	 * @return array{numbers: array<string,int>, phrases: string[], pattern: string} by normalized word or phrase
	 */
	private static function indexNames( array $sources ): array {
		$numbers = [];
		$phrases = [];
		$leftOut = [];

		foreach ( $sources as $formsByNumber ) {
			$sourceNumbers = [];
			$ambiguous = [];

			foreach ( $formsByNumber as $number => $forms ) {
				foreach ( $forms as $form ) {
					$word = TimeValueParser::findMonthWord( $form );

					if ( $word !== null ) {
						$key = self::normalize( $word );
					} elseif ( self::isPhrase( $form ) ) {
						$key = self::normalize( $form );
						$phrases[$key] = true;
					} else {
						continue;
					}

					if ( isset( $sourceNumbers[$key] ) && $sourceNumbers[$key] !== $number ) {
						$ambiguous[$key] = true;
					}

					$sourceNumbers[$key] = $number;
				}
			}

			$numbers += array_diff_key( $sourceNumbers, $ambiguous, $leftOut );
			$leftOut += $ambiguous;
		}

		return [
			'numbers' => $numbers,
			'phrases' => array_keys( $phrases ),
			'pattern' => self::newPhrasePattern( array_keys( $phrases ) ),
		];
	}

	/**
	 * A phrase is a month name that the parser would read as several tokens, such
	 * as "de gener" or "kül’mku". Names with digits, such as "tháng 1", are left
	 * to the parser, which reads their number as a number.
	 */
	private static function isPhrase( string $form ): bool {
		return TimeValueParser::countTokens( $form ) > 1 && preg_match( '/\p{Nd}/u', $form ) !== 1;
	}

	private static function normalize( string $label ): string {
		return mb_strtolower( preg_replace( '/[\s\x{00A0}]+/u', ' ', trim( $label ) ) );
	}

	/**
	 * @return string[]
	 */
	private function getMediaWikiForms( int $number ): array {
		return array_map( self::clean( ... ), [
			$this->language->getMonthName( $number ),
			$this->language->getMonthNameGen( $number ),
			$this->language->getMonthAbbreviation( $number ),
		] );
	}

	/**
	 * DataValue::setUserValue() removes invisible characters, such as a zero-width
	 * space, before the parser reads a value
	 */
	private static function clean( string $text ): string {
		return CharArmor::removeControlChars( CharArmor::removeSpecialChars( $text ) ) ?? '';
	}

	/**
	 * Replaces each of MediaWiki's month names that the parser would read as
	 * several tokens, such as "de gener", with what $replacement returns for its
	 * month number. Where names overlap, the longest wins.
	 *
	 * @param string $text
	 * @param callable(int): string $replacement
	 */
	public function replacePhrases( string $text, callable $replacement ): string {
		return self::replace( $this->getMediaWikiNames()['pattern'], $text, $this->findMonthNumber( ... ), $replacement );
	}

	/**
	 * As replacePhrases(), for ICU's month names, such as "de novembre"
	 *
	 * @since 7.5.0
	 *
	 * @param string $text
	 * @param callable(int): string $replacement
	 */
	public function replaceIcuPhrases( string $text, callable $replacement ): string {
		return self::replace( $this->getIcuNames()['pattern'], $text, $this->findIcuMonthNumber( ... ), $replacement );
	}

	/**
	 * @param string $pattern
	 * @param string $text
	 * @param callable(string): (int|false) $find
	 * @param callable(int): string $replacement
	 */
	private static function replace( string $pattern, string $text, callable $find, callable $replacement ): string {
		if ( $pattern === '' ) {
			return $text;
		}

		return preg_replace_callback(
			$pattern,
			static function ( array $match ) use ( $find, $replacement ): string {
				$number = $find( $match[0] );

				return $number === false ? $match[0] : $replacement( $number );
			},
			$text
		);
	}

	/**
	 * @param string[] $phrases
	 *
	 * @return string empty when there are no phrases
	 */
	private static function newPhrasePattern( array $phrases ): string {
		if ( $phrases === [] ) {
			return '';
		}

		usort( $phrases, static fn ( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		$alternatives = [];

		foreach ( $phrases as $phrase ) {
			$alternatives[] = str_replace( ' ', '[\s\x{00A0}]+', preg_quote( $phrase, '/' ) );
		}

		return '/(?<![\p{L}\p{M}\p{Nd}])(?:' . implode( '|', $alternatives ) . ')(?![\p{L}\p{M}\p{Nd}])/iu';
	}

	/**
	 * The name for a date without a day, such as "March 2020"
	 */
	public function getMonthName( int $number ): string {
		return $this->getReadableName( 'getMonthName', $number );
	}

	/**
	 * The name for a date with a day, such as "1 March 2020": the genitive where
	 * MediaWiki's day-month-year format uses it
	 */
	public function getMonthNameAfterDay( int $number ): string {
		if ( str_contains( $this->language->getDateFormatString( 'date', 'dmy' ), 'xg' ) ) {
			return $this->getReadableName( 'getMonthNameGen', $number );
		}

		return $this->getMonthName( $number );
	}

	/**
	 * For month names that are numbers followed by a month marker, such as 11月,
	 * the markers of year and day and the space between the parts of a date. The
	 * day marker is the one MediaWiki's date format uses, where the parser reads it.
	 *
	 * @return array{year: string, day: string, space: string}|null null for month names that are words
	 */
	public function getDateMarkers(): ?array {
		if ( $this->dateMarkers === false ) {
			$this->dateMarkers = $this->findDateMarkers();
		}

		return $this->dateMarkers;
	}

	/**
	 * @return array{year: string, day: string, space: string}|null
	 */
	private function findDateMarkers(): ?array {
		for ( $number = 1; $number <= 12; $number++ ) {
			$name = self::clean( $this->getMonthName( $number ) );

			if ( TimeValueParser::findNumberedMonth( $name ) === $number ) {
				$markers = self::DATE_MARKERS[mb_substr( $name, -1 )] ?? null;

				return $markers === null ? null : [ 'day' => $this->findMediaWikiDayMarker() ?? $markers['day'] ] + $markers;
			}
		}

		return null;
	}

	private function findMediaWikiDayMarker(): ?string {
		$format = $this->language->getDateFormatString( 'date', 'default' );

		return preg_match( '/j([' . self::DAY_MARKERS . '])/u', $format, $match ) === 1 ? $match[1] : null;
	}

	/**
	 * MediaWiki's names, unless one of them would not read back as its month: then
	 * the labels from SMW's language file, so that captions do not mix languages
	 */
	private function getReadableName( string $method, int $number ): string {
		if ( !array_key_exists( $method, $this->readableNames ) ) {
			$this->readableNames[$method] = $this->findReadableNames( $method );
		}

		return $this->readableNames[$method][$number] ?? $this->getLocalLanguage()->getMonthLabelByNumber( $number );
	}

	/**
	 * @return string[]|null
	 */
	private function findReadableNames( string $method ): ?array {
		$names = [];

		for ( $number = 1; $number <= 12; $number++ ) {
			$names[$number] = $this->language->$method( $number );

			if ( $this->readsAs( $names[$number] ) !== $number ) {
				return null;
			}
		}

		return $names;
	}

	private function readsAs( string $name ): int|false {
		$name = self::clean( $name );
		$number = TimeValueParser::findNumberedMonth( $name );

		if ( $number !== null ) {
			return $number;
		}

		$word = TimeValueParser::findMonthWord( $name );

		if ( $word !== null ) {
			return $this->findMonthNumber( $word );
		}

		if ( in_array( self::normalize( $name ), $this->getMediaWikiNames()['phrases'], true ) ) {
			return $this->findMonthNumber( $name );
		}

		return false;
	}

	/**
	 * LocalLanguage is shared and serves one language at a time
	 */
	private function getLocalLanguage(): LocalLanguage {
		return $this->localLanguage->fetch( $this->language->getCode() );
	}

}
