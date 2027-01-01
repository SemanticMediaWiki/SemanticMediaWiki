<?php

namespace SMW\Tests\Integration\DataValues;

use SMW\DataValueFactory;
use SMW\DataValues\TimeValue;
use SMW\Localizer\Localizer;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @covers \SMW\DataValues\TimeValue
 * @covers \SMW\DataValues\Time\Timezone
 * @covers \SMW\DataValues\ValueParsers\TimeValueParser
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class TimeValueTimezoneTest extends SMWIntegrationTestCase {

	/**
	 * @dataProvider dateProvider
	 */
	public function testStoresTheDateInUtc( string $date, string $expectedSerialization ): void {
		$timeValue = $this->newTimeValue( $date );

		$this->assertSame( [], $timeValue->getErrors() );
		$this->assertSame( $expectedSerialization, $timeValue->getDataItem()->getSerialization() );
	}

	public static function dateProvider(): iterable {
		yield 'winter' => [ '15 January 2026 12:00 Europe/Berlin', '1/2026/1/15/11/0/0/Europe/Berlin' ];
		yield 'summer' => [ '15 July 2026 12:00 Europe/Berlin', '1/2026/7/15/10/0/0/Europe/Berlin' ];
		yield 'half hour' => [ '15 July 2026 12:00 Asia/Kolkata', '1/2026/7/15/6/30/0/Asia/Kolkata' ];
		yield 'time a clock change skips' => [ '29 March 2026 02:30 Europe/Berlin', '1/2026/3/29/1/30/0/Europe/Berlin' ];
		yield 'first of two times' => [ '25 October 2026 02:30 Europe/Berlin', '1/2026/10/25/0/30/0/Europe/Berlin' ];
		yield 'into the next year' => [ '31 December 2026 20:00 America/New_York', '1/2027/1/1/1/0/0/America/New_York' ];
		yield 'local mean time of a Julian date' => [ '1 January 1500 12:00 Europe/Berlin', '2/1500/1/1/11/6/32/Europe/Berlin' ];
		yield 'local mean time of a date BC' => [ '15 March 44 BC 12:00 Europe/Berlin', '2/-44/3/15/11/6/32/Europe/Berlin' ];
		yield 'former name' => [ '15 July 2026 12:00 Europe/Kiev', '1/2026/7/15/9/0/0/Europe/Kiev' ];
		yield 'date without a time' => [ '15 July 2026 Europe/Berlin', '1/2026/7/15' ];
		yield 'date without a time, ahead of UTC' => [ '15 July 2026 CET', '1/2026/7/15' ];
		yield 'date without a time, behind UTC' => [ '15 July 2026 EST', '1/2026/7/15' ];
		yield 'month with a short name' => [ 'July 2026 CET', '1/2026/7' ];
		yield 'year with a short name' => [ '2026 CET', '1/2026' ];
		yield 'short name in winter' => [ '15 January 2026 12:00 CET', '1/2026/1/15/11/0/0/19' ];
		yield 'short name in summer' => [ '15 July 2026 12:00 CET', '1/2026/7/15/11/0/0/19' ];
		yield 'short name in lower case' => [ '15 July 2026 12:00 cet', '1/2026/7/15/11/0/0/19' ];
		yield 'short name before the date' => [ '12:00 CET 15 July 2026', '1/2026/7/15/11/0/0/19' ];
		yield 'short name PHP gives another offset' => [ '15 July 2026 12:00 IST', '1/2026/7/15/11/0/0/50' ];
	}

	/**
	 * @dataProvider offsetProvider
	 */
	public function testStoresADateWithAnOffsetInUtc( string $date, string $expectedSerialization ): void {
		$this->testStoresTheDateInUtc( $date, $expectedSerialization );
	}

	public static function offsetProvider(): iterable {
		yield 'quarter of an hour' => [ '15 July 2026 12:00+05:45', '1/2026/7/15/6/15/0/0' ];
		yield 'after a space' => [ '15 July 2026 12:00 +05:30', '1/2026/7/15/6/30/0/0' ];
		yield 'without a colon' => [ '15 July 2026 12:00 -0330', '1/2026/7/15/15/30/0/0' ];
		yield 'without minutes' => [ '15 July 2026 12:00 +5', '1/2026/7/15/7/0/0/0' ];
		yield 'one digit' => [ '15 July 2026 12:00 +5:30', '1/2026/7/15/6/30/0/0' ];
		yield 'after PM' => [ '15 July 2026 6:23 PM +02:00', '1/2026/7/15/16/23/0/0' ];
		yield 'after seconds and PM, as Page Forms writes it' => [ '2026-07-15 06:23:10 PM +0200', '1/2026/7/15/16/23/10/0' ];
		yield 'after a fraction of a second' => [ '15 July 2026 12:00:00.250 +02:00', '1/2026/7/15/10/0/0/0' ];
		yield 'after the year, as git writes it' => [ 'Wed Jul 15 10:00:00 2026 -0500', '1/2026/7/15/15/0/0/0' ];
		yield 'date BC' => [ '15 July 44 BC 12:00:00 +0200', '2/-44/7/15/10/0/0/0' ];
		yield 'range of times' => [ '15 July 2026 10:00-11:45', '1/2026/7/15' ];
		yield 'day after a minus at the end' => [ '2026 July 12:00 -5', '1/2026/7/5/12/0/0/0' ];
		yield 'letter of a time zone that is also in the date' => [ '15 March 2026 12:00 M', '1/2026/3/15/0/0/0/53' ];
	}

	public function testReadsAnOffsetWithAMonthOfTheContentLanguage(): void {
		$this->overrideConfigValue( 'LanguageCode', 'fr' );
		Localizer::clear();

		try {
			$this->testStoresTheDateInUtc( '15 juillet 2026 12:00:00 +0200', '1/2026/7/15/10/0/0/0' );
		} finally {
			Localizer::clear();
		}
	}

	public function testReadsAnOffsetWhateverTheTimezoneOfTheWiki(): void {
		$timezone = date_default_timezone_get();
		date_default_timezone_set( 'Asia/Kathmandu' );

		try {
			$this->testStoresTheDateInUtc( '2018-10-11 18:23:59 +0200', '1/2018/10/11/16/23/59/0' );
		} finally {
			date_default_timezone_set( $timezone );
		}
	}

	public function testRejectsATimezoneWithAJulianDayNumber(): void {
		$this->assertNotSame( [], $this->newTimeValue( '2457869.500000 Africa/Abidjan' )->getErrors() );
	}

	public function testRejectsATimezoneWithAnOffset(): void {
		$this->assertNotSame( [], $this->newTimeValue( '15 July 2026 12:00+02:00 Europe/Berlin' )->getErrors() );
	}

	public function testRejectsALoneHourAfterAMinus(): void {
		$this->assertNotSame( [], $this->newTimeValue( '15 July 2026 10:00 -12' )->getErrors() );
	}

	public function testRejectsATimezoneWithAnOffsetAfterASpace(): void {
		$this->assertNotSame( [], $this->newTimeValue( '15 July 2026 12:00 +02:00 Europe/Berlin' )->getErrors() );
	}

	private function newTimeValue( string $date ): TimeValue {
		$timeValue = DataValueFactory::getInstance()->newDataValueByType( TimeValue::TYPE_ID );
		$this->assertInstanceOf( TimeValue::class, $timeValue );
		$timeValue->setUserValue( $date );

		return $timeValue;
	}

}
