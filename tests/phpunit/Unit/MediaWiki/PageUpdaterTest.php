<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Deferred\DeferredUpdatesScopeMediaWikiStack;
use MediaWiki\Deferred\DeferredUpdatesScopeStack;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\PageUpdater;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Unit\MediaWiki\Connection\MockSelectQueryBuilderTrait;
use SMW\Tests\Unit\MediaWiki\Connection\MockWriteQueryBuilderTrait;
use stdClass;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @covers \SMW\MediaWiki\PageUpdater
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since   2.1
 *
 * @author mwjames
 */
class PageUpdaterTest extends TestCase {

	use MockSelectQueryBuilderTrait;
	use MockWriteQueryBuilderTrait;

	private $connection;
	private $spyLogger;

	protected function setUp(): void {
		parent::setup();

		$this->spyLogger = TestEnvironment::newSpyLogger();

		$this->connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		ConvertibleTimestamp::setFakeTime( false );
		DeferredUpdates::setScopeStack( new DeferredUpdatesScopeMediaWikiStack() );
		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			PageUpdater::class,
			 new PageUpdater()
		);
	}

	public function testCanUpdate() {
		$instance = new PageUpdater();

		$this->assertIsBool(

			 $instance->canUpdate()
		);
	}

	/**
	 * @dataProvider purgeMethodProvider
	 */
	public function testPurge( $purgeMethod, $titleMethod ) {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->once() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->once() )
			->method( $titleMethod );

		$instance = new PageUpdater();
		$instance->addPage( $title );

		call_user_func( [ $instance, $purgeMethod ] );
	}

	public function testPurgeOfTheCurrentSecondTouchesThePageAfterIt(): void {
		ConvertibleTimestamp::setFakeTime( '20200101000000' );
		$purgeTime = null;
		$title = $this->createMock( Title::class );
		$title->method( 'getDBKey' )->willReturn( 'Foo' );
		$title->method( 'invalidateCache' )->willReturnCallback( static function ( $time ) use ( &$purgeTime ) {
			$purgeTime = $time;
			return true;
		} );
		$instance = new PageUpdater();
		$instance->addPage( $title );

		$instance->alsoPurgeTheCurrentSecond();
		$instance->doPurgeParserCache();

		$this->assertSame( '20200101000001', ConvertibleTimestamp::convert( TS_MW, $purgeTime ) );
	}

	public function testDisablePurgeHtmlCache() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->once() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->never() )
			->method( 'touchLinks' );

		$instance = new PageUpdater();
		$instance->addPage( $title );

		$instance->isHtmlCacheUpdate( false );
		$instance->doPurgeHtmlCache();
	}

	public function testFilterDuplicatePages() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->exactly( 2 ) )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->once() )
			->method( 'invalidateCache' );

		$instance = new PageUpdater();
		$instance->addPage( $title );
		$instance->addPage( $title );

		$instance->doPurgeParserCache();
	}

	/**
	 * @dataProvider purgeMethodProvider
	 */
	public function testHeldBackPurgeRunsWithTheUpdate( $purgeMethod, $titleMethod ) {
		$purges = 0;

		$title = $this->createMock( Title::class );
		$title->method( 'getDBKey' )->willReturn( 'Foo' );
		$title->method( $titleMethod )->willReturnCallback( static function () use ( &$purges ): void {
			$purges++;
		} );

		$instance = new PageUpdater();
		$instance->addPage( $title );
		$instance->markAsPending();

		call_user_func( [ $instance, $purgeMethod ] );
		$purgesBeforeTheUpdate = $purges;
		$instance->doUpdate();

		$this->assertSame( [ 0, 1 ], [ $purgesBeforeTheUpdate, $purges ] );
	}

	public function testAddNullPage() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->never() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$instance = new PageUpdater();
		$instance->addPage( null );
	}

	/**
	 * @dataProvider purgeMethodProvider
	 */
	public function testPushedPurgeRunsWhenDeferredUpdatesRun( $purgeMethod, $titleMethod ) {
		$purges = 0;

		$title = $this->createMock( Title::class );
		$title->method( 'getDBKey' )->willReturn( 'Foo' );
		$title->method( $titleMethod )->willReturnCallback( static function () use ( &$purges ): void {
			$purges++;
		} );

		$instance = new PageUpdater();
		$instance->addPage( $title );
		$instance->markAsPending();

		call_user_func( [ $instance, $purgeMethod ] );

		// Runs deferred updates without transaction rounds, and never at once
		DeferredUpdates::setScopeStack( new DeferredUpdatesScopeStack() );
		$instance->pushUpdate();
		$purgesBeforeDeferredUpdatesRun = $purges;
		DeferredUpdates::doUpdates();

		$this->assertSame( [ 0, 1 ], [ $purgesBeforeDeferredUpdatesRun, $purges ] );
	}

	public function testPurgeCacheAsPoolPurge() {
		$row = new stdClass;
		$row->page_id = 42;

		$selectBuilder = $this->createMockSelectQueryBuilder( [ $row ] );

		$this->connection->expects( $this->once() )
			->method( 'newSelectQueryBuilder' )
			->willReturn( $selectBuilder );

		$updateBuilder = $this->createMockUpdateQueryBuilder();

		$this->connection->expects( $this->once() )
			->method( 'newUpdateQueryBuilder' )
			->willReturn( $updateBuilder );

		$this->connection->expects( $this->once() )
			->method( 'onTransactionCommitOrIdle' )
			->willReturnCallback( static function ( $callback ) {
				return call_user_func( $callback );
			}
			);

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->never() )
			->method( 'invalidateCache' );

		$instance = new PageUpdater( $this->connection );
		$instance->setLogger( $this->spyLogger );
		$instance->addPage( $title );

		$instance->markAsPending();
		$instance->doPurgeParserCacheAsPool();
	}

	public function purgeMethodProvider() {
		$provider[] = [
			'doPurgeParserCache',
			'invalidateCache'
		];

		$provider[] = [
			'doPurgeHtmlCache',
			'touchLinks'
		];

		return $provider;
	}

}
