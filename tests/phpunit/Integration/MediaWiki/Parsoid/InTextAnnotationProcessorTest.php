<?php

namespace SMW\Tests\Integration\MediaWiki\Parsoid;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Parsoid\Parsoid;

/**
 * @covers \SMW\MediaWiki\Parsoid\InTextAnnotationProcessor
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class InTextAnnotationProcessorTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		if ( version_compare( Parsoid::version(), '0.24', '<' ) ) {
			$this->markTestSkipped( 'SMW reads Parsoid output from Parsoid 0.24 (MediaWiki 1.47) on' );
		}
	}

	public function testAnnotationInExtensionOutputKeepsItsWikitextWhenVisualEditorSaves() {
		$wikitext = "<gallery>\nFile:Example.jpg|[[Has text::Caption]]\n</gallery>";

		$this->assertStringContainsString( '[[Has text::Caption]]', $this->roundTrip( $wikitext ) );
	}

	private function roundTrip( string $wikitext ): string {
		$title = Title::newFromText( 'InTextAnnotationProcessorTest' );
		$this->editPage( $title, $wikitext );

		$services = MediaWikiServices::getInstance();
		$parsoid = new Parsoid( $services->getParsoidSiteConfig(), $services->getParsoidDataAccess() );
		$pageConfig = $services->getParsoidPageConfigFactory()->createFromParserOptions(
			ParserOptions::newFromAnon(),
			$title,
			$services->getRevisionLookup()->getRevisionByTitle( $title )
		);
		$html = $parsoid->wikitext2html(
			$pageConfig,
			[ 'pageBundle' => false, 'wrapSections' => false, 'body_only' => false ],
			$headers,
			new ParserOutput()
		);

		return $parsoid->html2wikitext( $pageConfig, $html, [] );
	}

}
