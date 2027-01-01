<?php

namespace SMW\Utils;

use RuntimeException;
use SMW\DataItems\DataItem;
use SMW\DataItems\Time;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\DataValues\Time\Timezone;
use SMW\DataValues\TimeValue;
use SMW\Localizer\Message;

/**
 * TODO This class needs some real refactoring!
 *
 * @private This class should not be instantiated directly.
 *
 * This class determines recurring events based on invoked parameters
 *
 * @see https://www.semantic-mediawiki.org/wiki/Help:Recurring_events
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author Yaron Koren
 * @author Jeroen De Dauw
 * @author mwjames
 */
class RecurringEvents {

	/**
	 * Defines the property used
	 *
	 * @var string|null
	 */
	private $property = null;

	/**
	 * Defines the dates
	 */
	private array $dates = [];

	/**
	 * Defines remaining / unused parameters
	 */
	private array $parameters = [];

	/**
	 * Defines errors
	 */
	private array $errors = [];

	/**
	 * @var int
	 */
	private $defaultNumRecurringEvents = 25;

	/**
	 * @var int
	 */
	private $maxNumRecurringEvents = 25;

	/**
	 * @since 2.5
	 *
	 * @param int $defaultNumRecurringEvents
	 */
	public function setDefaultNumRecurringEvents( $defaultNumRecurringEvents ): void {
		$this->defaultNumRecurringEvents = $defaultNumRecurringEvents;
	}

	/**
	 * @since 2.5
	 *
	 * @param int $maxNumRecurringEvents
	 */
	public function setMaxNumRecurringEvents( $maxNumRecurringEvents ): void {
		$this->maxNumRecurringEvents = $maxNumRecurringEvents;
	}

	/**
	 * Returns property used
	 *
	 * @since  1.9
	 *
	 * @return string|null
	 */
	public function getProperty(): ?string {
		return $this->property;
	}

	/**
	 * Returns dates
	 *
	 * @since  1.9
	 *
	 * @return array
	 */
	public function getDates(): array {
		return $this->dates;
	}

	/**
	 * Returns unused parameters
	 *
	 * @since  1.9
	 *
	 * @return array
	 */
	public function getParameters(): array {
		return $this->parameters;
	}

	/**
	 * Returns errors
	 *
	 * @since  1.9
	 *
	 * @return array
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * Set error
	 *
	 * @since  1.9
	 *
	 * @param array $error
	 *
	 * @return void
	 */
	private function setError( array $error ): void {
		$this->errors = array_merge( $error, $this->errors );
	}

	/**
	 * Returns the "Julian day" value from an object of type
	 * TimeValue.
	 *
	 * @return double|null
	 */
	public function getJulianDay( $dateDataValue ) {
		if ( $dateDataValue === null ) {
			return null;
		}
		$dateDataItem = $dateDataValue->getDataItem();
		// This might have returned an 'Error' object.
		if ( $dateDataItem instanceof Time ) {
			return $dateDataItem->getJD();
		}
		return null;
	}

	/**
	 * Parse parameters and set internal properties
	 *
	 * @since 1.9
	 *
	 * @param array $parameters
	 */
	public function parse( array $parameters ): void {
		// Initialize variables.
		$all_date_strings = [];
		$start_date = $end_date = $unit = $period = $week_num = null;
		$included_dates = [];
		$excluded_dates = [];
		$excluded_dates_jd = [];

		// Parse parameters and assign values
		foreach ( $parameters as $name => $values ) {

			foreach ( $values as $value ) {
				switch ( $name ) {
					case 'property':
						$this->property = $value;
						break;
					case 'start':
						$start_date = DataValueFactory::getInstance()->newDataValueByType( '_dat', $value );
						break;
					case 'end':
						$end_date = DataValueFactory::getInstance()->newDataValueByType( '_dat', $value );
						break;
					case 'limit':
						// Override default limit with query specific limit, but never
						// beyond the maximum so the cap applies without an end date too
						$this->defaultNumRecurringEvents = min( (int)$value, $this->maxNumRecurringEvents );
						break;
					case 'unit':
						$unit = $value;
						break;
					case 'period':
						$period = (int)$value;
						break;
					case 'week number':
						$week_num = (int)$value;
						break;
					case 'include':
						// This is for compatibility only otherwise we break
						// to much at once. Instead of writing include=...;...
						// it should be include=...;...|+sep=; because the
						// ParameterParser class is conditioned to split those
						// parameter accordingly
						if ( strpos( $value, ';' ) ) {
							$included_dates = explode( ';', $value );
						} else {
							$included_dates[] = $value;
						}
						break;
					case 'exclude':
						// Some as above
						if ( strpos( $value, ';' ) ) {
							$excluded_dates = explode( ';', $value );
						} else {
							$excluded_dates[] = $value;
						}
						break;
					default:
						$this->parameters[$name][] = $value;
				}
			}
		}

		if ( $start_date === null ) {
			$this->errors[] = Message::get( 'smw-events-start-date-missing' );
			return;
		} elseif ( !$start_date instanceof TimeValue || !$start_date->getDataItem() instanceof Time ) {
			$this->setError( $start_date->getErrors() );
			return;
		}

		// Check property
		if ( $this->property === null ) {
			$this->errors[] = Message::get( 'smw-events-property-missing' );
			return;
		}

		// A series repeats by the clocks of its time zone, which may show another day than UTC or change their offset
		$timezone = $this->findTimezone( $start_date->getDataItem() );

		if ( $timezone !== null ) {
			$start_date = $this->requireTimeValue( $this->getTimeOnClocksOf( $timezone, $start_date ) );
			$end_date = $this->getTimeOnClocksOf( $timezone, $end_date );
		}

		// Exclude dates
		foreach ( $excluded_dates as $date_str ) {
			$excluded_date = DataValueFactory::getInstance()->newDataValueByType( '_dat', $date_str );
			$excluded_dates_jd[] = $this->getJulianDay(
				$timezone === null ? $excluded_date : $this->getTimeOnClocksOf( $timezone, $excluded_date )
			);
		}

		// If the period is null, or outside of normal bounds, set it to 1.
		if ( $period === null || $period < 1 || $period > 500 ) {
			$period = 1;
		}

		// Handle 'week number', but only if it's of unit 'month'.
		if ( $unit == 'month' && $week_num !== null ) {
			$unit = 'dayofweekinmonth';

			if ( $week_num < -4 || $week_num > 5 || $week_num == 0 ) {
				$week_num = null;
			}
		}

		if ( $unit == 'dayofweekinmonth' && $week_num === null ) {
			$week_num = ceil( $start_date->getDay() / 7 );
		}

		// Get the Julian day value for both the start and end date.
		$end_date_jd = $this->getJulianDay( $end_date );

		$cur_date = $start_date;
		$cur_date_jd = $this->getJulianDay( $cur_date );
		$read_date_jd = $this->getJulianDayAsRead( $timezone, $cur_date ) ?? $cur_date_jd;
		$i = 0;

		do {
			$i++;
			$exclude_date = ( in_array( $read_date_jd, $excluded_dates_jd ) );

			if ( !$exclude_date ) {
				$all_date_strings[] = $cur_date->getLongWikiText() . ( $timezone === null ? '' : " $timezone" );
			}

			// Now get the next date.
			// Handling is different depending on whether it's
			// month/year or week/day since the latter is a set
			// number of days while the former isn't.
			if ( $unit === 'year' || $unit == 'month' ) {
				$cur_year = $cur_date->getYear();
				$cur_month = (int)$cur_date->getMonth();
				$cur_day = $start_date->getDay();
				$cur_time = $cur_date->getTimeString();

				if ( $unit == 'year' ) {
					$cur_year += $period;
					$display_month = $cur_month;
				} else { // $unit === 'month'
					$cur_month += $period;
					$cur_year += (int)( ( $cur_month - 1 ) / 12 );
					$cur_month %= 12;
					$display_month = ( $cur_month == 0 ) ? 12 : $cur_month;
				}

				$cur_day = min( $cur_day, Time::getDayNumberForMonth( $display_month, $cur_year, Time::CM_GREGORIAN ) );

				$date_str = "$cur_year-$display_month-$cur_day $cur_time";
				$cur_date = $this->requireTimeValue( DataValueFactory::getInstance()->newDataValueByType( '_dat', $date_str ) );
				$all_date_strings = array_merge( $all_date_strings, $included_dates );
				$cur_date_jd = $this->getJulianDay( $cur_date ) ?? $cur_date_jd;
			} elseif ( $unit == 'dayofweekinmonth' ) {
				// e.g., "3rd Monday of every month"
				$prev_month = $cur_date->getMonth();
				$prev_year = $cur_date->getYear();

				$new_month = ( (int)$prev_month + $period ) % 12;
				if ( $new_month == 0 ) {
					$new_month = 12;
				}

				$new_year = $prev_year + floor( ( $prev_month + $period - 1 ) / 12 );
				$cur_date_jd += ( 28 * $period ) - 7;

				// We're sometime before the actual date now -
				// keep incrementing by a week, until we get there.
				do {
					$cur_date_jd += 7;
					$cur_date = $this->getJulianDayTimeValue( $cur_date_jd );
					$right_month = ( $cur_date->getMonth() == $new_month );

					if ( $week_num < 0 ) {
						$next_week_jd = $cur_date_jd;

						do {
							$next_week_jd += 7;
							$next_week_date = $this->getJulianDayTimeValue( $next_week_jd );
							$right_week = ( $next_week_date->getMonth() != $new_month ) || ( $next_week_date->getYear() != $new_year );
						} while ( !$right_week );

						$cur_date_jd = $next_week_jd + ( 7 * $week_num );
						$cur_date = $this->getJulianDayTimeValue( $cur_date_jd );
					} else {
						$cur_week_num = ceil( $cur_date->getDay() / 7 );
						$right_week = ( $cur_week_num == $week_num );

						if ( $week_num == 5 && ( $cur_date->getMonth() % 12 == ( $new_month + 1 ) % 12 ) ) {
							$cur_date_jd -= 7;
							$cur_date = $this->getJulianDayTimeValue( $cur_date_jd );
							$right_month = $right_week = true;
						}
					}
				} while ( !$right_month || !$right_week );
			} else { // $unit == 'day' or 'week'
				// Assume 'day' if it's none of the above.
				$cur_date_jd += ( $unit === 'week' ) ? 7 * $period : $period;
				$cur_date = $this->getJulianDayTimeValue( $cur_date_jd );
			}

			$read_date_jd = $this->getJulianDayAsRead( $timezone, $cur_date ) ?? $cur_date_jd;

			// should we stop?
			if ( $end_date === null ) {
				$reached_end_date = $i > $this->defaultNumRecurringEvents;
			} else {
				$reached_end_date = ( $read_date_jd > $end_date_jd ) || ( $i > $this->maxNumRecurringEvents );
			}
		} while ( !$reached_end_date );

		// Handle the 'include' dates as well.
		$all_date_strings = array_filter( array_merge( $all_date_strings, $included_dates ) );

		// Set dates
		$this->dates = $timezone === null ? str_replace( ' 00:00:00', '', $all_date_strings ) : $all_date_strings;
	}

	/**
	 * The time zone of a date with a time, unless its clocks show the time in UTC.
	 * A letter is left out, as it cannot follow the time in the text of a date.
	 */
	private function findTimezone( DataItem $dataItem ): ?string {
		if ( !$dataItem instanceof Time || $dataItem->getPrecision() !== Time::PREC_YMDT ) {
			return null;
		}

		$timezone = Timezone::getTimezoneLiteralById( $dataItem->getTimezone() );

		if ( $timezone === false || Timezone::isMilitary( $timezone ) || Timezone::getOffsetByAbbreviation( $timezone ) === 0 ) {
			return null;
		}

		return $timezone;
	}

	private function getTimeOnClocksOf( string $timezone, ?DataValue $date ): ?DataValue {
		$dataItem = $date?->getDataItem();

		if ( !$dataItem instanceof Time || $dataItem->getPrecision() !== Time::PREC_YMDT ) {
			return $date;
		}

		$offset = Timezone::newDateTimeZone( $timezone )->getOffset( Timezone::newGregorianDateTime( $dataItem ) );

		return $this->getJulianDayTimeValue( $dataItem->getJD() + $offset / 86400 );
	}

	/**
	 * The Julian day, on the clocks of $timezone, that the date has once it is
	 * read from its text: a time that a clock change skips is read as a later one.
	 * Null without a time zone, or where the wiki language cannot read its own dates.
	 */
	private function getJulianDayAsRead( ?string $timezone, TimeValue $date ): ?float {
		if ( $timezone === null ) {
			return null;
		}

		$readDate = DataValueFactory::getInstance()->newDataValueByType( '_dat', $date->getLongWikiText() . " $timezone" );

		return $this->getJulianDay( $this->getTimeOnClocksOf( $timezone, $readDate ) );
	}

	/**
	 * Helper function - creates an object of type TimeValue based
	 * on a "Julian day" integer
	 */
	private function getJulianDayTimeValue( float|int $jd ): TimeValue {
		$timeDataItem = Time::newFromJD( $jd, Time::CM_GREGORIAN, Time::PREC_YMDT );
		return $this->requireTimeValue( DataValueFactory::getInstance()->newDataValueByItem( $timeDataItem ) );
	}

	private function requireTimeValue( ?DataValue $dataValue ): TimeValue {
		if ( !$dataValue instanceof TimeValue ) {
			throw new RuntimeException( 'Expected a TimeValue, got ' . get_debug_type( $dataValue ) );
		}

		return $dataValue;
	}

}

/**
 * @deprecated since 7.0.0
 */
class_alias( RecurringEvents::class, 'SMW\RecurringEvents' );
