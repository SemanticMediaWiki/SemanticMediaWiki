<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Content\Hook\ContentAlterParserOutputHook;
use SMW\MediaWiki\Outputs;
use SMW\MediaWiki\PageCompleter;
use SMW\MediaWiki\ParsoidUse;
use SMW\ParserData;

/**
 * Completes a page's ParserOutput after either parser: Parsoid gives each
 * top-level call of a page its own ParserOutput, and runs none of the legacy
 * parser's page hooks.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class ContentAlterParserOutput implements ContentAlterParserOutputHook {

	public function __construct(
		private readonly PageCompleter $pageCompleter,
		private readonly ParsoidUse $parsoidUse,
	) {
	}

	public function onContentAlterParserOutput( $content, $title, $parserOutput ) {
		ParserData::mergeParts( $title, $parserOutput );

		if ( !$parserOutput->getOutputFlag( 'use-parsoid' ) ) {
			return;
		}

		Outputs::commitToParserOutput( $parserOutput );

		// VisualEditor and REST HTML use Parsoid also where links updates do not
		$this->pageCompleter->completeParsoidOutput( $title, $content, $parserOutput, $this->parsoidUse->forLinksUpdates() );
	}

}
