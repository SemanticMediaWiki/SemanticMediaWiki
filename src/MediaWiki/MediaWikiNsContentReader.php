<?php

namespace SMW\MediaWiki;

use MediaWiki\Content\TextContent;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use Wikimedia\Rdbms\IDBAccessObject;

/**
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class MediaWikiNsContentReader {

	use RevisionGuardAwareTrait;

	private bool $skipMessageCache = false;

	/**
	 * @since 2.3
	 */
	public function skipMessageCache(): void {
		$this->skipMessageCache = true;
	}

	/**
	 * @since 2.2
	 */
	public function read( string $name ): string {
		$content = '';

		if ( !$this->skipMessageCache && wfMessage( $name )->exists() ) {
			$content = wfMessage( $name )->inContentLanguage()->text();
		}

		if ( $content === '' ) {
			$content = $this->readFromDatabase( $name );
		}

		return $content;
	}

	private function readFromDatabase( string $name ) {
		$title = Title::makeTitleSafe( NS_MEDIAWIKI, ucfirst( $name ) );

		if ( $title === null ) {
			return '';
		}

		$revision = $this->revisionGuard->newRevisionFromTitle(
			$title, false, IDBAccessObject::READ_LATEST
		);

		if ( $revision === null ) {
			return '';
		}

		$content = $revision->getContent( SlotRecord::MAIN );

		return $content instanceof TextContent ? $content->getText() : '';
	}

}
