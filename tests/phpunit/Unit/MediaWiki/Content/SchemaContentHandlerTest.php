<?php

namespace SMW\Tests\Unit\MediaWiki\Content;

use MediaWiki\Content\JsonContentHandler;
use MediaWiki\Content\Transform\PreSaveTransformParamsValue;
use MediaWiki\Content\ValidationParams;
use MediaWiki\Page\PageIdentity;
use MediaWiki\Page\PageIdentityValue;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWiki\User\UserIdentityValue;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Content\SchemaContent;
use SMW\MediaWiki\Content\SchemaContentHandler;
use SMW\Schema\SchemaDefinition;
use SMW\Schema\SchemaFactory;
use SMW\Schema\SchemaValidator;
use SMW\Store;
use WikiPage;

/**
 * @covers \SMW\MediaWiki\Content\SchemaContentHandler
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class SchemaContentHandlerTest extends TestCase {

	private Store $store;

	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock( Store::class );
	}

	public function testCanConstruct() {
		$this->assertInstanceof(
			JsonContentHandler::class,
			new SchemaContentHandler( CONTENT_MODEL_SMW_SCHEMA, $this->store )
		);
	}

	public function testValidateSave() {
		$schema = $this->createMock( SchemaDefinition::class );

		$schemaValidator = $this->createMock( SchemaValidator::class );

		$schemaValidator->expects( $this->once() )
			->method( 'validate' )
			->willReturn( [] );

		$schemaFactory = $this->createMock( SchemaFactory::class );

		$schemaFactory->expects( $this->any() )
			->method( 'newSchema' )
			->willReturn( $schema );

		$schemaFactory->expects( $this->any() )
			->method( 'newSchemaValidator' )
			->willReturn( $schemaValidator );

		$title = $this->createMock( Title::class );

		$title->expects( $this->any() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$page = $this->createMock( WikiPage::class );

		$page->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $title );

		$user = $this->createMock( User::class );

		$parserOptions = $this->createMock( ParserOptions::class );

		$schemaContent = new SchemaContent(
			json_encode( [ 'Foo' => 42 ] )
		);

		$schemaContent->setServices( $schemaFactory );

		$instance = new SchemaContentHandler( CONTENT_MODEL_SMW_SCHEMA, $this->store );
		$page = new PageIdentityValue( 0, 1, 'Foo', PageIdentity::LOCAL );
		$validationParams = new ValidationParams( $page, 0 );

		$this->assertInstanceof(
			Status::class,
			$instance->validateSave( $schemaContent, $validationParams )
		);
	}

	public function testPreSaveTransformFormatsJsonForAnyPageAndUserIdentity() {
		$handler = new SchemaContentHandler( CONTENT_MODEL_SMW_SCHEMA, $this->store );

		$content = $handler->preSaveTransform(
			new SchemaContent( '{"Foo":42}' ),
			new PreSaveTransformParamsValue(
				new PageIdentityValue( 0, 1, 'Foo', PageIdentity::LOCAL ),
				new UserIdentityValue( 1, 'Bar' ),
				$this->createMock( ParserOptions::class )
			)
		);

		$this->assertSame( "{\n    \"Foo\": 42\n}", $content->getText() );
	}

	public function testValidateSave_InvalidJSON() {
		$schema = $this->createMock( SchemaDefinition::class );

		$schemaValidator = $this->createMock( SchemaValidator::class );

		$schemaValidator->expects( $this->once() )
			->method( 'validate' )
			->willReturn( [] );

		$schemaFactory = $this->createMock( SchemaFactory::class );

		$schemaFactory->expects( $this->any() )
			->method( 'newSchema' )
			->willReturn( $schema );

		$schemaFactory->expects( $this->any() )
			->method( 'newSchemaValidator' )
			->willReturn( $schemaValidator );

		$title = $this->createMock( Title::class );

		$title->expects( $this->any() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$page = $this->createMock( WikiPage::class );

		$page->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $title );

		$user = $this->createMock( User::class );

		$parserOptions = $this->createMock( ParserOptions::class );

		$schemaContent = new SchemaContent(
			'Foo'
		);

		$schemaContent->setServices( $schemaFactory );

		$instance = new SchemaContentHandler( CONTENT_MODEL_SMW_SCHEMA, $this->store );
		$page = new PageIdentityValue( 0, 1, 'Foo', PageIdentity::LOCAL );
		$validationParams = new ValidationParams( $page, 0 );

		$status = $instance->validateSave( $schemaContent, $validationParams );
		$this->assertTrue( $status->isOK() );
	}

	public function testSerializationOfClassInstance() {
		if ( version_compare( MW_VERSION, '1.45', '>=' ) ) {
			$this->markTestSkipped( 'ContentHandler is not serializable in MW 1.45+' );
		}

		$title = $this->createMock( Title::class );

		$title->expects( $this->any() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$page = $this->createMock( WikiPage::class );

		$page->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $title );

		$user = $this->createMock( User::class );

		$parserOptions = $this->createMock( ParserOptions::class );

		$schemaContent = new SchemaContent(
			json_encode( [ 'Foo' => 42 ] )
		);

		// Use an actual factory instance to ensure a "real" DB instance is
		// invoked and would force a "RuntimeException: Database serialization
		// may cause problems, since the connection is not restored on wakeup."
		$schemaContent->setServices( new SchemaFactory() );

		$instance = new SchemaContentHandler( CONTENT_MODEL_SMW_SCHEMA, $this->store );
		$page = new PageIdentityValue( 0, 1, 'Foo', PageIdentity::LOCAL );
		$validationParams = new ValidationParams( $page, 0 );

		$instance->validateSave( $schemaContent, $validationParams );

		$this->assertIsString( serialize( $instance ) );
	}
}
