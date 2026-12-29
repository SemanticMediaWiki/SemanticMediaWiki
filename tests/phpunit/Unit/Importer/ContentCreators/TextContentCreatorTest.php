<?php

namespace SMW\Tests\Unit\Importer\ContentCreators;

use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Storage\PageUpdateStatus;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\User;
use Onoi\MessageReporter\MessageReporter;
use PHPUnit\Framework\TestCase;
use SMW\Importer\ContentCreators\TextContentCreator;
use SMW\Importer\ImportContents;
use SMW\MediaWiki\Connection\Database;
use WikiPage;

/**
 * @covers \SMW\Importer\ContentCreators\TextContentCreator
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class TextContentCreatorTest extends TestCase {

	private $titleFactory;
	private $connection;
	private $messageReporter;
	private $wikiPageFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->titleFactory = $this->getMockBuilder( TitleFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$this->connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$this->messageReporter = $this->getMockBuilder( MessageReporter::class )
			->disableOriginalConstructor()
			->getMock();

		$this->wikiPageFactory = $this->getMockBuilder( WikiPageFactory::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			TextContentCreator::class,
			new TextContentCreator( $this->titleFactory, $this->connection, $this->wikiPageFactory )
		);
	}

	public function testCanCreateContentsFor() {
		$instance = new TextContentCreator(
			$this->titleFactory,
			$this->connection,
			$this->wikiPageFactory
		);

		$importContents = new ImportContents();
		$importContents->setContentType( ImportContents::CONTENT_TEXT );

		$this->assertTrue(
			$instance->canCreateContentsFor( $importContents )
		);
	}

	public function testCreate() {
		$this->connection->expects( $this->once() )
			->method( 'onTransactionCommitOrIdle' )
			->willReturnCallback( static function ( $callback ) {
				return call_user_func( $callback );
			}
			);

		$status = $this->getMockBuilder( PageUpdateStatus::class )
			->disableOriginalConstructor()
			->getMock();

		$status->expects( $this->any() )
			->method( 'isOK' )
			->willReturn( true );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->any() )
			->method( 'getContentModel' )
			->willReturn( CONTENT_MODEL_TEXT );

		$page = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page->expects( $this->once() )
			->method( 'doUserEditContent' )
			->willReturn( $status );

		$this->titleFactory->expects( $this->atLeastOnce() )
			->method( 'makeTitleSafe' )
			->willReturn( $title );

		$this->wikiPageFactory->expects( $this->atLeastOnce() )
			->method( 'newFromTitle' )
			->willReturn( $page );

		$instance = new TextContentCreator(
			$this->titleFactory,
			$this->connection,
			$this->wikiPageFactory
		);

		$instance->setMessageReporter(
			$this->messageReporter
		);

		$importContents = new ImportContents();
		$importContents->setContentType( ImportContents::CONTENT_TEXT );
		$importContents->setName( 'Foo' );

		$instance->create( $importContents );
	}

	public function testCreate_WithError() {
		$this->connection->expects( $this->once() )
			->method( 'onTransactionCommitOrIdle' )
			->willReturnCallback( static function ( $callback ) {
				return call_user_func( $callback );
			}
			);

		$status = $this->getMockBuilder( PageUpdateStatus::class )
			->disableOriginalConstructor()
			->getMock();

		$status->expects( $this->any() )
			->method( 'isOK' )
			->willReturn( false );

		$status->expects( $this->any() )
			->method( 'getErrorsArray' )
			->willReturn( [ 'FooError', 'BarError' ] );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->any() )
			->method( 'getContentModel' )
			->willReturn( CONTENT_MODEL_TEXT );

		$page = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page->expects( $this->once() )
			->method( 'doUserEditContent' )
			->willReturn( $status );

		$this->titleFactory->expects( $this->atLeastOnce() )
			->method( 'makeTitleSafe' )
			->willReturn( $title );

		$this->wikiPageFactory->expects( $this->atLeastOnce() )
			->method( 'newFromTitle' )
			->willReturn( $page );

		$instance = new TextContentCreator(
			$this->titleFactory,
			$this->connection,
			$this->wikiPageFactory
		);

		$instance->setMessageReporter(
			$this->messageReporter
		);

		$importContents = new ImportContents();
		$importContents->setContentType( ImportContents::CONTENT_TEXT );
		$importContents->setName( 'Foo' );

		$instance->create( $importContents );

		$this->assertEquals(
			[ 'FooError', 'BarError' ],
			$importContents->getErrors()
		);
	}

	public function testCreate_NotReplaceable() {
		$this->connection->expects( $this->never() )
			->method( 'onTransactionCommitOrIdle' );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'exists' )
			->willReturn( true );

		$page = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page->expects( $this->never() )
			->method( 'doUserEditContent' );

		$this->titleFactory->expects( $this->atLeastOnce() )
			->method( 'makeTitleSafe' )
			->willReturn( $title );

		$this->wikiPageFactory->expects( $this->atLeastOnce() )
			->method( 'newFromTitle' )
			->willReturn( $page );

		$instance = new TextContentCreator(
			$this->titleFactory,
			$this->connection,
			$this->wikiPageFactory
		);

		$instance->setMessageReporter(
			$this->messageReporter
		);

		$importContents = new ImportContents();
		$importContents->setContentType( ImportContents::CONTENT_TEXT );
		$importContents->setName( 'Foo' );
		$importContents->setOptions( [ 'replaceable' => false ] );

		$instance->create( $importContents );
	}

	public function testCreate_ReplaceableOnCreator() {
		$this->connection->expects( $this->once() )
			->method( 'onTransactionCommitOrIdle' )
			->willReturnCallback( static function ( $callback ) {
				return call_user_func( $callback );
			}
			);

		$status = $this->getMockBuilder( PageUpdateStatus::class )
			->disableOriginalConstructor()
			->getMock();

		$status->expects( $this->any() )
			->method( 'isOK' )
			->willReturn( true );

		$user = $this->getMockBuilder( User::class )
			->disableOriginalConstructor()
			->getMock();

		$user->expects( $this->any() )
			->method( 'equals' )
			->willReturn( true );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'exists' )
			->willReturn( true );

		$title->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->any() )
			->method( 'getContentModel' )
			->willReturn( CONTENT_MODEL_TEXT );

		$page = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page->expects( $this->once() )
			->method( 'doUserEditContent' )
			->willReturn( $status );

		$page->expects( $this->atLeastOnce() )
			->method( 'getCreator' )
			->willReturn( $user );

		$this->titleFactory->expects( $this->atLeastOnce() )
			->method( 'makeTitleSafe' )
			->willReturn( $title );

		$this->wikiPageFactory->expects( $this->atLeastOnce() )
			->method( 'newFromTitle' )
			->willReturn( $page );

		$instance = new TextContentCreator(
			$this->titleFactory,
			$this->connection,
			$this->wikiPageFactory
		);

		$instance->setMessageReporter(
			$this->messageReporter
		);

		$importContents = new ImportContents();
		$importContents->setContentType( ImportContents::CONTENT_TEXT );
		$importContents->setName( 'Foo' );
		$importContents->setOptions( [ 'replaceable' => [ 'LAST_EDITOR' => 'IS_IMPORTER' ] ] );

		$instance->create( $importContents );
	}

	public function testCreate_ReplaceableOnCreator_WithNoAvailableUser() {
		$this->connection->expects( $this->once() )
			->method( 'onTransactionCommitOrIdle' )
			->willReturnCallback( static function ( $callback ) {
				return call_user_func( $callback );
			}
			);

		$status = $this->getMockBuilder( PageUpdateStatus::class )
			->disableOriginalConstructor()
			->getMock();

		$status->expects( $this->any() )
			->method( 'isOK' )
			->willReturn( true );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->any() )
			->method( 'exists' )
			->willReturn( false );

		$title->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->any() )
			->method( 'getContentModel' )
			->willReturn( CONTENT_MODEL_TEXT );

		$page = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$page->expects( $this->once() )
			->method( 'doUserEditContent' )
			->willReturn( $status );

		$page->expects( $this->atLeastOnce() )
			->method( 'getCreator' )
			->willReturn( null );

		$this->titleFactory->expects( $this->atLeastOnce() )
			->method( 'makeTitleSafe' )
			->willReturn( $title );

		$this->wikiPageFactory->expects( $this->atLeastOnce() )
			->method( 'newFromTitle' )
			->willReturn( $page );

		$instance = new TextContentCreator(
			$this->titleFactory,
			$this->connection,
			$this->wikiPageFactory
		);

		$instance->setMessageReporter(
			$this->messageReporter
		);

		$importContents = new ImportContents();
		$importContents->setContentType( ImportContents::CONTENT_TEXT );
		$importContents->setName( 'Foo' );
		$importContents->setOptions( [ 'replaceable' => [ 'LAST_EDITOR' => 'IS_IMPORTER' ] ] );

		$instance->create( $importContents );
	}

}
