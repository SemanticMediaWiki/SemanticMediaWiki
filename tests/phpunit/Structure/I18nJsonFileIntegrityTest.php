<?php

namespace SMW\Tests\Structure;

use PHPUnit\Framework\TestCase;
use SMW\Tests\Utils\UtilityFactory;

/**
 * @group semantic-mediawiki
 * @group system-test
 *
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class I18nJsonFileIntegrityTest extends TestCase {

	private const LANGUAGE_FILE_KEYS = [
		'datatype'  => [ 'labels', 'aliases' ],
		'property'  => [ 'labels', 'aliases' ],
		'date'      => [ 'format', 'months' ]
	];

	public function testPrettifyCanonicalMediaWikiI18NJson() {
		$i18nDir = !is_array( $GLOBALS['wgMessagesDirs']['SemanticMediaWiki'] )
				 ? $GLOBALS['wgMessagesDirs']['SemanticMediaWiki']
				 : $GLOBALS['wgMessagesDirs']['SemanticMediaWiki'][0];
		$target = $i18nDir . '/en.json';
		$contents = file_get_contents( $target );

		$json = json_encode(
			json_decode( $contents, true ),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);

		// Change the four-space indent to a tab indent
		$json = str_replace( "\n    ", "\n\t", $json ) . "\n";

		while ( strpos( $json, "\t    " ) !== false ) {
			$json = str_replace( "\t    ", "\t\t", $json );
		}

		if ( $contents !== $json ) {
			$isPretty = (bool)file_put_contents( $target, $json );
		} else {
			$isPretty = true;
		}

		$this->assertTrue(
			$isPretty
		);
	}

	/**
	 * @dataProvider mediawikiI18nFileProvider
	 */
	public function testMediaWikiI18NJsonDecodeEncode( $file ) {
		$jsonFileReader = UtilityFactory::getInstance()->newJsonFileReader( $file );

		$this->assertIsInt(

			$jsonFileReader->getModificationTime()
		);

		$this->assertIsArray(

			$jsonFileReader->read()
		);
	}

	/**
	 * @dataProvider semanticMediaWikiI18nFileProvider
	 */
	public function testSemanticMediaWikiI18NJsonDecodeEncode( $file ) {
		$jsonFileReader = UtilityFactory::getInstance()->newJsonFileReader( $file );

		$this->assertIsInt(

			$jsonFileReader->getModificationTime()
		);

		$contents = $jsonFileReader->read();

		$this->assertIsArray(

			$contents
		);

		$this->assertSame(
			[],
			$this->findUnknownKeys( $contents ),
			"Failed on $file with unknown keys"
		);
	}

	/**
	 * @dataProvider semanticMediaWikiI18nFileProvider
	 */
	public function testMonthsHaveAListForEachMonth( $file ) {
		$contents = UtilityFactory::getInstance()->newJsonFileReader( $file )->read();

		$this->assertContains( count( $contents['date']['months'] ?? [] ), [ 0, 12 ] );
	}

	public function testEnglishLanguageFileDeclaresEveryKey() {
		$jsonFileReader = UtilityFactory::getInstance()->newJsonFileReader(
			$this->getLanguageFileDir() . '/en.json'
		);

		$this->assertSame(
			[],
			$this->findMissingKeys( $jsonFileReader->read() )
		);
	}

	private function findUnknownKeys( array $contents ): array {
		$unknownKeys = [];

		foreach ( $contents as $key => $section ) {
			if ( str_starts_with( $key, '@' ) ) {
				continue;
			}

			if ( !isset( self::LANGUAGE_FILE_KEYS[$key] ) ) {
				$unknownKeys[] = $key;
				continue;
			}

			foreach ( array_diff( array_keys( $section ), self::LANGUAGE_FILE_KEYS[$key] ) as $field ) {
				$unknownKeys[] = "$key.$field";
			}
		}

		return $unknownKeys;
	}

	private function findMissingKeys( array $contents ): array {
		$missingKeys = [];

		foreach ( self::LANGUAGE_FILE_KEYS as $key => $fields ) {
			foreach ( $fields as $field ) {
				if ( !isset( $contents[$key][$field] ) ) {
					$missingKeys[] = "$key.$field";
				}
			}
		}

		return $missingKeys;
	}

	public function mediawikiI18nFileProvider() {
		$i18nDir = !is_array( $GLOBALS['wgMessagesDirs']['SemanticMediaWiki'] )
				 ? $GLOBALS['wgMessagesDirs']['SemanticMediaWiki']
				 : $GLOBALS['wgMessagesDirs']['SemanticMediaWiki'][0];

		return $this->findFilesIn( $i18nDir );
	}

	public function semanticMediaWikiI18nFileProvider() {
		return $this->findFilesIn( $this->getLanguageFileDir() );
	}

	private function getLanguageFileDir(): string {
		return !is_array( $GLOBALS['smwgExtraneousLanguageFileDir'] )
			? $GLOBALS['smwgExtraneousLanguageFileDir']
			: $GLOBALS['smwgExtraneousLanguageFileDir'][0];
	}

	private function findFilesIn( $location ) {
		$provider = [];

		$bulkFileProvider = UtilityFactory::getInstance()->newBulkFileProvider( $location );
		$bulkFileProvider->searchByFileExtension( 'json' );

		foreach ( $bulkFileProvider->getFiles() as $file ) {
			$provider[] = [ $file ];
		}

		return $provider;
	}

}
