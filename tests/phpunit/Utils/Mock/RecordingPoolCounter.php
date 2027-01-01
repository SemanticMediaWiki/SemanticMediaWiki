<?php

namespace SMW\Tests\Utils\Mock;

use MediaWiki\PoolCounter\PoolCounter;
use MediaWiki\Status\Status;

/**
 * Records the locks it is asked for, and refuses them when the pool is
 * configured with `refuse`.
 *
 * @license GPL-2.0-or-later
 * @since 7.6.0
 */
class RecordingPoolCounter extends PoolCounter {

	/** @var string[] */
	public static array $requestedKeys = [];

	public static bool $isLocked = false;

	private bool $refuse;

	public function __construct( array $conf, string $type, string $key ) {
		parent::__construct( $conf + [ 'workers' => 1, 'maxqueue' => 1, 'timeout' => 1 ], $type, $key );
		$this->refuse = $conf['refuse'];
	}

	public static function reset(): void {
		self::$requestedKeys = [];
		self::$isLocked = false;
	}

	public function acquireForMe( $timeout = null ) {
		self::$requestedKeys[] = $this->getKey();

		if ( $this->refuse ) {
			return Status::newGood( PoolCounter::QUEUE_FULL );
		}

		self::$isLocked = true;
		return Status::newGood( PoolCounter::LOCKED );
	}

	public function acquireForAnyone( $timeout = null ) {
		return $this->acquireForMe( $timeout );
	}

	public function release() {
		self::$isLocked = false;
		return Status::newGood( PoolCounter::RELEASED );
	}

}
