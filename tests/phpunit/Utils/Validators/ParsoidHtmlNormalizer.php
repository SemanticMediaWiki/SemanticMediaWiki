<?php

namespace SMW\Tests\Utils\Validators;

/**
 * Rewrites Parsoid HTML, and the strings expected in it, to the form the legacy parser gives
 * the same content, so that expectations written for the legacy parser hold under Parsoid.
 *
 * @license GPL-2.0-or-later
 */
class ParsoidHtmlNormalizer {

	private const PARSOID_ATTRIBUTE =
		'\s(?:about="#mwt\d+"|typeof="(?![^"]*mw:(?:Error|File))mw:[^"]*"|id="mw[\w-]+"|resource="\.\/[^"]*"|' .
		'data-mw(?:-i18n|-parsoid-version|-html-version)?=(?:"[^"]*"|\'[^\']*\'))';

	private const SPAN_TAG = '/(<span(?:\s+[^\s=>]+(?:=(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?)*\s*>|<\/span>)/';

	public static function isParsoidHtml( string $html ): bool {
		return str_contains( $html, 'data-mw-parsoid-version' );
	}

	public function normalize( string $html ): string {
		$html = $this->removeParsoidMarkup( $html );

		$html = preg_replace_callback(
			'/(\s[\w-]+)=\'([^\']*)\'/',
			static fn ( array $attribute ) => $attribute[1] . '="' . str_replace( '"', '&quot;', $attribute[2] ) . '"',
			$html
		);

		// The legacy parser writes a wiki link's class before its title, no class on a link to a section of
		// the same page, an external link's class before its href, server-relative wiki and media link
		// targets, and an image's width before its height
		$html = preg_replace(
			[
				'/(<a rel="mw:WikiLink" href="[^"]*") (title="[^"]*") (class="[^"]*")/',
				'/(<a rel="mw:WikiLink" href="#[^"]*") class="mw-selflink-fragment"/',
				'/(<a rel="mw:ExtLink[^"]*") (href="[^"]*") (class="[^"]*")/',
				'/(<a rel="mw:WikiLink" href=")https?:\/\/[^\/"]+/',
				'/(<a href=")https?:\/\/[^\/"]+(\/[^"]*" class="mw-file-description")/',
				'/(<img [^>]*)height="(\d+)" width="(\d+)"/',
			],
			[ '$1 $3 $2', '$1', '$1 $3 $2', '$1', '$1$2', '$1width="$3" height="$2"' ],
			$html
		);
		$html = preg_replace( [ '/ rel="mw:[^"\s]+"/', '/(?<= rel=")mw:[^"\s]+ /' ], '', $html );

		// The legacy parser trims attribute values, and whitespace at the end of a paragraph or table part is not rendered
		$html = preg_replace( '/(\s[\w-]+)="\s*([^"]*?)\s*"/', '$1="$2"', $html );
		$html = preg_replace( '/\s+(?=<\/(?:p|table|tbody|tr)>)/', '', $html );

		$html = $this->decodeCharacterReferences( $html );

		// wfUrlencode() encodes "=" and "+" in link targets
		return str_replace( [ ' />', '%3D', '%2B' ], [ '/>', '=', '+' ], $html );
	}

	public function removeParsoidMarkup( string $html ): string {
		return preg_replace(
			[
				'/' . self::PARSOID_ATTRIBUTE . '/',
				'/(?<= typeof=")mw:Transclusion (?=mw:(?:Error|File))/',
				'/<section data-mw-section-id="[^"]*">|<\/section>/',
				'/<p class="mw-empty-elt">\s*<\/p>/',
			],
			'',
			$this->unwrapParsoidSpans( $html )
		);
	}

	/**
	 * Unwraps Parsoid's spans around transclusions, entities and placeholders, which have no other attributes.
	 */
	private function unwrapParsoidSpans( string $html ): string {
		$parts = preg_split( self::SPAN_TAG, $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$openSpansToUnwrap = [];

		foreach ( $parts as $i => $part ) {
			if ( $i % 2 === 0 ) {
				continue;
			}

			if ( $part === '</span>' ) {
				$unwrap = array_pop( $openSpansToUnwrap );
			} else {
				$unwrap = preg_match( '/^<span(?:' . self::PARSOID_ATTRIBUTE . ')+>$/', $part ) === 1;
				$openSpansToUnwrap[] = $unwrap;
			}

			if ( $unwrap ) {
				$parts[$i] = '';
			}
		}

		return implode( '', $parts );
	}

	/**
	 * Keeps "&" and "<" escaped, and unescapes ">", which Parsoid leaves unescaped.
	 */
	private function decodeCharacterReferences( string $html ): string {
		$html = preg_replace_callback(
			'/&#(?:\d+|x[0-9a-f]+);/i',
			static fn ( array $reference ) => strtr(
				html_entity_decode( $reference[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				[ '&' => '&amp;', '<' => '&lt;' ]
			),
			$html
		);

		return str_replace( '&gt;', '>', $html );
	}

}
