<?php

namespace SMW\Tests\Unit\Query\Parser;

use PHPUnit\Framework\TestCase;
use SMW\Query\Parser\TermParser;

/**
 * @covers \SMW\Query\Parser\TermParser
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class TermParserTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			TermParser::class,
			new TermParser()
		);
	}

	/**
	 * @dataProvider termProvider
	 */
	public function testTerm_parser( $term, $expected ) {
		$instance = new TermParser();

		$this->assertEquals(
			$expected,
			$instance->parse( $term )
		);
	}

	/**
	 * @dataProvider term_prefixProvider
	 */
	public function testTerm_prefix_parser( $term, $prefixes, $expected ) {
		$instance = new TermParser( $prefixes );

		$this->assertEquals(
			$expected,
			$instance->parse( $term )
		);
	}

	public function testNormalCompactExpressionStillExpandsToTheExpectedQueryString() {
		$this->assertSame(
			'[[in:foo]] && [[in:bar]]',
			( new TermParser() )->parse( 'in:(foo && bar)' )
		);
	}

	public function testCompactExpressionsBeyondTheExpansionCapAreLeftUnexpanded() {
		// The parser expands at most 1000 compact `in:(...)` expressions per
		// term. A term carrying more must not expand them all, so the parsing
		// work stays bounded instead of growing with the number of expressions.
		$term = implode(
			'&&',
			array_map( static fn ( int $i ): string => "in:(v$i)", range( 1, 1005 ) )
		);

		$this->assertSame(
			1000,
			preg_match_all( '/\[\[in:v\d+\]\]/', ( new TermParser() )->parse( $term ) )
		);
	}

	public function testHasChainExpansionStaysLinearInTheTermLength() {
		// has: expansion rewrote the whole accumulated term once per has: token,
		// which is quadratic in the number of tokens. The fix makes it linear
		// without changing the output, so the regression shows up only as
		// runtime: quadrupling the token count roughly quadruples linear work
		// but grows an order of magnitude when the work is quadratic. The bound
		// sits well above the linear factor of four to stay robust under load.
		$small = $this->fastestHasChainParse( 10000 );
		$large = $this->fastestHasChainParse( 40000 );

		$this->assertLessThan(
			6 * $small,
			$large,
			'parsing a four-times-longer has: chain took more than six times as long, indicating quadratic work'
		);
	}

	private function fastestHasChainParse( int $tokens ): float {
		$best = INF;

		for ( $run = 0; $run < 5; $run++ ) {
			// Each run must parse a distinct term: TermParser caches by term, so
			// reusing one would make runs after the first cache hits and hide
			// the quadratic cost this test guards.
			$term = $this->hasChain( $tokens, $run );

			$start = hrtime( true );
			( new TermParser() )->parse( $term );
			$best = min( $best, hrtime( true ) - $start );
		}

		return $best;
	}

	private function hasChain( int $tokens, int $salt ): string {
		$parts = [];

		for ( $i = 0; $i < $tokens; $i++ ) {
			$parts[] = "has:p{$salt}x{$i}";
		}

		return implode( ' ', $parts );
	}

	public function termProvider() {
		yield [
			'in:foo',
			'[[in:foo]]'
		];

		yield [
			'[[in:foo]]',
			'[[in:foo]]'
		];

		yield [
			'in:foo || bar',
			'[[in:foo]] || bar'
		];

		yield [
			'in:foo && bar',
			'[[in:foo]] && bar'
		];

		yield [
			'in:foo || in:bar',
			'[[in:foo]] || [[in:bar]]'
		];

		yield [
			'in:foo && in:bar',
			'[[in:foo]] && [[in:bar]]'
		];

		yield [
			'in:foo bar in:bar ',
			'[[in:foo bar]] [[in:bar]]'
		];

		yield [
			'in:foo bar && in:bar',
			'[[in:foo bar]] && [[in:bar]]'
		];

		yield [
			'in:foo bar || in:bar ',
			'[[in:foo bar]] || [[in:bar]]'
		];

		yield [
			'(in:foo bar && in:foo) || in:bar ',
			'<q>[[in:foo bar]] && [[in:foo]]</q> || [[in:bar]]'
		];

		yield [
			'in:foo bar in:bar phrase:foobar 123 && in:oooo',
			'[[in:foo bar]] [[in:bar]] [[phrase:foobar 123]] && [[in:oooo]]'
		];

		yield [
			'<q>in:foo bar && in:bar</q> OR phrase:foo bar foobar',
			'<q>[[in:foo bar]] && [[in:bar]]</q> OR [[phrase:foo bar foobar]]'
		];

		yield [
			'(in:foo && in:bar)||in:foobar',
			'<q>[[in:foo]] && [[in:bar]]</q> || [[in:foobar]]'
		];

		yield [
			'(in:foo && (in:bar AND not:ooo)) || in:foobar',
			'<q>[[in:foo]] && <q>[[in:bar]] AND [[not:ooo]]</q></q> || [[in:foobar]]'
		];

		yield [
			'<q>in:foo bar && in:bar</q> OR [[Has number::123]]',
			'<q>[[in:foo bar]] && [[in:bar]]</q> OR [[Has number::123]]'
		];

		yield [
			'in:foo [[Has foo::bar]]',
			'[[in:foo]] [[Has foo::bar]]'
		];

		yield [
			'in:foo [[Has foo::bar]] (in:foo bar)',
			'[[in:foo]] [[Has foo::bar]] <q>[[in:foo bar]]</q>'
		];

		yield [
			'category:foo',
			'[[category:foo]]'
		];

		yield [
			'foo',
			'foo'
		];

		yield [
			'<q>[[Bar property::Foobar]]</q> Foo',
			'<q>[[Bar property::Foobar]]</q> Foo'
		];

		yield [
			'in:foo [[Has foo::bar]] (in:(foo bar && fin))',
			'[[in:foo]] [[Has foo::bar]] <q>[[in:foo bar]] && [[in:fin]]</q>'
		];

		yield [
			'has:foo has:bar',
			'[[foo::+]] [[bar::+]]'
		];

		yield [
			'has:(foo && bar)',
			'[[foo::+]] && [[bar::+]]'
		];

		yield [
			'in:(foo && bar) in:(ham && cheese)',
			'[[in:foo]] && [[in:bar]] [[in:ham]] && [[in:cheese]]'
		];

		yield [
			'has:(foo && bar) in:(ham && cheese)',
			'[[foo::+]] && [[bar::+]] [[in:ham]] && [[in:cheese]]'
		];
	}

	public function term_prefixProvider() {
		yield [
			'in:foo || not:bar',
			[ 'keyw' => [ 'Has keyword', 'Keyw' ] ],
			'[[in:foo]] || [[not:bar]]'
		];

		yield [
			'in:foo || keyword:foo bar || keyw:foo bar',
			[ 'keyw' => [ 'Has keyword', 'Keyw' ] ],
			'[[in:foo]] || keyword:foo bar]] || <q>[[Has keyword::foo bar]] || [[Keyw::foo bar]]</q>'
		];

		yield [
			'in:foo keyw:foo bar',
			[ 'keyw' => [ 'Has keyword', 'Keyw' ] ],
			'[[in:foo]] <q>[[Has keyword::foo bar]] || [[Keyw::foo bar]]</q>'
		];

		yield [
			'in:foo keyw:foo bar [[Foo::bar]]',
			[ 'keyw' => [ 'Has keyword', 'Keyw' ] ],
			'[[in:foo]] <q>[[Has keyword::foo bar]] || [[Keyw::foo bar]]</q> [[Foo::bar]]'
		];

		yield [
			'in:foo (a:foo bar || not:bar)',
			[ 'a' => [ 'Has keyword', 'Keyw' ] ],
			'[[in:foo]] <q><q>[[Has keyword::foo bar]] || [[Keyw::foo bar]]</q> || [[not:bar]]</q>'
		];

		yield [
			'in:foo',
			[ 'in' => [ 'a', 'b' ] ],
			'[[in:foo]]'
		];
	}

}
