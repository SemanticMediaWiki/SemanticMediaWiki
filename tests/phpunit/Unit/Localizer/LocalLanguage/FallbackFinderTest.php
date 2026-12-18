<?php

namespace SMW\Tests\Unit\Localizer\LocalLanguage;

use MediaWiki\Languages\LanguageFallback;
use PHPUnit\Framework\TestCase;
use SMW\Localizer\LocalLanguage\FallbackFinder;

/**
 * @covers \SMW\Localizer\LocalLanguage\FallbackFinder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class FallbackFinderTest extends TestCase {

	public function testFallbackChainFollowsMediaWikiFallbacks() {
		$fallbackFinder = $this->newFallbackFinder( [ 'zh-hant' => [ 'zh-tw', 'zh-hk', 'zh', 'zh-hans', 'en' ] ] );

		$this->assertSame(
			[ 'zh-hant', 'zh-tw', 'zh-hk', 'zh', 'zh-hans', 'en' ],
			$fallbackFinder->getFallbackChain( 'zh-hant' )
		);
	}

	public function testFallbackChainEndsWithEnglishWhenMediaWikiHasNoFallbacks() {
		$fallbackFinder = $this->newFallbackFinder( [] );

		$this->assertSame(
			[ 'not a language', 'en' ],
			$fallbackFinder->getFallbackChain( 'not a language' )
		);
	}

	public function testFallbackChainOfEnglishIsEnglish() {
		$fallbackFinder = $this->newFallbackFinder( [] );

		$this->assertSame(
			[ 'en' ],
			$fallbackFinder->getFallbackChain( 'en' )
		);
	}

	private function newFallbackFinder( array $fallbacksByLanguage ): FallbackFinder {
		$languageFallback = $this->createStub( LanguageFallback::class );

		$languageFallback->method( 'getAll' )->willReturnCallback(
			static fn ( string $languageCode ) => $fallbacksByLanguage[$languageCode] ?? []
		);

		return new FallbackFinder( $languageFallback );
	}

}
