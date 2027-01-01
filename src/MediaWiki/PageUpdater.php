<?php

namespace SMW\MediaWiki;

use MediaWiki\Deferred\DeferrableUpdate;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class PageUpdater implements DeferrableUpdate {

	/**
	 * @var Title[]
	 */
	private array $titles = [];

	/**
	 * @var bool
	 */
	private $isHtmlCacheUpdate = true;

	private bool $isPending = false;

	private array $pendingUpdates = [];

	private bool $purgesTheCurrentSecond = false;

	/**
	 * @since 3.0
	 * @deprecated since 7.5.0, has no effect
	 *
	 * @param string $origin
	 */
	public function setOrigin( $origin ): void {
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $isHtmlCacheUpdate
	 */
	public function isHtmlCacheUpdate( $isHtmlCacheUpdate ): void {
		$this->isHtmlCacheUpdate = $isHtmlCacheUpdate;
	}

	/**
	 * Holds purges back until doUpdate() runs them; pushUpdate() defers that call.
	 *
	 * @since 3.0
	 */
	public function markAsPending(): void {
		$this->isPending = true;
	}

	/**
	 * @since 2.1
	 *
	 * @param Title|null $title
	 */
	public function addPage( ?Title $title = null ): void {
		if ( $title === null ) {
			return;
		}

		$this->titles[$title->getDBKey()] = $title;
	}

	/**
	 * Makes doPurgeParserCache() also purge what the parser cache saved in the second it runs in, which MediaWiki keeps
	 * when the page was touched in that second
	 *
	 * @private
	 * @since 7.5.3
	 */
	public function alsoPurgeTheCurrentSecond(): void {
		$this->purgesTheCurrentSecond = true;
	}

	/**
	 * @since 2.5
	 * @deprecated since 7.5.0, use markAsPending()
	 */
	public function waitOnTransactionIdle(): void {
		$this->markAsPending();
	}

	/**
	 * @since 2.1
	 */
	public function clear(): void {
		$this->titles = [];
	}

	/**
	 * @since 2.1
	 *
	 * @return bool
	 */
	public function canUpdate(): bool {
		return !MediaWikiServices::getInstance()->getReadOnlyMode()->isReadOnly();
	}

	/**
	 * Runs the purges held back by markAsPending() in a deferred update.
	 *
	 * @since 3.0
	 */
	public function pushUpdate() {
		DeferredUpdates::addUpdate( $this );
	}

	/**
	 * @since 3.0
	 */
	public function doUpdate(): void {
		$this->isPending = false;

		foreach ( array_keys( $this->pendingUpdates ) as $update ) {
			call_user_func( [ $this, $update ] );
		}

		$this->pendingUpdates = [];
	}

	/**
	 * @since 2.1
	 */
	public function doPurgeParserCache() {
		$method = __METHOD__;

		if ( $this->isPending ) {
			$this->pendingUpdates['doPurgeParserCache'] = true;
			return $this->pendingUpdates['doPurgeParserCache'];
		}

		foreach ( $this->titles as $title ) {
			$title->invalidateCache( $this->purgeTime() );
		}
	}

	private function purgeTime(): ?string {
		return $this->purgesTheCurrentSecond ? (string)( ConvertibleTimestamp::time() + 1 ) : null;
	}

	/**
	 * @since 2.1
	 */
	public function doPurgeHtmlCache() {
		if ( $this->isHtmlCacheUpdate === false ) {
			return;
		}

		if ( $this->isPending ) {
			$this->pendingUpdates['doPurgeHtmlCache'] = true;
			return $this->pendingUpdates['doPurgeHtmlCache'];
		}

		$method = __METHOD__;

		// Calls HTMLCacheUpdate, HTMLCacheUpdateJob including HTMLFileCache,
		// CdnCacheUpdate
		foreach ( $this->titles as $title ) {
			$title->touchLinks();
		}
	}

}
