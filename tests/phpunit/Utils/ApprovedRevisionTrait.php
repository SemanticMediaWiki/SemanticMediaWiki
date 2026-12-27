<?php

namespace SMW\Tests\Utils;

use MediaWiki\Revision\RevisionRecord;

/**
 * For integration tests that extend SMWIntegrationTestCase
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
trait ApprovedRevisionTrait {

	/**
	 * What SemanticApprovedRevs does for a page whose latest revision is not approved
	 */
	private function approveOnly( RevisionRecord $revision ): void {
		$this->setTemporaryHook(
			'SMW::RevisionGuard::ChangeRevision',
			static function ( $title, &$selected ) use ( $revision ): void {
				$selected = $revision;
			},
			false
		);
		$this->setTemporaryHook(
			'SMW::RevisionGuard::IsApprovedRevision',
			static fn ( $title, $revisionId ): bool => $revisionId === $revision->getId(),
			false
		);
	}

}
