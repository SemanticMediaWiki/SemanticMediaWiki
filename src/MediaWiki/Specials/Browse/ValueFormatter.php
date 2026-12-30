<?php

namespace SMW\MediaWiki\Specials\Browse;

use MediaWiki\User\User;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\DataValues\PropertyValue;
use SMW\DataValues\ValueFormatters\DataValueFormatter;
use SMW\DataValues\WikiPageValue;
use SMW\Formatters\Infolink;
use SMW\Localizer\Localizer;
use SMW\Store;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since   2.5
 *
 * @author mwjames
 */
class ValueFormatter {

	/**
	 * @since 7.0.0
	 */
	public function __construct( private readonly Store $store ) {
	}

	/**
	 * @since 2.5
	 */
	public function getFormattedSubject( DataValue $dataValue ): string {
		$extra = '';

		$dataItem = $dataValue->getDataItem();

		if ( $dataItem instanceof WikiPage && $dataItem->getNamespace() === SMW_NS_PROPERTY ) {

			$dv = DataValueFactory::getInstance()->newPropertyValueByItem(
				Property::newFromUserLabel( $dataItem->getDBKey() )
			);

			$label = $dv->getFormattedLabel( DataValueFormatter::WIKI_LONG );

			// Those with a formatted displayTitle
			// foaf:homepage&nbsp;<span style="font-size:small;">(Foaf:homepage)</span>
			[ $label, $extra ] = $this->splitCanonicalLabelSuffix( $label );

			$dataValue->setCaption( $label );
		}

		return $dataValue->getLongHTMLText( smwfGetLinker() ) . $extra;
	}

	/**
	 * `getFormattedLabel` appends the canonical property label as a trailing
	 * `&nbsp;<span ...>(...)</span>`. Separate only that suffix, by its last
	 * occurrence: a preferred label may itself contain `&nbsp;`, and splitting on
	 * the first one leaked the label's unsanitised remainder into the raw-appended
	 * suffix (while dropping the real one). Keeping the user-influenced text on the
	 * label keeps it on the caption path, which is sanitised by getLongHTMLText.
	 * The canonical label is a property page title and so cannot contain `<`, which
	 * makes the SMW-generated `&nbsp;<span` reliably the last such occurrence.
	 *
	 * @return array{0: string, 1: string} the label and the suffix to append raw
	 */
	private function splitCanonicalLabelSuffix( string $label ): array {
		$suffix = strrpos( $label, '&nbsp;<span' );

		if ( $suffix === false ) {
			return [ $label, '' ];
		}

		return [ substr( $label, 0, $suffix ), substr( $label, $suffix ) ];
	}

	/**
	 * Displays a value, including all relevant links (browse and search by property)
	 *
	 * @since 2.5
	 */
	public function getFormattedValue(
		DataValue $dataValue,
		PropertyValue $propertyValue,
		bool $incoming = false,
		?User $user = null
	): string {
		$linker = smwfGetLinker();
		$dataItem = $dataValue->getContextPage();

		// Allow the DV formatter to access a specific language code
		$dataValue->setOption(
			DataValue::OPT_CONTENT_LANGUAGE,
			Localizer::getInstance()->getPreferredContentLanguage( $dataItem )->getCode()
		);

		$dataValue->setOption(
			DataValue::OPT_USER_LANGUAGE,
			Localizer::getInstance()->getUserLanguage()->getCode()
		);

		$outputFormat = $dataValue->getOutputFormat();

		if ( $outputFormat === false ) {
			$outputFormat = 'LOCL';

			if ( Localizer::getInstance()->hasLocalTimeOffsetPreference( $user ) ) {
				$outputFormat .= '#TO';
			}
		}

		// Use LOCL formatting where appropriate (date)
		$dataValue->setOutputFormat( $outputFormat );

		// For a redirect, disable the DisplayTitle to show the original (aka source) page
		$property = $propertyValue->getDataItem();

		if ( $property instanceof Property && $property->getKey() == '_REDI' ) {
			$dataValue->setOption( 'smwgDVFeatures', ( $dataValue->getOption( 'smwgDVFeatures' ) & ~SMW_DV_WPV_DTITLE ) );
		}

		$html = $dataValue->getLongHTMLText( $linker );

		if ( $dataValue->getOption( DataValue::OPT_DISABLE_INFOLINKS, false ) === true ) {
			return $html;
		}

		$isCompactLink = $dataValue->getOption( DataValue::OPT_COMPACT_INFOLINKS, false );
		$noInfolinks = [ '_INST', '_SKEY' ];

		if ( in_array( $dataValue->getTypeID(), [ '_wpg', '_wpp', '__sob' ] ) ) {
			$infolink = Infolink::newBrowsingLink( '+', $dataValue->getLongWikiText() );
			$infolink->setCompactLink( $isCompactLink );
			$html .= "&#160;" . $infolink->getHTML( $linker );
		} elseif ( $incoming && $dataValue instanceof WikiPageValue && $propertyValue->isVisible() && $property instanceof Property ) {
			$infolink = Infolink::newInversePropertySearchLink( '+', (string)$dataValue->getTitle(), $property->getLabel(), 'smwsearch' );
			$infolink->setCompactLink( $isCompactLink );
			$html .= "&#160;" . $infolink->getHTML( $linker );
		} elseif ( $dataValue->getProperty() instanceof Property && !in_array( $dataValue->getProperty()->getKey(), $noInfolinks ) ) {
			$html .= $dataValue->getInfolinkText( SMW_OUTPUT_HTML, $linker );
		}

		return $html;
	}

	/**
	 * Figures out the label of the property to be used. For outgoing ones it is just
	 * the text, for incoming ones we try to figure out the inverse one if needed,
	 * either by looking for an explicitly stated one or by creating a default one.
	 *
	 * @since 2.5
	 */
	public function getPropertyLabel(
		PropertyValue $propertyValue,
		bool $incoming = false,
		bool $showInverse = false
	): ?string {
		$proptext = null;

		$linker = smwfGetLinker();
		$property = $propertyValue->getDataItem();

		if ( !$property instanceof Property ) {
			return null;
		}

		if ( $propertyValue->isVisible() ) {
			$propertyValue->setCaption( $this->findPropertyLabel( $property, $propertyValue, $incoming, $showInverse ) );
			$proptext = $propertyValue->getShortHTMLText( $linker ) . "\n";
		} elseif ( $property->getKey() == '_INST' ) {
			$proptext = $linker->specialLink( 'Categories', 'smw-category' );
		} elseif ( $property->getKey() == '_REDI' ) {
			$proptext = $linker->specialLink( 'Listredirects', 'isredirect' );
		}

		return $proptext;
	}

	private function findPropertyLabel(
		Property $property,
		PropertyValue $propertyValue,
		bool $incoming = false,
		bool $showInverse = false
	): string|array|null {
		$contextPage = $propertyValue->getContextPage();

		// Change caption for the incoming, Has query instance
		if ( $incoming && $property->getKey() === '_ASK' && strpos( $contextPage->getSubobjectName(), '_QUERY' ) === false ) {
			return self::addNonBreakingSpace( wfMessage( 'smw-query-reference-link-label' )->text() );
		}

		if ( !$incoming || !$showInverse ) {
			return self::addNonBreakingSpace( $propertyValue->getWikiValue() );
		}

		$inverseProperty = DataValueFactory::getInstance()->newPropertyValueByLabel( wfMessage( 'smw_inverse_label_property' )->text() );
		$inverseDataItem = $inverseProperty->getDataItem();
		$dataItems = [];

		// A translation may not parse as a property label, e.g. a trailing period
		// reads as a property chain (#7293)
		if ( $inverseDataItem instanceof Property ) {
			$dataItems = $this->store->getPropertyValues(
				$property->getDiWikiPage(),
				$inverseDataItem
			);
		}

		$inverseLabel = end( $dataItems );

		if ( $inverseLabel instanceof WikiPage ) {
			$text = str_replace( '_', ' ', $inverseLabel->getDBKey() );
		} else {
			$text = wfMessage( 'smw_inverse_label_default', $propertyValue->getWikiValue() )->text();
		}

		return self::addNonBreakingSpace( $text );
	}

	/**
	 * Replace the last two space characters with unbreakable spaces for beautification.
	 *
	 * @since 2.5
	 */
	public static function addNonBreakingSpace( ?string $text ): string|null|array {
		$nonBreakingSpace = html_entity_decode( '&#160;', ENT_NOQUOTES, 'UTF-8' );
		$text = preg_replace( '/[\s]/u', $nonBreakingSpace, $text ?? '', -1, $count );

		if ( $count > 2 ) {
			return preg_replace( '/($nonBreakingSpace)/u', ' ', $text, max( 0, $count - 2 ) );
		}

		return $text;
	}

}
