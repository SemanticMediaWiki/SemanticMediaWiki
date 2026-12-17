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
	 * @dataProvider localizedFormatProvider
	 */
	public function testGetLocalizedFormat( $serialization, $languageCode, $flag, $expected ) {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( $serialization ),
			Localizer::getInstance()->getLanguage( $languageCode )
		);

		$this->assertEquals(
			$expected,
			$instance->getLocalizedFormat( $flag )
		);
	}

	/**
	 * @dataProvider languageDateFormatProvider
	 */
	public function testGetLocalizedFormatUsesTheDateFormatAndNamesOfTheLanguage( string $serialization, string $languageCode, string $expected ): void {
		$instance = new IntlTimeFormatter(
			Time::doUnserialize( $serialization ),
			$this->newLanguageWithNumberedNames( $languageCode )
		);

		$this->assertSame(
			$expected,
			$instance->getLocalizedFormat( IntlTimeFormatter::LOCL_DEFAULT )
		);
	}

	private function newLanguageWithNumberedNames( string $languageCode ): Language {
		$language = $this->createStub( Language::class );
		$language->method( 'getCode' )->willReturn( $languageCode );
		$language->method( 'getMonthName' )->willReturnCallback( static fn ( $month ) => "month-name-$month" );
		$language->method( 'getMonthAbbreviation' )->willReturnCallback( static fn ( $month ) => "month-abbreviation-$month" );
		$language->method( 'getWeekdayName' )->willReturnCallback( static fn ( $day ) => "weekday-name-$day" );
		$language->method( 'getWeekdayAbbreviation' )->willReturnCallback( static fn ( $day ) => "weekday-abbreviation-$day" );

		return $language;
	}

	public function testGetLocalizedFormatWithWikiTimeOffset() {
		$reset = $GLOBALS['wgLocalTZoffset'] ?? 0;
		$GLOBALS['wgLocalTZoffset'] = 60;

		try {
			$instance = new IntlTimeFormatter(
				Time::doUnserialize( '1/2024/06/01/14/00/00/00' ),
				Localizer::getInstance()->getLanguage( 'en' )
			);

			// 14:00 + 60 min wiki offset = 15:00, independent of any user pref.
			$this->assertStringContainsString(
				'15:00',
				$instance->getLocalizedFormat( IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET )
			);
		} finally {
			$GLOBALS['wgLocalTZoffset'] = $reset;
			// getWikiLocalTime mutated the LocalTime static offset; reset it to
			// the class default so it does not leak into later test classes.
			LocalTime::setLocalTimeOffset( 0 );
		}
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

	public function localizedFormatProvider() {
		# 0
		$provider[] = [
			'1/2000/12/12/1/1/20/200',
			'en',
			IntlTimeFormatter::LOCL_DEFAULT,
			'01:01:20, 12 December 2000'
		];

		# 1
		$provider['midnight-en'] = [
			'1/2016/05/08/0/0/0/0',
			'en',
			IntlTimeFormatter::LOCL_DEFAULT,
			'00:00:00, 8 May 2016'
		];

		# 2
		$provider['after-midnight'] = [
			'1/2016/05/08/0/0/01/0',
			'en',
			IntlTimeFormatter::LOCL_DEFAULT,
			'00:00:01, 8 May 2016'
		];

		# 3
		$provider['timezone-short'] = [
			'1/1970/1/12/11/43/0/14',
			'en',
			IntlTimeFormatter::LOCL_TIMEZONE,
			'12:43:00 BST, 12 January 1970'
		];

		# 4
		// -'07:43:00 America/Cuiaba, 12 January 1970'
		// +'08:43:00 America/Cuiaba, 12 January 1970'
		// Because of Daylight Saving Time UTC-3/Standard Time UTC-4
		//	$provider['timezone-long'] = array(
		//		'1/1970/1/12/11/43/0/America/Cuiaba',
		//		'en',
		//		IntlTimeFormatter::LOCL_TIMEZONE,
		//		'07:43:00 America/Cuiaba, 12 January 1970'
		//	);

		return $provider;
	}

	public static function languageDateFormatProvider(): iterable {
		yield 'ja' => [
			'1/2000/12/12/1/1/20/200',
			'ja',
			'2000年12月12日 (weekday-abbreviation-3) 01:01:20'
		];

		yield 'es' => [
			'1/2000/12/12/1/1/20/200',
			'es',
			'01:01:20 12 month-abbreviation-12 2000'
		];

		yield 'ja on a Monday' => [
			'1/2016/05/02/1/1/20/200',
			'ja',
			'2016年5月2日 (weekday-abbreviation-2) 01:01:20'
		];

		yield 'ja on a Sunday' => [
			'1/2016/05/08/1/1/20/200',
			'ja',
			'2016年5月8日 (weekday-abbreviation-1) 01:01:20'
		];

		yield 'ja at midnight' => [
			'1/2016/05/08/00/00/00/00',
			'ja',
			'2016年5月8日 (weekday-abbreviation-1) 00:00:00'
		];
	}

}
