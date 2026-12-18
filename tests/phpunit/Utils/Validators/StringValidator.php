<?php

namespace SMW\Tests\Utils\Validators;

use PHPUnit\Framework\Assert;

/**
 * @license GPL-2.0-or-later
 * @since   2.1
 *
 * @author mwjames
 */
class StringValidator extends Assert {

	/**
	 * @since 2.1
	 *
	 * @param mixed $expected
	 * @param string $actual
	 */
	public function assertThatStringContains( $expected, $actual, $message = '' ) {
		$callback = function ( &$expected, $actual, &$actualCounted ) {
			foreach ( $expected as $key => $pattern ) {
				if ( $this->isMatch( $pattern, $actual ) ) {
					$actualCounted++;
					unset( $expected[$key] );
				}
			}
		};

		$this->doAssertWith( $expected, (string)$actual, $message, 'StringContains', $callback );
	}

	/**
	 * @since 2.3
	 *
	 * @param mixed $expected
	 * @param string $actual
	 */
	public function assertThatStringNotContains( $expected, $actual, $message = '' ) {
		$callback = function ( &$expected, $actual, &$actualCounted ) {
			foreach ( $expected as $key => $pattern ) {
				if ( $this->isMatch( $pattern, $actual ) === false ) {
					$actualCounted++;
					unset( $expected[$key] );
				}
			}
		};

		$this->doAssertWith( $expected, (string)$actual, $message, 'StringNotContains', $callback );
	}

	private function doAssertWith( $expected, $actual, $message, $method, $callback ) {
		if ( !is_array( $expected ) ) {
			$expected = [ $expected ];
		}

		$expected = array_filter( $expected, 'strlen' );

		if ( $expected === [] ) {
			return self::assertTrue( true, $message );
		}

		self::assertIsString(
			$actual
		);

		if ( ParsoidHtmlNormalizer::isParsoidHtml( $actual ) ) {
			$normalizer = new ParsoidHtmlNormalizer();
			$actual = $normalizer->normalize( $actual );
			$expected = array_map(
				fn ( $pattern ) => $this->isRegex( $pattern ) ? $pattern : $normalizer->normalize( $pattern ),
				$expected
			);
		}

		$expectedToCount = count( $expected );
		$actualCounted = 0;

		call_user_func_array(
			$callback,
			[ &$expected, $actual, &$actualCounted ]
		);

		self::assertEquals(
			$expectedToCount,
			$actualCounted,
			"Failed \"{$message}\"\n\n==== (actual) ====\n$actual\n==== ($method expected) ====\n" . $this->toString( $expected )
		);
	}

	private function isMatch( $pattern, $source ) {
		// use /.../ indicator to use the preg_match search match
		if ( $this->isRegex( $pattern ) ) {

			return (bool)preg_match( $pattern, $source );

		}

		// use .* indicator to use the wildcard search match
		if ( strpos( $pattern, '.*' ) !== false ) {

			$pattern = preg_quote( $pattern, '/' );
			$pattern = str_replace( '\.\*', '.*?', $pattern );

			return (bool)preg_match( '/' . $pattern . '/', $source );

		}

		// use a simple strpos (as it is faster)
		return strpos( $source, $pattern ) !== false;
	}

	private function isRegex( $pattern ) {
		return strlen( $pattern ) >= 2 && substr( $pattern, 0, 1 ) === '/' && substr( $pattern, -1 ) === '/';
	}

	private function toString( $expected ) {
		return "[ " . ( is_array( $expected ) ? implode( " ], [ ", $expected ) : $expected ) . " ]\n";
	}

}
