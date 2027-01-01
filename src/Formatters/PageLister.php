<?php

namespace SMW\Formatters;

use SMW\DataItems\WikiPage;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Description;
use SMW\Query\Language\ValueDescription;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\RequestOptions;

/**
 * Builds the request options and queries for paged lists of wiki pages, using
 * the from/until and limit settings as in MediaWiki's CategoryPage.
 *
 * The class attempts to allow as much code as possible to be shared among
 * different places where similar lists are used.
 *
 * Some code adapted from CategoryPage.php
 *
 * @ingroup SMW
 *
 * @author Nikolas Iwan
 * @author Markus Krötzsch
 * @author Jeroen De Dauw
 */
class PageLister {

	/**
	 * Make RequestOptions suitable for obtaining a list of results for
	 * the given limit, and from or until string. One more result than the
	 * limit will be created, and the results may have to be reversed in
	 * order if ascending is set to false in the resulting object.
	 */
	public static function getRequestOptions(
		int $limit,
		string|int $from,
		string|int $until
	): RequestOptions {
		$options = new RequestOptions();
		$options->limit = $limit + 1;
		$options->sort = true;

		if ( $from !== '' ) {
			$options->boundary = $from;
			$options->ascending = true;
			$options->include_boundary = true;
		} elseif ( $until !== '' ) {
			$options->boundary = $until;
			$options->ascending = false;
			$options->include_boundary = false;
		}

		return $options;
	}

	/**
	 * Make Query suitable for obtaining a list of results based on the
	 * given description, limit, and from or until string. One more result
	 * than the limit will be created, and the results may have to be
	 * reversed in order if $until is nonempty.
	 */
	public static function getQuery(
		Description $description,
		int $limit,
		string $from,
		string $until
	): Query {
		if ( $from !== '' ) {
			$diWikiPage = new WikiPage( $from, NS_MAIN, '' ); // make a dummy wiki page as boundary
			$fromDescription = new ValueDescription( $diWikiPage, null, SMW_CMP_GEQ );
			$queryDescription = new Conjunction( [ $description, $fromDescription ] );
			$order = 'ASC';
		} elseif ( $until !== '' ) {
			$diWikiPage = new WikiPage( $until, NS_MAIN, '' ); // make a dummy wiki page as boundary
			$untilDescription = new ValueDescription( $diWikiPage, null, SMW_CMP_LESS ); // do not include boundary in this case
			$queryDescription = new Conjunction( [ $description, $untilDescription ] );
			$order = 'DESC';
		} else {
			$queryDescription = $description;
			$order = 'ASC';
		}

		$queryDescription->addPrintRequest( new PrintRequest( PrintRequest::PRINT_THIS, '' ) );

		$query = new Query( $queryDescription );
		$query->sortkeys[''] = $order;
		$query->setLimit( $limit + 1 );

		return $query;
	}

}

/**
 * @deprecated since 7.0.0
 */
class_alias( PageLister::class, 'SMWPageLister' );
