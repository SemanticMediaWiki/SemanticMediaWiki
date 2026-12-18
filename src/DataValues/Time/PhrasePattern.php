<?php

namespace SMW\DataValues\Time;

/**
 * Finds names of several words in a date, such as "de gener" or "v. Chr.", so
 * that the parser reads each as a whole before it splits the date into tokens
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class PhrasePattern {

	private readonly string $pattern;

	/**
	 * @param string[] $phrases
	 * @param bool $spacesMayBeLeftOut whether spaces in a phrase, and after its periods, may be left out, as in
	 *  "v.Chr." for "v. Chr."
	 * @param bool $mayBeJoinedToNumbers whether a phrase may directly precede or follow a digit, as in 紀元前68年
	 */
	public function __construct( array $phrases, bool $spacesMayBeLeftOut, bool $mayBeJoinedToNumbers ) {
		$phrases = array_unique( $phrases );
		usort( $phrases, static fn ( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		$alternatives = array_map(
			static fn ( string $phrase ): string => self::toAlternative( $phrase, $spacesMayBeLeftOut ),
			$phrases
		);

		$boundary = $mayBeJoinedToNumbers ? '[\p{L}\p{M}]' : '[\p{L}\p{M}\p{Nd}]';

		$this->pattern = $phrases === [] ? '' : "/(?<!$boundary)(?:" . implode( '|', $alternatives ) . ")(?!$boundary)/iu";
	}

	private static function toAlternative( string $phrase, bool $spacesMayBeLeftOut ): string {
		$words = array_map(
			static fn ( string $word ): string => preg_quote( $word, '/' ),
			preg_split( '/\s+/u', $phrase )
		);

		if ( !$spacesMayBeLeftOut ) {
			return implode( '\s+', $words );
		}

		return implode( '\s*', str_replace( '\.', '\.\s*', $words ) );
	}

	/**
	 * Replaces each phrase in $text with what $replacement returns for the text
	 * that matched it, or keeps it where $replacement returns null. Where phrases
	 * overlap, the longest wins.
	 *
	 * @param string $text
	 * @param callable(string): (string|null) $replacement
	 */
	public function replace( string $text, callable $replacement ): string {
		if ( $this->pattern === '' ) {
			return $text;
		}

		return preg_replace_callback(
			$this->pattern,
			static fn ( array $match ): string => $replacement( $match[0] ) ?? $match[0],
			$text
		);
	}

}
