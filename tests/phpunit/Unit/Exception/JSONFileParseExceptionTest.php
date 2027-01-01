<?php

namespace SMW\Tests\Unit\Exception;

use PHPUnit\Framework\TestCase;
use SMW\Exception\JSONFileParseException;

/**
 * @covers \SMW\Exception\JSONFileParseException
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class JSONFileParseExceptionTest extends TestCase {

	/**
	 * @dataProvider unusableJsonProvider
	 */
	public function testMessageNamesTheFileAndTheReason( string $json, string $expected ): void {
		json_decode( $json );

		$this->assertSame( $expected, ( new JSONFileParseException( 'foo.json' ) )->getMessage() );
	}

	public static function unusableJsonProvider(): iterable {
		yield 'trailing comma' => [ '{ "test": 123, }', 'JSON error in file foo.json: Syntax error' ];
		yield 'valid JSON without content' => [
			'null',
			'JSON error in file foo.json: Expected an object or array'
		];
	}

}
