<?php

namespace SMW\Tests\Unit\MediaWiki\Hooks;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Json\JsonCodec;
use MediaWiki\Page\ParserOutputAccess;
use MediaWiki\Parser\ParserOutput;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage as DIWikiPage;
use SMW\DataModel\SemanticData;
use SMW\EventDispatcher\EventDispatcher;
use SMW\MediaWiki\Hooks\ArticlePurge;
use SMW\MediaWiki\Jobs\ContentParserFactory;
use SMW\MediaWiki\Jobs\ParserDataFactory;
use SMW\MediaWiki\PurgedPages;
use SMW\MediaWiki\RevisionGuard;
use SMW\NamespaceExaminer;
use SMW\Parser\ContentParser;
use SMW\ParserData;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Settings;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\Mock\MockTitle;
use WikiPage;

/**
 * @covers \SMW\MediaWiki\Hooks\ArticlePurge
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class ArticlePurgeTest extends TestCase {

	private $applicationFactory;
	private $testEnvironment;
	private $eventDispatcher;

	protected function setUp(): void {
		parent::setUp();

		$this->applicationFactory = ApplicationFactory::getInstance();

		$settings = [
			'smwgMainCacheType' => 'hash'
		];

		$this->testEnvironment = new TestEnvironment( $settings );

		$this->eventDispatcher = $this->getMockBuilder( EventDispatcher::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function tearDown(): void {
		$this->applicationFactory->clear();
		$this->testEnvironment->tearDown();

		parent::tearDown();
	}

	/**
	 * @dataProvider titleDataProvider
	 */
	public function testProcess( $setup, $expected ) {
		$this->eventDispatcher->expects( $this->atLeastOnce() )
			->method( 'dispatch' )
			->with( 'InvalidateEntityCache' );

		$wikiPage = new WikiPage( $setup['title'] );

		$settings = $this->createMock( Settings::class );
		$settings->method( 'get' )
			->willReturnMap( [
				[ 'smwgAutoRefreshOnPurge', $setup['smwgAutoRefreshOnPurge'] ],
				[ 'smwgCheckForRemnantEntities', $setup['smwgCheckForRemnantEntities'] ?? 'purge' ],
				[ 'smwgFactboxFeatures', [ 'purge-refresh' ] ],
				[ 'smwgQueryResultCacheRefreshOnPurge', $setup['smwgQueryResultCacheRefreshOnPurge'] ],
			] );

		$store = $this->createMock( Store::class );

		$contentParser = $this->createStub( ContentParser::class );
		$contentParser->method( 'setRevision' )->willReturnSelf();
		$contentParser->method( 'parse' )->willReturnSelf();
		$contentParser->method( 'getOutput' )->willReturn( new ParserOutput() );

		$contentParserFactory = $this->createStub( ContentParserFactory::class );
		$contentParserFactory->method( 'newContentParser' )->willReturn( $contentParser );

		$semanticData = new SemanticData( DIWikiPage::newFromText( 'ArticlePurgeTest' ) );
		$storeUpdates = 0;

		$parserData = $this->createStub( ParserData::class );
		$parserData->method( 'getSemanticData' )->willReturn( $semanticData );
		$parserData->method( 'updateStore' )->willReturnCallback( static function () use ( &$storeUpdates ) {
			$storeUpdates++;
			return true;
		} );

		$parserDataFactory = $this->createStub( ParserDataFactory::class );
		$parserDataFactory->method( 'newParserData' )->willReturn( $parserData );

		$namespaceExaminer = $this->createStub( NamespaceExaminer::class );
		$namespaceExaminer->method( 'isSemanticEnabled' )
			->willReturn( $setup['semanticNamespace'] ?? true );

		$instance = new ArticlePurge(
			$store,
			$contentParserFactory,
			$parserDataFactory,
			$namespaceExaminer,
			$this->createStub( RevisionGuard::class ),
			new PurgedPages( new JsonCodec() ),
			$this->createStub( ParserOutputAccess::class ),
			$settings,
			$this->eventDispatcher
		);

		$this->assertTrue(
			$instance->onArticlePurge( $wikiPage )
		);

		DeferredUpdates::doUpdates();

		$this->assertSame(
			$expected['storeUpdates'],
			$storeUpdates
		);

		$this->assertSame(
			$expected['remnantEntityCheck'] ?? null,
			$semanticData->getOption( SemanticData::OPT_CHECK_REMNANT_ENTITIES )
		);
	}

	public function titleDataProvider() {
		$validIdTitle = MockTitle::buildMock( 'validIdTitle' );

		$validIdTitle->expects( $this->any() )
			->method( 'getArticleID' )
			->willReturn( 9999 );

		$validIdTitle->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$validIdTitle->expects( $this->any() )
			->method( 'canExist' )
			->willReturn( true );

		# 0 Page with an ID
		$provider[] = [
			[
				'title'  => $validIdTitle,
				'smwgAutoRefreshOnPurge'         => true,
				'smwgFactboxCacheRefreshOnPurge' => true,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 1,
				'remnantEntityCheck' => true,
			]
		];

		# 1 Disabled setting
		$validIdTitle = MockTitle::buildMock( 'Disabled' );

		$validIdTitle->expects( $this->any() )
			->method( 'getArticleID' )
			->willReturn( 9099 );

		$validIdTitle->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$validIdTitle->expects( $this->any() )
			->method( 'canExist' )
			->willReturn( true );

		$provider[] = [
			[
				'title'  => $validIdTitle,
				'smwgAutoRefreshOnPurge'         => false,
				'smwgFactboxCacheRefreshOnPurge' => false,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 0,
			]
		];

		// #2 No Id
		$nullIdTitle = MockTitle::buildMock( 'NullId' );

		$nullIdTitle->expects( $this->any() )
			->method( 'getArticleID' )
			->willReturn( 0 );

		$nullIdTitle->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_MAIN );

		$nullIdTitle->expects( $this->any() )
			->method( 'canExist' )
			->willReturn( true );

		$provider[] = [
			[
				'title'  => $nullIdTitle,
				'smwgAutoRefreshOnPurge'         => true,
				'smwgFactboxCacheRefreshOnPurge' => true,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 0,
			]
		];

		# 3 No Id
		$provider[] = [
			[
				'title'  => $nullIdTitle,
				'smwgAutoRefreshOnPurge'         => true,
				'smwgFactboxCacheRefreshOnPurge' => false,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 0,
			]
		];

		# 4 Schema page
		$schemaTitle = MockTitle::buildMock( 'Schema' );

		$schemaTitle->method( 'getArticleID' )
			->willReturn( 9199 );

		$schemaTitle->method( 'getNamespace' )
			->willReturn( SMW_NS_SCHEMA );

		$schemaTitle->method( 'canExist' )
			->willReturn( true );

		$provider[] = [
			[
				'title'  => $schemaTitle,
				'smwgAutoRefreshOnPurge'         => true,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 0,
			]
		];

		# 5 Page in a namespace without semantic links
		$provider[] = [
			[
				'title'  => $validIdTitle,
				'semanticNamespace' => false,
				'smwgAutoRefreshOnPurge'         => true,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 0,
			]
		];

		# 6 Remnant entity check on every update rather than on purge
		$provider[] = [
			[
				'title'  => $validIdTitle,
				'smwgCheckForRemnantEntities' => true,
				'smwgAutoRefreshOnPurge'         => true,
				'smwgQueryResultCacheRefreshOnPurge' => false
			],
			[
				'storeUpdates' => 1,
			]
		];

		return $provider;
	}

}
