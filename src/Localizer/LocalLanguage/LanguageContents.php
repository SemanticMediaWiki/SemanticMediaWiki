<?php

namespace SMW\Localizer\LocalLanguage;

use RuntimeException;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class LanguageContents {

	/**
	 * Sections whose entries fall back one by one, like MediaWiki's messages. Other
	 * sections come whole from the first language in the fallback chain that has them.
	 */
	private const MERGED_SECTIONS = [
		'property.labels',
		'property.aliases',
		'datatype.labels',
		'datatype.aliases',
	];

	private array $contents = [];

	/**
	 * @since 2.5
	 */
	public function __construct(
		private readonly JsonContentsFileReader $jsonContentsFileReader,
		private readonly FallbackFinder $fallbackFinder,
	) {
	}

	/**
	 * @since 2.5
	 */
	public function getCanonicalFallbackLanguageCode(): string {
		return $this->fallbackFinder->getCanonicalFallbackLanguageCode();
	}

	/**
	 * The first language in the fallback chain whose language file has the section
	 *
	 * @since 7.6.0
	 */
	public function findLanguageWithSection( string $id, string $languageCode ): string {
		foreach ( $this->fallbackFinder->getFallbackChain( $languageCode ) as $code ) {
			if ( $this->findSection( $this->readContents( $code ), explode( '.', $id ) ) !== null ) {
				return $code;
			}
		}

		return $this->getCanonicalFallbackLanguageCode();
	}

	/**
	 * @since 2.5
	 *
	 * @throws RuntimeException when no language in the fallback chain has the section
	 */
	public function get( string $id, string $languageCode ): array {
		$sections = $this->findSections( explode( '.', $id ), $languageCode );

		if ( $sections === null ) {
			throw new RuntimeException( "Unknown or invalid `{$id}` id for `{$languageCode}`" );
		}

		if ( !in_array( $id, self::MERGED_SECTIONS, true ) ) {
			return $sections[0] ?? [];
		}

		$merged = [];

		foreach ( $sections as $section ) {
			$merged += $section;
		}

		return $merged;
	}

	/**
	 * @return array[]|null The non-empty section of each language in the fallback chain, in chain
	 *  order, or null when no language has the section
	 */
	private function findSections( array $keys, string $languageCode ): ?array {
		$sections = null;

		foreach ( $this->fallbackFinder->getFallbackChain( $languageCode ) as $code ) {
			$section = $this->findSection( $this->readContents( $code ), $keys );

			if ( $section === null ) {
				continue;
			}

			$sections ??= [];

			if ( $section !== [] ) {
				$sections[] = $section;
			}
		}

		return $sections;
	}

	private function findSection( array $contents, array $keys ): ?array {
		foreach ( $keys as $key ) {
			if ( !isset( $contents[$key] ) ) {
				return null;
			}

			$contents = $contents[$key];
		}

		return $contents;
	}

	private function readContents( string $languageCode ): array {
		if ( !isset( $this->contents[$languageCode] ) ) {
			$this->contents[$languageCode] = $this->jsonContentsFileReader->canReadByLanguageCode( $languageCode )
				? $this->jsonContentsFileReader->readByLanguageCode( $languageCode )
				: [];
		}

		return $this->contents[$languageCode];
	}

}
