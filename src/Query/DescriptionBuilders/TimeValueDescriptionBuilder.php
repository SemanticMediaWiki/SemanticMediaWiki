<?php

namespace SMW\Query\DescriptionBuilders;

use DateInterval;
use DateTimeZone;
use InvalidArgumentException;
use SMW\DataItems\Time;
use SMW\DataValues\Time\Timezone;
use SMW\DataValues\TimeValue;
use SMW\Query\Language\Description;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 2.3
 *
 * @author mwjames
 */
class TimeValueDescriptionBuilder extends DescriptionBuilder {

	/**
	 * @var TimeValue
	 */
	private $dataValue;

	/**
	 * @since 2.3
	 *
	 * {@inheritDoc}
	 */
	public function isBuilderFor( $serialization ): bool {
		return $serialization instanceof TimeValue;
	}

	/**
	 * @since 2.3
	 *
	 * @param TimeValue $dataValue
	 * @param string $value
	 *
	 * @return Description
	 * @throws InvalidArgumentException
	 */
	public function newDescription( TimeValue $dataValue, $value ): Description {
		if ( !is_string( $value ) ) {
			throw new InvalidArgumentException( 'The value needs to be a string' );
		}

		$this->dataValue = $dataValue;
		$property = $this->dataValue->getProperty();

		$comparator = SMW_CMP_EQ;
		$this->prepareValue( $property, $value, $comparator );

		if ( $comparator !== SMW_CMP_LIKE && $comparator !== SMW_CMP_NLKE ) {

			$this->dataValue->setUserValue( $value );

			if ( $this->dataValue->isValid() ) {
				return $this->descriptionFactory->newValueDescription( $this->dataValue->getDataItem(), $property, $comparator );
			} else {
				return $this->descriptionFactory->newThingDescription();
			}
		}

		// #1178 to support queries like [[Has date::~ Dec 2001]]
		$this->dataValue->setOption( TimeValue::OPT_QUERY_COMP_CONTEXT, true );
		// `in:` puts the value between asterisks, which would hide a time zone at its end
		$this->dataValue->setUserValue( str_replace( '*', '', $value ) );

		$dataItem = $this->dataValue->getDataItem();

		if ( !$dataItem instanceof Time ) {
			return $this->descriptionFactory->newThingDescription();
		}

		$property = $this->dataValue->getProperty();

		$upperLimitDataItem = $this->getUpperLimit( $dataItem );

		if ( $comparator === SMW_CMP_LIKE ) {
			$description = $this->descriptionFactory->newConjunction( [
				$this->descriptionFactory->newValueDescription( $dataItem, $property, SMW_CMP_GEQ ),
				$this->descriptionFactory->newValueDescription( $upperLimitDataItem, $property, SMW_CMP_LESS )
			] );
		}

		if ( $comparator === SMW_CMP_NLKE ) {
			$description = $this->descriptionFactory->newDisjunction( [
				$this->descriptionFactory->newValueDescription( $dataItem, $property, SMW_CMP_LESS ),
				$this->descriptionFactory->newValueDescription( $upperLimitDataItem, $property, SMW_CMP_GEQ )
			] );
		}

		return $description ?? $this->descriptionFactory->newThingDescription();
	}

	private function getUpperLimit( Time $dataItem ): Time {
		$prec = $dataItem->getPrecision();
		$dateTime = $dataItem->asDateTime( new DateTimeZone( 'UTC' ) );

		if ( $prec === Time::PREC_Y ) {
			$dateTime->add( new DateInterval( 'P1Y' ) );
		} elseif ( $prec === Time::PREC_YM ) {
			$dateTime->add( new DateInterval( 'P1M' ) );
		} elseif ( $prec === Time::PREC_YMD ) {
			$dateTime->add( new DateInterval( 'P1D' ) );
		} elseif ( $prec === Time::PREC_YMDT ) {

			$timezone = Timezone::getTimezoneLiteralById( $dataItem->getTimezone() );

			// The smallest part of the time counts as it was written, not as it is in UTC
			if ( $timezone !== false ) {
				$dateTime->setTimezone( Timezone::newDateTimeZone( $timezone ) );
			}

			$unit = match ( true ) {
				(float)$dateTime->format( 's.u' ) > 0 => 'second',
				(int)$dateTime->format( 'i' ) > 0 => 'minute',
				(int)$dateTime->format( 'G' ) > 0 => 'hour',
				default => 'day',
			};

			// Only a day is as long as the clocks make it, such as 25 hours
			if ( $unit !== 'day' ) {
				$dateTime->setTimezone( new DateTimeZone( 'UTC' ) );
			}

			$dateTime->modify( "+1 $unit" );
			$dateTime->setTimezone( new DateTimeZone( 'UTC' ) );
		}

		return Time::doUnserialize( $dataItem->getCalendarModel() . '/' . $dateTime->format( 'Y/m/d/H/i/s' ) );
	}

}
