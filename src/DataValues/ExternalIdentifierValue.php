<?php

namespace SMW\DataValues;

use MediaWiki\Html\Html;
use SMW\DataItems\Blob;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class ExternalIdentifierValue extends StringValue {

	/**
	 * DV identifier
	 */
	const TYPE_ID = '_eid';

	/**
	 * @var string|null
	 */
	private $uri = null;

	/**
	 * @param string $typeid
	 */
	public function __construct( $typeid = '' ) {
		parent::__construct( self::TYPE_ID );
	}

	/**
	 * @see DataValue::parseUserValue
	 *
	 * @param string $value
	 */
	protected function parseUserValue( $value ): void {
		parent::parseUserValue( $value );
	}

	/**
	 * @see DataValue::getShortWikiText
	 *
	 * @param string|null $linker
	 */
	public function getShortWikiText( $linker = null ) {
		$dataItem = $this->getDataItem();

		if ( !$dataItem instanceof Blob ) {
			return '';
		}

		if ( !$this->m_caption ) {
			$this->m_caption = $dataItem->getString();
		}

		$this->m_caption = str_replace( '\,', ',', $this->m_caption );

		if ( $linker === null || $this->getProperty() === null ) {
			return $this->m_caption;
		}

		$uri = $this->makeUri(
			$dataItem->getString()
		);

		if ( !$this->isValid() ) {
			return '';
		}

		if ( $this->getOutputFormat() == 'nowiki' ) {
			$url = $this->makeNonlinkedWikiText( $uri );
		} else {
			$url = '[' . $uri . ' ' . $this->m_caption . ']';
		}

		return Html::rawElement(
			'span',
			[
				'class' => 'plainlinks smw-eid'
			],
			$url
		);
	}

	/**
	 * @see StringValue::getShortHTMLText
	 */
	public function getShortHTMLText( $linker = null ) {
		$dataItem = $this->getDataItem();

		if ( !$dataItem instanceof Blob ) {
			return '';
		}

		if ( !$this->m_caption ) {
			$this->m_caption = $dataItem->getString();
		}

		$this->m_caption = str_replace( '\,', ',', $this->m_caption );

		if ( $linker === null || $this->getProperty() === null ) {
			return smwfXMLContentEncode( $this->m_caption );
		}

		$uri = $this->makeUri(
			$dataItem->getString()
		);

		if ( !$this->isValid() ) {
			return smwfXMLContentEncode( $this->m_caption );
		}

		return Html::rawElement(
			'a',
			[
				'href'   => $uri,
				'target' => '_blank'
			],
			smwfXMLContentEncode( $this->m_caption )
		);
	}

	/**
	 * @see StringValue::getLongWikiText
	 */
	public function getLongWikiText( $linked = null ) {
		return $this->getShortWikiText( $linked );
	}

	/**
	 * @see StringValue::getLongHTMLText
	 */
	public function getLongHTMLText( $linker = null ) {
		return $this->getShortHTMLText( $linker );
	}

	/**
	 * @since 2.5
	 *
	 * @return DataItem|string
	 */
	public function getUri() {
		$dataItem = $this->getDataItem();

		if ( !$dataItem instanceof Blob ) {
			return '';
		}

		$dataValue = $this->dataValueServiceFactory->getDataValueFactory()->newDataValueByType(
			'_uri',
			(string)$this->makeUri( $dataItem->getString() )
		);

		return $dataValue->getDataItem();
	}

	private function makeUri( $value ): ?string {
		if ( $this->uri !== null ) {
			return $this->uri;
		}

		$property = $this->getProperty();
		$dataItem = null;

		if ( $property !== null ) {
			$dataItem = $this->dataValueServiceFactory->getPropertySpecificationLookup()->getExternalFormatterUri(
				$property
			);
		}

		if ( $dataItem === null ) {
			$this->addErrorMsg( 'smw-datavalue-external-identifier-formatter-missing' );
			return null;
		}

		$dataValue = $this->dataValueServiceFactory->getDataValueFactory()->newDataValueByItem(
			$dataItem,
			new Property( '_PEFU' )
		);

		if ( $dataValue->getErrors() !== [] || !$dataValue instanceof ExternalFormatterUriValue ) {
			$this->addError( $dataValue->getErrors() );
			return null;
		}

		$parameters = [];

		// Requires multi substitution? Convention is: Foo(param1,param2,...)
		if ( $dataValue->hasMultiSubstitute() ) {
			$parameters = $this->filterParameters( $value );

			if ( $parameters === [] ) {
				$this->addErrorMsg(
					[
						'smw-datavalue-external-identifier-multi-substitute-parameters-missing',
						$this->getProperty()->getLabel(),
						$value
					]
				);
			}
		}

		$this->uri = $dataValue->substituteAndFormatUri( $value, $parameters );
		return $this->uri;
	}

	/**
	 * @return string[]
	 */
	private function filterParameters( &$value ): array {
		$parameters = [];
		$matches = [];

		if ( strpos( $value, '{' ) === false || strpos( $value, '}' ) === false ) {
			return $parameters;
		}

		// [[wp:article::Truid Aagesen{837787373}]]
		preg_match( "/\{([^\]]*)\}/", $value, $matches );

		if ( $matches !== [] ) {
			// Remove extra parameters from caption
			$value = trim(
				str_replace( [ $matches[0] ], [ '' ], $value )
			);

			// Decode `\,` to distinguish it from the separator comma
			$parameters = explode( ',', str_replace( '\,', '%2C', $matches[1] ) );
		}

		$this->m_caption = $value;

		return $parameters;
	}

	private function makeNonlinkedWikiText( $url ): string|array {
		return str_replace( ':', '&#58;', $url ?? '' );
	}

}
