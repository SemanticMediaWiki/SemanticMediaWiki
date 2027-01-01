<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Title\Title;
use SMW\MediaWiki\PageCompleter;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @group semantic-mediawiki
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since   2.1
 *
 * @author mwjames
 */
class ParserAfterTidyIntegrationTest extends SMWIntegrationTestCase {

	public function testNonParseForInvokedMessageParse() {
		$pageCompleter = $this->createMock( PageCompleter::class );

		$pageCompleter->method( 'hasPageData' )
			->willReturn( true );

		$pageCompleter->expects( $this->never() )
			->method( 'complete' );

		$this->setService( 'SMW.PageCompleter', $pageCompleter );

		wfMessage( 'properties' )->page( Title::makeTitle( NS_MAIN, 'Page with a message' ) )->parse();
	}

}
