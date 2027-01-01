<?php

namespace SMW\Tests\Unit\DataValues\Time;

use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\IntlTimeFormatter;
use SMW\Localizer\Localizer;
use SMW\MediaWiki\LocalTime;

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

	/**
	 * @dataProvider shiftedDateProvider
	 */
	public function testTimeOffsetMovesTheDate( string $serialization, int $offset, string $expectedDate, string $expectedTime ): void {
		$text = $this->formatWithWikiTimeOffset( $serialization, $offset );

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
			$this->formatWithWikiTimeOffset( '2/-1/12/31/23/30/0/0', 60 )
		);
	}

	public function testTimeOffsetKeepsAStatedEra(): void {
		$this->assertStringContainsString(
			'May 5, 300 AD',
			$this->formatWithWikiTimeOffset( '2/+300/5/5/12/0/0/0', 60 )
		);
	}

	public function testWritesTheLeapDayOfAJulianDate(): void {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( '2/1500/2/29' ),
			Localizer::getInstance()->getLanguage( 'en' )
		);

		$this->assertSame( 'February 29, 1500', $instance->getLocalizedFormat() );
	}

	private function formatWithWikiTimeOffset( string $serialization, int $offset ): string {
		$reset = $GLOBALS['wgLocalTZoffset'] ?? 0;
		$GLOBALS['wgLocalTZoffset'] = $offset;

		try {
			$instance = new IntlTimeFormatter(
				Time::doUnserialize( $serialization ),
				Localizer::getInstance()->getLanguage( 'en' )
			);

			return $instance->getLocalizedFormat( IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET );
		} finally {
			$GLOBALS['wgLocalTZoffset'] = $reset;
			// getWikiLocalTime mutated the LocalTime static offset; reset it to
			// the class default so it does not leak into later test classes.
			LocalTime::setLocalTimeOffset( 0 );
		}
	}

	/**
	 * @testWith ["1/2024/6/1", "June 1, 2024"]
	 *           ["1/2024/6", "June 2024"]
	 */
	public function testTimeOffsetAddsNoPartsToTheDate( string $serialization, string $expected ): void {
		$this->assertSame( $expected, $this->formatWithWikiTimeOffset( $serialization, 60 ) );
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

		yield 'unknown timezone' => [
			'1/2000/12/12/23/30/0/Foo',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'/^December 12, 2000\D+23:30:00$/u'
		];
	}

}
