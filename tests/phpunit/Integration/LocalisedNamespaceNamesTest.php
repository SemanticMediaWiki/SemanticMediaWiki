<?php

namespace SMW\Tests\Integration;

use MediaWiki\Language\Language;
use MediaWiki\MediaWikiServices;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs MediaWiki's localisation cache, which reads SMW's namespace names file.
 *
 * @group semantic-mediawiki-integration
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class LocalisedNamespaceNamesTest extends SMWIntegrationTestCase {

	public function testGermanWikiShowsGermanPropertyNamespaceName(): void {
		$this->assertSame( 'Attribut', $this->getLanguage( 'de' )->getNsText( SMW_NS_PROPERTY ) );
	}

	/**
	 * @dataProvider formerSimplifiedNameProvider
	 */
	public function testTraditionalChineseWikiStillRecognisesFormerSimplifiedName( string $name, int $namespace ): void {
		$this->assertSame( $namespace, $this->getLanguage( 'zh-hant' )->getNsIndex( $name ) );
	}

	public static function formerSimplifiedNameProvider(): iterable {
		yield 'Property' => [ '属性', SMW_NS_PROPERTY ];
		yield 'Property talk' => [ '属性讨论', SMW_NS_PROPERTY_TALK ];
		yield 'Concept talk' => [ '概念讨论', SMW_NS_CONCEPT_TALK ];
		yield 'Schema' => [ 'SMW/模式', SMW_NS_SCHEMA ];
		yield 'Schema talk' => [ 'SMW/模式讨论', SMW_NS_SCHEMA_TALK ];
	}

	private function getLanguage( string $code ): Language {
		return MediaWikiServices::getInstance()->getLanguageFactory()->getLanguage( $code );
	}
}
