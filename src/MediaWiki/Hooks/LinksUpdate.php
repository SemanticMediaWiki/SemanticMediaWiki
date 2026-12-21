<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Hook\LinksUpdateHook;
use SMW\MediaWiki\PurgedPages;

/**
 * LinksUpdate is called at the start of LinksUpdate::doUpdate()
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/LinksUpdate
 *
 * @license GPL-2.0-or-later
 * @since 7.5.1
 */
class LinksUpdate implements LinksUpdateHook {

	/**
	 * @since 7.5.1
	 */
	public function __construct( private readonly PurgedPages $purgedPages ) {
	}

	/**
	 * @since 7.5.1
	 */
	public function onLinksUpdate( $linksUpdate ) {
		$revision = $linksUpdate->getRevisionRecord();

		if ( $revision !== null ) {
			$this->purgedPages->addOutput( $linksUpdate->getTitle(), $revision->getId(), $linksUpdate->getParserOutput() );
		}
	}

}
