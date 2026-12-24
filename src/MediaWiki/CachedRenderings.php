<?php

namespace SMW\MediaWiki;

use MediaWiki\Parser\ParserOutput;
use WeakMap;

/**
 * The renderings that the request saved to the parser cache
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class CachedRenderings {

	private WeakMap $parserOutputs;

	public function __construct() {
		$this->parserOutputs = new WeakMap();
	}

	public function add( ParserOutput $parserOutput ): void {
		$this->parserOutputs[$parserOutput] = true;
	}

	public function contains( ParserOutput $parserOutput ): bool {
		return isset( $this->parserOutputs[$parserOutput] );
	}

}
