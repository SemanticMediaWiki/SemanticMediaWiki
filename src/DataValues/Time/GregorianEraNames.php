<?php

namespace SMW\DataValues\Time;

use IntlDatePatternGenerator;
use MediaWiki\Language\Language;
use ResourceBundle;

/**
 * The names ICU gives BC and AD, the eras of the Gregorian calendar, in a
 * language and the languages it falls back to, such as v. Chr. and 紀元前
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class GregorianEraNames {

	/**
	 * ICU's patterns of abbreviated and full era names
	 */
	private const PATTERNS = [ 'G', 'GGGG' ];

	/**
	 * @var array<string,array{name: string, beforeChrist: bool}>|null by normalized name
	 */
	private ?array $names = null;

	/**
	 * @var string[]|null
	 */
	private ?array $locales = null;

	private ?EraCaption $eraCaption = null;

	public function __construct(
		private readonly Language $language,
	) {
	}

	/**
	 * The names of BC and AD that the parser does not read by itself, such as
	 * "v. Chr." or 紀元前
	 *
	 * @return string[]
	 */
	public function getNames(): array {
		return array_column( $this->getNamesByKey(), 'name' );
	}

	/**
	 * Whether $name, one of getNames() in any letter case and spacing, is BC
	 * (true) or AD (false), or null for any other text
	 */
	public function findBeforeChrist( string $name ): ?bool {
		return $this->getNamesByKey()[self::normalize( $name )]['beforeChrist'] ?? null;
	}

	/**
	 * @return array<string,array{name: string, beforeChrist: bool}>
	 */
	private function getNamesByKey(): array {
		$this->names ??= $this->findNames();

		return $this->names;
	}

	/**
	 * Names that the parser reads as one token of its own, such as AD or M for a
	 * military time zone, and names of both BC and AD are left out
	 *
	 * @return array<string,array{name: string, beforeChrist: bool}>
	 */
	private function findNames(): array {
		$names = [];
		$leftOut = [];

		foreach ( $this->getLocales() as $locale ) {
			foreach ( self::PATTERNS as $pattern ) {
				foreach ( IcuLocales::formatEras( $locale, 'gregorian', $pattern ) as $index => $name ) {
					$name = DateTokenizer::clean( $name );
					$key = self::normalize( $name );

					if ( isset( $names[$key] ) && $names[$key]['beforeChrist'] !== ( $index === 0 ) ) {
						$leftOut[$key] = true;
					}

					$names[$key] ??= [ 'name' => $name, 'beforeChrist' => $index === 0 ];

					if ( count( DateTokenizer::tokenizeWithoutSpaces( $name ) ) === 1 && DateTokenizer::findMonthWord( $name ) === null ) {
						$leftOut[$key] = true;
					}
				}
			}
		}

		return array_diff_key( $names, $leftOut );
	}

	private static function normalize( string $name ): string {
		return mb_strtolower( preg_replace( '/\s+/u', '', DateTokenizer::clean( $name ) ) );
	}

	/**
	 * How captions write BC and AD in this language: ICU's abbreviations, or its
	 * full names where the parser would not read the abbreviations back, from the
	 * first language of the fallback chain that ICU has its own names for, else BC
	 * and AD
	 */
	public function getEraCaption(): EraCaption {
		$this->eraCaption ??= $this->findEraCaption();

		return $this->eraCaption;
	}

	private function findEraCaption(): EraCaption {
		$rootNames = self::findRootNames();

		foreach ( array_unique( [ ...$this->getLocales(), 'en' ] ) as $locale ) {
			foreach ( self::PATTERNS as $pattern ) {
				$names = IcuLocales::formatEras( $locale, 'gregorian', $pattern );

				if ( $names !== $rootNames && count( $names ) === 2 && $this->readsAs( $names[0] ) === true && $this->readsAs( $names[1] ) === false ) {
					return new EraCaption( $names[0], $names[1], ...self::findPlacement( $locale ) );
				}
			}
		}

		return new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );
	}

	/**
	 * The names of BC and AD in ICU's root locale, BCE and CE, which ICU gives the
	 * languages it has no era names for
	 *
	 * @return string[]
	 */
	private static function findRootNames(): array {
		// @phan-suppress-next-line PhanTypeMismatchArgumentInternalProbablyReal null opens ICU's own data, as PHP documents
		$names = ResourceBundle::create( 'root', null )?->get( 'calendar' )?->get( 'gregorian' )?->get( 'eras' )?->get( 'abbreviated' );

		return $names instanceof ResourceBundle ? iterator_to_array( $names ) : [];
	}

	/**
	 * Whether the parser reads $name as BC (true) or as AD (false)
	 */
	private function readsAs( string $name ): ?bool {
		$era = DateTokenizer::findEra( $name );

		if ( $era !== null ) {
			return $era === '-';
		}

		return $this->findBeforeChrist( $name );
	}

	/**
	 * Where ICU puts the era in a year of $locale, as in "y G" or "Gy年"
	 *
	 * @return array{beforeYear: bool, space: string}
	 */
	private static function findPlacement( string $locale ): array {
		// @phan-suppress-next-line PhanParamTooManyInternal Phan's signature map lists no parameters for this class
		$pattern = IntlDatePatternGenerator::create( $locale )?->getBestPattern( 'Gy' ) ?: '';
		$pattern = preg_replace( "/'[^']*'/", '', $pattern );

		$era = strpos( $pattern, 'G' );
		$year = strpos( $pattern, 'y' );

		return [
			'beforeYear' => $era !== false && $year !== false && $era < $year,
			'space' => preg_match( '/Gy|yG/', $pattern ) === 1 ? '' : ' ',
		];
	}

	/**
	 * @return string[]
	 */
	private function getLocales(): array {
		$this->locales ??= IcuLocales::ofLanguage( $this->language );

		return $this->locales;
	}

}
