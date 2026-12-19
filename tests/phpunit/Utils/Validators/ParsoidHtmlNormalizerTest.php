<?php

namespace SMW\Tests\Utils\Validators;

use PHPUnit\Framework\TestCase;

/**
 * @covers \SMW\Tests\Utils\Validators\ParsoidHtmlNormalizer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class ParsoidHtmlNormalizerTest extends TestCase {

	/**
	 * @dataProvider provideLegacyAndParsoidHtmlOfSameContent
	 */
	public function testNormalizesLegacyAndParsoidHtmlOfSameContentAlike( string $legacyHtml, string $parsoidHtml ) {
		$normalizer = new ParsoidHtmlNormalizer();

		$this->assertSame( $normalizer->normalize( $legacyHtml ), $normalizer->normalize( $parsoidHtml ) );
	}

	public static function provideLegacyAndParsoidHtmlOfSameContent(): iterable {
		yield 'transclusion and placeholder wrappers' => [
			'<p>1111 Example/P0443/2</p>',
			'<p id="mwAg"><span typeof="mw:Placeholder" id="mwAw">1111</span> <span about="#mwt1" typeof="mw:Transclusion" id="mwBA" data-mw=\'{"parts":[{"template":{"target":{"wt":"<b>"}}}]}\'>Example/P0443/2</span></p>'
		];
		yield 'entities' => [
			'10&#160;km² &lt;br /&gt;',
			"10<span typeof=\"mw:Entity\">\u{00A0}</span>km² <span typeof=\"mw:Entity\">&lt;</span>br /<span typeof=\"mw:Entity\">></span>"
		];
		yield 'Parsoid attributes' => [
			'<table class="smwtable">',
			'<table class="smwtable" about="#mwt1" typeof="mw:Transclusion" id="mwAg" data-mw=\'{}\'>'
		];
		yield 'sections' => [
			'<div class="mw-parser-output"></div>',
			'<div class="mw-parser-output" data-mw-parsoid-version="0.24.2.0" data-mw-html-version="2.8.0">' .
				'<section data-mw-section-id="0" id="mwAQ"></section></div>'
		];
		yield 'media' => [
			'<span typeof="mw:Error mw:File"><span class="mw-broken-media">File:Example.jpg</span></span>',
			'<span typeof="mw:Transclusion mw:Error mw:File" about="#mwt1" data-mw=\'{}\'>' .
				'<span class="mw-broken-media" resource="./File:Example.jpg">File:Example.jpg</span></span>'
		];
		yield 'image link' => [
			'<a href="/wiki/File:Foo.png" class="mw-file-description"><img src="/images/Foo.png" width="300" height="200" class="mw-file-element"></a>',
			'<a href="http://wiki.example/wiki/File:Foo.png" class="mw-file-description"><img src="/images/Foo.png" height="200" width="300" class="mw-file-element"></a>'
		];
		yield 'wiki link' => [
			'<a href="/wiki/Foo" title="Foo">Foo</a>',
			'<a rel="mw:WikiLink" href="http://wiki.example/wiki/Foo" title="Foo">Foo</a>'
		];
		yield 'red link' => [
			'<a href="/wiki/Foo?action=edit&amp;redlink=1" class="new" title="Foo (page does not exist)">Foo</a>',
			'<a rel="mw:WikiLink" href="/wiki/Foo?action=edit&amp;redlink=1" title="Foo (page does not exist)" class="new" typeof="mw:LocalizedAttrs" data-mw-i18n=\'{}\'>Foo</a>'
		];
		yield 'link to a section of the same page' => [
			'<a href="#_47ab">Foo</a>',
			'<a rel="mw:WikiLink" href="#_47ab" class="mw-selflink-fragment">Foo</a>'
		];
		yield 'external link' => [
			'<a rel="nofollow" class="external text" href="http://example.org/">foo</a>',
			'<a rel="mw:ExtLink nofollow" href="http://example.org/" class="external text">foo</a>'
		];
		yield 'attribute quotes and escaping' => [
			'<span title="&quot;Do&quot; is not allowed" data-content="&lt;b&gt;Do&lt;/b&gt;">',
			'<span title=\'"Do" is not allowed\' data-content="&lt;b>Do&lt;/b>">'
		];
		yield 'attribute whitespace' => [
			'<span style="font-family: sans-serif;">',
			'<span style="font-family: sans-serif; ">'
		];
		yield 'markup escaped by character references' => [
			'&#60;b&#62;Do&#60;/b&#62;',
			'&lt;b>Do&lt;/b>'
		];
		yield 'character references' => [
			'<td class="smwtype&#95;wpg">&#91;&#91;Foo&#93;&#93;</td>',
			'<td class="smwtype_wpg">[[Foo]]</td>'
		];
		yield 'void element' => [
			'Foo<br />42',
			'Foo<br/>42'
		];
		yield 'whitespace at the end of a table part' => [
			'</td></tr></tbody></table>',
			"</td></tr>\n</tbody></table>"
		];
		yield 'whitespace at the end of a paragraph' => [
			"<p>Foo\n</p>",
			'<p>Foo</p>'
		];
		yield 'URL-encoded link target' => [
			'Special:Ask/-5B-5BModification-20date::%2B-5D-5D/mainlabel%3D',
			'Special:Ask/-5B-5BModification-20date::+-5D-5D/mainlabel='
		];
	}

	/**
	 * @dataProvider provideHtmlOfDifferentContent
	 */
	public function testKeepsContentDifferences( string $html, string $otherHtml ) {
		$normalizer = new ParsoidHtmlNormalizer();

		$this->assertNotSame( $normalizer->normalize( $html ), $normalizer->normalize( $otherHtml ) );
	}

	public static function provideHtmlOfDifferentContent(): iterable {
		yield 'escaped markup' => [ '&lt;b&gt;Do&lt;/b&gt;', '<b>Do</b>' ];
		yield 'escaped ampersand' => [ '&amp;#91;', '&#91;' ];
		yield 'non-breaking space' => [ '10&#160;km²', '10 km²' ];
		yield 'span without attributes' => [ '<span>‘Foo’</span>', '‘Foo’' ];
		yield 'media type' => [ '<span class="mw-default-size" typeof="mw:Error mw:File">', '<span class="mw-default-size">' ];
		yield 'external link host' => [
			'<a rel="mw:ExtLink" href="http://example.org/Foo" class="external text">',
			'<a class="external text" href="/Foo">'
		];
		yield 'image size' => [ '<img width="300" height="200">', '<img height="300" width="200">' ];
		yield 'percent-encoded space' => [ 'href="http://example.org/Foo%20bar"', 'href="http://example.org/Foo bar"' ];
	}

	public function testRemovesParsoidMarkupButKeepsTheSerialization() {
		$this->assertSame(
			'<p><span class="intro" title="&quot;Do&quot;">Foo</span></p>',
			( new ParsoidHtmlNormalizer() )->removeParsoidMarkup(
				'<p id="mwAg"><span about="#mwt1" typeof="mw:Transclusion" data-mw=\'{}\'></span>' .
				'<span class="intro" about="#mwt1" title="&quot;Do&quot;">Foo</span></p>'
			)
		);
	}

}
