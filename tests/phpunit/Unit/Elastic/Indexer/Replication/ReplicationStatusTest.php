<?php

namespace SMW\Tests\Unit\Elastic\Indexer\Replication;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\DataItems\Time;
use SMW\Elastic\Connection\Client;
use SMW\Elastic\Indexer\Replication\ReplicationStatus;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\TypesRegistry;

/**
 * @covers \SMW\Elastic\Indexer\Replication\ReplicationStatus
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ReplicationStatusTest extends TestCase {

	private $connection;

	protected function setUp(): void {
		$this->connection = $this->getMockBuilder( Client::class )
			->disableOriginalConstructor()
			->getMock();

		// Outside of tests, constructing an EntityIdManager sets these
		EntityIdManager::$special_ids = TypesRegistry::getFixedProperties( 'id' );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ReplicationStatus::class,
			new ReplicationStatus( $this->connection )
		);
	}

	public function testGet_OnUnknownKeyThrowsException() {
		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->expectException( RuntimeException::class );
		$instance->get( 'Foo' );
	}

	public function testGet_refresh_interval() {
		$settings = [
			'Foo' => [
				'settings' => [
					'index' => [
						'refresh_interval' => 42
					]
				]
			]
		];

		$this->connection->expects( $this->once() )
			->method( 'getSettings' )
			->willReturn( $settings );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			42,
			$instance->get( 'refresh_interval' )
		);
	}

	public function testGet_exists() {
		$params = [
			'index' => 'FOO',
			'id' => 1001
		];

		$this->connection->expects( $this->once() )
			->method( 'getIndexName' )
			->willReturn( "FOO" );

		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->with(	$params )
			->willReturn( true );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertTrue(
			$instance->get( 'exists', 1001 )
		);
	}

	public function testGet_last_update() {
		$res = [
			'hits' => [
				'hits' => [
					[
						'_source' => [
							'P:29' => [
								'datField' => [ 2458322.0910764 ]
							]
						]
					]
				]
			]
		];

		$this->connection->expects( $this->once() )
			->method( 'search' )
			->willReturn( [ $res, [] ] );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			'2018-07-22 14:11:09',
			$instance->get( 'last_update' )
		);
	}

	public function testGetAssociatedRev() {
		$doc = [
			'_source' => [
				'subject' => [
					'rev_id' => 1001
				]
			]
		];

		$params = [
			'index' => 'FOO',
			'id' => 42,
			'_source_includes' => [ 'subject.rev_id' ]
		];

		$this->connection->expects( $this->once() )
			->method( 'getIndexName' )
			->willReturn( "FOO" );

		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$this->connection->expects( $this->once() )
			->method( 'get' )
			->with(	$params )
			->willReturn( $doc );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			1001,
			$instance->getAssociatedRev( 42 )
		);
	}

	public function testGetAssociatedRev_NotExists() {
		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( false );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertSame(
			0,
			$instance->getAssociatedRev( 42 )
		);
	}

	public function testGetAssociatedRev_NoMatch() {
		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertSame(
			0,
			$instance->getAssociatedRev( 42 )
		);
	}

	public function testGet_associated_revision() {
		$doc = [
			'_source' => [
				'subject' => [
					'rev_id' => 1001
				]
			]
		];

		$params = [
			'index' => 'FOO',
			'id' => 42,
			'_source_includes' => [ 'subject.rev_id' ]
		];

		$this->connection->expects( $this->once() )
			->method( 'getIndexName' )
			->willReturn( "FOO" );

		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$this->connection->expects( $this->once() )
			->method( 'get' )
			->with(	$params )
			->willReturn( $doc );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			1001,
			$instance->get( 'associated_revision', 42 )
		);
	}

	public function testGet_modification_date_associated_revision() {
		$doc = [
			'_source' => [
				'subject' => [
					'rev_id' => 1001
				],
				'P:29' => [
					'datField' => [ 2458322.0910764 ]
				]
			]
		];

		$params = [
			'index' => 'FOO',
			'id' => 42,
			'_source_includes' => [ 'P:29.datField', 'subject.rev_id' ]
		];

		$this->connection->expects( $this->once() )
			->method( 'getIndexName' )
			->willReturn( "FOO" );

		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$this->connection->expects( $this->once() )
			->method( 'get' )
			->with(	$params )
			->willReturn( $doc );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			[
				'modification_date' => Time::newFromJD( '2458322.0910764', Time::CM_GREGORIAN, Time::PREC_YMDT ),
				'associated_revision' => 1001
			],
			$instance->get( 'modification_date_associated_revision', 42 )
		);
	}

	public function testGetStatusOfDocumentsReadsEveryDocumentInOneRequest() {
		$this->connection->method( 'getIndexName' )
			->willReturnMap( [ [ Client::TYPE_DATA, 'FOO' ] ] );

		$this->connection->expects( $this->once() )
			->method( 'mget' )
			->with( [
				'index' => 'FOO',
				'body' => [ 'ids' => [ 41, 42, 43 ] ],
				'_source_includes' => [ 'P:29.datField', 'subject.rev_id' ]
			] )
			->willReturn( [ 'docs' => [
				[ '_id' => '41', 'found' => true, '_source' => [ 'subject' => [ 'rev_id' => 1000 ] ] ],
				[
					'_id' => '42',
					'found' => true,
					'_source' => [ 'P:29' => [ 'datField' => [ 2458322.0910764 ] ], 'subject' => [ 'rev_id' => 1001 ] ]
				],
				[ '_id' => '43', 'found' => false ]
			] ] );

		$instance = new ReplicationStatus( $this->connection );

		$this->assertEquals(
			[
				41 => [ 'exists' => true, 'modification_date' => false, 'associated_revision' => 1000 ],
				42 => [
					'exists' => true,
					'modification_date' => Time::newFromJD( '2458322.0910764', Time::CM_GREGORIAN, Time::PREC_YMDT ),
					'associated_revision' => 1001
				],
				43 => [ 'exists' => false, 'modification_date' => false, 'associated_revision' => 0 ]
			],
			$instance->getStatusOfDocuments( [ 41, 42, 43 ] )
		);
	}

	public function testGetStatusOfDocumentsFailsOnADocumentThatCouldNotBeRead() {
		$this->connection->method( 'mget' )
			->willReturn( [ 'docs' => [
				[ '_id' => '42', 'found' => true, '_source' => [] ],
				[ '_id' => '43', 'error' => [ 'type' => 'no_shard_available_action_exception' ] ]
			] ] );

		$instance = new ReplicationStatus( $this->connection );

		$this->expectException( RuntimeException::class );
		$instance->getStatusOfDocuments( [ 42, 43 ] );
	}

	public function testGet_modification_date_associated_revision_not_exists() {
		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( false );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			[
				'modification_date' => false,
				'associated_revision' => 0
			],
			$instance->get( 'modification_date_associated_revision', 42 )
		);
	}

	public function testGet_modification_date_associated_revision_no_match() {
		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			[
				'modification_date' => false,
				'associated_revision' => 0
			],
			$instance->get( 'modification_date_associated_revision', 42 )
		);
	}

	public function testGetModificationDate_NoMatch() {
		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertFalse(
						$instance->getModificationDate( 42 )
		);
	}

	public function testGetModificationDate() {
		$doc = [
			'_source' => [
				'subject' => [
					'rev_id' => 1001
				],
				'P:29' => [
					'datField' => [ 2458322.0910764 ]
				]
			]
		];

		$this->connection->expects( $this->once() )
			->method( 'get' )
			->willReturn( $doc );

		$this->connection->expects( $this->once() )
			->method( 'exists' )
			->willReturn( true );

		$instance = new ReplicationStatus(
			$this->connection
		);

		$this->assertEquals(
			Time::newFromJD( '2458322.0910764', Time::CM_GREGORIAN, Time::PREC_YMDT ),
			$instance->getModificationDate( 42 )
		);
	}

}
