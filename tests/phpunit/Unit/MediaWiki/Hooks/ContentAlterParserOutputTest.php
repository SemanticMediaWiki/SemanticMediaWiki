<?php

namespace SMW\Tests\Unit\MediaWiki\Hooks;

use MediaWiki\Content\WikitextContent;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Hooks\ContentAlterParserOutput;
use SMW\MediaWiki\Outputs;
use SMW\MediaWiki\PageCompleter;
use SMW\MediaWiki\ParsoidUse;

/**
 * @covers \SMW\MediaWiki\Hooks\ContentAlterParserOutput
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class ContentAlterParserOutputTest extends TestCase {

	public function testAddsTheModulesSmwRequiredToParsoidOutput() {
		$page = new ParserOutput();
		$page->setOutputFlag( 'use-parsoid' );
		Outputs::requireStyle( 'ext.smw.test.styles' );

		$this->newContentAlterParserOutput()->onContentAlterParserOutput( new WikitextContent( '' ), $this->title(), $page );

		$this->assertContains( 'ext.smw.test.styles', $page->getModuleStyles() );
	}

	private function title(): Title {
		return Title::makeTitle( NS_MAIN, 'ContentAlterParserOutputTest' );
	}

	private function newContentAlterParserOutput(): ContentAlterParserOutput {
		return new ContentAlterParserOutput(
			$this->createStub( PageCompleter::class ),
			$this->createStub( ParsoidUse::class )
		);
	}

}
