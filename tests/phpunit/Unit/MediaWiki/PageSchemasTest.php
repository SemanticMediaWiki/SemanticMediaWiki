<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Request\FauxRequest;
use PHPUnit\Framework\TestCase;
use PSExtensionHandler;
use SMW\MediaWiki\PageSchemas;

/**
 * @covers \SMW\MediaWiki\PageSchemas
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class PageSchemasTest extends TestCase {

	private $originalRequest;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		if ( !class_exists( PSExtensionHandler::class ) ) {
			$standIn = new class() {
			};
			class_alias( get_class( $standIn ), PSExtensionHandler::class );
		}
	}

	protected function setUp(): void {
		parent::setUp();
		$this->originalRequest = $GLOBALS['wgRequest'] ?? null;
	}

	protected function tearDown(): void {
		$GLOBALS['wgRequest'] = $this->originalRequest;
		parent::tearDown();
	}

	public function testConnectingPropertyNameKeepsSpecialCharacters(): void {
		$GLOBALS['wgRequest'] = new FauxRequest( [ 'smw_connecting_property_1' => 'R&D "team" <a>' ] );

		$xml = simplexml_load_string( PageSchemas::createTemplateXMLFromForm()[1] );

		$this->assertSame( 'R&D "team" <a>', (string)$xml['name'] );
	}

	public function testFieldPropertyKeepsSpecialCharacters(): void {
		$GLOBALS['wgRequest'] = new FauxRequest( [
			'smw_property_name_1' => 'R&D "team"',
			'smw_property_type_1' => 'Text & <more>',
			'smw_linked_form_1' => 'Q&A',
			'smw_values_1' => 'Fish & chips, 1 < 2, a\, b',
		] );

		$xml = simplexml_load_string( PageSchemas::createFieldXMLFromForm()[1] );

		$this->assertSame( 'R&D "team"', (string)$xml['name'] );
		$this->assertSame( 'Text & <more>', (string)$xml->Type );
		$this->assertSame( 'Q&A', (string)$xml->LinkedForm );
		$this->assertSame(
			[ 'Fish & chips', '1 < 2', 'a, b' ],
			array_map( 'strval', iterator_to_array( $xml->AllowedValue, false ) )
		);
	}

}
