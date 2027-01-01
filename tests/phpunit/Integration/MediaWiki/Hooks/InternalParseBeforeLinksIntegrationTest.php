<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Title\Title;
use SMW\MediaWiki\Jobs\ParserDataFactory;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @group SMW
 * @group SMWExtension
 * @group semantic-mediawiki-integration
 * @group mediawiki-databaseless
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since   2.1
 *
 * @author mwjames
 */
class InternalParseBeforeLinksIntegrationTest extends SMWIntegrationTestCase {

	public function testNonParseForInvokedMessageParse() {
		$parserDataFactory = $this->createMock( ParserDataFactory::class );

		$parserDataFactory->expects( $this->never() )
			->method( 'newParserData' );

		$this->setService( 'SMW.ParserDataFactory', $parserDataFactory );

		wfMessage( 'properties' )->page( Title::makeTitle( NS_MAIN, 'Page with a message' ) )->parse();
	}

}
