<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Json\JsonCodec;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Blob;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\PageRendering;
use SMW\MediaWiki\PurgedPages;
use SMW\ParserData;
use SMW\Query\Language\NamespaceDescription;
use SMW\Query\Query;
use SMW\Store;

/**
 * @covers \SMW\MediaWiki\PurgedPages
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 7.5.1
 */
class PurgedPagesTest extends TestCase {

	public function testTakesTheDataRenderedFromTheRevision(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );

		$this->assertEquals( $this->newSemanticData(), $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 ) );
	}

	public function testTakesTheDataAsItWasWhenAdded(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$semanticData = $this->newSemanticData();
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $semanticData ) );
		$semanticData->setOption( SemanticData::OPT_CHECK_REMNANT_ENTITIES, true );

		$this->assertEquals( $this->newSemanticData(), $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 ) );
	}

	public function testTakesNoDataRenderedFromAnotherRevision(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );

		$this->assertNull( $purgedPages->takeData( $this->newTitle( 'Purged' ), 41 ) );
	}

	public function testTakesTheDataOnce(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );
		$purgedPages->takeData( $this->newTitle( 'Purged' ), 42 );

		$this->assertNull( $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 ) );
	}

	public function testKeepsNoDataOfAPageThatWasNotPurged(): void {
		$purgedPages = $this->newPurgedPages( 'Help:Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );

		$this->assertNull( $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 ) );
	}

	public function testKeepsNoOutputWithoutData(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, new ParserOutput() );

		$this->assertNull( $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 ) );
	}

	public function testRefreshStoresTheDataOfTheOutputItTookTheDataFrom(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$parserOutput = $this->newParserOutput( $this->newSemanticData() );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $parserOutput );
		$purgedPages->takeData( $this->newTitle( 'Purged' ), 42 );

		$this->assertTrue( $purgedPages->refreshStoresDataOf( $parserOutput ) );
	}

	public function testRefreshStoresNoDataOfAnOutputBeforeTakingIt(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$parserOutput = $this->newParserOutput( $this->newSemanticData() );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $parserOutput );

		$this->assertFalse( $purgedPages->refreshStoresDataOf( $parserOutput ) );
	}

	public function testKeepsTheRenderingOfAnOutputThatMediaWikiCached(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$parserOutput = $this->newParserOutput( $this->newSemanticData() );
		PageRendering::addQuery( $parserOutput, new Query( new NamespaceDescription( NS_MAIN ) ), $this->createStub( Store::class ) );
		$purgedPages->addCachedOutput( $this->newTitle( 'Purged' ), 42, $parserOutput );

		$this->assertEquals( PageRendering::fromParserOutput( $parserOutput ), $purgedPages->cachedRendering( $this->newTitle( 'Purged' ) ) );
	}

	public function testKeepsNoRenderingOfAnOutputThatMediaWikiDidNotCache(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );

		$this->assertNull( $purgedPages->cachedRendering( $this->newTitle( 'Purged' ) ) );
	}

	public function testKeepsTheRenderingWhenTheLinksUpdateGetsTheCachedOutput(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$parserOutput = $this->newParserOutput( $this->newSemanticData() );
		$purgedPages->addCachedOutput( $this->newTitle( 'Purged' ), 42, $parserOutput );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $parserOutput );

		$this->assertNotNull( $purgedPages->cachedRendering( $this->newTitle( 'Purged' ) ) );
	}

	public function testTakesEmptyDataOfACachedOutputWithoutData(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addCachedOutput( $this->newTitle( 'Purged' ), 42, new ParserOutput() );

		$this->assertTrue( $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 )->isEmpty() );
	}

	public function testTakesTheDataOfARendering(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addRendering( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );

		$this->assertEquals( $this->newSemanticData(), $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 ) );
	}

	public function testTakesEmptyDataOfARenderingWithoutData(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addRendering( $this->newTitle( 'Purged' ), 42, new ParserOutput() );

		$this->assertTrue( $purgedPages->takeData( $this->newTitle( 'Purged' ), 42 )->isEmpty() );
	}

	public function testKeepsTheCachedRenderingOfARenderingThatMediaWikiCached(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$parserOutput = $this->newParserOutput( $this->newSemanticData() );
		$purgedPages->addCachedOutput( $this->newTitle( 'Purged' ), 42, $parserOutput );
		$purgedPages->addRendering( $this->newTitle( 'Purged' ), 42, $parserOutput );

		$this->assertNotNull( $purgedPages->cachedRendering( $this->newTitle( 'Purged' ) ) );
	}

	public function testKnowsWhichRevisionsWereRenderedSinceThePurge(): void {
		$purgedPages = $this->newPurgedPages( 'Purged' );
		$purgedPages->addOutput( $this->newTitle( 'Purged' ), 42, $this->newParserOutput( $this->newSemanticData() ) );

		$this->assertSame(
			[ false, true, false ],
			[
				$purgedPages->hasRendering( $this->newTitle( 'Purged' ), 41 ),
				$purgedPages->hasRendering( $this->newTitle( 'Purged' ), 42 ),
				$purgedPages->hasRendering( $this->newTitle( 'Purged' ), 43 )
			]
		);
	}

	private function newPurgedPages( string $purgedPrefixedDBkey ): PurgedPages {
		$purgedPages = new PurgedPages( new JsonCodec() );
		$purgedPages->add( $this->newTitle( $purgedPrefixedDBkey ) );

		return $purgedPages;
	}

	private function newTitle( string $prefixedDBkey ): Title {
		$title = $this->createStub( Title::class );
		$title->method( 'getPrefixedDBkey' )->willReturn( $prefixedDBkey );

		return $title;
	}

	private function newParserOutput( SemanticData $semanticData ): ParserOutput {
		$parserOutput = new ParserOutput();
		$parserOutput->setExtensionData( ParserData::DATA_ID, $semanticData );

		return $parserOutput;
	}

	private function newSemanticData(): SemanticData {
		$semanticData = new SemanticData( new WikiPage( 'Purged', NS_MAIN ) );
		$semanticData->addPropertyObjectValue( new Property( 'Has value' ), new Blob( 'Own' ) );

		return $semanticData;
	}

}
