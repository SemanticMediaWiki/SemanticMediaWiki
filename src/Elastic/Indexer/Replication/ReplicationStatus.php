<?php

namespace SMW\Elastic\Indexer\Replication;

use DateTimeZone;
use RuntimeException;
use SMW\DataItems\Property;
use SMW\DataItems\Time;
use SMW\Elastic\Connection\Client as ElasticClient;
use SMW\Elastic\QueryEngine\FieldMapper;
use SMW\SQLStore\EntityStore\EntityIdManager;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ReplicationStatus {

	/**
	 * @var ElasticClient
	 */
	private $elasticClient;

	private FieldMapper $fieldMapper;

	/**
	 * @since 3.0
	 */
	public function __construct( private readonly ElasticClient $connection ) {
		$this->fieldMapper = new FieldMapper();
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 *
	 * @return mixed
	 * @throws RuntimeException
	 */
	public function get( $key, ...$args ) {
		if ( $key === 'associated_revision' ) {
			$key = 'getAssociatedRev';
		}

		if ( !is_callable( [ $this, $key ] ) ) {
			throw new RuntimeException( "`$key` as accessor is unknown!" );
		}

		// @phan-suppress-next-line PhanParamTooFewUnpack The caller passes the arguments that the key needs
		return $this->{$key}( ...$args );
	}

	/**
	 * @since 3.0
	 *
	 * @param int $id
	 *
	 * @return bool
	 */
	private function exists( $id ) {
		$params = [
			'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA ),
			'id'    => $id,
		];

		return $this->connection->exists( $params );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $id
	 *
	 * @return mixed[]
	 */
	private function modification_date_associated_revision( $id ): array {
		$params = [
			'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA ),
			'id'    => $id,
		];

		if ( !$this->connection->exists( $params ) ) {
			return $this->newStatusFromSource( [] );
		}

		$doc = $this->connection->get( $params + [ '_source_includes' => $this->statusFields() ] );

		return $this->newStatusFromSource( $doc['_source'] ?? [] );
	}

	/**
	 * Reads the existence, modification date and associated revision of each document in one request
	 *
	 * @since 7.4.1
	 *
	 * @param int[] $ids
	 *
	 * @return array<int, array{exists: bool, modification_date: Time|false, associated_revision: mixed}>
	 */
	public function getStatusOfDocuments( array $ids ): array {
		$response = $this->connection->mget( [
			'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA ),
			'body' => [ 'ids' => array_values( $ids ) ],
			'_source_includes' => $this->statusFields()
		] );

		$found = [];

		foreach ( $response['docs'] ?? [] as $doc ) {
			// For example, a shard that is unavailable
			if ( isset( $doc['error'] ) ) {
				throw new RuntimeException( "Reading document {$doc['_id']} failed: " . json_encode( $doc['error'] ) );
			}

			if ( $doc['found'] ?? false ) {
				$found[(int)$doc['_id']] = $doc['_source'] ?? [];
			}
		}

		$statuses = [];

		foreach ( $ids as $id ) {
			$statuses[$id] = [ 'exists' => isset( $found[$id] ) ] + $this->newStatusFromSource( $found[$id] ?? [] );
		}

		return $statuses;
	}

	/**
	 * @return string[]
	 */
	private function statusFields(): array {
		[ $pid, $field ] = $this->modificationDateField();

		return [ "$pid.$field", 'subject.rev_id' ];
	}

	/**
	 * @return array{modification_date: Time|false, associated_revision: mixed}
	 */
	private function newStatusFromSource( array $source ): array {
		[ $pid, $field ] = $this->modificationDateField();

		if ( isset( $source[$pid][$field] ) ) {
			$date = end( $source[$pid][$field] );
			$modification_date = Time::newFromJD( $date, Time::CM_GREGORIAN, Time::PREC_YMDT );
		} else {
			$modification_date = false;
		}

		return [
			'modification_date' => $modification_date,
			'associated_revision' => $source['subject']['rev_id'] ?? 0
		];
	}

	/**
	 * @return string[] The property ID and the field that hold the modification date in a document
	 */
	private function modificationDateField(): array {
		return [
			$this->fieldMapper->getPID( EntityIdManager::$special_ids['_MDAT'] ),
			$this->fieldMapper->getField( new Property( '_MDAT' ) )
		];
	}

	/**
	 * @since 3.0
	 *
	 * @param string $id
	 *
	 * @throws RuntimeException
	 */
	public function getModificationDate( $id ): false|Time {
		$params = [
			'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA ),
			'id'    => $id,
		];

		if ( !$this->connection->exists( $params ) ) {
			return false;
		}

		$pid = $this->fieldMapper->getPID( EntityIdManager::$special_ids['_MDAT'] );
		$field = $this->fieldMapper->getField( new Property( '_MDAT' ) );

		$doc = $this->connection->get( $params + [ '_source_includes' => [ "$pid.$field" ] ] );

		if ( !isset( $doc['_source'][$pid][$field] ) ) {
			return false;
		}

		$dataItem = Time::newFromJD(
			end( $doc['_source'][$pid][$field] ),
			Time::CM_GREGORIAN,
			Time::PREC_YMDT
		);

		return $dataItem;
	}

	/**
	 * @since 3.0
	 *
	 * @param int $id
	 *
	 * @return int
	 */
	public function getAssociatedRev( $id ) {
		$params = [
			'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA ),
			'id'    => $id,
		];

		if ( !$this->connection->exists( $params ) ) {
			return 0;
		}

		$doc = $this->connection->get( $params + [ '_source_includes' => [ "subject.rev_id" ] ] );

		if ( !isset( $doc['_source']['subject']['rev_id'] ) ) {
			return 0;
		}

		return $doc['_source']['subject']['rev_id'];
	}

	/**
	 * @since 3.0
	 */
	private function refresh_interval(): ?string {
		$refresh_interval = null;

		$settings = $this->connection->getSettings(
			[
				'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA )
			]
		);

		foreach ( $settings as $key => $value ) {
			if ( isset( $value['settings']['index']['refresh_interval'] ) ) {
				$refresh_interval = $value['settings']['index']['refresh_interval'];
			}
		}

		return $refresh_interval;
	}

	/**
	 * @since 3.0
	 */
	private function last_update(): string {
		$pid = $this->fieldMapper->getPID( EntityIdManager::$special_ids['_MDAT'] );
		$field = $this->fieldMapper->getField( new Property( '_MDAT' ) );

		$params = $this->fieldMapper->exists( "$pid.$field" );

		$body = [
			'_source' => [ "$pid.$field", "subject" ],
			'size'    => 1,
			'query'   => $params,
			'sort'    => [ "$pid.$field" => [ 'order' => 'desc' ] ]
		];

		$params = [
			'index' => $this->connection->getIndexName( ElasticClient::TYPE_DATA ),
			'body'  => $body
		];

		[ $res, $errors ] = $this->connection->search( $params );
		$time = null;

		foreach ( $res as $result ) {

			if ( !isset( $result['hits'] ) ) {
				continue;
			}

			foreach ( $result['hits'] as $key => $value ) {
				foreach ( $value as $k => $v ) {
					if ( $k === '_source' ) {
						$time = Time::newFromJD(
							end( $v[$pid][$field] ),
							Time::CM_GREGORIAN,
							Time::PREC_YMDT
						);
					}
				}
			}
		}

		if ( $time !== null ) {
			$time = $time->asDateTime( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		} else {
			$time = '0000-00-00 00:00:00';
		}

		return $time;
	}

}
