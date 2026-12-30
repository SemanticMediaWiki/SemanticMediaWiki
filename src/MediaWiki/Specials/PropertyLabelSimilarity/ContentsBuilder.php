<?php

namespace SMW\MediaWiki\Specials\PropertyLabelSimilarity;

use MediaWiki\Html\Html;
use SMW\Localizer\Message;
use SMW\MediaWiki\Renderer\HtmlFormRenderer;
use SMW\RequestOptions;
use SMW\SQLStore\Lookup\PropertyLabelSimilarityLookup;

/**
 * @license GPL-2.0-or-later
 * @since   2.5
 *
 * @author mwjames
 */
class ContentsBuilder {

	/**
	 * @since 2.5
	 */
	public function __construct(
		private readonly PropertyLabelSimilarityLookup $propertyLabelSimilarityLookup,
		private readonly HtmlFormRenderer $htmlFormRenderer,
	) {
	}

	/**
	 * @since 2.5
	 *
	 * @param RequestOptions $requestOptions
	 */
	public function getHtml( RequestOptions $requestOptions ): string {
		$threshold = 90;
		$type = '';

		foreach ( $requestOptions->getExtraConditions() as $extraCondition ) {
			if ( isset( $extraCondition['type'] ) ) {
				$type = $extraCondition['type'];
			}

			if ( isset( $extraCondition['threshold'] ) ) {
				$threshold = $extraCondition['threshold'];
			}
		}

		$this->propertyLabelSimilarityLookup->setThreshold(
			$threshold
		);

		$result = $this->propertyLabelSimilarityLookup->compareAndFindLabels(
			$requestOptions
		);

		$html = $this->getForm(
			$this->propertyLabelSimilarityLookup->getAppliedLimit( $requestOptions->getLimit() ),
			$requestOptions->getOffset(),
			count( $result ),
			$threshold,
			$type
		);

		if ( $result !== [] ) {
			$html .= '<pre>' . json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</pre>';
		} else {
			$html .= $this->msg( 'smw-property-label-similarity-noresult', Message::ESCAPED );
		}

		return $html;
	}

	private function getForm( int $limit, int $offset, int $resultCount, $threshold, $type ): string {
		$exemptionProperty = $this->propertyLabelSimilarityLookup->getExemptionProperty();
		$lookupCount = $this->propertyLabelSimilarityLookup->getLookupCount();

		// Allow for an extra range since the property pool may be larger than
		// the reductive comparison matches, +1 is to request additional paging
		if ( $limit + $offset < $this->propertyLabelSimilarityLookup->getPropertyMaxCount() ) {
			$lookupCount = $limit + $offset + 1;
		}

		$html = $this->msg(
			[ 'smw-property-label-similarity-docu', $exemptionProperty ],
			Message::PARSE
		);

		$html .= $this->htmlFormRenderer
			->setName( 'smw-property-label-similarity-title' )
			->setMethod( 'get' )
			->withFieldset()
			->addPaging(
				$limit,
				$offset,
				$lookupCount,
				$resultCount )
			->addHiddenField( 'limit', (string)$limit )
			->addHiddenField( 'offset', (string)$offset )
			->addInputField(
				$this->msg( 'smw-property-label-similarity-threshold' ),
				'threshold',
				$threshold,
				'',
				5
			)
			->addNonBreakingSpace()
			->addCheckbox(
				$this->msg( 'smw-property-label-similarity-type' ),
				'type',
				'yes',
				$type === 'yes',
				null,
				[
					'style' => 'float:right'
				]
			)
			->addQueryParameter( 'type', $type )
			->addSubmitButton( $this->msg( 'allpagessubmit' ) )
			->getForm();

		return Html::rawElement( 'div', [ 'class' => 'plainlinks' ], $html ) . Html::element( 'p', [], '' );
	}

	private function msg( string|array $parameters, int $type = Message::TEXT ): string {
		return Message::get( $parameters, $type, Message::USER_LANGUAGE );
	}

}
