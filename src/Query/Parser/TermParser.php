<?php

namespace SMW\Query\Parser;

/**
 * The term parser uses a simplified string to build an #ask conform query
 * string, for example:
 * - `in:foo bar || (phrase:bar && not:foo)` becomes `[[in:
 * foo bar]] || <q>[[phrase:bar]] && [[not:foo]]</q>`
 * - `in:(foo && bar)`becomes [[in:foo]] && [[in:bar]]
 *
 * A custom prefix map allows to create assignments between a custom prefix and
 * a property set and hereby simplifies the search input process.
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class TermParser {

	/**
	 * Upper bound on the number of compact `in:(...)`/`has:(...)` expressions
	 * expanded per term. Expansion past this bound is skipped so a term packed
	 * with compact expressions cannot force an unbounded amount of parsing work.
	 */
	private const MAX_COMPACT_EXPRESSIONS = 1000;

	/**
	 * @var array
	 */
	private array $standard_prefix = [ 'in:', 'phrase:', 'not:', 'has:', 'category:' ];

	/**
	 * @var array
	 */
	private static array $cache = [];

	/**
	 * @since 3.0
	 */
	public function __construct( private readonly array $prefix_map = [] ) {
	}

	/**
	 * @param string $term
	 *
	 * @return string
	 */
	public function parse( $term ) {
		$hash = md5( $term );

		if ( isset( self::$cache[$hash] ) ) {
			return self::$cache[$hash];
		}

		$pattern = '';
		$custom_prefix = [];

		foreach ( array_keys( $this->prefix_map ) as $p ) {

			// Just in case, `in:`, `phrase:`, `has:`, and `not:` are not
			// permitted to be overridden by a prefix assignment, `category:`
			// can.
			if ( in_array( $p, [ 'in', 'phrase', 'not', 'has' ] ) ) {
				continue;
			}

			$pattern .= '|(' . $p . ':)';
			$custom_prefix[] = "$p:";
		}

		// in:(A&&b)-> in:A && in:b
		$this->normalize_compact_form( 'in', $pattern, $term );

		// has:(A&&b) -> has:A && has:b
		$this->normalize_compact_form( 'has', $pattern, $term );

		// Simplify the processing by normalizing expressions
		$term = str_replace( [ '<q>', '</q>' ], [ '(', ')' ], $term );

		$terms = preg_split(
			"/(in:)|(phrase:)|(not:)|(has:)|(category:)$pattern|(&&)|(AND)|(OR)|(\|\|)|(\()|(\)|(\[\[))/",
			$term,
			-1,
			PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
		);

		$affix = array_merge(
			[ '&&', 'AND', '||', 'OR', '(', ')', '[[' ],
			$this->standard_prefix,
			$custom_prefix
		);

		$term = '';
		$custom = '';
		$prefix = '';
		$k = 0;

		while ( key( $terms ) !== null ) {

			$t_term = current( $terms );
			$new = trim( $t_term );

			$continue = true;
			$space = $t_term[0] == ' ' ? ' ' : '';

			// Look ahead
			$next = next( $terms );
			$last = substr( $term, -2 );

			if ( $new === '' ) {
				continue;
			}

			if ( $new === '[[' && $next === '[[' ) {
				continue;
			}

			if ( in_array( $new, $custom_prefix ) ) {
				$custom = "[[$new";
				$prefix = $new;
			} elseif ( $new === 'has:' ) {
				// has:Property Foo -> [[Property Foo::+]]. Append the expanded
				// property directly instead of appending `[[has:` and rewriting
				// every `has:` in the whole accumulated term, which is quadratic
				// in the term length.
				$next = trim( $next );
				$last = ']]';
				// The property name is the next element; consume it and stop
				// when no further terms follow.
				$continue = !next( $terms );
				$term .= "[[$next::+$last";
			} elseif ( in_array( $new, $this->standard_prefix ) ) {
				$term .= "[[$new";
			} elseif ( $custom !== '' ) {
				$custom .= $new;
				$last = substr( $new, -2 );
			} else {
				$term .= "{$space}{$new}";
			}

			if ( ( $continue && $last === ']]' ) || $new === '(' || $new === '||' ) {
				continue;
			}

			// Check next element, close expression in case of a matching
			// affix
			if ( $k > 0 && in_array( $next, $affix ) ) {
				$term .= $this->close( $custom, $prefix );
			}

			// Last element
			if ( $next === false && !in_array( $last, [ '&&', 'AND', '||', 'OR', ']]' ] ) ) {
				if ( $custom === '' && mb_substr_count( $term, '[[' ) > mb_substr_count( $term, ']]' ) ) {
					$term .= $this->close( $custom, $prefix );
				} elseif ( $custom !== '' ) {
					$term .= $this->close( $custom, $prefix );
				}
			}

			$k++;
		}

		self::$cache[$hash] = $this->normalize( $term );
		return self::$cache[$hash];
	}

	private function close( &$custom, string $prefix ): string {
		// Standard closing
		if ( $custom === '' ) {
			return "]]";
		}

		$term = "$custom]]";
		$custom = '';
		$terms = [];
		$p_map = str_replace( ':', '', $prefix );

		if ( !isset( $this->prefix_map[$p_map] ) ) {
			return $term;
		}

		// A custom prefix adds additional disjunctive conditions to broaden the
		// search radius for all its assigned properties.
		foreach ( $this->prefix_map[$p_map] as $val ) {
			$terms[] = str_replace( $prefix, $val . '::', $term );
		}

		// `keyword:foo bar` -> ([[Has keyword::foo bar]] || [[Keyword::foo bar]])
		return '(' . implode( '||', $terms ) . ')';
	}

	private function normalize( $term ): string|array {
		return str_replace(
			[ ')[[', ']](', '(', ')', '||', '&&', 'AND', 'OR', ']][[', '[[[[', ']]]]', '  ' ],
			[ ') [[', ']] (', '<q>', '</q>', ' || ', ' && ', ' AND ', ' OR ', ']] [[', '[[', ']]', ' ' ],
			$term
		);
	}

	private function normalize_compact_form( string $exp, string $pattern, &$term ): void {
		if ( strpos( $term, "$exp:(" ) === false ) {
			return;
		}

		$expanded = 0;

		// Rewrite every compact expression in a single pass so the work stays
		// linear in the term length, and stop after MAX_COMPACT_EXPRESSIONS so a
		// term packed with compact expressions cannot force unbounded parsing.
		$term = preg_replace_callback(
			"/$exp:\((.*?)\)/",
			static function ( array $m ) use ( $exp, $pattern, &$expanded ): string {
				$expanded++;

				if ( $expanded > self::MAX_COMPACT_EXPRESSIONS ) {
					return $m[0];
				}

				$match = str_replace( "$exp:(", '', $m[0] );

				if ( substr( $match, -1 ) === ')' ) {
					$match = substr( $match, 0, -1 );
				}

				$terms = preg_split(
					"/(in:)|(phrase:)|(not:)|(has:)|(category:)$pattern|(&&)|(AND)|(OR)|(\|\|)|(\()|(\)|(\[\[))/",
					$match,
					-1,
					PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
				);

				$replace = '';

				foreach ( $terms as $t ) {
					$t = trim( $t );

					if ( in_array( $t, [ '&&', 'AND', '||', 'OR' ] ) ) {
						$replace .= " $t ";
					} elseif ( $t === ')' ) {
						$replace .= "$t";
					} else {
						$replace .= "$exp:$t";
					}
				}

				return $replace;
			},
			$term
		) ?? $term;
	}

}
