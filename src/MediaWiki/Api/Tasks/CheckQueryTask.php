<?php

namespace SMW\MediaWiki\Api\Tasks;

use SMW\DataItems\WikiPage;
use SMW\Query\Query;
use SMW\Query\QueryProcessor;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class CheckQueryTask extends Task {

	/**
	 * The post-edit client sends one entry per query on the page.
	 */
	private const MAX_QUERIES = 10;

	/**
	 * $enabled is whether `$smwgPostEditUpdate['check-query']` is on.
	 *
	 * @since 3.1
	 */
	public function __construct(
		private readonly Store $store,
		private readonly bool $enabled
	) {
	}

	/**
	 * Runs a caller-supplied query with the subject as its context page, so the
	 * caller must be authorized to edit that specific page rather than merely
	 * holding a wiki-wide right. The legitimate post-edit flow checks the query
	 * on the page the caller just saved.
	 *
	 * @since 7.4.0
	 */
	public function getAuthorizationSubject( array $parameters ): ?string {
		return $parameters['subject'] ?? '';
	}

	/**
	 * The post-edit client sends queries only while the check is on.
	 *
	 * @since 7.5.0
	 */
	public function requestedWorkIsPermitted( array $parameters ): bool {
		return $this->enabled;
	}

	/**
	 * @since 3.1
	 *
	 * @param array $parameters
	 *
	 * @return array
	 */
	public function process( array $parameters ): array {
		if ( $parameters['subject'] === '' || !is_array( $parameters['query'] ?? null ) ) {
			return [ 'done' => false ];
		}

		$subject = WikiPage::doUnserialize(
			$parameters['subject']
		);

		foreach ( array_slice( $parameters['query'], 0, self::MAX_QUERIES ) as $hash => $raw_query ) {

			// @see PostProcHandler::addQuery
			[ $query_hash, $result_hash ] = explode( '#', $hash );

			// Doesn't influence the fingerprint (aka query cache) so just
			// ignored it
			$printouts = [];
			$parameters = $raw_query['parameters'];

			if ( isset( $parameters['sortkeys'] ) ) {
				$order = [];
				$sort = [];

				foreach ( $parameters['sortkeys'] as $key => $order_by ) {
					$order[] = strtolower( $order_by );
					$sort[] = $key;
				}

				$parameters['sort'] = implode( ',', $sort );
				$parameters['order'] = implode( ',', $order );
				// Avoid "PHP Notice:  Undefined index: original-value ...
				// param-processor\src\Processor.php"
				unset( $parameters['sortkeys'] );
			}

			QueryProcessor::addThisPrintout( $printouts, $parameters );

			$query = QueryProcessor::createQuery(
				$raw_query['conditions'],
				QueryProcessor::getProcessedParams( $parameters, $printouts ),
				QueryProcessor::INLINE_QUERY,
				'',
				$printouts
			);

			// As QueryCreator sets it, but for the query mode set below
			$query->setLimit(
				(int)$parameters['limit'],
				$parameters['querymode'] != Query::MODE_COUNT
			);

			$query->setQueryMode(
				$parameters['querymode']
			);

			$query->setContextPage(
				$subject
			);

			$query->setOption( Query::PROC_CONTEXT, 'task.api' );

			// It renders nothing, so the page is no more up to date afterwards
			$query->setOption( Query::NO_DEPENDENCY_TRACE, true );

			$res = $this->store->getQueryResult(
				$query
			);

			// If the result_hash from before the post-edit and the result_hash
			// after the post-edit check are not the same then it means that the
			// list of entities changed hence send a `reload` command to the
			// API promise.
			if ( $result_hash !== $res->getHash( 'quick' ) ) {
				return [ 'done' => true, 'reload' => true ];
			}
		}

		return [ 'done' => true ];
	}

}
