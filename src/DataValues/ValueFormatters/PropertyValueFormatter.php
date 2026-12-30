<?php

namespace SMW\DataValues\ValueFormatters;

use MediaWiki\Html\Html;
use RuntimeException;
use SMW\DataItems\Property;
use SMW\DataValues\DataValue;
use SMW\DataValues\PropertyValue;
use SMW\Formatters\Highlighter;
use SMW\Localizer\Localizer;
use SMW\Localizer\Message;
use SMW\Property\SpecificationLookup;
use SMW\PropertyLabelFinder;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class PropertyValueFormatter extends DataValueFormatter {

	/**
	 * @since 3.0
	 */
	public function __construct(
		private readonly SpecificationLookup $propertySpecificationLookup,
		private readonly PropertyLabelFinder $propertyLabelFinder,
	) {
	}

	/**
	 * @since 2.5
	 *
	 * {@inheritDoc}
	 */
	public function isFormatterFor( DataValue $dataValue ): bool {
		return $dataValue instanceof PropertyValue;
	}

	/**
	 * @since 2.5
	 *
	 * {@inheritDoc}
	 */
	public function format( $dataValue, $options = null ) {
		if ( !is_array( $options ) ) {
			throw new RuntimeException( "Option is not an array!" );
		}

		if ( !$dataValue instanceof PropertyValue ) {
			throw new RuntimeException( "The formatter is missing a valid PropertyValue object" );
		}

		$this->dataValue = $dataValue;

		$type = $options[0];
		$linker = $options[1] ?? null;

		$property = $this->dataValue->getDataItem();

		if ( !$this->dataValue->isVisible() || !$property instanceof Property ) {
			return '';
		}

		if ( $type === self::VALUE ) {
			return $this->getWikiValue( $property );
		}

		if ( $type === PropertyValue::FORMAT_LABEL ) {
			return $this->getFormattedLabel( $property, $linker );
		}

		if ( $type === PropertyValue::SEARCH_LABEL ) {
			return $this->getSearchLabel( $property );
		}

		$wikiPageValue = $this->prepareWikiPageValue( $property );
		$text = '';

		if ( $wikiPageValue === null ) {
			return '';
		}

		if ( $type === self::WIKI_SHORT ) {
			$text = $this->doHighlightText( $property, $wikiPageValue->getShortWikiText( $linker ) );
		}

		if ( $type === self::HTML_SHORT ) {
			$text = $this->doHighlightText( $property, $wikiPageValue->getShortHTMLText( $linker ) );
		}

		if ( $type === self::WIKI_LONG ) {
			$text = $this->doHighlightText( $property, $wikiPageValue->getLongWikiText( $linker ) );
		}

		if ( $type === self::HTML_LONG ) {
			$text = $this->doHighlightText( $property, $wikiPageValue->getLongHTMLText( $linker ) );
		}

		return $text . $this->hintPreferredLabelUse( $property );
	}

	/**
	 * Formatting rule set:
	 * - preferred goes before translation
	 * - displayTitle goes before translation
	 * - translation goes before "normal" label
	 */
	private function getFormattedLabel( Property $property, $linker = null ): string {
		$output = '';
		$displayTitle = '';

		$preferredLabel = $property->getPreferredLabel(
			$this->dataValue->getOption( PropertyValue::OPT_USER_LANGUAGE )
		);

		$label = $preferredLabel;

		if ( $preferredLabel === '' ) {
			$label = $this->findTranslatedPropertyLabel( $property );
			if ( $label === '' ) {
				$label = $property->getLabel();
			}
		}

		if ( $this->dataValue->getWikiPageValue() !== null ) {
			$displayTitle = $this->dataValue->getWikiPageValue()->getDisplayTitle();
		}

		$canonicalLabel = $property->getCanonicalLabel();

		// Display title goes before a translated label (but not preferred)
		if ( $preferredLabel === '' && $displayTitle !== '' ) {
			$label = $displayTitle;
			// $canonicalLabel = $displayTitle;
		}

		// Internal format only used by PropertyValue
		$format = $this->dataValue->getOption( PropertyValue::FORMAT_LABEL );
		$this->dataValue->setCaption( $label );

		if ( $format === self::VALUE ) {
			$output = $this->dataValue->getWikiValue();
		}

		if ( $format === self::WIKI_LONG && $linker !== null ) {
			$output = $this->dataValue->getLongWikiText( $linker );
		} elseif ( $format === self::WIKI_LONG && $preferredLabel === '' && $displayTitle !== '' ) {
			$output = $displayTitle;
		} elseif ( $format === self::WIKI_LONG ) {
			// Avoid Title::getPrefixedText as it transforms the text to have a
			// leading capital letter in some configurations
			$output = Localizer::getInstance()->createTextWithNamespacePrefix( SMW_NS_PROPERTY, $label );
		}

		if ( $format === self::HTML_SHORT && $linker !== null ) {
			$output = $this->dataValue->getShortHTMLText( $linker );
		}

		// Output both according to the formatting rule set forth by
		if ( $canonicalLabel !== $label ) {
			$canonicalLabel = Html::rawElement(
				'span', [ 'style' => 'font-size:small;' ], '(' . $canonicalLabel . ')' );
			$output = $output . '&nbsp;' . $canonicalLabel;
		}

		return $output;
	}

	private function getWikiValue( Property $property ) {
		$languageCode = $this->dataValue->getOption( PropertyValue::OPT_USER_LANGUAGE );
		$asCanonicalLabel = $this->dataValue->getOption( PropertyValue::OPT_CANONICAL_LABEL, false );

		if ( $asCanonicalLabel === false ) {
			$preferredLabel = $property->getPreferredLabel( $languageCode );
			if ( $preferredLabel !== '' ) {
				return $preferredLabel;
			}
		}

		if ( $this->dataValue->getWikiPageValue() !== null && $this->dataValue->getWikiPageValue()->getDisplayTitle() !== '' ) {
			return $this->dataValue->getWikiPageValue()->getDisplayTitle();
		}

		$translatedPropertyLabel = $this->findTranslatedPropertyLabel( $property );
		if ( $translatedPropertyLabel !== '' ) {
			return $translatedPropertyLabel;
		}

		return $property->getLabel();
	}

	/**
	 * The display title modifies the search/sort characteristics (#1534),
	 * (foo:Bar vs. Foo:Bar vs. FOO:bar) therefore select a possible DisplayTitle
	 * before any other label preference.
	 */
	private function getSearchLabel( Property $property ) {
		$wikiPageValue = $this->dataValue->getWikiPageValue();

		if ( $wikiPageValue !== null ) {
			$displayTitle = $wikiPageValue->getDisplayTitle();
			if ( $displayTitle !== '' ) {
				return $displayTitle;
			}
		}

		return $property->getLabel();
	}

	private function prepareWikiPageValue( Property $property ) {
		$wikiPageValue = $this->dataValue->getWikiPageValue();

		if ( $wikiPageValue === null ) {
			return null;
		}

		$caption = $this->dataValue->getCaption();

		if ( $caption !== false && $caption !== '' ) {
			$wikiPageValue->setCaption( $caption );
			return $wikiPageValue;
		}

		$preferredLabel = $this->dataValue->getPreferredLabel();
		if ( $preferredLabel !== '' ) {
			$wikiPageValue->setCaption( $preferredLabel );
			return $wikiPageValue;
		}

		$translatedPropertyLabel = $this->findTranslatedPropertyLabel( $property );
		if ( $translatedPropertyLabel !== '' ) {
			$wikiPageValue->setCaption( $translatedPropertyLabel );
			return $wikiPageValue;
		}

		$preferredCaption = $wikiPageValue->getPreferredCaption();
		if ( $preferredCaption !== '' ) {
			// Do care for the displaytitle!
			$wikiPageValue->setCaption( $preferredCaption );
			return $wikiPageValue;
		}

		$wikiPageValue->setCaption( $property->getLabel() );

		return $wikiPageValue;
	}

	private function doHighlightText( Property $property, string $text ): string {
		$content = '';

		if ( !$this->canHighlight( $property, $content ) ) {
			return $text;
		}

		// The tooltip title and (for predefined properties) the localized
		// property description are rendered in the viewer's interface language,
		// so the rendered output is not cache-stable across languages.
		$this->dataValue->recordUserLanguageOutput();

		$highlighter = Highlighter::factory(
			Highlighter::TYPE_PROPERTY,
			$this->dataValue->getOption( PropertyValue::OPT_USER_LANGUAGE )
		);

		$highlighter->setContent(
			[
				'userDefined' => $property->isUserDefined(),
				'caption' => $text,
				'content' => $content !== '' ? $content : Message::get( 'smw_isspecprop' ),
				'data-content' => $content !== '' ? $content : null
			]
		);

		return $highlighter->getHtml();
	}

	private function canHighlight( Property $property, string &$propertyDescription ): bool {
		if ( $this->dataValue->getOption( PropertyValue::OPT_NO_HIGHLIGHT ) === true ) {
			return false;
		}

		// The popup renders the description as HTML on every surface, so the
		// rendered form is requested here rather than left to the surrounding
		// page parse, which would re-process it and turn bare URLs inside
		// pre-rendered markup into nested, broken links (#5494)
		$propertyDescription = $this->propertySpecificationLookup->getPropertyDescriptionAsHtml(
			$property,
			$this->dataValue->getOption( PropertyValue::OPT_USER_LANGUAGE )
		);

		return !$property->isUserDefined() || $propertyDescription !== '';
	}

	private function hintPreferredLabelUse( Property $property ): string {
		if ( !$this->dataValue->hasFeature( SMW_DV_PROV_LHNT ) ||
			$this->dataValue->getOption( PropertyValue::OPT_NO_PREF_LHNT ) ) {
			return '';
		}

		$preferredLabel = $property->getPreferredLabel(
			$this->dataValue->getOption( PropertyValue::OPT_USER_LANGUAGE )
		);

		// When comparing with a caption set from the "outside", normalize
		// the string to avoid a false negative in case of a non-breaking space
		$caption = str_replace(
			[ "&#160;", "&nbsp;", html_entity_decode( '&#160;', ENT_NOQUOTES, 'UTF-8' ) ],
			" ",
			$this->dataValue->getCaption()
		);

		if ( $preferredLabel === '' || $caption !== $preferredLabel ) {
			return '';
		}

		$label = $property->getLabel();

		if ( $preferredLabel === $label ) {
			return '';
		}

		return '&nbsp;' . Html::rawElement(
			'span',
			[
				'title' => $property->getCanonicalLabel()
			],
			'<sup>ᵖ</sup>'
		);
	}

	private function findTranslatedPropertyLabel( Property $property ): string {
		// User-defined properties don't have any translatable label (this is
		// what the preferred label is for)
		if ( $property->isUserDefined() ) {
			return '';
		}

		$prefix = '';

		if ( $property->isInverse() ) {
			$prefix = '-';
		}

		return $prefix . $this->propertyLabelFinder->findPropertyLabelFromIdByLanguageCode(
			$property->getKey(),
			$this->dataValue->getOption( PropertyValue::OPT_USER_LANGUAGE )
		);
	}

}
