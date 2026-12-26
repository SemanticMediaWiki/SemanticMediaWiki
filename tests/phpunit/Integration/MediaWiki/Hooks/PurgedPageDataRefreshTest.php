<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Content\WikitextContent;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataValues\TypesValue;
use SMW\MediaWiki\Jobs\ParserCachePurgeJob;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\WebRequestsTrait;
use Wikimedia\Parsoid\Parsoid;
use WikiPage as MediaWikiPage;

/**
 * Needs the database: a purge, the job queue and the store run as they do in a wiki.
 *
 * @covers \SMW\MediaWiki\Hooks\ArticlePurge
 * @covers \SMW\MediaWiki\Hooks\LinksUpdate
 * @covers \SMW\MediaWiki\Hooks\LinksUpdateComplete
 * @covers \SMW\MediaWiki\Hooks\ParserCacheSaveComplete
 * @covers \SMW\MediaWiki\Hooks\ParserAfterTidy
 * @covers \SMW\MediaWiki\PageCompleter
 * @covers \SMW\MediaWiki\PurgedPages
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class PurgedPageDataRefreshTest extends SMWIntegrationTestCase {

	use WebRequestsTrait;

	private const VALUE_PROPERTY = 'Has purge refresh value';

	protected function setUp(): void {
		parent::setUp();

		ApplicationFactory::getInstance()->getSettings()->set( 'smwgEnableUpdateJobs', true );
		ApplicationFactory::getInstance()->getSettings()->set( 'smwgAutoRefreshOnPurge', true );

		$this->reseatHookHandlers();
	}

	protected function tearDown(): void {
		ApplicationFactory::getInstance()->clear();
		$this->reseatHookHandlers();

		parent::tearDown();
	}

	public function testPurgeReplacesOutdatedDataWithThePageData(): void {
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]] [[Category:Purge refresh own]]' );
		$this->storeOtherData( $title, 'Outdated' );

		$this->purge( $title );

		$this->assertSame( [ 'Own' ], $this->storedValues( $title ) );
		$this->assertSame( [ 'Purge refresh own' ], $this->storedCategories( $title ) );
	}

	/**
	 * Parse-time store writes were skipped on the command line, so this cannot fail for them
	 * under PHPUnit.
	 */
	public function testParsingOtherTextUnderThePurgedTitleLeavesThePageData(): void {
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]] [[Category:Purge refresh own]]' );

		$this->purge( $title );
		$this->parseUnderTitle( $title, '[[' . self::VALUE_PROPERTY . '::Other]] [[Category:Purge refresh other]]' );
		$this->runPendingUpdatesAndJobs();

		$this->assertSame( [ 'Own' ], $this->storedValues( $title ) );
		$this->assertSame( [ 'Purge refresh own' ], $this->storedCategories( $title ) );
	}

	public function testParsoidRenderOfOtherTextUnderThePurgedTitleLeavesThePageData(): void {
		if ( version_compare( Parsoid::version(), '0.24', '<' ) ) {
			$this->markTestSkipped( 'SMW reads Parsoid output from Parsoid 0.24 (MediaWiki 1.47) on' );
		}

		$this->overrideConfigValues( [ 'UseParsoidParser' => true, 'UseParsoidLinksUpdate' => null ] );
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]] [[Category:Purge refresh own]]' );

		$this->purge( $title );
		$this->renderWithParsoidUnderTitle( $title, '[[' . self::VALUE_PROPERTY . '::Other]] [[Category:Purge refresh other]]' );
		$this->runPendingUpdatesAndJobs();

		$this->assertSame( [ 'Own' ], $this->storedValues( $title ) );
		$this->assertSame( [ 'Purge refresh own' ], $this->storedCategories( $title ) );
	}

	public function testPurgeReplacesOutdatedDataWithoutWaitingForTheJobQueue(): void {
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]]' );
		$this->storeOtherData( $title, 'Outdated' );

		$this->getServiceContainer()->getWikiPageFactory()->newFromTitle( $title )->doPurge();
		DeferredUpdates::doUpdates();

		$this->assertSame( [ 'Own' ], $this->storedValues( $title ) );
	}

	public function testPurgeStartsChangePropagationForAnOutdatedPropertySpecification(): void {
		$property = $this->getNonexistingTestPage( Title::makeTitle( SMW_NS_PROPERTY, 'Purge refresh specification' ) );
		$this->editPage( $property, '[[Has type::Text]]' );
		$this->runPendingUpdatesAndJobs();

		$outdatedSpecification = new SemanticData( WikiPage::newFromTitle( $property->getTitle() ) );
		$outdatedSpecification->addPropertyObjectValue(
			new Property( '_TYPE' ),
			TypesValue::newFromTypeId( '_wpg' )->getDataItem()
		);
		$this->getStore()->updateData( $outdatedSpecification );

		$property->doPurge();
		DeferredUpdates::doUpdates();

		$this->assertSame(
			1,
			$this->getServiceContainer()->getJobQueueGroup()->get( 'smw.changePropagationDispatch' )->getSize()
		);
	}

	public function testPurgeWithLinksUpdateReplacesOutdatedDataWithThePageData(): void {
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]] [[Category:Purge refresh own]]' );
		$this->storeOtherData( $title, 'Outdated' );

		$this->purgeWithLinksUpdateUntilTheResponse( $title );
		$this->finishTheRequest();

		$this->assertSame( [ 'Own' ], $this->storedValues( $title ) );
		$this->assertSame( [ 'Purge refresh own' ], $this->storedCategories( $title ) );
	}

	public function testPurgeWithLinksUpdateParsesThePageOnce(): void {
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]]' );
		$parses = 0;
		$this->countParses( $parses );

		$this->purgeWithLinksUpdateUntilTheResponse( $title );
		$this->finishTheRequest();

		$this->assertSame( 1, $parses );
	}

	public function testPurgeWithLinksUpdateStoresAPageThatUsesATemplateOnce(): void {
		$this->editPage( Title::makeTitle( NS_TEMPLATE, 'Purge refresh value' ), '[[' . self::VALUE_PROPERTY . '::{{{1}}}]]' );
		$title = $this->createPage( __METHOD__, '{{Purge refresh value|Own}}' );
		$storeUpdates = 0;
		$this->countStoreUpdates( $storeUpdates );

		$this->purgeWithLinksUpdateUntilTheResponse( $title );
		$this->finishTheRequest();

		$this->assertSame( 1, $storeUpdates );
	}

	public function testParserCachePurgeJobParsesThePageOnce(): void {
		// Integration tests run without a parser cache, which wikis have
		$this->overrideConfigValue( MainConfigNames::ParserCacheType, CACHE_HASH );
		$this->reseatHookHandlers();
		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]]' );
		$parses = 0;
		$this->countParses( $parses );

		$this->getServiceContainer()->getJobQueueGroup()->push( new ParserCachePurgeJob( $title ) );
		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.parserCachePurgeJob' ] );

		$this->assertSame( 1, $parses );
	}

	public function testPurgeWithLinksUpdateStoresTheDataOfTheApprovedRevision(): void {
		$page = $this->createPageWithAnApprovedOlderRevision( __METHOD__ );

		$this->purgeWithLinksUpdateUntilTheResponse( $page );
		$this->finishTheRequest();

		$this->assertSame( [ 'Approved' ], $this->storedValues( $page->getTitle() ) );
	}

	public function testPurgeStoresTheDataOfTheApprovedRevision(): void {
		$page = $this->createPageWithAnApprovedOlderRevision( __METHOD__ );

		$this->purgeUntilTheResponse( $page );
		$this->finishTheRequest();

		$this->assertSame( [ 'Approved' ], $this->storedValues( $page->getTitle() ) );
	}

	public function testPurgeOfAPageWhoseApprovedRevisionIsNotItsLatestRespondsWithoutParsing(): void {
		$page = $this->createPageWithAnApprovedOlderRevision( __METHOD__ );
		$parses = 0;
		$this->countParses( $parses );

		$this->purgeUntilTheResponse( $page );
		$parsesBeforeTheResponse = $parses;
		$this->finishTheRequest();

		$this->assertSame( 0, $parsesBeforeTheResponse );
	}

	public function testPurgeLeavesTheDataAsItIsWhenAutoRefreshOnPurgeIsOff(): void {
		ApplicationFactory::getInstance()->getSettings()->set( 'smwgAutoRefreshOnPurge', false );
		$this->reseatHookHandlers();

		$title = $this->createPage( __METHOD__, '[[' . self::VALUE_PROPERTY . '::Own]]' );
		$this->storeOtherData( $title, 'Outdated' );

		$this->purge( $title );

		$this->assertSame( [ 'Outdated' ], $this->storedValues( $title ) );
	}

	private function createPage( string $name, string $text ): Title {
		$page = $this->getNonexistingTestPage( $name );
		$this->editPage( $page, $text );
		$this->runPendingUpdatesAndJobs();

		return $page->getTitle();
	}

	private function storeOtherData( Title $title, string $value ): void {
		$semanticData = new SemanticData( WikiPage::newFromTitle( $title ) );
		$semanticData->addPropertyObjectValue(
			Property::newFromUserLabel( self::VALUE_PROPERTY ),
			new WikiPage( $value, NS_MAIN )
		);

		$this->getStore()->updateData( $semanticData );
	}

	private function purge( Title $title ): void {
		$this->getServiceContainer()->getWikiPageFactory()->newFromTitle( $title )->doPurge();
		$this->runPendingUpdatesAndJobs();
	}

	private function createPageWithAnApprovedOlderRevision( string $name ): MediaWikiPage {
		$page = $this->getNonexistingTestPage( $name );
		$approved = $this->editPage( $page, '[[' . self::VALUE_PROPERTY . '::Approved]]' )->getNewRevision();
		$this->editPage( $page, '[[' . self::VALUE_PROPERTY . '::Latest]]' );
		$this->runPendingUpdatesAndJobs();
		$this->approveOnly( $approved );

		return $page;
	}

	private function countStoreUpdates( int &$storeUpdates ): void {
		$this->setTemporaryHook( 'SMW::Store::AfterDataUpdateComplete', static function () use ( &$storeUpdates ): void {
			$storeUpdates++;
		}, false );
	}

	/**
	 * What SemanticApprovedRevs does for a page whose latest revision is not approved
	 */
	private function approveOnly( RevisionRecord $revision ): void {
		$this->setTemporaryHook(
			'SMW::RevisionGuard::ChangeRevision',
			static function ( $title, &$selected ) use ( $revision ): void {
				$selected = $revision;
			},
			false
		);
		$this->setTemporaryHook(
			'SMW::RevisionGuard::IsApprovedRevision',
			static fn ( $title, $revisionId ): bool => $revisionId === $revision->getId(),
			false
		);
	}

	private function parseUnderTitle( Title $title, string $text ): void {
		$this->getServiceContainer()->getParserFactory()->create()->parse(
			$text,
			$title,
			ParserOptions::newFromAnon()
		);
	}

	private function renderWithParsoidUnderTitle( Title $title, string $text ): void {
		$parserOptions = ParserOptions::newFromAnon();
		$parserOptions->setUseParsoid();

		$this->getServiceContainer()->getContentRenderer()->getParserOutput(
			new WikitextContent( $text ),
			$title,
			null,
			$parserOptions
		);
	}

	private function runPendingUpdatesAndJobs(): void {
		DeferredUpdates::doUpdates();
		$this->runJobs( [ 'minJobs' => 0 ] );
	}

	/**
	 * @return string[]
	 */
	private function storedValues( Title $title ): array {
		return $this->storedPageNames( $title, Property::newFromUserLabel( self::VALUE_PROPERTY ) );
	}

	/**
	 * @return string[]
	 */
	private function storedCategories( Title $title ): array {
		return $this->storedPageNames( $title, new Property( '_INST' ) );
	}

	/**
	 * @return string[]
	 */
	private function storedPageNames( Title $title, Property $property ): array {
		$values = $this->getStore()->getPropertyValues( WikiPage::newFromTitle( $title ), $property );

		return array_values( array_map(
			static fn ( WikiPage $page ): string => $page->getTitle()->getText(),
			$values
		) );
	}

}
