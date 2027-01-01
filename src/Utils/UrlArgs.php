<?php

namespace SMW\Utils;

/**
 * @license GPL-2.0-or-later
 * @since   3.0
 *
 * @author mwjames
 */
class UrlArgs {

	private array $args = [];

	/**
	 * @var string
	 */
	private $fragment = '';

	/**
	 * @since 3.2
	 */
	public function __construct( array $args = [] ) {
		$this->args = $args;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 * @param string $value
	 */
	public function set( $key, $value ): void {
		$this->args[$key] = $value;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 * @param mixed|null $default
	 *
	 * @return mixed|null
	 */
	public function get( $key, $default = null ) {
		return $this->args[$key] ?? $default;
	}

	/**
	 * @since 3.2
	 *
	 * @param string $key
	 * @param int|null $default
	 *
	 * @return int|null
	 */
	public function getInt( string $key, ?int $default = null ): ?int {
		if ( isset( $this->args[$key] ) ) {
			return (int)$this->args[$key];
		}

		return $default;
	}

	/**
	 * @since 3.2
	 *
	 * @param string $key
	 *
	 * @return array
	 */
	public function getArray( string $key ): array {
		if ( !isset( $this->args[$key] ) || $this->args[$key] === '' ) {
			return [];
		}

		return (array)$this->args[$key];
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 */
	public function delete( $key ): void {
		unset( $this->args[$key] );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $fragment
	 */
	public function setFragment( $fragment ): void {
		$this->fragment = $fragment;
	}

	/**
	 * @see __toString
	 */
	public function toArray(): array {
		return $this->args;
	}

	/**
	 * @since 3.2
	 */
	public function clone(): self {
		return clone $this;
	}

	/**
	 * @see __toString
	 */
	public function __toString(): string {
		return wfArrayToCgi( $this->args ) . ( $this->fragment !== '' ? '#' . $this->fragment : '' );
	}

	/**
	 * @since 4.1
	 *
	 * @param string $key
	 * @param mixed $default
	 *
	 * @return mixed
	 */
	public function find( string $key, $default = false ) {
		return DotArray::get( $this->args, $key, $default );
	}

}
