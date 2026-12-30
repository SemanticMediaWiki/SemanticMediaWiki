<?php

namespace SMW\MediaWiki\Specials\FacetedSearch\Filters\ValueFilters;

use MediaWiki\Html\TemplateParser;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\Time;
use SMW\DataTypeRegistry;
use SMW\DataValueFactory;
use SMW\Localizer\MessageLocalizerTrait;
use SMW\Schema\CompartmentIterator;
use SMW\Utils\UrlArgs;

/**
 * @license GPL-2.0-or-later
 * @since   3.2
 *
 * @author mwjames
 */
class CheckboxRangeGroupValueFilter {

	use MessageLocalizerTrait;

	private ?UrlArgs $urlArgs = null;

	/**
	 * @since 3.2
	 */
	public function __construct(
		private TemplateParser $templateParser,
		private CompartmentIterator $compartmentIterator,
		private array $params,
	) {
	}

	/**
	 * @since 3.2
	 */
	public function create( UrlArgs $urlArgs, string $property, array $values, array $raw ): string {
		if ( $values === [] ) {
			return '';
		}

		$this->urlArgs = $urlArgs;

		$list = [
			'unlinked' => [],
			'linked' => []
		];

		$ranges = $this->buildRangeGroups(
			$property,
			$values,
			$raw
		);

		$valueFilters = $this->getValueFilters( $property );
		$isClear = $this->urlArgs->find( "clear.$property", false );

		foreach ( $ranges as $range ) {
			$this->matchFilter( $property, $range, $valueFilters, $list, $isClear );
		}

		$option = $this->templateParser->processTemplate(
			'items.option',
			[
				'input' => $this->createInputField( $property, $ranges ),
				'condition' => $this->createConditionField( $property )
			]
		);

		if ( $list['linked'] === [] && $list['unlinked'] === [] ) {
			$list['linked'] = [ $this->msg( 'smw-facetedsearch-no-filters' ) ];
		}

		return $this->templateParser->processTemplate(
			'items',
			[
				'option' => $option,
				'unlinked' => implode( '', $list['unlinked'] ),
				'linked' => implode( '', $list['linked'] ),
				'css-class' => ''
			]
		);
	}

	private function matchFilter( string $property, array $range, array $valueFilters, array &$list, $isClear ): void {
		$key = $range['min'] . '|' . $range['max'];

		if ( $key === '' ) {
			return;
		}

		$attr = [
			'name' => "pv[$property][]",
			'value' => $key,
			'count' => $range['count'],
			'label' => $range['msg'],
			'checked' => ''
		];

		if ( isset( $valueFilters[$key] ) && $isClear === false ) {
			$attr['checked'] = 'checked';

			$list['unlinked'][] = $this->templateParser->processTemplate(
				'item.checkbox',
				$attr
			);
		} else {
			$list['linked'][] = $this->templateParser->processTemplate(
				'item.checkbox',
				$attr
			);
		}
	}

	private function getValueFilters( string $property ): array {
		$valueFilters = $this->urlArgs->getArray( 'pv' );
		$valueFilters = $valueFilters[$property] ?? [];

		return is_array( $valueFilters ) ? array_flip( $valueFilters ) : [];
	}

	private function buildRangeGroups( string $property, array $values, array $raw ): array {
		$ranges = [];

		$property = Property::newFromUserLabel( $property );

		$diType = DataTypeRegistry::getInstance()->getDataItemByType(
			$property->findPropertyValueType()
		);

		foreach ( $this->compartmentIterator as $compartment ) {
			$data = $compartment->get( 'range_group' );

			foreach ( $data as $key => $value ) {
				$range = $this->range( $diType, $property, $key, $value );

				if ( $range !== null ) {
					$ranges[] = $range;
				}
			}
		}

		foreach ( $raw as $val => $r ) {

			if ( $diType === DataItem::TYPE_TIME ) {
				$r = $this->getJD( $property, $r );
			} else {
				$r = (int)$r;
			}

			if ( $r === null ) {
				continue;
			}

			foreach ( $ranges as $k => $range ) {

				if ( $r >= $range['comp_min'] && $r <= $range['comp_max'] ) {
					$ranges[$k]['count']++;
				} elseif ( $range['comp_max'] === 'INF' && $r >= $range['comp_min'] ) {
					$ranges[$k]['count']++;
				} elseif ( $range['comp_min'] === 'INF' && $r <= $range['comp_max'] ) {
					$ranges[$k]['count']++;
				}
			}
		}

		foreach ( $ranges as $range ) {
			$values[$range['msg']] = $range['count'];
		}

		return $ranges;
	}

	private function range( $diType, Property $property, $key, $value ): ?array {
		[ $min, $max ] = explode( '...', $value );

		$msg = $this->msg( $key );

		if ( strpos( $msg, $key ) !== false ) {
			$msg = $key;
		}

		// Handle {{ ... }} and find replacements, for example:
		// "within last 50 years": "{{-50 years}}...{{CURRENTTIME}}"
		if ( strpos( $min, '{{' ) !== false && strpos( $min, '}}' ) !== false ) {
			preg_match_all( '/{{(.*?)}}/', $min, $matches );

			if ( isset( $matches[1][0] ) && $matches[1][0] === 'CURRENTTIME' ) {
				$min = date( 'Y-m-d' );
			} elseif ( isset( $matches[1][0] ) ) {
				$min = date( 'Y-m-d', strtotime( $matches[1][0] ) );
			}
		}

		if ( strpos( $max, '{{' ) !== false && strpos( $max, '}}' ) !== false ) {
			preg_match_all( '/{{(.*?)}}/', $max, $matches );

			if ( isset( $matches[1][0] ) && $matches[1][0] === 'CURRENTTIME' ) {
				$max = date( 'Y-m-d' );
			} elseif ( isset( $matches[1][0] ) ) {
				$max = date( 'Y-m-d', strtotime( $matches[1][0] ) );
			}
		}

		// Use the JD for comparison to avoid having to deal
		// with BC/JL conversions
		if ( $diType === DataItem::TYPE_TIME && $min !== 'INF' ) {
			$compMin = $this->getJD( $property, $min );
		} else {
			$compMin = $min;
		}

		if ( $diType === DataItem::TYPE_TIME && $max !== 'INF' ) {
			$compMax = $this->getJD( $property, $max );
		} else {
			$compMax = $max;
		}

		// Skip a range with a bound that is not a date
		if ( $compMin === null || $compMax === null ) {
			return null;
		}

		return [
			'min' => $min,
			'max' => $max,
			'comp_min' => $compMin,
			'comp_max' => $compMax,
			'msg' => $msg,
			'count' => 0
		];
	}

	private function createConditionField( string $property ) {
		if ( $this->params['condition_field'] === false ) {
			return '';
		}

		$condition = $this->urlArgs->find( "vc.$property", 'or' );

		return $this->templateParser->processTemplate(
			'items.condition',
			[
				'property' => $property,
				'or-selected' => $condition === 'or' ? 'selected' : '',
				'and-selected' => $condition === 'and' ? 'selected' : '',
				'not-selected' => $condition === 'not' ? 'selected' : ''
			]
		);
	}

	private function createInputField( string $property, array $values ) {
		if ( count( $values ) <= $this->params['min_item'] ) {
			return '';
		}

		return $this->templateParser->processTemplate(
			'items.input',
			[
				'placeholder' => $this->msg( [ 'smw-facetedsearch-input-filter-placeholder', $property ] ),
			]
		);
	}

	private function getJD( Property $property, $value ): ?float {
		$dataItem = DataValueFactory::getInstance()->newDataValueByProperty( $property, $value )->getDataItem();

		return $dataItem instanceof Time ? $dataItem->getJD() : null;
	}

}
