<?php

namespace SMW\Tests;

use SMW\Services\ServicesFactory as ApplicationFactory;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class TestConfig {

	/**
	 * @var array
	 */
	private $configurations = [];

	/**
	 * @var array
	 */
	private $newKeys = [];

	/**
	 * @since 3.0
	 *
	 * @param array $configurations
	 */
	public function set( array $configurations = [] ) {
		$settings = ApplicationFactory::getInstance()->getSettings();

		foreach ( $configurations as $key => $value ) {

			if ( array_key_exists( $key, $GLOBALS ) ) {
				$this->configurations[$key] = $GLOBALS[$key];
			} else {
				$this->newKeys[] = $key;
			}

			$GLOBALS[$key] = $value;
			$settings->set( $key, $value );
		}
	}

	/**
	 * @since 3.0
	 */
	public function reset() {
		$settings = ApplicationFactory::getInstance()->getSettings();

		foreach ( $this->configurations as $key => $value ) {
			$GLOBALS[$key] = $value;
			$settings->set( $key, $value );
		}

		foreach ( $this->newKeys as $key ) {
			unset( $GLOBALS[$key] );
			$settings->delete( $key );
		}
	}

}
