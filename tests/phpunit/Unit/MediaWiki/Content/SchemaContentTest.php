<?php

namespace SMW\Tests\Unit\MediaWiki\Content;

use MediaWiki\Content\JsonContent;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Content\SchemaContent;
use Symfony\Component\Yaml\Yaml;

/**
 * @covers \SMW\MediaWiki\Content\SchemaContent
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class SchemaContentTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceof(
			JsonContent::class,
			new SchemaContent( 'foo' )
		);
	}

	public function testToJson() {
		$text = json_encode( [ 'Foo' => 42 ] );

		$instance = new SchemaContent( $text );

		$this->assertEquals(
			$text,
			$instance->toJson()
		);
	}

	public function testBrokenJsonIsInvalidWithTheReason() {
		$instance = new SchemaContent( '{ "Foo": 42, }' );

		$this->assertFalse( $instance->isValid() );
		$this->assertSame( 'smw-schema-error-json', $instance->getErrorMsgKey() );
		$this->assertSame( wfMessage( 'json-error-syntax' )->text(), $instance->getErrorMsg() );
	}

	public function testJsonWithCommentsIsInvalid() {
		$this->assertFalse( ( new SchemaContent( '{ /* comment */ "Foo": 42 }' ) )->isValid() );
	}

	public function testToJsonKeepsEmptyObjectsApartFromEmptyArrays() {
		$text = '{"object":{},"array":[]}';

		$this->assertSame( $text, ( new SchemaContent( $text ) )->toJson() );
	}

	public function testIsYaml() {
		if ( !class_exists( Yaml::class ) ) {
			$this->markTestSkipped( 'Skipping because `Symfony\Component\Yaml\Yaml` is not available!' );
		}

		$text = json_encode( [ 'Foo' => 42 ] );

		$instance = new SchemaContent( $text );

		$this->assertFalse(
			$instance->isYaml()
		);
	}

	public function testPreSaveTransform() {
		$title = $this->createMock( Title::class );

		$user = $this->createMock( User::class );

		$parserOptions = $this->createMock( ParserOptions::class );

		$instance = new SchemaContent(
			json_encode( [ 'Foo' => 42 ] )
		);

		$this->assertInstanceof(
			SchemaContent::class,
			$instance->preSaveTransform( $title, $user, $parserOptions )
		);
	}
}
