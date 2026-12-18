<?php

namespace SMW\DataValues\Time;

/**
 * How a caption writes the month of a date: its name, its name after a day, and
 * for month names such as 11月, the markers of the other parts of the date
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class MonthCaption {

	/**
	 * @param string[] $names by month number, such as "marec"
	 * @param string[] $namesAfterDay by month number, such as the genitive "marca"
	 * @param array{year: string, day: string, space: string}|null $dateMarkers
	 */
	public function __construct(
		private readonly array $names,
		private readonly array $namesAfterDay,
		private readonly ?array $dateMarkers,
	) {
	}

	/**
	 * The name for a date without a day, such as "March 2020"
	 */
	public function getMonthName( int $number ): string {
		return $this->names[$number] ?? '';
	}

	/**
	 * The name for a date with a day, such as "1 March 2020"
	 */
	public function getMonthNameAfterDay( int $number ): string {
		return $this->namesAfterDay[$number] ?? '';
	}

	/**
	 * The markers of year and day and the space between the parts of a date, as
	 * in 2020年11月5日 and 2020년 11월 5일
	 *
	 * @return array{year: string, day: string, space: string}|null null for month names that are words
	 */
	public function getDateMarkers(): ?array {
		return $this->dateMarkers;
	}

}
