<?php

namespace SMW\Protection;

use MediaWiki\User\UserIdentity;

/**
 * The users who saved revisions in the current request, null edits included, each until the store update of that
 * save takes it.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class SavedRevisions {

	/**
	 * @var UserIdentity[] by revision ID
	 */
	private array $savedBy = [];

	/**
	 * @since 7.5.0
	 */
	public function add( int $revisionId, UserIdentity $user ): void {
		$this->savedBy[$revisionId] = $user;
	}

	/**
	 * @since 7.5.3
	 */
	public function contains( int $revisionId ): bool {
		return isset( $this->savedBy[$revisionId] );
	}

	/**
	 * @since 7.5.0
	 */
	public function takeSavedBy( int $revisionId ): ?UserIdentity {
		$user = $this->savedBy[$revisionId] ?? null;
		unset( $this->savedBy[$revisionId] );

		return $user;
	}

}
