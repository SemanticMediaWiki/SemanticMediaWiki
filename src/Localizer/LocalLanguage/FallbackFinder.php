<?php

namespace SMW\Localizer\LocalLanguage;

use MediaWiki\Languages\LanguageFallback;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class FallbackFinder {

	private string $canonicalFallbackLanguageCode = 'en';

	/**
	 * @since 7.4.2
	 */
	public function __construct( private readonly LanguageFallback $languageFallback ) {
	}

	/**
	 * @since 2.5
	 */
	public function getCanonicalFallbackLanguageCode(): string {
		return $this->canonicalFallbackLanguageCode;
	}

	/**
	 * @since 7.4.2
	 *
	 * @return string[] The language itself, then MediaWiki's fallbacks for it, ending with the canonical
	 *  fallback language
	 */
	public function getFallbackChain( string $languageCode ): array {
		return array_values( array_unique( [
			$languageCode,
			...$this->languageFallback->getAll( $languageCode ),
			$this->canonicalFallbackLanguageCode
		] ) );
	}

}
