<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\StripState;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\StripMarkerDecoder;

/**
 * @covers \SMW\MediaWiki\StripMarkerDecoder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since  3.0
 *
 * @author mwjames
 */
class StripMarkerDecoderTest extends TestCase {

	public function testCanConstruct() {
		$stripState = $this->getMockBuilder( StripState::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			StripMarkerDecoder::class,
			new StripMarkerDecoder( $stripState )
		);
	}

	public function testIsSupported() {
		$stripState = $this->getMockBuilder( StripState::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new StripMarkerDecoder(
			$stripState
		);

		$instance->isSupported( true );

		$this->assertTrue(
			$instance->canUse()
		);
	}

	public function testDecodeWithoutStrip() {
		$stripState = $this->getMockBuilder( StripState::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new StripMarkerDecoder(
			$stripState
		);

		$instance->isSupported( true );

		$this->assertEquals(
			'<pre>Foo</pre>',
			$instance->decode( '<pre>Foo</pre>' )
		);
	}

	public function testTextAroundATagIsLeftAsItIs() {
		$stripState = new StripState();
		$stripState->addNoWiki( $this->newMarker( 'nowiki' ), 'Bar' );

		$this->assertSame(
			"* '''See''' [[Foo|foo]]\n* https://example.org/?a=b &lt;nowiki&gt;Bar&lt;/nowiki&gt; {{Baz}}",
			$this->decode( $stripState, "* '''See''' [[Foo|foo]]\n* https://example.org/?a=b {$this->newMarker( 'nowiki' )} {{Baz}}" )
		);
	}

	public function testContentOfATagIsEscaped() {
		$stripState = new StripState();
		$stripState->addGeneral( $this->newMarker( 'pre' ), "<pre>[[Foo]] {{Bar}}\n'''a=b''' c:d|e</pre>" );

		$this->assertSame(
			'&lt;pre&gt;&#x005B;&#x005B;Foo]] &#x007B;&#x007B;Bar}}<br />' .
			'&#x0027;&#x0027;&#x0027;a&#x003D;b&#x0027;&#x0027;&#x0027; c&#58;d&#124;e&lt;/pre&gt;',
			$this->decode( $stripState, $this->newMarker( 'pre' ) )
		);
	}

	public function testEachOfSeveralTagsIsReplacedByItsOwnContent() {
		$stripState = new StripState();
		$stripState->addGeneral( $this->newMarker( 'pre' ), '<pre>Foo</pre>' );
		$stripState->addNoWiki( $this->newMarker( 'nowiki' ), 'Bar' );

		$this->assertSame(
			'&lt;pre&gt;Foo&lt;/pre&gt; and &lt;nowiki&gt;Bar&lt;/nowiki&gt;',
			$this->decode( $stripState, $this->newMarker( 'pre' ) . ' and ' . $this->newMarker( 'nowiki' ) )
		);
	}

	public function testTagInsideAnotherTagIsReplacedByItsContent() {
		$stripState = new StripState();
		$stripState->addNoWiki( $this->newMarker( 'nowiki' ), '[[Bar]]' );
		$stripState->addGeneral( $this->newMarker( 'poem' ), "<div>Foo {$this->newMarker( 'nowiki' )}</div>" );

		$this->assertStringContainsString(
			'Foo &#x005B;&#x005B;Bar]]',
			$this->decode( $stripState, $this->newMarker( 'poem' ) )
		);
	}

	public function testEmptyNowikiIsKept() {
		$stripState = new StripState();
		$stripState->addNoWiki( $this->newMarker( 'nowiki' ), '' );

		$this->assertSame(
			'[&lt;nowiki&gt;&lt;/nowiki&gt;[Foo]]',
			$this->decode( $stripState, "[{$this->newMarker( 'nowiki' )}[Foo]]" )
		);
	}

	public function testTagWithoutOutputLeavesNothingBehind() {
		$stripState = new StripState();
		$stripState->addGeneral( $this->newMarker( 'section' ), '' );

		$this->assertSame(
			'Foo Bar',
			$this->decode( $stripState, "Foo {$this->newMarker( 'section' )}Bar" )
		);
	}

	private function newMarker( string $tag ): string {
		return Parser::MARKER_PREFIX . "-$tag-00000001" . Parser::MARKER_SUFFIX;
	}

	private function decode( StripState $stripState, string $value ): string {
		$instance = new StripMarkerDecoder( $stripState );
		$instance->isSupported( true );

		return $instance->decode( $value );
	}

	public function testDecodesAnExtensionTagMarkerThatParsoidPreprocessingAdds() {
		if ( !method_exists( StripState::class, 'addExtTag' ) ) {
			$this->markTestSkipped( 'MediaWiki 1.44+ adds "exttag" strip markers' );
		}

		$stripState = new StripState();
		$stripState->addExtTag( $this->newMarker( 'pre' ), '<pre>Text</pre>', null );

		$this->assertSame( '&lt;pre&gt;Text&lt;/pre&gt;', $this->decode( $stripState, $this->newMarker( 'pre' ) ) );
	}
}
