<?php

namespace SMW\DataValues\Time;

/**
 * The names and words that the date parser reads on a page: those of the page
 * language, which take precedence, and those of the wiki language, in which
 * captions write dates
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class DateVocabulary {

	private ?PhrasePattern $eraNamePattern = null;

	/**
	 * @param MonthNames[] $monthNames of the page language, then of the wiki language
	 * @param GregorianEraNames[] $gregorianEraNames of the page language, then of the wiki language
	 * @param EraNames $eraNames of the page language
	 * @param DateWords[] $dateWords of the page language, then of the wiki language
	 */
	public function __construct(
		private readonly array $monthNames,
		private readonly array $gregorianEraNames,
		private readonly EraNames $eraNames,
		private readonly array $dateWords,
	) {
	}

	/**
	 * Replaces each name of BC and AD that the parser does not read by itself,
	 * such as "v. Chr." or 紀元前, with what $replacement returns for it. Where
	 * names overlap, the longest wins, also across languages: Belarusian "да н.э."
	 * (BC) holds Russian "н.э." (AD). Where a name is BC in one language and AD in
	 * the other, the page language's applies.
	 *
	 * @param string $text
	 * @param callable(bool): string $replacement given whether the name is BC
	 */
	public function replaceEraNames( string $text, callable $replacement ): string {
		$this->eraNamePattern ??= new PhrasePattern(
			array_merge( ...array_map( static fn ( GregorianEraNames $names ): array => $names->getNames(), $this->gregorianEraNames ) ),
			spacesMayBeLeftOut: true,
			mayBeJoinedToNumbers: true
		);

		return $this->eraNamePattern->replace( $text, function ( string $match ) use ( $replacement ): ?string {
			foreach ( $this->gregorianEraNames as $names ) {
				$beforeChrist = $names->findBeforeChrist( $match );

				if ( $beforeChrist !== null ) {
					return $replacement( $beforeChrist );
				}
			}

			return null;
		} );
	}

	/**
	 * Replaces each month name of several words, such as "de gener", with what
	 * $replacement returns for its month number: MediaWiki's names in each
	 * language, then ICU's. These are read in every date: a weekday or another
	 * word is no name of several words.
	 *
	 * @param string $text
	 * @param callable(int): string $replacement
	 */
	public function replaceMonthPhrases( string $text, callable $replacement ): string {
		foreach ( $this->monthNames as $monthNames ) {
			$text = $monthNames->replacePhrases( $text, $replacement );
		}

		foreach ( $this->monthNames as $monthNames ) {
			$text = $monthNames->replaceIcuPhrases( $text, $replacement );
		}

		return $text;
	}

	/**
	 * The month that $word names in the page language: in SMW's language file,
	 * in English or in MediaWiki's names
	 */
	public function findPageLanguageMonthNumber( string $word ): int|false {
		return $this->monthNames[0]->findMonthNumber( $word );
	}

	/**
	 * The month that $word names in the page language, else in the wiki language,
	 * else in ICU's names of either
	 */
	public function findMonthNumber( string $word ): int|false {
		foreach ( $this->monthNames as $monthNames ) {
			$number = $monthNames->findMonthNumber( $word );

			if ( $number !== false ) {
				return $number;
			}
		}

		foreach ( $this->monthNames as $monthNames ) {
			$number = $monthNames->findIcuMonthNumber( $word );

			if ( $number !== false ) {
				return $number;
			}
		}

		return false;
	}

	/**
	 * Whether either language writes $word in dates without it being a part of
	 * the date, such as "de" in "5 de noviembre de 2020"
	 */
	public function isFiller( string $word ): bool {
		return $this->isDateWord( static fn ( DateWords $dateWords ): bool => $dateWords->isFiller( $word ) );
	}

	/**
	 * Whether $word ends an ordinal day in either language, such as "er" in "1er"
	 */
	public function isOrdinalEnding( string $word ): bool {
		return $this->isDateWord( static fn ( DateWords $dateWords ): bool => $dateWords->isOrdinalEnding( $word ) );
	}

	/**
	 * Whether either language writes $word with a time, such as "at" in
	 * "November 5, 2020 at 2:30 PM"
	 */
	public function isTimeWord( string $word ): bool {
		return $this->isDateWord( static fn ( DateWords $dateWords ): bool => $dateWords->isTimeWord( $word ) );
	}

	/**
	 * @param callable(DateWords): bool $isOfKind
	 */
	private function isDateWord( callable $isOfKind ): bool {
		foreach ( $this->dateWords as $dateWords ) {
			if ( $isOfKind( $dateWords ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The era of the Japanese or Republic of China calendar that $name names in
	 * the page language, by ICU's narrow name too where it is joined to the year
	 */
	public function findEra( string $name, bool $joinedToYear ): ?Era {
		return $joinedToYear ? $this->eraNames->findEraJoinedToYear( $name ) : $this->eraNames->findEra( $name );
	}

}
