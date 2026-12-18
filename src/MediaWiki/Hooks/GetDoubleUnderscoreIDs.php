<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Hook\GetDoubleUnderscoreIDsHook;
use MediaWiki\HookContainer\HookContainer;
use SMW\MediaWiki\MagicWordsFinder;

/**
 * Parsoid only treats the words in this list as behaviour switches.
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class GetDoubleUnderscoreIDs implements GetDoubleUnderscoreIDsHook {

	public function __construct(
		private readonly HookContainer $hookContainer,
	) {
	}

	public function onGetDoubleUnderscoreIDs( &$doubleUnderscoreIDs ) {
		array_push( $doubleUnderscoreIDs, ...MagicWordsFinder::getBehaviourSwitchIds( $this->hookContainer ) );
	}

}
