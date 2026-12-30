<?php

namespace SMW\SQLStore\ChangeOp;

use SMW\DataItems\WikiPage;
use SMW\Utils\HmacSerializer;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * @license GPL-2.0-or-later
 * @since 2.3
 *
 * @author mwjames
 */
class ChangeDiff {

	/**
	 * Identifies the cache namespace
	 */
	const CACHE_NAMESPACE = 'smw:store:diff';

	/**
	 * Identifies the cache TTL (one week)
	 */
	const CACHE_TTL = 604800;

	private int $time;

	private array $changeList = [];

	/**
	 * @var int
	 */
	private $associatedRev = 0;

	/**
	 * @since 3.0
	 */
	public function __construct(
		private readonly WikiPage $subject,
		private readonly array $tableChangeOps,
		private readonly array $dataOps,
		private readonly array $propertyList,
		private readonly array $textItems = [],
	) {
		$this->time = time();
	}

	/**
	 * @since 3.1
	 *
	 * @param int $associatedRev
	 */
	public function setAssociatedRev( $associatedRev ): void {
		$this->associatedRev = $associatedRev;
	}

	/**
	 * @since 3.1
	 *
	 * @return int
	 */
	public function getAssociatedRev(): int {
		return $this->associatedRev;
	}

	/**
	 * @since 3.0
	 *
	 * @return WikiPage
	 */
	public function getSubject(): WikiPage {
		return $this->subject;
	}

	/**
	 * @since 3.0
	 *
	 * @return array
	 */
	public function getTableChangeOps(): array {
		return $this->tableChangeOps;
	}

	/**
	 * @since 3.0
	 *
	 * @return array
	 */
	public function getDataOps(): array {
		return $this->dataOps;
	}

	/**
	 * @since 3.0
	 *
	 * @return array
	 */
	public function getTextItems(): array {
		return $this->textItems;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool|string $op
	 *
	 * @return array
	 */
	public function getPropertyList( $op = false ): array {
		if ( $op === true || $op === 'flip' ) {
			$list = [];

			foreach ( $this->propertyList as $key => $value ) {
				if ( is_array( $value ) ) {
					$list[$value['_id']] = $key;
				} else {
					$list[$value] = $key;
				}
			}

			return $list;
		}

		if ( $op === 'id' ) {
			$list = [];

			foreach ( $this->propertyList as $key => $value ) {
				if ( is_array( $value ) ) {
					$list[$value['_id']] = [ '_key' => $key, '_type' => $value['_type'] ];
				}
			}

			return $list;
		}

		return $this->propertyList;
	}

	/**
	 * @since 7.5.3
	 *
	 * @return array<int|string|null> the keys of the properties whose values changed, null for a property that the
	 *  property list does not name, such as one the update removed
	 */
	public function getChangedPropertyKeys(): array {
		$propertyKeys = $this->getPropertyList( 'flip' );
		$keys = [];

		foreach ( $this->tableChangeOps as $tableChangeOp ) {
			foreach ( $tableChangeOp->getFieldChangeOps() as $fieldChangeOp ) {
				$keys[] = $fieldChangeOp->has( 'p_id' ) ? $propertyKeys[$fieldChangeOp->get( 'p_id' )] ?? null : null;
			}
		}

		return $keys;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $type
	 * @param array $changes
	 */
	public function setChangeList( $type, array $changes ): void {
		$this->changeList[$type] = $changes;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $type
	 *
	 * @return array
	 */
	public function getChangeListByType( $type ): array {
		return $this->changeList[$type] ?? [];
	}

	/**
	 * @since 3.0
	 *
	 * @return string
	 */
	public function serialize(): string|false {
		return HmacSerializer::compress( $this );
	}

	/**
	 * @since 3.0
	 *
	 * @return string
	 */
	public function toJson( $prettify = false ): string|false {
		$changes = [];

		foreach ( $this->tableChangeOps as $tableChangeOp ) {
			$changes[] = $tableChangeOp->toArray();
		}

		$data = [];

		foreach ( $this->dataOps as $dataOp ) {
			$data[] = $dataOp->toArray();
		}

		$flags = $prettify ? JSON_PRETTY_PRINT : 0;

		return json_encode(
			[
				'time' => $this->time,
				'subject' => $this->subject->getHash(),
				'changes' => $changes,
				'change_list' => $this->changeList,
				'data' => $data,
				'text_items' => $this->textItems,
				'property_list' => $this->propertyList,
				'associated_rev' => $this->associatedRev
			],
			$flags
		);
	}

	/**
	 * @since 3.0
	 *
	 * @param BagOStuff $cache
	 */
	public function save( BagOStuff $cache ): void {
		$key = smwfCacheKey(
			self::CACHE_NAMESPACE,
			$this->subject->getHash()
		);

		// Keep it a week
		$cache->set( $key, HmacSerializer::compress( $this ), self::CACHE_TTL );
	}

	/**
	 * @since 3.0
	 *
	 * @param BagOStuff $cache
	 * @param WikiPage $subject
	 */
	public static function fetch( BagOStuff $cache, WikiPage $subject ) {
		$key = smwfCacheKey(
			self::CACHE_NAMESPACE,
			$subject->getHash()
		);

		$diff = $cache->get( $key );
		if ( $diff !== false ) {
			return HmacSerializer::uncompress( $diff );
		}

		return false;
	}

}
