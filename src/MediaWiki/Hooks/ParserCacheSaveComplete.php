<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Hook\ParserCacheSaveCompleteHook;
use SMW\MediaWiki\CachedRenderings;
use SMW\MediaWiki\PurgedPages;

/**
 * ParserCacheSaveComplete is called after a ParserOutput has been saved to the parser cache
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/ParserCacheSaveComplete
 *
 * @license GPL-2.0-or-later
 * @since 7.5.1
 */
class ParserCacheSaveComplete implements ParserCacheSaveCompleteHook {

	/**
	 * @since 7.5.1
	 */
	public function __construct(
		private readonly PurgedPages $purgedPages,
		private readonly CachedRenderings $cachedRenderings,
	) {
	}

	/**
	 * @since 7.5.1
	 */
	public function onParserCacheSaveComplete( $parserCache, $parserOutput, $title, $popts, $revId ) {
		$this->purgedPages->addCachedOutput( $title, $revId, $parserOutput );
		$this->cachedRenderings->add( $parserOutput );
	}

}
