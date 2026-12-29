<?php

namespace SMW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use SMW\Exception\FileNotReadableException;
use SMW\SetupCheck;
use SMW\SetupFile;

/**
 * @covers \SMW\SetupCheck
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class SetupCheckTest extends TestCase {

	private $setupFile;

	protected function setUp(): void {
		parent::setUp();

		$this->setupFile = $this->getMockBuilder( SetupFile::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			SetupCheck::class,
			new SetupCheck( [] )
		);

		$this->assertInstanceOf(
			SetupCheck::class,
			SetupCheck::newFromDefaults()
		);
	}

	public function testHasError() {
		$this->setupFile->expects( $this->any() )
			->method( 'inMaintenanceMode' )
			->willReturn( true );

		$instance = new SetupCheck( [], $this->setupFile );

		$this->assertIsBool(

			$instance->hasError()
		);
	}

	public function testIsCli() {
		$instance = new SetupCheck( [], $this->setupFile );

		$this->assertIsBool(

			$instance->isCli()
		);
	}

	public function testReadFromFile_ThrowsException() {
		$instance = new SetupCheck( [], $this->setupFile );

		$this->expectException( FileNotReadableException::class );
		$instance->readFromFile( 'File' );
	}

	public function testReadFromFile_InvalidJSON_ThrowsException() {
		$instance = new SetupCheck( [], $this->setupFile );

		$this->expectException( RuntimeException::class );
		$instance->readFromFile( SMW_PHPUNIT_DIR . '/Fixtures/invalid.json' );
	}

	public function testIsError() {
		$instance = SetupCheck::newFromDefaults(
			$this->setupFile
		);

		$instance->setErrorType(
			SetupCheck::ERROR_SCHEMA_INVALID_KEY
		);

		$this->assertTrue(
			$instance->isError( SetupCheck::ERROR_SCHEMA_INVALID_KEY )
		);
	}

	public function testUnknownErrorType_ThrowsException() {
		$instance = SetupCheck::newFromDefaults(
			$this->setupFile
		);

		$instance->setErrorType( 'foo' );

		$this->expectException( RuntimeException::class );
		$instance->getError();
	}

	/**
	 * @dataProvider errorTypeProvider
	 */
	public function testGetError_CliOutput( $errorType ) {
		$this->setupFile->expects( $this->any() )
			->method( 'getMaintenanceMode' )
			->willReturn( [ 'Foo' => 'bar' ] );

		$instance = new SetupCheck(
			[
				'wgScriptPath' => 'foo'
			],
			$this->setupFile
		);

		$instance->setErrorMessage( 'foo_bar' );
		$instance->setTraceString( 'trace_string' );

		$instance->setErrorType(
			$errorType
		);

		$this->assertIsString(

			$instance->getError( true )
		);
	}

	/**
	 * @dataProvider errorTypeProvider
	 */
	public function testGetError_NoCliHTMLOutput( $errorType ) {
		$this->setupFile->expects( $this->any() )
			->method( 'getMaintenanceMode' )
			->willReturn( [ 'Foo' => 'bar' ] );

		$instance = new SetupCheck(
			[
				'wgScriptPath' => 'foo'
			],
			$this->setupFile
		);

		$instance->setErrorMessage( 'foo_bar' );
		$instance->setTraceString( 'trace_string' );

		$instance->disableHeader();

		$instance->setErrorType(
			$errorType
		);

		$this->assertStringContainsString(
			'<!DOCTYPE html>',
			$instance->getError( false )
		);
	}

	public function errorTypeProvider() {
		$reflectionClass = new ReflectionClass(
			SetupCheck::class
		);

		foreach ( $reflectionClass->getConstants() as $constant ) {
			// Only the error-type string constants are valid setErrorType() input.
			if ( is_string( $constant ) ) {
				yield [ $constant ];
			}
		}
	}

}
