<?php

namespace SMW\DataValues\ValueParsers;

use SMW\DataValues\Time\Components;
use SMW\DataValues\Time\DateWords;
use SMW\DataValues\Time\Era;
use SMW\DataValues\Time\MonthNames;
use SMW\DataValues\Time\TimeStringParser;
use SMW\DataValues\Time\Timezone;
use SMW\Localizer\Localizer;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author Markus Krötzsch
 * @author Fabian Howahl
 * @author Terry A. Hurlbut
 * @author mwjames
 */
class TimeValueParser implements ValueParser {

	private const TYPE_SPACE = 'space';
	private const TYPE_DASH = 'dash';
	private const TYPE_NUMBER = 'number';
	private const TYPE_ERA = 'era';
	private const TYPE_CALENDAR_MODEL = 'calendar_model';
	private const TYPE_AMPM = 'ampm';
	private const TYPE_TIME = 'time';
	private const TYPE_MILITARY_TZ = 'military_tz';
	private const TYPE_TIMEZONE = 'timezone';
	private const TYPE_MONTH = 'month';
	private const TYPE_YEAR = 'year';
	private const TYPE_ORDINAL_SUFFIX = 'ordinal_suffix';
	private const TYPE_TIME_WORD = 'time_word';
	private const TYPE_OTHER = 'other';

	private const ERA_POSITIVE = [ 'AD', 'CE' ];
	private const ERA_NEGATIVE = [ 'BC', 'BCE' ];
	private const CALENDAR_MODELS = [ 'Gr', 'GR', 'He', 'Jl', 'JL', 'MJD', 'JD', 'OS' ];

	/**
	 * Kinds of token made of letters that are no era and no month
	 */
	private const WORD_TYPES = [ self::TYPE_OTHER, self::TYPE_TIME_WORD, self::TYPE_CALENDAR_MODEL, self::TYPE_AMPM, self::TYPE_MILITARY_TZ, self::TYPE_TIMEZONE ];

	private array $errors = [];
	private string $userValue = '';
	private string $languageCode = 'en';

	/**
	 * Whether the single-word month names of the wiki's content language and
	 * ICU's are read besides those of the page language
	 */
	private bool $readsAllMonthNames = false;

	/**
	 * @since 3.0
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * @since 3.0
	 */
	public function setLanguageCode( string $languageCode ): void {
		$this->languageCode = $languageCode;
	}

	/**
	 * @since 3.0
	 */
	public function clearErrors(): void {
		$this->errors = [];
	}

	/**
	 * The word the parser looks up as a month name when it reads $text alone,
	 * or null when it reads $text as several tokens or as another kind of token
	 *
	 * @since 7.4.2
	 */
	public static function findMonthWord( string $text ): ?string {
		$tokens = self::tokenizeWithoutSpaces( $text );

		if ( count( $tokens ) !== 1 || self::classifyTokenBeforeMonth( $tokens[0] ) !== null ) {
			return null;
		}

		return $tokens[0];
	}

	/**
	 * The month that $text names as a number followed by a month marker, such
	 * as 11月, or null when the parser reads $text otherwise
	 *
	 * @since 7.4.2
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
	 *
	 * @since 7.5.0
	 */
	public static function findEra( string $text ): ?string {
		$tokens = self::tokenizeWithoutSpaces( $text );
		$classified = count( $tokens ) === 1 ? self::classifyTokenBeforeMonth( $tokens[0] ) : null;

		return $classified !== null && $classified['type'] === self::TYPE_ERA ? $classified['value'] : null;
	}

	/**
	 * The number of tokens, other than spaces, the parser reads $text as
	 *
	 * @since 7.4.2
	 */
	public static function countTokens( string $text ): int {
		return count( self::tokenizeWithoutSpaces( $text ) );
	}

	/**
	 * The tokens, other than spaces, the parser reads $text as
	 *
	 * @since 7.5.0
	 *
	 * @return string[]
	 */
	public static function splitIntoTokens( string $text ): array {
		return self::tokenizeWithoutSpaces( $text );
	}

	/**
	 * @return string[]
	 */
	private static function tokenizeWithoutSpaces( string $text ): array {
		return array_values( array_diff( self::tokenize( $text ), [ ' ' ] ) );
	}

	/**
	 * @since 3.0
	 */
	public function parse( $userValue ): Components|false {
		$this->errors = [];
		$this->userValue = $userValue;

		return $this->parseDateString( $userValue );
	}

	/**
	 * Pre-process the input string, tokenize, classify, and assemble into
	 * a Components result.
	 *
	 * Single-word month names of the wiki's content language and ICU's are read
	 * only where the page language's names leave the date without a month, so
	 * that they take no other word, such as a weekday, for a month.
	 */
	private function parseDateString( string $string ): Components|false {
		$string = $this->replaceEraNames( $string );

		$this->readsAllMonthNames = false;
		$date = $this->readDate( $string );

		if ( !$this->hasMonth( $date[0] ) ) {
			$this->readsAllMonthNames = true;
			$date = $this->readDate( $string );
		}

		[ $tokens, $timezoneoffset, $timezone, $eraYear ] = $date;

		return $this->assembleComponents( $tokens, $this->userValue, $timezoneoffset, $timezone, $eraYear );
	}

	/**
	 * @return array{array<array{type: string, value: string}>, int|float|false, string|false, array{era: Era, name: string, year: int}|null}
	 *  the classified tokens, the time zone offset and time zone, and the year of an era
	 */
	private function readDate( string $string ): array {
		$string = $this->replaceMonthPhrases( $string );

		$timezoneoffset = false;
		$timezone = false;

		// Fetch possible "America/Argentina/Mendoza"
		$timzoneIdentifier = substr( $string, strrpos( $string, ' ' ) + 1 );

		if ( Timezone::isValid( $timzoneIdentifier ) ) {
			$string = str_replace( $timzoneIdentifier, '', $string );
			$timezoneoffset = Timezone::getOffsetByAbbreviation( $timzoneIdentifier ) / 3600;
			$timezone = Timezone::getIdByAbbreviation( $timzoneIdentifier );
		}

		// Handle RFC 2822 offset notation, e.g. `2002-11-01T00:00:00.000-0800`
		// or `2018-10-11 18:23:59 +0200`
		$offsetMarker = substr( $string, -5, 1 );

		if ( ( $offsetMarker === '+' || $offsetMarker === '-' ) && substr_count( $string, ':' ) == 2 ) {
			$string = date( 'c', strtotime( $string ) ); // ISO 8601 date
		}

		[ $classifiedTokens, $eraYear ] = $this->readWordsBeforeYears( $this->classifyTokens( self::tokenize( $string ) ) );

		return [ $classifiedTokens, $timezoneoffset, $timezone, $eraYear ];
	}

	/**
	 * Whether the date has a month name, or its day, month and year in numbers
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 */
	private function hasMonth( array $tokens ): bool {
		if ( in_array( self::TYPE_MONTH, array_column( $tokens, 'type' ), true ) ) {
			return true;
		}

		[ $datecomponents ] = $this->buildDateComponents( $tokens );

		return count( array_filter( $datecomponents, 'is_numeric' ) ) >= 3;
	}

	/**
	 * Reads names of BC and AD, such as "v. Chr." or 紀元前, as a whole, before any
	 * of their words is taken for another kind of token
	 */
	private function replaceEraNames( string $string ): string {
		$allEraNames = array_map( Localizer::getInstance()->getEraNames( ... ), $this->getLanguageCodes() );

		return $allEraNames[0]->replaceGregorianNames(
			$string,
			static fn ( bool $beforeChrist ): string => ' ' . ( $beforeChrist ? self::ERA_NEGATIVE[0] : self::ERA_POSITIVE[0] ) . ' ',
			...array_slice( $allEraNames, 1 )
		);
	}

	/**
	 * Reads month names of several tokens, such as "de gener", before any of
	 * their words is taken for another kind of token. These are read in every
	 * date: a weekday or another word is no name of several words.
	 */
	private function replaceMonthPhrases( string $string ): string {
		$replacement = static fn ( int $number ): string => ' ' . Components::$monthsShort[$number - 1] . ' ';
		$allMonthNames = array_map( Localizer::getInstance()->getMonthNames( ... ), $this->getLanguageCodes() );

		foreach ( $allMonthNames as $monthNames ) {
			$string = $monthNames->replacePhrases( $string, $replacement );
		}

		foreach ( $allMonthNames as $monthNames ) {
			$string = $monthNames->replaceIcuPhrases( $string, $replacement );
		}

		return $string;
	}

	/**
	 * @return MonthNames[] those whose single-word names the parser reads: the
	 *  page language's, and the content language's where it reads all month names
	 */
	private function getMonthNames(): array {
		$languageCodes = $this->readsAllMonthNames ? $this->getLanguageCodes() : [ $this->languageCode ];

		return array_map( Localizer::getInstance()->getMonthNames( ... ), $languageCodes );
	}

	/**
	 * @return MonthNames[] those whose single-word ICU names the parser reads
	 */
	private function getIcuMonthNames(): array {
		return $this->readsAllMonthNames ? $this->getMonthNames() : [];
	}

	/**
	 * The page language, whose names take precedence, and the wiki's content
	 * language, in which captions write months and eras
	 *
	 * @return string[]
	 */
	private function getLanguageCodes(): array {
		return array_unique( [ $this->languageCode, Localizer::getInstance()->getContentLanguage()->getCode() ] );
	}

	/**
	 * @return string[]
	 */
	private static function tokenize( string $string ): array {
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
	 * Classify each token independently.
	 *
	 * @param string[] $tokens
	 *
	 * @return array<array{type: string, value: string}>
	 */
	private function classifyTokens( array $tokens ): array {
		$classified = [];

		foreach ( $tokens as $token ) {
			$classified[] = $this->classifyToken( $token );
		}

		return $classified;
	}

	/**
	 * Classify a single token. Priority order matches the original elseif chain.
	 *
	 * @return array{type: string, value: string}
	 */
	private function classifyToken( string $token ): array {
		$classified = self::classifyTokenBeforeMonth( $token );

		// A letter written in dates, such as "d" in "5 d." or "e" in "2e", is no military time zone there
		if ( $classified !== null && $classified['type'] === self::TYPE_MILITARY_TZ ) {
			return [ 'type' => $this->findDateWordType( $token ) ?? self::TYPE_MILITARY_TZ, 'value' => $token ];
		}

		if ( $classified !== null ) {
			return $classified;
		}

		$monthname = '';
		if ( $this->parseMonthString( $token, $monthname ) ) {
			return [ 'type' => self::TYPE_MONTH, 'value' => $monthname ];
		}

		return [ 'type' => $this->findDateWordType( $token ) ?? self::TYPE_OTHER, 'value' => $token ];
	}

	/**
	 * TYPE_SPACE for a word written in dates that is no part of the date, such as
	 * "de" in "5 de noviembre de 2020" or a weekday, TYPE_ORDINAL_SUFFIX for the
	 * ending of an ordinal day, such as "er" in "1er novembre 2020", and
	 * TYPE_TIME_WORD for a word written with a time, such as "at", which ends the
	 * date as other words do. A word of several kinds reads as the first of them,
	 * so that a word between the parts of a date does not end it.
	 */
	private function findDateWordType( string $token ): ?string {
		$allDateWords = array_map( Localizer::getInstance()->getDateWords( ... ), $this->getLanguageCodes() );
		$kinds = [
			self::TYPE_SPACE => static fn ( DateWords $dateWords ): bool => $dateWords->isFiller( $token ),
			self::TYPE_ORDINAL_SUFFIX => static fn ( DateWords $dateWords ): bool => $dateWords->isOrdinalEnding( $token ),
			self::TYPE_TIME_WORD => static fn ( DateWords $dateWords ): bool => $dateWords->isTimeWord( $token ),
		];

		foreach ( $kinds as $type => $isOfKind ) {
			foreach ( $allDateWords as $dateWords ) {
				if ( $isOfKind( $dateWords ) ) {
					return $type;
				}
			}
		}

		return null;
	}

	/**
	 * Classify the kinds of token that take precedence over month names.
	 *
	 * @return array{type: string, value: string}|null
	 */
	private static function classifyTokenBeforeMonth( string $token ): ?array {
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

	/**
	 * Reads a word directly before a year, as in 平成31年 or 令和元年, as the name
	 * of a Japanese or Republic of China era that ICU knows, or, joined to the
	 * year, as ICU's narrow name of such an era, such as H in H31年. After any
	 * other word, such as X in X31年, the number may count the years of an era SMW
	 * does not know, so it is read as a plain number.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 *
	 * @return array{array<array{type: string, value: string}>, array{era: Era, name: string, year: int}|null}
	 */
	private function readWordsBeforeYears( array $tokens ): array {
		$eraYear = null;
		$previous = null;

		foreach ( $tokens as $i => $token ) {
			if ( $token['type'] === self::TYPE_SPACE ) {
				continue;
			}

			$year = self::findYearOfEra( $token );
			$word = $year === null ? null : $this->findWordBeforeYear( $tokens, $i, $previous );

			if ( $word !== null ) {
				[ $tokens[$word], $tokens[$i], $wordEraYear ] = $this->readYearAfterWord( $tokens[$word], $token, $year, $word === $i - 1 );
				$eraYear ??= $wordEraYear;
			}

			$previous = $i;
		}

		return [ $tokens, $eraYear ];
	}

	/**
	 * The position of the word that may name the era of the year at $position:
	 * the word joined to the year where it names an era, whatever else it is
	 * read as, such as H, Hungarian for Monday; else the word before the year
	 * where it is no part of the date
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 */
	private function findWordBeforeYear( array $tokens, int $position, ?int $previous ): ?int {
		$joined = $tokens[$position - 1] ?? null;

		if ( $joined !== null && $this->findEraOfWord( $joined, true ) !== null ) {
			return $position - 1;
		}

		return $previous !== null && in_array( $tokens[$previous]['type'], self::WORD_TYPES, true ) ? $previous : null;
	}

	/**
	 * @param array{type: string, value: string} $word
	 * @param array{type: string, value: string} $yearToken
	 *
	 * @return array{array{type: string, value: string}, array{type: string, value: string}, array{era: Era, name: string, year: int}|null}
	 *  the word and the year as read, and the year of the era the word names
	 */
	private function readYearAfterWord( array $word, array $yearToken, int $year, bool $joined ): array {
		$era = $this->findEraOfWord( $word, $joined );

		if ( $era === null ) {
			$number = $yearToken['type'] === self::TYPE_YEAR ? [ 'type' => self::TYPE_NUMBER, 'value' => (string)$year ] : $yearToken;

			return [ $word, $number, null ];
		}

		return [
			[ 'type' => self::TYPE_SPACE, 'value' => ' ' ],
			self::newYearToken( $era->getGregorianYear( $year ) ),
			[ 'era' => $era, 'name' => $word['value'], 'year' => $year ],
		];
	}

	/**
	 * The era that $word names before a year: by its narrow name only where it is
	 * joined to the year, since a single letter elsewhere is a military time zone
	 *
	 * @param array{type: string, value: string} $word
	 */
	private function findEraOfWord( array $word, bool $joined ): ?Era {
		$eraNames = Localizer::getInstance()->getEraNames( $this->languageCode );

		if ( $joined ) {
			return $eraNames->findEraJoinedToYear( $word['value'] );
		}

		return $word['type'] === self::TYPE_OTHER ? $eraNames->findEra( $word['value'] ) : null;
	}

	/**
	 * @return array{type: string, value: string}
	 */
	private static function newYearToken( int $year ): array {
		return [ 'type' => self::TYPE_YEAR, 'value' => 'y' . $year ];
	}

	/**
	 * The year of a token that can follow an era name: a number marked as a year,
	 * or 元年, the first year of an era
	 *
	 * @param array{type: string, value: string} $token
	 */
	private static function findYearOfEra( array $token ): ?int {
		if ( $token['type'] === self::TYPE_YEAR ) {
			return (int)substr( $token['value'], 1 );
		}

		return $token['value'] === '元年' ? 1 : null;
	}

	/**
	 * Resolve context-dependent token interpretations and build a Components
	 * result.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 * @param string $originalValue
	 * @param int|float|false $preTimezoneoffset timezone offset from pre-processing
	 * @param string|false $preTimezone timezone ID from pre-processing
	 * @param array{era: Era, name: string, year: int}|null $eraYear
	 */
	private function assembleComponents(
		array $tokens,
		string $originalValue,
		int|float|false $preTimezoneoffset,
		string|false $preTimezone,
		?array $eraYear,
	): Components|false {
		[ $era, $calendarmodel, $ampm ] = $this->extractSingletons( $tokens );

		[ $hours, $minutes, $seconds, $timeoffset, $timezoneoffset, $timezone, $timeFoundAtIndex ]
			= $this->extractTime( $tokens, $preTimezoneoffset, $preTimezone );

		if ( $timeFoundAtIndex === false ) {
			[ $hours, $minutes, $seconds, $timezoneoffset, $timezone, $timeFoundAtIndex, $tokens ]
				= $this->resolveMilitaryTimezone( $tokens, $timezoneoffset, $timezone );
		}

		if ( $timeFoundAtIndex !== false ) {
			[ $timezoneoffset, $timezone ]
				= $this->resolveTimezone( $tokens, $timeFoundAtIndex, $timezoneoffset, $timezone );
		}

		$word = $this->findUnknownWordWhereAMonthGoes( $tokens );

		if ( $word !== null ) {
			$this->errors[] = [ 'smw-datavalue-time-unknown-word', $this->userValue, $word ];
			return false;
		}

		[ $datecomponents, $microseconds ] = $this->buildDateComponents( $tokens );

		// Validation
		if ( $timezoneoffset !== false && $timeoffset !== false ) {
			$this->errors[] = [ 'smw-datavalue-time-invalid-offset-zone-usage', $this->userValue ];
			return false;
		}

		$timeoffset += $timezoneoffset;

		// Apply am/pm
		if ( $ampm !== false && ( $hours > 12 || $hours == 0 ) ) {
			$this->errors[] = [ 'smw-datavalue-time-invalid-ampm', $this->userValue, $hours ];
			return false;
		} elseif ( $ampm === 'am' && $hours == 12 ) {
			$hours = 0;
		} elseif ( $ampm === 'pm' && $hours < 12 ) {
			$hours += 12;
		}

		// Default to JD input if a single number was given as the date
		if ( ( $calendarmodel === false ) && ( $era === false )
			&& ( count( $datecomponents ) == 1 || count( $datecomponents ) == 2 )
			&& ( intval( end( $datecomponents ) ) >= 100000 ) ) {
			$calendarmodel = 'JD';
		}

		$components = [
			'value' => $originalValue,
			'datecomponents' => $datecomponents,
			'calendarmodel' => $calendarmodel,
			'era' => $era,
			'hours' => $hours,
			'minutes' => $minutes,
			'seconds' => $seconds,
			'microseconds' => $microseconds,
			'timeoffset' => $timeoffset,
			'timezone' => $timezone,
		];

		if ( $eraYear !== null ) {
			$components['erayear'] = $eraYear;
		}

		return new Components( $components );
	}

	/**
	 * A word the parser does not know where a month name would go: between the
	 * parts of the date, or next to the day of a date of two numbers, without a
	 * month name, separated by spaces, as in "Novmber 5, 2020". Other words, such
	 * as "ca." in "ca. 1850" or "ca. 11/2020", are ignored.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 */
	private function findUnknownWordWhereAMonthGoes( array $tokens ): ?string {
		$tokens = self::markUnknownWords( $tokens );
		$types = array_column( $tokens, 'type' );
		$partPositions = array_keys( array_intersect( $types, [ self::TYPE_NUMBER, self::TYPE_MONTH, self::TYPE_YEAR ] ) );

		if ( $partPositions === [] ) {
			return null;
		}

		$dayMayStandForAMonth = !in_array( self::TYPE_MONTH, $types, true )
			&& count( array_keys( $types, self::TYPE_NUMBER, true ) ) === 2
			&& preg_match( '/[0-9][.\/-][0-9]/', $this->userValue ) !== 1;

		foreach ( $tokens as $position => $token ) {
			if ( !$token['unknown'] ) {
				continue;
			}

			$betweenParts = $position > min( $partPositions ) && $position < max( $partPositions );
			$nextToDay = self::isDay( $tokens[$position - 1] ?? null ) || self::isDay( $tokens[$position + 1] ?? null );

			if ( $betweenParts || ( $dayMayStandForAMonth && $nextToDay ) ) {
				return $token['value'];
			}
		}

		return null;
	}

	/**
	 * Leaves out the spaces and marks the words that the parser does not read as
	 * part of a date: words of no known kind, and time zones, which are read only
	 * after a time and never where a month would go, such as "Est" in "17 Est 1987"
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 *
	 * @return array<array{type: string, value: string, unknown: bool}>
	 */
	private static function markUnknownWords( array $tokens ): array {
		$marked = [];

		foreach ( $tokens as $token ) {
			if ( $token['type'] !== self::TYPE_SPACE ) {
				$marked[] = $token + [ 'unknown' => match ( $token['type'] ) {
					self::TYPE_OTHER => preg_match( '/^\p{L}/u', $token['value'] ) === 1,
					self::TYPE_MILITARY_TZ, self::TYPE_TIMEZONE => true,
					default => false,
				} ];
			}
		}

		return $marked;
	}

	/**
	 * @param array{type: string, value: string}|null $token
	 */
	private static function isDay( ?array $token ): bool {
		return $token !== null && $token['type'] === self::TYPE_NUMBER && (int)$token['value'] >= 1 && (int)$token['value'] <= 31;
	}

	/**
	 * Extract first-occurrence singleton tokens: era, calendar model, am/pm.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 *
	 * @return array{string|false, string|false, string|false}
	 */
	private function extractSingletons( array $tokens ): array {
		$era = false;
		$calendarmodel = false;
		$ampm = false;

		foreach ( $tokens as $token ) {
			if ( $era === false && $token['type'] === self::TYPE_ERA ) {
				$era = $token['value'];
			} elseif ( $calendarmodel === false && $token['type'] === self::TYPE_CALENDAR_MODEL ) {
				$calendarmodel = $token['value'];
			} elseif ( $ampm === false && $token['type'] === self::TYPE_AMPM ) {
				$ampm = $token['value'];
			}
		}

		return [ $era, $calendarmodel, $ampm ];
	}

	/**
	 * Find the first time token and parse it.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 * @param int|float|false $preTimezoneoffset
	 * @param string|false $preTimezone
	 *
	 * @return array{int|false, int|false, int|false, int|float|false, int|float|false, string|false, int|false}
	 */
	private function extractTime(
		array $tokens,
		int|float|false $preTimezoneoffset,
		string|false $preTimezone,
	): array {
		$hours = false;
		$minutes = false;
		$seconds = false;
		$timeoffset = false;
		$timeFoundAtIndex = false;

		foreach ( $tokens as $i => $token ) {
			if ( $token['type'] === self::TYPE_TIME ) {
				$timeResult = TimeStringParser::parseTimeString( $token['value'] );
				if ( $timeResult !== false ) {
					$hours = $timeResult['hours'];
					$minutes = $timeResult['minutes'];
					$seconds = $timeResult['seconds'];
					$timeoffset = $timeResult['timeoffset'];
					$timeFoundAtIndex = $i;
					break;
				}
			}
		}

		return [ $hours, $minutes, $seconds, $timeoffset, $preTimezoneoffset, $preTimezone, $timeFoundAtIndex ];
	}

	/**
	 * Resolve military timezone notation: a number followed by a military
	 * timezone letter. The number is reinterpreted as military time.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 * @param int|float|false $timezoneoffset
	 * @param string|false $timezone
	 *
	 * @return array{int|false, int|false, int|false, int|float|false, string|false, int|false, array}
	 */
	private function resolveMilitaryTimezone(
		array $tokens,
		int|float|false $timezoneoffset,
		string|false $timezone,
	): array {
		$hours = false;
		$minutes = false;
		$seconds = false;
		$timeFoundAtIndex = false;
		$prevNumberIndex = false;
		$prevNumberValue = '';

		foreach ( $tokens as $i => $token ) {
			if ( $token['type'] === self::TYPE_NUMBER ) {
				$prevNumberIndex = $i;
				$prevNumberValue = $token['value'];
			} elseif ( $token['type'] === self::TYPE_MILITARY_TZ && $prevNumberIndex !== false ) {
				$milResult = TimeStringParser::parseMilTimeString( $prevNumberValue );
				if ( $milResult !== false ) {
					$hours = $milResult['hours'];
					$minutes = $milResult['minutes'];
					$seconds = $milResult['seconds'];
					$timezoneoffset = Timezone::getOffsetByAbbreviation( $token['value'] ) / 3600;
					$timezone = Timezone::getIdByAbbreviation( $token['value'] );
					$timeFoundAtIndex = $i;
					// Mark the number token as consumed
					$tokens[$prevNumberIndex]['type'] = self::TYPE_SPACE;
					break;
				}
			} else {
				// Any non-number token (including spaces) resets the previous
				// number tracking, matching the original behavior where spaces
				// set $prevmatchwasnumber to false.
				$prevNumberIndex = false;
			}
		}

		return [ $hours, $minutes, $seconds, $timezoneoffset, $timezone, $timeFoundAtIndex, $tokens ];
	}

	/**
	 * Resolve timezone abbreviation appearing after the time position.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 * @param int $timeFoundAtIndex
	 * @param int|float|false $timezoneoffset
	 * @param string|false $timezone
	 *
	 * @return array{int|float|false, string|false}
	 */
	private function resolveTimezone(
		array $tokens,
		int $timeFoundAtIndex,
		int|float|false $timezoneoffset,
		string|false $timezone,
	): array {
		if ( $timezoneoffset === false ) {
			foreach ( $tokens as $i => $token ) {
				if ( $i > $timeFoundAtIndex && $token['type'] === self::TYPE_TIMEZONE ) {
					$timezoneoffset = Timezone::getOffsetByAbbreviation( $token['value'] ) / 3600;
					$timezone = Timezone::getIdByAbbreviation( $token['value'] );
					break;
				}
			}
		}

		return [ $timezoneoffset, $timezone ];
	}

	/**
	 * Build date components from a contiguous block of numbers, dashes,
	 * and month names. Collects any unrecognized tokens as unclear parts.
	 *
	 * @param array<array{type: string, value: string}> $tokens
	 *
	 * @return array{string[], string|false}
	 */
	private function buildDateComponents( array $tokens ): array {
		$datecomponents = [];
		$microseconds = false;
		$inDateBlock = false;
		$prevWasNumber = false;

		foreach ( $tokens as $token ) {
			$type = $token['type'];

			// An era may stand between the parts of a date, as in "5 November AD 2020"
			if ( $type === self::TYPE_SPACE || $type === self::TYPE_ERA ) {
				continue;
			}

			if ( $type === self::TYPE_NUMBER && ( $inDateBlock || $datecomponents === [] ) ) {
				$datecomponents[] = $token['value'];
				$inDateBlock = true;
				$prevWasNumber = true;
				continue;
			}

			// A number outside the date block (e.g. "100" from "12:00:00.100"
			// after dot→space normalization) is microseconds.
			if ( $type === self::TYPE_NUMBER ) {
				$microseconds = $token['value'];
				$inDateBlock = false;
				$prevWasNumber = false;
				continue;
			}

			if ( $type === self::TYPE_DASH ) {
				$datecomponents[] = $token['value'];
				$inDateBlock = true;
				$prevWasNumber = false;
				continue;
			}

			if ( ( $type === self::TYPE_MONTH || $type === self::TYPE_YEAR ) && ( $inDateBlock || $datecomponents === [] ) ) {
				$datecomponents[] = $token['value'];
				$inDateBlock = true;
				$prevWasNumber = false;
				continue;
			}

			if ( $type === self::TYPE_ORDINAL_SUFFIX && $prevWasNumber && $inDateBlock ) {
				$last = array_pop( $datecomponents );
				$datecomponents[] = 'd' . strval( $last );
				$prevWasNumber = false;
				continue;
			}

			if ( $type === self::TYPE_OTHER ) {
				$microseconds = $token['value'];
			}

			// All non-date tokens end the date block (except spaces handled above)
			$inDateBlock = false;
			$prevWasNumber = false;
		}

		return [ $datecomponents, $microseconds ];
	}

	/**
	 * Check if the string refers to a month name or abbreviation.
	 */
	private function parseMonthString( string $string, string &$monthname ): bool {
		$monthNumber = $this->findMonthNumber( $string );

		if ( $monthNumber === false ) {
			return false;
		}

		$monthname = Components::$monthsShort[$monthNumber - 1];
		return true;
	}

	/**
	 * The names MediaWiki and SMW give the months take precedence over ICU's
	 */
	private function findMonthNumber( string $word ): int|false {
		foreach ( $this->getMonthNames() as $monthNames ) {
			$number = $monthNames->findMonthNumber( $word );

			if ( $number !== false ) {
				return $number;
			}
		}

		foreach ( $this->getIcuMonthNames() as $monthNames ) {
			$number = $monthNames->findIcuMonthNumber( $word );

			if ( $number !== false ) {
				return $number;
			}
		}

		return false;
	}

}
