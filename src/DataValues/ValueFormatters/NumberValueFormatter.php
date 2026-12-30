<?php

namespace SMW\DataValues\ValueFormatters;

use RuntimeException;
use SMW\DataValues\DataValue;
use SMW\DataValues\NumberValue;
use SMW\Formatters\Highlighter;

/**
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class NumberValueFormatter extends DataValueFormatter {

	/**
	 * @since 2.4
	 *
	 * {@inheritDoc}
	 */
	public function isFormatterFor( DataValue $dataValue ): bool {
		return $dataValue instanceof NumberValue;
	}

	/**
	 * @since 2.4
	 *
	 * {@inheritDoc}
	 */
	public function format( $type, $linker = null ) {
		if ( !$this->dataValue instanceof NumberValue ) {
			throw new RuntimeException( "The formatter is missing a valid NumberValue object" );
		}

		if ( $type === self::VALUE ) {
			return $this->valueFormat( $this->dataValue );
		}

		if ( $type === self::WIKI_SHORT || $type === self::HTML_SHORT ) {
			return $this->shortFormat( $this->dataValue, $linker );
		}

		if ( $type === self::WIKI_LONG || $type === self::HTML_LONG ) {
			return $this->longFormat( $this->dataValue );
		}

		return 'UNKNOWN';
	}

	private function valueFormat( NumberValue $dataValue ) {
		if ( !$dataValue->isValid() ) {
			return 'error';
		}

		$unit = $dataValue->getUnit();

		$number = $dataValue->getNormalizedFormattedNumber(
			$dataValue->getNumber()
		);

		if ( $unit === '' ) {
			return $number;
		}

		return $dataValue->hasPrefixalUnitPreference( $unit ) ? $unit . ' ' . $number : $number . ' ' . $unit;
	}

	private function shortFormat( NumberValue $dataValue, $linker = null ) {
		$outformat = $dataValue->getOutputFormat();

		if ( $linker === null || ( $linker === false ) || ( $outformat == '-' ) || ( $outformat == '-u' ) || ( $outformat == '-n' ) || !$dataValue->isValid() ) {
			return $dataValue->getCaption();
		}

		$convertedUnitValues = $dataValue->getConvertedUnitValues();
		$tooltip = '';

		$i = 0;

		foreach ( $convertedUnitValues as $unit => $value ) {
			if ( $unit != $dataValue->getCanonicalMainUnit() ) {
				$number = $dataValue->getLocalizedFormattedNumber( $value );
				if ( $unit !== '' ) {
					$tooltip .= $dataValue->hasPrefixalUnitPreference( $unit ) ? $unit . '&#160;' . $number : $number . '&#160;' . $unit;
				} else {
					$tooltip .= $number;
				}
				$tooltip .= ' <br />';
				$i++;
				if ( $i >= 5 ) { // limit number of printouts in tooltip
					break;
				}
			}
		}

		if ( $tooltip === '' ) {
			return $dataValue->getCaption();
		}

		// The tooltip title and converted-unit numbers are rendered in the
		// viewer's interface language, so the rendered output is not
		// cache-stable across languages.
		$dataValue->recordUserLanguageOutput();

		$highlighter = Highlighter::factory(
			Highlighter::TYPE_QUANTITY,
			$dataValue->getOption( DataValue::OPT_USER_LANGUAGE )
		);

		$highlighter->setContent(
			[
				'caption' => $dataValue->getCaption(),
				'content' => $tooltip
			]
		);

		return $highlighter->getHtml();
	}

	private function longFormat( NumberValue $dataValue ) {
		if ( !$dataValue->isValid() ) {
			return $dataValue->getErrorText();
		}

		$outformat = $dataValue->getOutputFormat();
		$convertedUnitValues = $dataValue->getConvertedUnitValues();

		$result = '';
		$i = 0;

		foreach ( $convertedUnitValues as $unit => $value ) {

			if ( $i == 1 ) {
				$result .= ' (';
			} elseif ( $i > 1 ) {
				$result .= ', ';
			}

			$number = ( $outformat != '-' ? $dataValue->getLocalizedFormattedNumber( $value ) : $value );

			if ( $unit !== '' ) {
				$result .= $dataValue->hasPrefixalUnitPreference( $unit ) ? $unit . '&#160;' . $number : $number . '&#160;' . $unit;
			} else {
				$result .= $number;
			}

			$i++;

			if ( $outformat == '-' ) { // no further conversions for plain output format
				break;
			}
		}

		if ( $i > 1 ) {
			$result .= ')';
		}

		return $result;
	}

}
