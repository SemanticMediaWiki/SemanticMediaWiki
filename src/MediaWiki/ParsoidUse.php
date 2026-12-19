<?php

namespace SMW\MediaWiki;

use MediaWiki\Parser\Parser;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.4.1
 */
class ParsoidUse {

	/**
	 * Whether $parser is the legacy parser that Parsoid expands a page's
	 * templates and extension tags with, from MediaWiki 1.47 on
	 *
	 * @since 7.5.0
	 */
	public static function isFragmentParser( Parser $parser ): bool {
		return method_exists( $parser, 'useParsoidFragments' ) && $parser->useParsoidFragments();
	}

}
