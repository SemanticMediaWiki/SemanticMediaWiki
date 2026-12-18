<?php

namespace SMW\MediaWiki;

use MediaWiki\Config\Config;
use MediaWiki\Parser\Parser;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.4.1
 */
class ParsoidUse {

	public function __construct(
		private readonly Config $mainConfig
	) {
	}

	public function forRendering(): bool {
		// The settings exist from MediaWiki 1.47
		return $this->mainConfig->has( 'UseParsoidParser' )
			&& $this->mainConfig->get( 'UseParsoidParser' );
	}

	/**
	 * Whether $parser is the legacy parser that Parsoid expands a page's
	 * templates and extension tags with, from MediaWiki 1.47 on
	 *
	 * @since 7.5.0
	 */
	public static function isFragmentParser( Parser $parser ): bool {
		return method_exists( $parser, 'useParsoidFragments' ) && $parser->useParsoidFragments();
	}

	public function forLinksUpdates(): bool {
		return $this->mainConfig->has( 'UseParsoidLinksUpdate' )
			&& ( $this->mainConfig->get( 'UseParsoidLinksUpdate' ) ?? $this->forRendering() );
	}

}
