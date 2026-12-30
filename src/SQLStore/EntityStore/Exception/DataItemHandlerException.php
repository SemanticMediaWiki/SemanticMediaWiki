<?php

namespace SMW\SQLStore\EntityStore\Exception;

use RuntimeException;
use SMW\DataItems\DataItem;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class DataItemHandlerException extends RuntimeException {

	/**
	 * @since 7.5.3
	 */
	public static function newForUnexpectedType( string $expectedClass, DataItem $dataItem ): self {
		return new self( "Expected a $expectedClass, got a " . $dataItem::class . '.' );
	}

}
