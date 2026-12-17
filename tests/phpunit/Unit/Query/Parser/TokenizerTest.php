<?php

namespace SMW\Tests\Unit\Query\Parser;

use PHPUnit\Framework\TestCase;
use SMW\Query\Parser\Tokenizer;

/**
 * @covers \SMW\Query\Parser\Tokenizer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class TokenizerTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			Tokenizer::class,
			new Tokenizer()
		);
	}

	/**
	 * @dataProvider tokenProvider
	 */
	public function testGetToken( $currentString, $stoppattern, $expectedRes, $expectedCurrent ) {
		$instance = new Tokenizer();
		$instance->setDefaultPattern( [] );

		$offset = 0;
		$res = $instance->getToken( $currentString, $offset, $stoppattern );

		$this->assertEquals(
			$expectedRes,
			$res
		);

		$this->assertEquals(
			$expectedCurrent,
			substr( $currentString, $offset )
		);
	}

	public function tokenProvider() {
		yield [
			'',
			'',
			'',
			''
		];

		yield [
			'[[Foo]]',
			'',
			'[[',
			'Foo]]'
		];

		yield [
			'|Foo',
			'',
			'|',
			'Foo'
		];

		yield [
			'::Foo',
			'',
			'::',
			'Foo'
		];

		yield [
			'Foo]]',
			'',
			'Foo',
			']]'
		];

		yield [
			'Foo]][[Bar',
			'',
			'Foo',
			']][[Bar'
		];

		yield [
			']][[Bar',
			'',
			']]',
			'[[Bar'
		];
	}

}
