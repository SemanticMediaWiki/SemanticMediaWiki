<?php

namespace SMW\Tests\Unit\DataValues\Time;

use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\IntlTimeFormatter;
use SMW\Localizer\Localizer;

/**
 * @covers \SMW\DataValues\Time\IntlTimeFormatter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class IntlTimeFormatterTest extends TestCase {

	public function testCanConstruct() {
		$dataItem = $this->getMockBuilder( Time::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			IntlTimeFormatter::class,
			new IntlTimeFormatter( $dataItem )
		);
	}

	/**
	 * @dataProvider formatProvider
	 */
	public function testFormat( $serialization, $languageCode, $formatOption, $expected ) {
		$language = $this->getMockBuilder( Language::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new IntlTimeFormatter(
			Time::doUnserialize( $serialization ),
			Localizer::getInstance()->getLanguage( $languageCode )
		);

		$this->assertEquals(
			$expected,
			$instance->format( $formatOption )
		);
	}

	/**
	 * The words and spaces between a date and its time differ between ICU versions
	 *
	 * @dataProvider localizedFormatProvider
	 */
	public function testGetLocalizedFormat( string $serialization, int $flag, string $expectedPattern ) {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( $serialization ),
			Localizer::getInstance()->getLanguage( 'en' )
		);

		$this->assertMatchesRegularExpression(
			$expectedPattern,
			$instance->getLocalizedFormat( $flag )
		);
	}

	public function testTimezoneOfTheWikiDoesNotShiftTheTime(): void {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '1/2026/3/29/2/30/0/Asia/Tokyo' ),
			Localizer::getInstance()->getLanguage( 'en' )
		);

		$reset = date_default_timezone_get();
		date_default_timezone_set( 'Europe/Berlin' );

		try {
			$text = $instance->getLocalizedFormat( IntlTimeFormatter::LOCL_TIMEZONE );
		} finally {
			date_default_timezone_set( $reset );
		}

		$this->assertStringContainsString( '11:30:00', $text );
	}

	/**
	 * @dataProvider shiftedDateProvider
	 */
	public function testTimeOffsetMovesTheDate( string $serialization, int $offset, string $expectedDate, string $expectedTime ): void {
		$text = $this->formatWithWikiTimeOffset( $serialization, $offset, IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET );

		$this->assertStringContainsString( $expectedDate, $text );
		$this->assertStringContainsString( $expectedTime, $text );
	}

	public static function shiftedDateProvider(): iterable {
		yield 'into the next year' => [ '1/2024/12/31/23/30/0/0', 60, 'January 1, 2025', '00:30:00' ];
		yield 'after 9999' => [ '1/12000/12/31/23/30/0/0', 60, 'January 1, 12001', '00:30:00' ];
		yield 'into the Julian leap day' => [ '2/1500/2/28/23/30/0/0', 60, 'February 29, 1500', '00:30:00' ];
		yield 'within the Julian leap day' => [ '2/1500/2/29/12/30/0/0', 60, 'February 29, 1500', '13:30:00' ];
		yield 'from AD into BC' => [ '2/1/1/1/0/30/0/0', -60, 'December 31, 1 BC', '23:30:00' ];
	}

	public function testTimeOffsetMovesTheDateFromBCIntoAD(): void {
		$this->assertMatchesRegularExpression(
			'/^January 1, 1\b(?! BC)/',
			$this->formatWithWikiTimeOffset( '2/-1/12/31/23/30/0/0', 60, IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET )
		);
	}

	public function testTimeOffsetKeepsAStatedEra(): void {
		$this->assertStringContainsString(
			'May 5, 300 AD',
			$this->formatWithWikiTimeOffset( '2/+300/5/5/12/0/0/0', 60, IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET )
		);
	}

	/**
	 * @testWith ["1/2026/7/15/10/0/0/Asia/Tokyo"]
	 *           ["1/2026/7/15/10/0/0/32"]
	 */
	public function testTimezoneReplacesTheTimeOffset( string $serialization ): void {
		$this->assertSame(
			$this->formatWithWikiTimeOffset( $serialization, 0, IntlTimeFormatter::LOCL_TIMEZONE ),
			$this->formatWithWikiTimeOffset( $serialization, 60, IntlTimeFormatter::LOCL_TIMEZONE | IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET )
		);
	}

	public function testWritesTheLeapDayOfAJulianDate(): void {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '2/1500/2/29' ),
			Localizer::getInstance()->getLanguage( 'en' )
		);

		$this->assertSame( 'February 29, 1500', $instance->getLocalizedFormat() );
	}

	private function formatWithWikiTimeOffset( string $serialization, int $offset, int $flag ): string {
		$reset = $GLOBALS['wgLocalTZoffset'] ?? 0;
		$GLOBALS['wgLocalTZoffset'] = $offset;

		try {
			$instance = new IntlTimeFormatter(
				Time::doUnserialize( $serialization ),
				Localizer::getInstance()->getLanguage( 'en' )
			);

			return $instance->getLocalizedFormat( $flag );
		} finally {
			$GLOBALS['wgLocalTZoffset'] = $reset;
		}
	}

	/**
	 * @testWith ["1/2026/1/1", "January 1, 2026"]
	 *           ["1/2026/1", "January 2026"]
	 *           ["1/2026", "2026"]
	 */
	public function testTimeOffsetLeavesADateWithoutATimeAsItIs( string $serialization, string $expected ): void {
		$this->assertSame( $expected, $this->formatWithWikiTimeOffset( $serialization, -60, IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET ) );
	}

	public function testTimezoneLeavesADateWithoutATimeAsItIs(): void {
		$date = new Time( Time::CM_GREGORIAN, 2026, 7, 15, false, false, false, 'America/New_York' );

		$this->assertSame(
			'July 15, 2026',
			( new IntlTimeFormatter( $date, Localizer::getInstance()->getLanguage( 'en' ) ) )->getLocalizedFormat( IntlTimeFormatter::LOCL_TIMEZONE )
		);
	}

	public function testCustomFormatWritesATimeThatTheTimezoneOfTheWikiSkips(): void {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '1/2026/3/29/2/30/0/0' ),
			Localizer::getInstance()->getLanguage( 'en' )
		);
		$reset = date_default_timezone_get();
		date_default_timezone_set( 'Europe/Berlin' );

		try {
			$text = $instance->format( 'Y-m-d H:i T' );
		} finally {
			date_default_timezone_set( $reset );
		}

		$this->assertSame( '2026-03-29 02:30 UTC', $text );
	}

	public function testWritesTheEraOfTheLanguage(): void {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '2/-68' ),
			Localizer::getInstance()->getLanguage( 'de' )
		);

		$this->assertSame( '68 v. Chr.', $instance->getLocalizedFormat() );
	}

	public function testContainsValidDateFormatRule() {
		$formatOption = 'F Y/m/d H:i:s';

		$language = $this->getMockBuilder( Language::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '1/2000/12/12/1/1/20.200' ),
			$language
		);

		$this->assertTrue(
			$instance->containsValidDateFormatRule( $formatOption )
		);
	}

	public function testFormatWithLocalizedMonthReplacement() {
		// F - A full textual representation of a month, such as January or March
		$formatOption = 'F Y/m/d H:i:s';

		$language = $this->getMockBuilder( Language::class )
			->disableOriginalConstructor()
			->getMock();

		$language->expects( $this->once() )
			->method( 'getMonthName' )
			->with( '12' )
			->willReturn( 'Foo' );

		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '1/2000/12/12/1/1/20.200' ),
			$language
		);

		$this->assertEquals(
			'Foo 2000/12/12 01:01:20',
			$instance->format( $formatOption )
		);
	}

	public function formatProvider() {
		# 0
		$provider[] = [
			'1/2000/12/12/1/1/20/200',
			'en',
			'Y/m/d H:i:s',
			'2000/12/12 01:01:20'
		];

		# 1
		$provider[] = [
			'2/2000/12/12/1/1/20/200',
			'en',
			'Y/m/d H:i:s',
			'2000/12/12 01:01:20'
		];

		# 2
		$provider[] = [
			'1/2000/12/12/1/1/20.200',
			'en',
			'Y/m/d H:i:s.u',
			'2000/12/12 01:01:20.200000'
		];

		# 3
		$provider['on monthnumber 12'] = [
			'1/2000/12/12',
			'en',
			'Y-m-d M',
			'2000-12-12 Dec'
		];

		# 4
		$provider['on daynumber 7'] = [
			'1/2016/05/08/1/1/20/200',
			'en',
			'Y-m-d D',
			'2016-05-08 Sun'
		];

		# 5
		$provider['on timezone 1'] = [
			'1/1970/1/12/11/43/0/14',
			'en',
			'Y-m-d H:i:s T',
			'1970-01-12 11:43:00 UTC'
		];

		return $provider;
	}

	public static function localizedFormatProvider(): iterable {
		yield 'time' => [
			'1/2000/12/12/1/1/20/200',
			IntlTimeFormatter::LOCL_DEFAULT,
			'/^December 12, 2000\D+01:01:20$/u'
		];

		yield 'midnight' => [
			'1/2016/05/08/0/0/0/0',
			IntlTimeFormatter::LOCL_DEFAULT,
			'/^May 8, 2016\D+00:00:00$/u'
		];

		yield 'timezone' => [
			'1/1970/1/12/11/43/0/14',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^January 12, 1970\D+12:43:00\s+BST$/u'
		];

		yield 'military timezone' => [
			'1/2000/12/12/23/30/0/2',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^December 13, 2000\D+00:30:00\s+A$/u'
		];

		yield 'location in winter' => [
			'1/2026/1/15/11/0/0/Europe/Berlin',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^January 15, 2026\D+12:00:00\s+Europe\/Berlin$/u'
		];

		yield 'location in summer' => [
			'1/2026/7/15/10/0/0/Europe/Berlin',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^July 15, 2026\D+12:00:00\s+Europe\/Berlin$/u'
		];

		yield 'local mean time of a location' => [
			'2/1500/1/1/11/6/32/Europe/Berlin',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^January 1, 1500\D+12:00:00\s+Europe\/Berlin$/u'
		];

		yield 'timezone PHP lacks' => [
			'1/2026/7/15/10/0/0/55',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^July 15, 2026\D+12:00:00\s+MESZ$/u'
		];

		yield 'unknown timezone' => [
			'1/2000/12/12/23/30/0/Foo',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^December 12, 2000\D+23:30:00$/u'
		];
	}

}
