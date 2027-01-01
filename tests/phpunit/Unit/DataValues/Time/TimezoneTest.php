<?php

namespace SMW\Tests\Unit\DataValues\Time;

use DateTime;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\Timezone;

/**
 * @covers \SMW\DataValues\Time\Timezone
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class TimezoneTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			Timezone::class,
			new Timezone()
		);
	}

	public function testListShortAbbreviations() {
		$this->assertIsArray(

			Timezone::listShortAbbreviations()
		);
	}

	/**
	 * @dataProvider timezoneProvider
	 */
	public function testIsValidAndIsMilitary( $abbrevation, $isValid, $isMilitary ) {
		$this->assertEquals(
			$isValid,
			Timezone::isValid( $abbrevation )
		);

		$this->assertEquals(
			$isMilitary,
			Timezone::isMilitary( $abbrevation )
		);
	}

	/**
	 * @dataProvider timezoneProvider
	 */
	public function testGetIdByAbbreviation( $abbrevation, $isValid, $isMilitary, $expectedId ) {
		$this->assertEquals(
			$expectedId,
			Timezone::getIdByAbbreviation( $abbrevation )
		);
	}

	/**
	 * @dataProvider offsetProvider
	 */
	public function testGetOffsetByAbbreviation( $abbrevation, $expected ) {
		$this->assertEquals(
			$expected,
			Timezone::getOffsetByAbbreviation( $abbrevation )
		);
	}

	/**
	 * @dataProvider shortNameProvider
	 */
	public function testShortNameHasAFixedOffset( string $name, int $expectedOffset ): void {
		$timezone = Timezone::newDateTimeZone( $name );

		$this->assertSame( $expectedOffset, $timezone->getOffset( new DateTime( '2026-01-15 12:00' ) ) );
		$this->assertSame( $expectedOffset, $timezone->getOffset( new DateTime( '2026-07-15 12:00' ) ) );
	}

	public static function shortNameProvider(): iterable {
		yield 'UTC' => [ 'UTC', 0 ];
		yield 'name PHP knows' => [ 'EST', -18000 ];
		yield 'name PHP lacks' => [ 'MESZ', 7200 ];
		yield 'name PHP gives another offset' => [ 'IST', 3600 ];
		yield 'half hour behind UTC' => [ 'NST', -12600 ];
		yield 'half hour ahead of UTC' => [ 'ACST', 34200 ];
		yield 'military' => [ 'Y', -43200 ];
	}

	/**
	 * @dataProvider localTimeProvider
	 */
	public function testOffsetOfALocationDependsOnTheDate( string $location, string $localTime, int $expectedOffset ): void {
		$this->assertSame(
			$expectedOffset,
			Timezone::getOffsetAtLocalTime( $location, Time::doUnserialize( $localTime ) )
		);
	}

	public static function localTimeProvider(): iterable {
		yield 'northern winter' => [ 'Europe/Berlin', '1/2026/1/15/12/0/0', 3600 ];
		yield 'northern summer' => [ 'Europe/Berlin', '1/2026/7/15/12/0/0', 7200 ];
		yield 'southern summer' => [ 'Australia/Sydney', '1/2026/1/15/12/0/0', 39600 ];
		yield 'southern winter' => [ 'Australia/Sydney', '1/2026/7/15/12/0/0', 36000 ];
		yield 'winter behind UTC' => [ 'America/New_York', '1/2026/1/15/12/0/0', -18000 ];
		yield 'summer behind UTC' => [ 'America/New_York', '1/2026/7/15/12/0/0', -14400 ];
		yield 'half hour' => [ 'Asia/Kolkata', '1/2026/7/15/12/0/0', 19800 ];
		yield 'last minute before a clock change' => [ 'Europe/Berlin', '1/2026/3/29/1/59/0', 3600 ];
		yield 'time a clock change skips' => [ 'Europe/Berlin', '1/2026/3/29/2/30/0', 3600 ];
		yield 'first minute after a clock change' => [ 'Europe/Berlin', '1/2026/3/29/3/0/0', 7200 ];
		yield 'first of two times' => [ 'Europe/Berlin', '1/2026/10/25/2/30/0', 7200 ];
		yield 'first of two times around midnight' => [ 'Atlantic/Azores', '1/2026/10/25/0/30/0', 0 ];
		yield 'first minute after the repeated hour' => [ 'Europe/Berlin', '1/2026/10/25/3/0/0', 3600 ];
		yield 'daylight saving before 1970' => [ 'America/New_York', '1/1960/7/15/12/0/0', -14400 ];
		yield 'local mean time before time zones' => [ 'Europe/Berlin', '1/1850/1/1/12/0/0', 3208 ];
		yield 'Julian date after a Gregorian clock change' => [ 'Europe/Berlin', '2/2026/3/20/12/0/0', 7200 ];
	}

	public function timezoneProvider() {
		$provider[] = [
			'UTC',
			true,
			false,
			0
		];

		$provider[] = [
			'Z',
			true,
			true,
			1
		];

		$provider[] = [
			'Unknown',
			false,
			false,
			false
		];

		$provider[] = [
			'Asia/Tokyo',
			true,
			false,
			'Asia/Tokyo'
		];

		$provider[] = [
			'America/Los Angeles',
			true,
			false,
			'America/Los_Angeles'
		];

		$provider[] = [
			'America/Los_Angeles',
			true,
			false,
			'America/Los_Angeles'
		];

		return $provider;
	}

	public function offsetProvider() {
		$provider[] = [
			'UTC',
			0
		];

		$provider[] = [
			'Z',
			0
		];

		$provider[] = [
			'Unknown',
			false
		];

		$provider[] = [
			'Asia/Tokyo',
			false
		];

		return $provider;
	}

}
