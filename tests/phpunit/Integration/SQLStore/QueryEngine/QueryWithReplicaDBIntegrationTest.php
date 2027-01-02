<?php

declare( strict_types = 1 );

namespace SMW\Tests\Integration\SQLStore\QueryEngine;

use LogicException;
use MediaWiki\MediaWikiServices;
use SMW\Connection\ConnectionProvider;
use SMW\Connection\ConnRef;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\Connection\TransactionHandler;
use SMW\Query\Query;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\SQLStore;
use SMW\SQLStore\TableBuilder\TemporaryTableBuilder;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
use Wikimedia\Rdbms\DBConnRef;
use Wikimedia\Rdbms\IDatabase;

/**
 * Needs the database to run queries on stored pages. The replica is a second handle of the same server that refuses to
 * read temporary tables, as they are missing on a real replica.
 *
 * @covers \SMW\MediaWiki\Connection\Database
 * @covers \SMW\SQLStore\QueryEngine\QueryEngine
 * @covers \SMW\SQLStore\TableBuilder\TemporaryTableBuilder
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class QueryWithReplicaDBIntegrationTest extends SMWIntegrationTestCase {

	private IDatabase $replica;

	protected function setUp(): void {
		parent::setUp();

		if ( !$this->getStore() instanceof SQLStore ) {
			$this->markTestSkipped( 'Only the SQLStore answers queries with temporary tables' );
		}

		$this->replica = $this->newReplica();

		$database = new Database(
			new ConnRef( [
				'read' => $this->newConnectionProvider( $this->replica ),
				'write' => $this->newConnectionProvider( $this->getLoadBalancer()->getConnection( DB_PRIMARY ) ),
			] ),
			new TransactionHandler( MediaWikiServices::getInstance()->getDBLoadBalancerFactory() )
		);

		ApplicationFactory::getInstance()->getConnectionManager()->registerCallbackConnection(
			'mw.db.queryengine',
			static fn () => $database
		);
	}

	protected function tearDown(): void {
		$factory = ApplicationFactory::getInstance();

		$factory->getConnectionManager()->registerConnectionProvider(
			'mw.db.queryengine',
			$factory->newMwCollaboratorFactory()->newConnectionProvider( 'mw.db.queryengine' )
		);

		parent::tearDown();
	}

	private function getLoadBalancer() {
		return MediaWikiServices::getInstance()->getDBLoadBalancer();
	}

	private function newReplica(): IDatabase {
		$loadBalancer = $this->getLoadBalancer();

		return new class(
			$loadBalancer, [ DB_REPLICA, [], $loadBalancer->getLocalDomainID(), 0 ], DB_REPLICA
		) extends DBConnRef {
			public int $queryCount = 0;

			public function query( $sql, $fname = __METHOD__, $flags = 0 ) {
				$this->queryCount++;

				if ( preg_match( '/\b(?:FROM|JOIN) \(?[`"]?' . $this->tablePrefix() . 't\d+\b/', $sql ) ) {
					throw new LogicException( "The replica does not have this temporary table: $sql" );
				}

				return parent::query( $sql, $fname, $flags );
			}
		};
	}

	private function newConnectionProvider( IDatabase $connection ): ConnectionProvider {
		$provider = $this->createMock( ConnectionProvider::class );
		$provider->method( 'getConnection' )->willReturn( $connection );

		return $provider;
	}

	public function addDBDataOnce(): void {
		parent::addDBDataOnce();

		$this->editPage( 'Category:Replicated city', '[[Category:Replicated place]]' );
		$this->editPage( 'Replicated mountain', '[[Category:Replicated place]]' );
		$this->editPage( 'Replicated town', '[[Category:Replicated city]]' );
		$this->editPage( 'Replicated thing', 'No category' );

		TestEnvironment::executePendingDeferredUpdates();
	}

	public function testListsTheMatchesOfADisjunction(): void {
		$this->assertEqualsCanonicalizing(
			[ 'Replicated thing', 'Replicated town' ],
			$this->query( '[[Replicated thing||Replicated town]]' )
		);
	}

	public function testListsThePagesOfSubcategories(): void {
		$this->assertEqualsCanonicalizing(
			[ 'Replicated mountain', 'Replicated town' ],
			$this->query( '[[Category:Replicated place]]' )
		);
	}

	public function testReadsTheReplicaAgainAfterAQueryWithATemporaryTable(): void {
		$this->query( '[[Replicated thing||Replicated town]]' );
		$this->replica->queryCount = 0;
		$this->query( '[[Replicated thing]]' );

		$this->assertGreaterThan( 0, $this->replica->queryCount );
	}

	public function testIgnoresTheMatchesThatAnEarlierQueryLeftBehind(): void {
		$this->leaveTemporaryTablesWith( 'Replicated mountain' );

		$this->assertEqualsCanonicalizing(
			[ 'Replicated thing', 'Replicated town' ],
			$this->query( '[[Replicated thing||Replicated town]]' )
		);
	}

	private function leaveTemporaryTablesWith( string $title ): void {
		$connection = $this->getStore()->getConnection( 'mw.db.queryengine' );
		$id = $this->getStore()->getObjectIds()->getSMWPageID( strtr( $title, ' ', '_' ), NS_MAIN, '', '' );

		foreach ( [ 't0', 't1', 't2', 't3' ] as $table ) {
			( new TemporaryTableBuilder( $connection ) )->create( $table );
			$connection->newInsertQueryBuilder()
				->insertInto( $table )
				->row( [ 'id' => $id ] )
				->caller( __METHOD__ )
				->execute();
		}
	}

	/**
	 * @return string[] Titles
	 */
	private function query( string $condition ): array {
		$query = new Query(
			ApplicationFactory::getInstance()->getQueryFactory()->newQueryParser()->getQueryDescription( $condition )
		);
		$query->setLimit( 10 );

		return array_map(
			static fn ( WikiPage $page ) => $page->getTitle()->getText(),
			$this->getStore()->getQueryResult( $query )->getResults()
		);
	}

}
