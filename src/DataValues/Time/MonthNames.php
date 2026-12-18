<?php

namespace SMW\DataValues\Time;

use IntlDateFormatter;
use MediaWiki\Language\Language;

/**
 * The month names of a language: those the date parser reads, and those that
 * captions write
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
	 * @var array<string,int>|null by lowercase label
	 */
	private ?array $labelNumbers = null;

	/**
	 * @var array{numbers: array<string,int>, phrases: string[], pattern: PhrasePattern}|null
	 */
	private ?array $mediaWikiNames = null;

	/**
	 * @var array{numbers: array<string,int>, phrases: string[], pattern: PhrasePattern}|null
	 */
	private ?array $icuNames = null;

	private ?MonthCaption $monthCaption = null;

	/**
	 * @param Language $language
	 * @param string[][] $labels the labels of each month from January in SMW's
	 *  language file for the language
	 * @param string[][] $canonicalLabels the same in SMW's English language file
	 */
	public function __construct(
		private readonly Language $language,
		private readonly array $labels,
		private readonly array $canonicalLabels,
	) {
	}

	/**
	 * Labels from SMW's language file and the English names take precedence over
	 * MediaWiki's names, which give some of them another month.
	 */
	public function findMonthNumber( string $name ): int|false {
		$number = $this->getLabelNumbers()[mb_strtolower( $name )] ?? false;

		if ( $number !== false ) {
			return $number;
		}

		$index = array_search( $name, Components::$months, true );

		if ( $index === false ) {
			$index = array_search( $name, Components::$monthsShort, true );
		}

		if ( $index !== false ) {
			return $index + 1;
		}

		return $this->getMediaWikiNames()['numbers'][self::normalize( $name )] ?? false;
	}

	/**
	 * The language's labels take precedence over the canonical ones, and the
	 * first month that has a label over later ones.
	 *
	 * @return array<string,int>
	 */
	private function getLabelNumbers(): array {
		if ( $this->labelNumbers === null ) {
			$this->labelNumbers = [];

			foreach ( [ $this->labels, $this->canonicalLabels ] as $labels ) {
				foreach ( $labels as $index => $variants ) {
					foreach ( $variants as $variant ) {
						$this->labelNumbers[mb_strtolower( $variant )] ??= $index + 1;
					}
				}
			}
		}

		return $this->labelNumbers;
	}

	/**
	 * @return array{numbers: array<string,int>, phrases: string[], pattern: PhrasePattern}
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
	 * @return string[]
	 */
	private function getMediaWikiForms( int $number ): array {
		return array_map( DateTokenizer::clean( ... ), [
			$this->language->getMonthName( $number ),
			$this->language->getMonthNameGen( $number ),
			$this->language->getMonthAbbreviation( $number ),
		] );
	}

	/**
	 * A form that names two months in one source is no month name. A form of an
	 * earlier source takes precedence over the same form of a later one.
	 *
	 * @param array<int,array<int,string[]>> $sources forms by month number
	 *
	 * @return array{numbers: array<string,int>, phrases: string[], pattern: PhrasePattern} by normalized word or phrase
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
					$word = DateTokenizer::findMonthWord( $form );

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
			'pattern' => new PhrasePattern( array_keys( $phrases ), spacesMayBeLeftOut: false, mayBeJoinedToNumbers: false ),
		];
	}

	/**
	 * A phrase is a month name that the parser would read as several tokens, such
	 * as "de gener" or "kül’mku". Names with digits, such as "tháng 1", are left
	 * to the parser, which reads their number as a number.
	 */
	private static function isPhrase( string $form ): bool {
		return count( DateTokenizer::tokenizeWithoutSpaces( $form ) ) > 1 && preg_match( '/\p{Nd}/u', $form ) !== 1;
	}

	private static function normalize( string $name ): string {
		return mb_strtolower( preg_replace( '/\s+/u', ' ', trim( $name ) ) );
	}

	/**
	 * ICU's names of the months in the language and the languages it falls back
	 * to, which the date parser reads after the names findMonthNumber() reads
	 *
	 * @since 7.5.0
	 */
	public function findIcuMonthNumber( string $name ): int|false {
		return $this->getIcuNames()['numbers'][self::normalize( $name )] ?? false;
	}

	/**
	 * @return array{numbers: array<string,int>, phrases: string[], pattern: PhrasePattern}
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
				$forms[$number][] = DateTokenizer::clean( (string)$formatter->format( gmmktime( 12, 0, 0, $number, 15, 2020 ) ) );
			}
		}

		return $forms;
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
	 * @param PhrasePattern $pattern
	 * @param string $text
	 * @param callable(string): (int|false) $find
	 * @param callable(int): string $replacement
	 */
	private static function replace( PhrasePattern $pattern, string $text, callable $find, callable $replacement ): string {
		return $pattern->replace( $text, static function ( string $match ) use ( $find, $replacement ): ?string {
			$number = $find( $match );

			return $number === false ? null : $replacement( $number );
		} );
	}

	/**
	 * How captions write the months: MediaWiki's names, unless one of them would
	 * not read back as its month, then the labels from SMW's language file, so
	 * that captions do not mix languages. After a day, the genitive where
	 * MediaWiki's day-month-year format uses it.
	 *
	 * @since 7.5.0
	 */
	public function getMonthCaption(): MonthCaption {
		$this->monthCaption ??= $this->newMonthCaption();

		return $this->monthCaption;
	}

	private function newMonthCaption(): MonthCaption {
		$names = $this->findReadableNames( 'getMonthName' ) ?? $this->getLabelNames();
		$namesAfterDay = $names;

		if ( str_contains( $this->language->getDateFormatString( 'date', 'dmy' ), 'xg' ) ) {
			$namesAfterDay = $this->findReadableNames( 'getMonthNameGen' ) ?? $this->getLabelNames();
		}

		return new MonthCaption( $names, $namesAfterDay, $this->findDateMarkers( $names ) );
	}

	/**
	 * @return string[]|null by month number, or null where one of them does not read back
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
		$name = DateTokenizer::clean( $name );
		$number = DateTokenizer::findNumberedMonth( $name );

		if ( $number !== null ) {
			return $number;
		}

		$word = DateTokenizer::findMonthWord( $name );

		if ( $word !== null ) {
			return $this->findMonthNumber( $word );
		}

		if ( in_array( self::normalize( $name ), $this->getMediaWikiNames()['phrases'], true ) ) {
			return $this->findMonthNumber( $name );
		}

		return false;
	}

	/**
	 * @return string[] the first label of each month, by month number
	 */
	private function getLabelNames(): array {
		$names = [];

		for ( $number = 1; $number <= 12; $number++ ) {
			$names[$number] = $this->labels[$number - 1][0] ?? '';
		}

		return $names;
	}

	/**
	 * For month names that are numbers followed by a month marker, such as 11月,
	 * the markers of year and day and the space between the parts of a date. The
	 * day marker is the one MediaWiki's date format uses, where the parser reads it.
	 *
	 * @param string[] $names by month number
	 *
	 * @return array{year: string, day: string, space: string}|null
	 */
	private function findDateMarkers( array $names ): ?array {
		for ( $number = 1; $number <= 12; $number++ ) {
			$name = DateTokenizer::clean( $names[$number] );

			if ( DateTokenizer::findNumberedMonth( $name ) === $number ) {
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

}
