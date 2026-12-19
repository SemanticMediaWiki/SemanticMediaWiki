<?php

namespace SMW\Tests\Unit;

use MediaWiki\Parser\ParserOutput;
use MediaWiki\Request\WebRequest;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\DependencyValidator;
use SMW\EventDispatcher\EventDispatcher;
use SMW\NamespaceExaminer;
use SMW\PostProcHandler;
use SMW\Query\Query;
use SMW\SQLStore\ChangeOp\ChangeDiff;
use SMW\SQLStore\ChangeOp\FieldChangeOp;
use SMW\SQLStore\ChangeOp\TableChangeOp;
use SMW\SQLStore\QueryDependency\DependencyLinksValidator;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \SMW\PostProcHandler
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class PostProcHandlerTest extends TestCase {

	private $parserOutput;
	private $cache;

	protected function setUp(): void {
		parent::setUp();

		$this->parserOutput = $this->createMock( ParserOutput::class );

		$this->cache = $this->createMock( BagOStuff::class );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			PostProcHandler::class,
			new PostProcHandler( $this->parserOutput, $this->cache )
		);
	}

	public function testGetHtmlOnCookie() {
		$this->parserOutput->expects( $this->once() )
			->method( 'getExtensionData' )
			->with( PostProcHandler::POST_EDIT_UPDATE )
			->willReturn( [ 'Bar' => true ] );

		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$title = $this->createMock( Title::class );

		$title->expects( $this->atLeastOnce() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->atLeastOnce() )
			->method( 'getLatestRevID' )
			->willReturn( 42 );

		$webRequest = $this->createMock( WebRequest::class );

		$webRequest->expects( $this->once() )
			->method( 'getCookie' )
			->willReturn( 'FakeCookie' );

		$this->assertStringContainsString(
			'<div class="smw-postproc" data-subject="Foo#0##" data-ref="[&quot;Bar&quot;]"></div>',
			$instance->getHtml( $title, $webRequest )
		);
	}

	public function testGetHtml_CheckQuery() {
		$this->cache->expects( $this->atLeastOnce() )
			->method( 'get' )
			->willReturn( true );

		$this->parserOutput->expects( $this->exactly( 2 ) )
			->method( 'getExtensionData' )
			->withConsecutive(
				[ $this->equalTo( PostProcHandler::POST_EDIT_UPDATE ) ],
				[ $this->equalTo( PostProcHandler::POST_EDIT_CHECK ) ]
			)
			->willReturnOnConsecutiveCalls(
				[ 'Bar' => true ],
				[ '["Foobar#",["Foo"]]' => true ]
			);

		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$instance->setOptions(
			[
				'check-query' => true
			]
		);

		$title = $this->createMock( Title::class );

		$title->expects( $this->atLeastOnce() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->atLeastOnce() )
			->method( 'getLatestRevID' )
			->willReturn( 42 );

		$webRequest = $this->createMock( WebRequest::class );

		$webRequest->expects( $this->once() )
			->method( 'getCookie' )
			->willReturn( 'FakeCookie' );

		$this->assertStringContainsString(
			'<div class="smw-postproc" data-subject="Foo#0##" data-ref="[&quot;Bar&quot;]" data-query="{&quot;Foobar#&quot;:[&quot;Foo&quot;]}"></div>',
			$instance->getHtml( $title, $webRequest )
		);
	}

	public function testGetHtml_DifferentExtensionData() {
		// inverse testing - Mocking the data to ensure that the html has DifferentExtensionData
		$this->cache->expects( $this->atLeastOnce() )
			->method( 'get' )
			->willReturn( true );

		$this->parserOutput->expects( $this->exactly( 2 ) )
			->method( 'getExtensionData' )
			->withConsecutive(
				[ $this->equalTo( PostProcHandler::POST_EDIT_UPDATE ) ],
				[ $this->equalTo( PostProcHandler::POST_EDIT_CHECK ) ]
			)
			->willReturnOnConsecutiveCalls(
				[ 'TestValue' => true ],
				[]
		);

		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$instance->setOptions(
			[
				'check-query' => true
			]
		);

		$title = $this->createMock( Title::class );

		$title->expects( $this->atLeastOnce() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->atLeastOnce() )
			->method( 'getLatestRevID' )
			->willReturn( 42 );

		$webRequest = $this->createMock( WebRequest::class );

		$webRequest->expects( $this->once() )
			->method( 'getCookie' )
			->willReturn( 'FakeCookie' );

		// Check that the returned HTML does not contain the expected data attributes - inverse testing
		$this->assertStringNotContainsString(
			'<div class="smw-postproc" data-subject="Foo#0##" data-ref="[&quot;Bar&quot;]" data-query="[&quot;Foobar&quot;]"></div>',
			$instance->getHtml( $title, $webRequest )
		);
	}

	public function testRunJobs() {
		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$instance->setOptions(
			[
				'run-jobs' => [ 'fooJob' => 2 ]
			]
		);

		$title = $this->createMock( Title::class );

		$title->expects( $this->atLeastOnce() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->atLeastOnce() )
			->method( 'getLatestRevID' )
			->willReturn( 42 );

		$webRequest = $this->createMock( WebRequest::class );

		$webRequest->expects( $this->once() )
			->method( 'getCookie' )
			->willReturn( 'FakeCookie' );

		$this->assertStringContainsString(
			'<div class="smw-postproc" data-subject="Foo#0##" data-jobs="{&quot;fooJob&quot;:2}"></div>',
			$instance->getHtml( $title, $webRequest )
		);
	}

	public function testPurgePageOnQueryDependency() {
		$this->parserOutput->expects( $this->any() )
			->method( 'getExtensionData' )
			->with( PostProcHandler::POST_EDIT_UPDATE )
			->willReturn( [ 'Bar' ] );

		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$instance->setOptions(
			[
				'run-jobs' => [ 'fooJob' => 2 ],
				'purge-page' => [ 'on-outdated-query-dependency' => true ]
			]
		);

		$title = $this->createMock( Title::class );

		$dependencyLinksValidator = $this->createMock( DependencyLinksValidator::class );
		$namespaceExaminer = $this->createMock( NamespaceExaminer::class );
		$eventDispatcher = $this->createMock( EventDispatcher::class );
		$dependencyValidator = new DependencyValidator(
			$namespaceExaminer,
			$dependencyLinksValidator,
			new HashBagOStuff(),
			3600,
			$eventDispatcher
		);
		$dependencyValidator->markTitle( $title );

		$title->expects( $this->atLeastOnce() )
			->method( 'getPrefixedDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$webRequest = $this->createMock( WebRequest::class );

		$this->assertStringContainsString(
			'<div class="smw-postproc page-purge" data-subject="#0##" data-title="Foo" data-msg="smw-purge-update-dependencies" data-forcelinkupdate="1"></div>',
			$instance->getHtml( $title, $webRequest )
		);
	}

	/**
	 * Reproduces the server-side condition behind #7044: as long as
	 * `hasLikelyOutdatedDependencies` remains true for a title (e.g. the
	 * update job backlog has not caught up yet), every subsequent view of
	 * that title keeps emitting the `.page-purge` div, one per request/reload.
	 * The client is therefore solely responsible for bounding how many
	 * reloads it performs (see ext.smw.util.purge.js).
	 */
	public function testPurgePageOnQueryDependency_RepeatedOnSuccessiveViews() {
		$this->parserOutput->expects( $this->any() )
			->method( 'getExtensionData' )
			->with( PostProcHandler::POST_EDIT_UPDATE )
			->willReturn( [ 'Bar' ] );

		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$instance->setOptions(
			[
				'purge-page' => [ 'on-outdated-query-dependency' => true ]
			]
		);

		$title = $this->createMock( Title::class );

		$dependencyLinksValidator = $this->createMock( DependencyLinksValidator::class );
		$namespaceExaminer = $this->createMock( NamespaceExaminer::class );
		$eventDispatcher = $this->createMock( EventDispatcher::class );
		$dependencyValidator = new DependencyValidator(
			$namespaceExaminer,
			$dependencyLinksValidator,
			new HashBagOStuff(),
			3600,
			$eventDispatcher
		);
		// Simulates the dependency remaining outdated across several distinct
		// requests (e.g. the update job has not run yet by the time of the
		// next reload).
		$dependencyValidator->markTitle( $title );

		$title->expects( $this->atLeastOnce() )
			->method( 'getPrefixedDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$webRequest = $this->createMock( WebRequest::class );

		// First view: emits the purge div (this is the same behaviour already
		// covered by testPurgePageOnQueryDependency).
		$firstHtml = $instance->getHtml( $title, $webRequest );

		// A second, independent view of the same title (simulating the reload
		// the client just performed) still finds the dependency outdated and
		// therefore emits the purge div again, unbounded on the server side.
		$secondHtml = $instance->getHtml( $title, $webRequest );

		$this->assertStringContainsString( 'page-purge', $firstHtml );
		$this->assertStringContainsString( 'page-purge', $secondHtml );
	}

	/**
	 * @dataProvider validPropertyKeyProvider
	 */
	public function testGetHtmlOnCookieAndValidChangeDiff( $key ) {
		$fieldChangeOp = $this->createMock( FieldChangeOp::class );

		$fieldChangeOp->expects( $this->any() )
			->method( 'get' )
			->willReturn( 42 );

		$tableChangeOp = $this->createMock( TableChangeOp::class );

		$tableChangeOp->expects( $this->any() )
			->method( 'getFieldChangeOps' )
			->willReturn( [ $fieldChangeOp ] );

		$changeDiff = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[ $tableChangeOp ],
			[],
			[ $key => 42 ]
		);

		$this->cache->expects( $this->once() )
			->method( 'get' )
			->willReturn( $changeDiff->serialize() );

		$this->parserOutput->expects( $this->once() )
			->method( 'getExtensionData' )
			->with( PostProcHandler::POST_EDIT_UPDATE )
			->willReturn( [ 'Bar' ] );

		$instance = new PostProcHandler(
			$this->parserOutput,
			$this->cache
		);

		$title = $this->createMock( Title::class );

		$title->expects( $this->atLeastOnce() )
			->method( 'getDBKey' )
			->willReturn( 'Foo' );

		$title->expects( $this->atLeastOnce() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$title->expects( $this->atLeastOnce() )
			->method( 'getLatestRevID' )
			->willReturn( 42 );

		$webRequest = $this->createMock( WebRequest::class );

		$webRequest->expects( $this->once() )
			->method( 'getCookie' )
			->willReturn( 'FakeCookie' );

		$this->assertStringContainsString(
			'<div class="smw-postproc" data-subject="Foo#0##" data-ref="[0]"></div>',
			$instance->getHtml( $title, $webRequest )
		);
	}

	/**
	 * @dataProvider queryProvider
	 */
	public function testAddUpdate( array $existing, int $expectedCount, $query ) {
		$parserOutput = $this->parserOutputWith( PostProcHandler::POST_EDIT_UPDATE, $existing );

		$instance = new PostProcHandler(
			$parserOutput,
			$this->cache
		);

		$instance->addUpdate( $query );

		$this->assertCount(
			$expectedCount,
			$parserOutput->getExtensionData( PostProcHandler::POST_EDIT_UPDATE )
		);
	}

	/**
	 * @dataProvider queryProvider
	 */
	public function testAddCheck( array $existing, int $expectedCount, $query ) {
		$parserOutput = $this->parserOutputWith( PostProcHandler::POST_EDIT_CHECK, $existing );

		$instance = new PostProcHandler(
			$parserOutput,
			$this->cache
		);

		$instance->setOptions(
			[
				'check-query' => true
			]
		);

		$instance->addCheck( $query );

		$this->assertCount(
			$expectedCount,
			$parserOutput->getExtensionData( PostProcHandler::POST_EDIT_CHECK )
		);
	}

	public function testUpdatesFromSeveralParserOutputsMergeIntoTheOneTheyAreCollectedIn() {
		$page = new ParserOutput();

		$this->parserOutputUpdatingQuery( 'Foo' )->collectMetadata( $page );
		$this->parserOutputUpdatingQuery( 'Bar' )->collectMetadata( $page );

		$this->assertCount( 2, $page->getExtensionData( PostProcHandler::POST_EDIT_UPDATE ) );
	}

	public function testChecksFromSeveralParserOutputsMergeIntoTheOneTheyAreCollectedIn() {
		$page = new ParserOutput();

		$this->parserOutputCheckingQuery( 'Foo' )->collectMetadata( $page );
		$this->parserOutputCheckingQuery( 'Bar' )->collectMetadata( $page );

		$this->assertCount( 2, $page->getExtensionData( PostProcHandler::POST_EDIT_CHECK ) );
	}

	public function testPostEditViewOfAnEditSavedInTheOlderFormatGetsNoQueryCheck() {
		$parserOutput = new ParserOutput();
		$parserOutput->setExtensionData( PostProcHandler::POST_EDIT_CHECK, [ 'Foobar#' => [ 'Foo' ] ] );
		$instance = new PostProcHandler( $parserOutput, $this->cache );
		$instance->setOptions( [ 'check-query' => true ] );

		$html = $instance->getHtml( $this->titleWithRevision(), $this->postEditRequest() );

		$this->assertStringNotContainsString( 'data-query', $html );
	}

	private function parserOutputWith( string $key, array $values ): ParserOutput {
		$parserOutput = new ParserOutput();

		foreach ( $values as $value ) {
			$parserOutput->appendExtensionData( $key, $value );
		}

		return $parserOutput;
	}

	private function parserOutputUpdatingQuery( string $condition ): ParserOutput {
		$parserOutput = new ParserOutput();
		( new PostProcHandler( $parserOutput, $this->cache ) )->addUpdate( $this->queryWithCondition( $condition ) );

		return $parserOutput;
	}

	private function parserOutputCheckingQuery( string $condition ): ParserOutput {
		$parserOutput = new ParserOutput();
		$postProcHandler = new PostProcHandler( $parserOutput, $this->cache );
		$postProcHandler->setOptions( [ 'check-query' => true ] );
		$postProcHandler->addCheck( $this->queryWithCondition( $condition ) );

		return $parserOutput;
	}

	private function queryWithCondition( string $condition ): Query {
		$query = $this->createStub( Query::class );
		$query->method( 'toArray' )->willReturn( [ $condition ] );

		return $query;
	}

	private function titleWithRevision(): Title {
		$title = $this->createStub( Title::class );
		$title->method( 'getDBKey' )->willReturn( 'Foo' );
		$title->method( 'getNamespace' )->willReturn( NS_MAIN );
		$title->method( 'getLatestRevID' )->willReturn( 42 );

		return $title;
	}

	private function postEditRequest(): WebRequest {
		$webRequest = $this->createStub( WebRequest::class );
		$webRequest->method( 'getCookie' )->willReturn( 'FakeCookie' );

		return $webRequest;
	}

	public function queryProvider() {
		$query = $this->createMock( Query::class );

		$query->expects( $this->any() )
			->method( 'toArray' )
			->willReturn( [ 'Foo' ] );

		$provider[] = [
			[],
			1,
			$query
		];

		$provider[] = [
			[ 'Bar' ],
			2,
			$query
		];

		return $provider;
	}

	public function validPropertyKeyProvider() {
		yield [
			'Foo'
		];

		yield [
			'_INST'
		];

		yield [
			'_ASK'
		];
	}

}
