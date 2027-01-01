<?php

namespace SMW\MediaWiki;

use MediaWiki\Html\Html;
use MediaWiki\Output\OutputPage;
use MediaWiki\PoolCounter\PoolCounterWorkViaCallback;
use MediaWiki\User\UserIdentity;
use MediaWiki\WikiMap\WikiMap;

/**
 * Limits how many queries a visitor can run at the same time, as configured
 * in the `SMWQuery` entry of $wgPoolCounterConf. Without that entry, or when
 * the pool counter service is down, queries run without a limit.
 *
 * @license GPL-2.0-or-later
 * @since 7.6.0
 */
class QueryConcurrencyLimit {

	private const POOL_TYPE = 'SMWQuery';

	/**
	 * Shows an error message when the query is refused.
	 *
	 * @param OutputPage $output
	 * @param callable $runQuery Has to include formatting the result, which
	 * loads many of the values
	 * @param callable|null $onRefused Called after the error message was added
	 */
	public static function runForPage( OutputPage $output, callable $runQuery, ?callable $onRefused = null ): void {
		self::run(
			$output->getUser(),
			$runQuery,
			static function () use ( $output, $onRefused ): void {
				$output->setStatusCode( 429 );
				$output->addModuleStyles( 'mediawiki.codex.messagebox.styles' );
				$output->addHTML( Html::errorBox( $output->msg( 'smw-query-concurrency-limit' )->parse() ) );

				if ( $onRefused !== null ) {
					$onRefused();
				}
			}
		);
	}

	/**
	 * @param UserIdentity $user
	 * @param callable $runQuery Has to include formatting the result, which
	 * loads many of the values
	 * @param callable $onRefused
	 */
	public static function run( UserIdentity $user, callable $runQuery, callable $onRefused ): void {
		( new PoolCounterWorkViaCallback( self::POOL_TYPE, self::getKey( $user ), [
			'doWork' => $runQuery,
			'error' => $onRefused,
		] ) )->execute();
	}

	private static function getKey( UserIdentity $user ): string {
		$visitor = $user->isRegistered() ? 'u:' . $user->getId() : 'a:' . $user->getName();

		return WikiMap::getCurrentWikiId() . ':' . self::POOL_TYPE . ':' . $visitor;
	}

}
