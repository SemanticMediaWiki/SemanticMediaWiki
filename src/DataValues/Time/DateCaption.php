<?php

namespace SMW\DataValues\Time;

use SMW\DataItems\Time;

/**
 * The date of a caption in the content language, without its time
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class DateCaption {

	public function __construct(
		private readonly MonthNames $monthNames,
	) {
	}

	public function format( Time $dataItem ): string {
		$markers = $this->monthNames->getDateMarkers();

		if ( $markers === null ) {
			return $this->formatDayFirst( $dataItem );
		}

		return $this->formatYearFirst( $dataItem, $markers );
	}

	private function formatDayFirst( Time $dataItem ): string {
		// https://en.wikipedia.org/wiki/Anno_Domini
		// "...placing the "AD" abbreviation before the year number ... BC is
		// placed after the year number (for example: AD 2016, but 68 BC)..."
		// Chicago Manual of Style 2010, pp. 476–7; Goldstein 2007, p. 6.

		if ( $dataItem->getYear() > 0 ) {
			$cestring = $dataItem->getEra() > 0 ? 'AD' : '';
			$result = ( $cestring ? ( $cestring . ' ' ) : '' ) . number_format( $dataItem->getYear(), 0, '.', '' );
		} else {
			$result = number_format( -( $dataItem->getYear() ), 0, '.', '' ) . ' BC';
		}

		if ( $dataItem->getPrecision() >= Time::PREC_YMD ) {
			$result = $dataItem->getDay() . " " . $this->monthNames->getMonthNameAfterDay( $dataItem->getMonth() ) . " " . $result;
		} elseif ( $dataItem->getPrecision() >= Time::PREC_YM ) {
			$result = $this->monthNames->getMonthName( $dataItem->getMonth() ) . " " . $result;
		}

		return $result;
	}

	/**
	 * Such as 2020年11月5日. BC and AD go before the year, where these languages
	 * put their own words for them.
	 */
	private function formatYearFirst( Time $dataItem, array $markers ): string {
		$parts = [ $this->getEra( $dataItem ) . number_format( abs( $dataItem->getYear() ), 0, '.', '' ) . $markers['year'] ];

		if ( $dataItem->getPrecision() >= Time::PREC_YM ) {
			$parts[] = $this->monthNames->getMonthName( $dataItem->getMonth() );
		}

		if ( $dataItem->getPrecision() >= Time::PREC_YMD ) {
			$parts[] = $dataItem->getDay() . $markers['day'];
		}

		return implode( $markers['space'], $parts );
	}

	private function getEra( Time $dataItem ): string {
		if ( $dataItem->getYear() < 0 ) {
			return 'BC ';
		}

		return $dataItem->getEra() > 0 ? 'AD ' : '';
	}

}
