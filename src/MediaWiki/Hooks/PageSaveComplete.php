<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Storage\Hook\PageSaveCompleteHook;
use SMW\Protection\SavedRevisions;

/**
 * Hook: PageSaveComplete, called after a page is saved, null edits included. Records who saved the revision, so
 * that its store update may change the page's protection, and LinksUpdateComplete knows a null edit from a job.
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/PageSaveComplete
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class PageSaveComplete implements PageSaveCompleteHook {

	/**
	 * @since 7.5.0
	 */
	public function __construct(
		private readonly SavedRevisions $savedRevisions,
	) {
	}

	/**
	 * @since 7.5.0
	 */
	public function onPageSaveComplete( $wikiPage, $user, $summary, $flags, $revisionRecord, $editResult ) {
		// From MediaWiki 1.44, protecting, moving or re-uploading a page saves a revision too. That is not a save of
		// the page, so it must not let an annotation from a template change the protection of a page an admin moves.
		if ( defined( 'EDIT_IMPLICIT' ) && ( $flags & constant( 'EDIT_IMPLICIT' ) ) ) {
			return;
		}

		$this->savedRevisions->add( $revisionRecord->getId(), $user );
	}

}
