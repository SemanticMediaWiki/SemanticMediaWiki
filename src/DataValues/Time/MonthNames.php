<?php

namespace SMW\DataValues\Time;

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
	 * @var array<string,int>|null by normalized word or phrase
	 */
	private ?array $mediaWikiMonthNumbers = null;

	/**
	 * @var string[] normalized
	 */
	private array $mediaWikiPhrases = [];

	private ?string $phrasePattern = null;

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

		return $this->getMediaWikiMonthNumbers()[self::normalize( $label )] ?? false;
	}

	private function getMediaWikiMonthNumbers(): array {
		if ( $this->mediaWikiMonthNumbers !== null ) {
			return $this->mediaWikiMonthNumbers;
		}

		$monthNumbers = [];
		$phrases = [];
		$ambiguous = [];

		for ( $number = 1; $number <= 12; $number++ ) {
			foreach ( $this->getMediaWikiForms( $number ) as $form ) {
				$word = TimeValueParser::findMonthWord( $form );

				if ( $word !== null ) {
					$key = self::normalize( $word );
				} elseif ( self::isPhrase( $form ) ) {
					$key = self::normalize( $form );
					$phrases[$key] = true;
				} else {
					continue;
				}

				if ( isset( $monthNumbers[$key] ) && $monthNumbers[$key] !== $number ) {
					$ambiguous[$key] = true;
				}

				$monthNumbers[$key] = $number;
			}
		}

		$this->mediaWikiMonthNumbers = array_diff_key( $monthNumbers, $ambiguous );
		$this->mediaWikiPhrases = array_keys( $phrases );

		return $this->mediaWikiMonthNumbers;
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
		$pattern = $this->getPhrasePattern();

		if ( $pattern === '' ) {
			return $text;
		}

		return preg_replace_callback(
			$pattern,
			function ( array $match ) use ( $replacement ): string {
				$number = $this->findMonthNumber( $match[0] );

				return $number === false ? $match[0] : $replacement( $number );
			},
			$text
		);
	}

	/**
	 * @return string empty when the language has no phrases
	 */
	private function getPhrasePattern(): string {
		if ( $this->phrasePattern !== null ) {
			return $this->phrasePattern;
		}

		$this->getMediaWikiMonthNumbers();
		$phrases = $this->mediaWikiPhrases;

		if ( $phrases === [] ) {
			$this->phrasePattern = '';
			return $this->phrasePattern;
		}

		usort( $phrases, static fn ( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		$alternatives = [];

		foreach ( $phrases as $phrase ) {
			$alternatives[] = str_replace( ' ', '[\s\x{00A0}]+', preg_quote( $phrase, '/' ) );
		}

		$this->phrasePattern = '/(?<![\p{L}\p{M}\p{Nd}])(?:' . implode( '|', $alternatives ) . ')(?![\p{L}\p{M}\p{Nd}])/iu';

		return $this->phrasePattern;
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

		$this->getMediaWikiMonthNumbers();

		if ( in_array( self::normalize( $name ), $this->mediaWikiPhrases, true ) ) {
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
