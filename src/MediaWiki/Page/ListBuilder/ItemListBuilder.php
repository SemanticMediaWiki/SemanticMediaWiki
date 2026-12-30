<?php

namespace SMW\MediaWiki\Page\ListBuilder;

use Iterator;
use MediaWiki\Html\Html;
use MediaWiki\Skin\SkinComponentUtils;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Localizer\Message;
use SMW\MediaWiki\Page\ListBuilder as ColsListBuilder;
use SMW\RequestOptions;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ItemListBuilder {

	/**
	 * @var string
	 */
	private $languageCode = 'en';

	private bool $isRTL = false;

	/**
	 * @var int
	 */
	private $listLimit = 0;

	/**
	 * @var string
	 */
	private $listHeader = '';

	/**
	 * @var bool
	 */
	private $isUserDefined = false;

	/**
	 * @var bool
	 */
	private $checkProperty = true;

	private int $itemCount = 0;

	/**
	 * @since 3.0
	 */
	public function __construct( private readonly Store $store ) {
	}

	/**
	 * @since 3.0
	 *
	 * @param string $languageCode
	 */
	public function setLanguageCode( $languageCode ): void {
		$this->languageCode = $languageCode;
	}

	/**
	 * @since 3.1
	 *
	 * @param bool $isRTL
	 */
	public function isRTL( $isRTL ): void {
		$this->isRTL = (bool)$isRTL;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $isUserDefined
	 */
	public function isUserDefined( $isUserDefined ): void {
		$this->isUserDefined = $isUserDefined;
	}

	/**
	 * @since 3.0
	 *
	 * @param int $listLimit
	 */
	public function setListLimit( $listLimit ): void {
		$this->listLimit = $listLimit;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $listHeader
	 */
	public function setListHeader( $listHeader ): void {
		$this->listHeader = $listHeader;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $checkProperty
	 */
	public function checkProperty( $checkProperty ): void {
		$this->checkProperty = $checkProperty;
	}

	/**
	 * @since 3.0
	 *
	 * @return int
	 */
	public function getItemCount(): int {
		return $this->itemCount;
	}

	/**
	 * @since 3.0
	 *
	 * @param Property $property
	 * @param DataItem $dataItem
	 * @param RequestOptions $requestOptions
	 *
	 * @return string
	 */
	public function buildHTML( Property $property, DataItem $dataItem, RequestOptions $requestOptions ): string {
		$subjectList = $this->store->getPropertySubjects(
			$property,
			$dataItem,
			$requestOptions
		);

		// May return an iterator
		if ( $subjectList instanceof Iterator ) {
			$subjectList = iterator_to_array( $subjectList );
		}

		$more = false;

		// Pop the +1 look ahead from the list
		if ( is_array( $subjectList ) && count( $subjectList ) > $this->listLimit ) {
			array_pop( $subjectList );
			$more = true;
		}

		$result = '';
		$this->itemCount = is_array( $subjectList ) ? count( $subjectList ) : 0;

		$colsListBuilder = new ColsListBuilder(
			$this->store
		);

		$colsListBuilder->isRTL(
			$this->isRTL
		);

		if ( $this->checkProperty ) {
			$colsListBuilder->setProperty( $property );
		}

		if ( $this->itemCount == 0 ) {
			return '';
		}

		$callback = null;
		$message = $this->msg( [ 'smw-propertylist-count', $this->itemCount ] );

		if ( $more ) {
			$message = $this->msg( [ 'smw-propertylist-count-more-available', $this->itemCount ] );

			if ( $dataItem instanceof WikiPage ) {
				$colsListBuilder->setLastItemFormatter( $this->getLastItemFormatter( $property, $dataItem ) );
			}
		}

		return "\n<p>" . $message . $colsListBuilder->getColumnList( $subjectList, 5 );
	}

	private function getLastItemFormatter( Property $property, WikiPage $dataItem ) {
		return function () use ( $property, $dataItem ) {
			return Html::element(
				'a',
				[
					'href' => SkinComponentUtils::makeSpecialUrl( 'SearchByProperty', [
						'property' => $property->getLabel(),
						'value' => $dataItem->getDBKey()
					] )
				],
				$this->msg( 'smw_browse_more' )
			);
		};
	}

	private function msg( array|string $key, $type = Message::TEXT ): string {
		return Message::get( $key, $type, $this->languageCode );
	}
}
