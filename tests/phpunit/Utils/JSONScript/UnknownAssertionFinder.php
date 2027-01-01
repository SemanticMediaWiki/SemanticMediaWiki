<?php

namespace SMW\Tests\Utils\JSONScript;

/**
 * Finds the `assert-*` keys in a test case that no processor reads, such as a
 * misspelled `no-contain`, and that would therefore never run.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class UnknownAssertionFinder {

	/** The keys below are free, such as request parameters */
	public const ANY_KEYS = null;

	/**
	 * @param array $case
	 * @param array $assertionKeys Known keys, each with the known keys below it or
	 * self::ANY_KEYS. List items, such as the strings in `to-contain`, have no key to check.
	 *
	 * @return string[] Key paths such as `assert-output > no-contain`
	 */
	public function findIn( array $case, array $assertionKeys ): array {
		$assertions = array_filter(
			$case,
			static fn ( $key ) => str_starts_with( $key, 'assert' ),
			ARRAY_FILTER_USE_KEY
		);

		return $this->findUnknownKeys( $assertions, $assertionKeys );
	}

	private function findUnknownKeys( array $contents, array $knownKeys ): array {
		$unknownKeys = [];

		foreach ( $contents as $key => $value ) {
			if ( is_int( $key ) ) {
				continue;
			}

			if ( !array_key_exists( $key, $knownKeys ) ) {
				$unknownKeys[] = $key;
			} elseif ( is_array( $value ) && $knownKeys[$key] !== self::ANY_KEYS ) {
				foreach ( $this->findUnknownKeys( $value, $knownKeys[$key] ) as $unknownKey ) {
					$unknownKeys[] = "$key > $unknownKey";
				}
			}
		}

		return $unknownKeys;
	}

}
