<?php

namespace SMW\DataValues\Time;

use MediaWiki\Language\Language;

/**
 * The names ICU gives the eras of the Japanese and Republic of China calendars
 * in a language and the languages it falls back to, such as 平成 and 民國. ICU's
 * narrow names, such as H for Heisei, count only where they are joined to the
 * year, as in H31年: elsewhere the date parser reads single letters as military
 * time zones.
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class EraNames {

	private const CALENDARS = [ 'japanese', 'roc' ];

	/**
	 * ICU's patterns of abbreviated and full era names
	 */
	private const PATTERNS = [ 'G', 'GGGG' ];

	private const NARROW_PATTERN = 'GGGGG';

	/**
	 * @var array<string,Era>|null by lowercase name
	 */
	private ?array $eras = null;

	/**
	 * @var array<string,Era>|null by lowercase narrow name
	 */
	private ?array $narrowEras = null;

	/**
	 * @var string[]|null
	 */
	private ?array $locales = null;

	public function __construct(
		private readonly Language $language,
	) {
	}

	/**
	 * The era of the Japanese or Republic of China calendar that $name names
	 */
	public function findEra( string $name ): ?Era {
		$this->eras ??= $this->findEras( self::PATTERNS );

		return $this->eras[mb_strtolower( $name )] ?? null;
	}

	/**
	 * The era that $name names where it is joined to the year, as in H31年: there
	 * ICU's narrow names, such as H for Heisei, count as well
	 *
	 * @since 7.5.0
	 */
	public function findEraJoinedToYear( string $name ): ?Era {
		$this->narrowEras ??= $this->findEras( [ self::NARROW_PATTERN ] );

		return $this->findEra( $name ) ?? $this->narrowEras[mb_strtolower( $name )] ?? null;
	}

	/**
	 * @param string[] $patterns
	 *
	 * @return array<string,Era> the language's names first
	 */
	private function findEras( array $patterns ): array {
		$eras = [];

		foreach ( $this->getLocales() as $locale ) {
			foreach ( self::CALENDARS as $calendarName ) {
				foreach ( $patterns as $pattern ) {
					foreach ( IcuLocales::formatEras( $locale, $calendarName, $pattern ) as $index => $name ) {
						$eras[mb_strtolower( $name )] ??= new Era( $calendarName, $index );
					}
				}
			}
		}

		return $eras;
	}

	/**
	 * @return string[]
	 */
	private function getLocales(): array {
		$this->locales ??= IcuLocales::ofLanguage( $this->language );

		return $this->locales;
	}

}
