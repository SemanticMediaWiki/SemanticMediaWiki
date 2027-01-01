<?php

namespace SMW\Exception;

use RuntimeException;

/**
 * Must be created right after the json_decode() call that failed, whose error it reports.
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class JSONFileParseException extends RuntimeException {

	/**
	 * @since 3.2
	 */
	public function __construct( string $file ) {
		$reason = json_last_error() === JSON_ERROR_NONE ? 'Expected an object or array' : json_last_error_msg();

		parent::__construct( "JSON error in file $file: $reason" );
	}

}
