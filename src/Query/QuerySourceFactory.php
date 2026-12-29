<?php

namespace SMW\Query;

use RuntimeException;
use SMW\QueryEngine;
use SMW\SQLStore\Lookup\SingleEntityQueryLookup;
use SMW\SQLStore\SQLStore;
use SMW\Store;
use SMW\StoreAware;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class QuerySourceFactory {

	/**
	 * @since 2.5
	 */
	public function __construct(
		private readonly Store $store,
		private $querySources = [],
	) {
		// Standard store
		$this->querySources['sql_store'] = SQLStore::class;
	}

	/**
	 * @since 3.1
	 *
	 * @return SingleEntityQueryLookup
	 */
	public function newSingleEntityQueryLookup() {
		return $this->store->service( 'SingleEntityQueryLookup' );
	}

	/**
	 * @see DefaultSettings::$smwgQuerySources
	 *
	 * @since 2.5
	 *
	 * @param string|null $source
	 *
	 * @return mixed
	 * @throws RuntimeException
	 */
	public function get( $source = null ): mixed {
		$params = [];

		if ( $source !== '' && isset( $this->querySources[$source] ) ) {

			$querySource = $this->querySources[$source];

			// [ '\SMW\FooHandler', ... parameters ],
			if ( is_array( $querySource ) ) {
				$source = array_shift( $querySource );
				$params = $querySource;
			} else {
				$source = $this->querySources[$source];
			}
		}

		// Fallback to the default store
		if ( $source === null || !class_exists( $source ) ) {
			$source = $this->store;
		} elseif ( $params !== [] ) {
			$source = new $source( $params );
		} else {
			$source = new $source;
		}

		if ( !$source instanceof QueryEngine && !$source instanceof Store ) {
			throw new RuntimeException( get_class( $source ) . " does not match the expected QueryEngine interface." );
		}

		if ( $source instanceof StoreAware ) {
			$source->setStore( $this->store );
		}

		return $source;
	}

	/**
	 * @since 2.5
	 *
	 * @param string|null $source
	 *
	 * @return string
	 */
	public function toString( $source = null ) {
		if ( $source === 'sql_store' ) {
			return 'SMWSQLStore';
		}

		if ( $source !== '' && $source !== null ) {
			return $source;
		}

		return json_encode( $this->store->getInfo( 'store' ) );
	}

}
