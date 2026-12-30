<?php

namespace SMW\SQLStore\EntityStore\DataItemHandlers;

use SMW\DataItems\Boolean;
use SMW\DataItems\DataItem;
use SMW\SQLStore\EntityStore\DataItemHandler;
use SMW\SQLStore\EntityStore\Exception\DataItemHandlerException;
use SMW\SQLStore\TableBuilder\FieldType;

/**
 * This class implements Store access to Boolean data items.
 *
 * @license GPL-2.0-or-later
 * @since 1.8
 *
 * @author Nischay Nahata
 */
class DIBooleanHandler extends DataItemHandler {

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getTableFields(): array {
		return [
			'o_value' => FieldType::TYPE_BOOL
		];
	}

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getFetchFields(): array {
		return [
			'o_value' => FieldType::TYPE_BOOL
		];
	}

	public function getTableIndexes(): array {
		return [
			// smw.entityIdDisposer causes denial of service on job queue (#4950)
			'p_id'
		];
	}

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getWhereConds( DataItem $dataItem ): array {
		if ( !$dataItem instanceof Boolean ) {
			throw DataItemHandlerException::newForUnexpectedType( Boolean::class, $dataItem );
		}

		// PgSQL returns as t and f and need special handling http://archives.postgresql.org/pgsql-php/2010-02/msg00005.php
		if ( $this->isDbType( 'postgres' ) ) {
			$value = $dataItem->getBoolean() ? 't' : 'f';
		} else {
			$value = $dataItem->getBoolean() ? 1 : 0;
		}

		return [
			'o_value' => $value,
		];
	}

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getInsertValues( DataItem $dataItem ): array {
		if ( !$dataItem instanceof Boolean ) {
			throw DataItemHandlerException::newForUnexpectedType( Boolean::class, $dataItem );
		}

		// PgSQL returns as t and f and need special handling http://archives.postgresql.org/pgsql-php/2010-02/msg00005.php
		if ( $this->isDbType( 'postgres' ) ) {
			$value = $dataItem->getBoolean() ? 't' : 'f';
		} else {
			$value = $dataItem->getBoolean() ? 1 : 0;
		}

		return [
			'o_value' => $value,
		];
	}

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getIndexField(): string {
		return 'o_value';
	}

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getLabelField(): string {
		return 'o_value';
	}

	/**
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function dataItemFromDBKeys( $dbkeys ): Boolean {
		// PgSQL returns as t and f and need special handling http://archives.postgresql.org/pgsql-php/2010-02/msg00005.php
		if ( $this->isDbType( 'postgres' ) ) {
			$value = ( $dbkeys == 't' );
		} else {
			$value = ( $dbkeys == '1' );
		}

		return new Boolean( $value );
	}
}
