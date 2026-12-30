<?php

namespace SMW\DataValues\Number;

use SMW\DataItems\Blob;
use SMW\DataItems\Property;
use SMW\DataValues\NumberValue;
use SMW\EntityCache;
use SMW\Property\SpecificationLookup;

/**
 * Returns conversion data from a cached instance to enable a responsive query
 * feedback and eliminate possible repeated DB requests.
 *
 * The cache is evicted as soon as the subject that contains "Corresponds to"
 * is altered.
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class UnitConverter {

	private array $errors = [];

	/**
	 * @var array
	 */
	private $unitIds = [];

	/**
	 * @var array
	 */
	private $unitFactors = [];

	/**
	 * @var false|string
	 */
	private $mainUnit = false;

	/**
	 * @var array
	 */
	protected $prefixalUnitPreference = [];

	/**
	 * @since 2.4
	 */
	public function __construct(
		private readonly SpecificationLookup $propertySpecificationLookup,
		private readonly EntityCache $entityCache,
	) {
	}

	/**
	 * @since 2.4
	 *
	 * @return array
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * @since 2.4
	 *
	 * @return array
	 */
	public function getUnitIds(): array {
		return $this->unitIds;
	}

	/**
	 * @since 2.4
	 *
	 * @return array
	 */
	public function getUnitFactors(): array {
		return $this->unitFactors;
	}

	/**
	 * @since 2.4
	 *
	 * @return string
	 */
	public function getMainUnit(): string|false {
		return $this->mainUnit;
	}

	/**
	 * @since 2.4
	 *
	 * @return array
	 */
	public function getPrefixalUnitPreference(): array {
		return $this->prefixalUnitPreference;
	}

	/**
	 * @since 2.4
	 *
	 * @param NumberValue $numberValue
	 */
	public function loadConversionData( NumberValue $numberValue ): void {
		$this->errors = [];
		$property = $numberValue->getProperty();

		if ( $property === null ) {
			return;
		}

		$subject = $property->getDiWikiPage();
		if ( $subject === null ) {
			return;
		}

		$data = $this->entityCache->getWithSetCallback(
			$subject,
			$this->entityCache->makeKey( 'unit', $subject->getHash() ),
			EntityCache::TTL_WEEK,
			fn () => $this->buildConversionData( $numberValue )
		);

		if ( $data === false ) {
			return;
		}

		$this->unitIds = $data['ids'];
		$this->unitFactors = $data['factors'];
		$this->mainUnit = $data['main'];
		$this->prefixalUnitPreference = $data['prefix'];
	}

	private function buildConversionData( NumberValue $numberValue ): array|false {
		$this->fetchConversionData( $numberValue );

		foreach ( $this->errors as $error ) {
			$numberValue->addErrorMsg( $error );
		}

		if ( $this->errors !== [] ) {
			return false;
		}

		return [
			'ids' => $this->unitIds,
			'factors' => $this->unitFactors,
			'main' => $this->mainUnit,
			'prefix' => $this->prefixalUnitPreference
		];
	}

	/**
	 * @since 2.4
	 *
	 * @param NumberValue $numberValue
	 */
	public function fetchConversionData( NumberValue $numberValue ): void {
		$page = $numberValue->getProperty()?->getDiWikiPage();

		$this->unitIds = [];
		$this->unitFactors = [];
		$this->mainUnit = false;
		$this->prefixalUnitPreference = [];
		$this->errors = [];

		if ( $page === null ) {
			$this->errors[] = 'smw_nounitsdeclared';
			return;
		}

		$factors = $this->propertySpecificationLookup->getSpecification(
			$page,
			new Property( '_CONV' )
		);

		$numberValue->setContextPage( $page );

		if ( $factors === null || $factors === [] ) { // no custom type
			$this->errors[] = 'smw_nounitsdeclared';
			return;
		}

		$number = '';
		$unit = '';
		$asPrefix = false;

		foreach ( $factors as $di ) {

			// ignore corrupted data and bogus inputs
			if ( !( $di instanceof Blob ) ||
				 ( $numberValue->parseNumberValue( $di->getString(), $number, $unit, $asPrefix ) != 0 ) ||
				 ( $number == 0 ) ) {
				continue;
			}

			$this->matchUnitAliases(
				$numberValue,
				$number,
				$asPrefix,
				preg_split( '/\s*,\s*/u', $unit )
			);
		}

		// No unit with factor 1? Make empty string the main unit.
		if ( $this->mainUnit === false ) {
			$this->mainUnit = '';
		}

		// Always add an extra empty unit; not as a synonym for the main unit
		// but as a new unit with ID '' so if users do not give any unit, the
		// conversion tooltip will still display the main unit for clarity
		// (the empty unit is never displayed; we filter it when making
		// conversion values)
		// @phan-suppress-next-line PhanUselessBinaryAddRight matchUnitAliases() can have added units
		$this->unitFactors = [ '' => 1 ] + $this->unitFactors;
		$this->unitIds[''] = '';
	}

	private function matchUnitAliases( NumberValue $numberValue, $number, $asPrefix, array $unitAliases ): void {
		$first = true;
		$unitid = null;

		foreach ( $unitAliases as $unit ) {
			$unit = $numberValue->normalizeUnit( $unit );

			// Legacy match the preserve some behaviour where spaces where normalized
			// no matter what
			$normalizedUnit = $numberValue->normalizeUnit(
				str_replace( [ '&nbsp;', '&#160;', '&thinsp;', ' ' ], '', $unit )
			);

			if ( $first ) {
				$unitid = $unit;

				if ( $number == 1 ) { // add main unit to front of array (displayed first)
					$this->mainUnit = $unit;
					$this->unitFactors = [ $unit => 1 ] + $this->unitFactors;
				} else { // non-main units are not ordered (can be modified via display units)
					$this->unitFactors[$unit] = $number;
				}

				$first = false;
			}

			// add all known units to m_unitids to simplify checking for them
			$this->unitIds[$unit] = $unitid;
			$this->unitIds[$normalizedUnit] = $unitid;
			$this->prefixalUnitPreference[$unit] = $asPrefix;
		}
	}

}
