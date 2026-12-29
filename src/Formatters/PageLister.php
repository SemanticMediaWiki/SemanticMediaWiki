<?php

namespace SMW\Formatters;

use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;
use SMW\Localizer\Localizer;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Description;
use SMW\Query\Language\ValueDescription;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\RequestOptions;
use SMW\StoreFactory;

/**
 * Helper class to generate HTML lists of wiki pages, with support for paged
 * navigation using the from/until and limit settings as in MediaWiki's
 * CategoryPage.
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
	 * Constructor
	 */
	public function __construct(
		protected $mDiWikiPages,
		protected $mDiProperty,
		protected $mLimit,
		protected $mFrom = '',
		protected $mUntil = '',
	) {
	}

	/**
	 * Generates the prev/next link part to the HTML code of the top and
	 * bottom section of the page. Whether and how these links appear
	 * depends on specified boundaries, limit, and results. The title is
	 * required to create a link to the right page. The query array gives
	 * optional further parameters to append to all navigation links.
	 */
	public function getNavigationLinks( Title $title, array $query = [] ): string {
		$limitText = Localizer::getInstance()->getUserLanguage()->formatNum( $this->mLimit );

		$resultCount = count( $this->mDiWikiPages );
		$beyondLimit = ( $resultCount > $this->mLimit );

		if ( $this->mUntil !== null && $this->mUntil !== '' ) {
			if ( $beyondLimit ) {
				$first = StoreFactory::getStore()->getWikiPageSortKey( $this->mDiWikiPages[1] );
			} else {
				$first = '';
			}

			$last = $this->mUntil;
		} elseif ( $beyondLimit || ( $this->mFrom !== null && $this->mFrom !== '' ) ) {
			$first = $this->mFrom;

			if ( $beyondLimit ) {
				$last = StoreFactory::getStore()->getWikiPageSortKey( $this->mDiWikiPages[$resultCount - 1] );
			} else {
				$last = '';
			}
		} else {
			return '';
		}

		$prevLink = wfMessage( 'smw-prev', $limitText )->escaped();
		if ( $first !== '' ) {
			$prevLink = $this->makeSelfLink( $title, $prevLink, $query + [ 'until' => $first ] );
		}

		$nextLink = wfMessage( 'smw-next', $limitText )->escaped();
		if ( $last !== '' ) {
			$nextLink = $this->makeSelfLink( $title, $nextLink, $query + [ 'from' => $last ] );
		}

		return "($prevLink) ($nextLink)";
	}

	/**
	 * Format an HTML link with the given text and parameters.
	 */
	protected function makeSelfLink( Title $title, $linkText, array $parameters ): string {
		return smwfGetLinker()->link( $title, $linkText, [], $parameters );
	}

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
