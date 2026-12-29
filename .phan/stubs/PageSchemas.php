<?php

use MediaWiki\JobQueue\Job;

/**
 * The parts of the Page Schemas extension that SMW uses.
 */
class PSExtensionHandler {
}

class PSCreatePageJob extends Job {
	public function __construct( $title, $params = [], $id = 0 ) {
	}

	public function run() {
	}
}

class PageSchemas {
	/** @return mixed */
	public static function getValueFromObject( $object, $key ) {
	}
}
