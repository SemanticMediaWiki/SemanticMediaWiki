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
		private readonly EraCaption $eraCaption,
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
		$result = $this->eraCaption->addTo( $this->formatYear( $dataItem ), $dataItem );

		if ( $dataItem->getPrecision() >= Time::PREC_YMD ) {
			$result = $dataItem->getDay() . " " . $this->monthNames->getMonthNameAfterDay( $dataItem->getMonth() ) . " " . $result;
		} elseif ( $dataItem->getPrecision() >= Time::PREC_YM ) {
			$result = $this->monthNames->getMonthName( $dataItem->getMonth() ) . " " . $result;
		}

		return $result;
	}

	/**
	 * Such as 2020年11月5日, with the era before the year, as in 紀元前68年
	 */
	private function formatYearFirst( Time $dataItem, array $markers ): string {
		$parts = [ $this->eraCaption->addBefore( $this->formatYear( $dataItem ) . $markers['year'], $dataItem ) ];

		if ( $dataItem->getPrecision() >= Time::PREC_YM ) {
			$parts[] = $this->monthNames->getMonthName( $dataItem->getMonth() );
		}

		if ( $dataItem->getPrecision() >= Time::PREC_YMD ) {
			$parts[] = $dataItem->getDay() . $markers['day'];
		}

		return implode( $markers['space'], $parts );
	}

	private function formatYear( Time $dataItem ): string {
		return number_format( abs( $dataItem->getYear() ), 0, '.', '' );
	}

}
