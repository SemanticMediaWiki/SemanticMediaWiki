<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Content\WikitextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Parsoid\Parsoid;

/**
 * @covers \SMW\MediaWiki\Hooks\ContentAlterParserOutput
 * @covers \SMW\MediaWiki\PageCompleter
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class ContentAlterParserOutputIntegrationTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		if ( version_compare( Parsoid::version(), '0.24', '<' ) ) {
			$this->markTestSkipped( 'SMW reads Parsoid output from Parsoid 0.24 (MediaWiki 1.47) on' );
		}
	}

	/**
	 * @dataProvider factboxSwitchProvider
	 */
	public function testFactboxSwitchReachesTheFactbox( string $wikitext, string $magicWord ) {
		$this->assertSame( [ $magicWord ], $this->parsoidParse( $wikitext )->getExtensionData( 'smwmagicwords' ) );
	}

	public static function factboxSwitchProvider(): iterable {
		yield [ '[[Has text::Foo]] __SHOWFACTBOX__', 'SMW_SHOWFACTBOX' ];
		yield [ '[[Has text::Foo]] __NOFACTBOX__', 'SMW_NOFACTBOX' ];
	}

	public function testPageWithTextLoadsSmwStyles() {
		$this->assertContains( 'ext.smw.styles', $this->parsoidParse( 'Text' )->getModules() );
	}

	public function testInfoInsideAnAnnotationKeepsTheModulesOfTheQueriesBeforeIt() {
		$this->editPage( 'ContentAlterParserOutputIntegrationTest/data', '[[Category:ContentAlterParserOutputIntegrationTest]]' );

		$parserOutput = $this->parsoidParse(
			'{{#ask: [[Category:ContentAlterParserOutputIntegrationTest]] |format=table |class=datatable }} [[Has text::Some text {{#info:Details}}]]'
		);

		$this->assertContains( 'smw.tableprinter.datatable', $parserOutput->getModules() );
	}

	private function title(): Title {
		return $this->getExistingTestPage( 'ContentAlterParserOutputIntegrationTest' )->getTitle();
	}

	private function parsoidParse( string $wikitext ): ParserOutput {
		$parserOptions = ParserOptions::newFromAnon();
		$parserOptions->setUseParsoid();

		return MediaWikiServices::getInstance()->getContentRenderer()->getParserOutput(
			new WikitextContent( $wikitext ),
			$this->title(),
			null,
			$parserOptions
		);
	}

}
