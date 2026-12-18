<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Content\Hook\ContentAlterParserOutputHook;
use SMW\ParserData;

/**
 * Merges the data of a page's ParserOutputs: Parsoid gives each top-level call
 * of a page its own ParserOutput.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class ContentAlterParserOutput implements ContentAlterParserOutputHook {

	public function onContentAlterParserOutput( $content, $title, $parserOutput ) {
		ParserData::mergeParts( $title, $parserOutput );
	}

}
