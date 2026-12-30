<?php

namespace SMW\MediaWiki\Hooks;

use SMW\MediaWiki\Outputs;
use SMW\MediaWiki\PageRendering;
use SMW\Query\QueryResult;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\QueryDependencyLinksStoreFactory;
use SMW\Store;

/**
 * Runs after the regular query result lookup completes. Updates the query
 * dependency tracker, records cache stats, warms the entity ID cache, and
 * records the query in the renderings of the pages being parsed.
 *
 * @see https://www.semantic-mediawiki.org/wiki/Hooks#SMW::Store::AfterQueryResultLookupComplete
 *
 * @license GPL-2.0-or-later
 * @since 7.0.0
 */
class AfterQueryResultLookupComplete {

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly QueryDependencyLinksStoreFactory $queryDependencyLinksStoreFactory,
	) {
	}

	/**
	 * @since 7.0.0
	 *
	 * @param Store $store
	 */
	public function onSMW__Store__AfterQueryResultLookupComplete( $store, &$result ): bool {
		$queryDependencyLinksStore = $this->queryDependencyLinksStoreFactory->newQueryDependencyLinksStore(
			$store
		);

		$queryDependencyLinksStore->updateDependencies( $result );

		// Records the statistics accumulated by the shared `SMW.ResultCache`
		// during `BeforeQueryResultLookupComplete`. Resolved lazily rather than
		// via the `services:` array; see that hook for the rationale.
		ApplicationFactory::getInstance()->singleton( 'ResultCache' )->recordStats();

		$store->getObjectIds()->warmUpCache( $result );

		if ( $result instanceof QueryResult ) {
			foreach ( Outputs::getActiveParserOutputs() as $parserOutput ) {
				PageRendering::addQuery( $parserOutput, $result->getQuery(), $store );
			}
		}

		return true;
	}

}
