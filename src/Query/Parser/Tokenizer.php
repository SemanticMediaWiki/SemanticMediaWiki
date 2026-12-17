<?php

namespace SMW\Query\Parser;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author Markus Krötzsch
 */
class Tokenizer {

	private string $defaultPattern = '';

	/**
	 * @since 3.0
	 *
	 * @param array $prefixes
	 */
	public function setDefaultPattern( array $prefixes ): void {
		$pattern = '';

		foreach ( $prefixes as $pref ) {
			// \G anchors the prefix to the current read position (the offset
			// getToken scans from), the way ^ anchored it to the start of the
			// unread remainder before reading advanced by offset instead of by
			// trimming the string.
			$pattern .= '|\G' . $pref;
		}

		$this->defaultPattern = '\[\[|\]\]|::|:=|<q>|<\/q>' . $pattern . '|\|\||\|';
	}

	/**
	 * Get the next unstructured string chunk from the query string.
	 * Chunks are delimited by any of the special strings used in inline queries
	 * (such as [[, ]], <q>, ...). If the string starts with such a delimiter,
	 * this delimiter is returned. Otherwise the first string in front of such a
	 * delimiter is returned.
	 * Trailing and initial spaces are ignored if $trim is true, and chunks
	 * consisting only of spaces are not returned.
	 * If there is no more qurey string left to process, the empty string is
	 * returned (and in no other case).
	 *
	 * The stoppattern can be used to customise the matching, especially in order to
	 * overread certain special symbols.
	 *
	 * $consume specifies whether the returned chunk should be removed from the
	 * query string, i.e. whether $offset is advanced past it.
	 *
	 * $string is read through an advancing $offset rather than by copying the
	 * unread remainder on every call, so tokenizing a query is linear in its
	 * length instead of quadratic in the number of tokens.
	 *
	 * @param string $string
	 * @param int &$offset
	 * @param string $stoppattern
	 * @param bool $consume
	 * @param bool $trim
	 *
	 * @return string|false
	 */
	public function getToken( string $string, int &$offset, $stoppattern = '', $consume = true, $trim = true ): string|false {
		if ( $stoppattern === '' ) {
			$stoppattern = $this->defaultPattern;
		}

		$length = strlen( $string );

		if ( $offset >= $length ) {
			return '';
		}

		if ( preg_match( '/[\s]*(' . $stoppattern . ')/iu', $string, $matches, PREG_OFFSET_CAPTURE, $offset ) === 1 ) {
			$matchStart = $matches[0][1];

			if ( $matchStart === $offset ) { // remainder starts with the delimiter
				if ( $consume ) {
					$offset = $matchStart + strlen( $matches[0][0] );
				}

				return $trim ? trim( $matches[1][0] ) : $matches[1][0];
			}

			// Leading chunk before the delimiter; leave the delimiter (its
			// captured start, after any swallowed whitespace) for the next call.
			$chunk = substr( $string, $offset, $matchStart - $offset );

			if ( $consume ) {
				$offset = $matches[1][1];
			}

			return $trim ? trim( $chunk ) : $chunk;
		}

		// No delimiter left: the rest of the string.
		$chunk = substr( $string, $offset );

		if ( $consume ) {
			$offset = $length;
		}

		return $trim ? trim( $chunk ) : $chunk;
	}

}
