<?php

namespace SMW\Tests\Unit\DataValues;

use PHPUnit\Framework\TestCase;
use SMW\DataValues\TimeValue;
use SMW\DataValues\ValueParsers\TimeValueParser;
use SMW\DataValues\ValueValidators\ConstraintValueValidator;
use SMW\Services\DataValueServiceFactory;

/**
 * @covers \SMW\DataValues\TimeValue
 * @covers \SMW\DataValues\ValueParsers\TimeValueParser
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class TimeValueTest extends TestCase {

	private string $contentLanguage = 'en';

	public function testNumberBeforeMonthMarkerIsTheMonth(): void {
		$this->assertSame( '2020-11-05', $this->readDate( '5 11月 2020' ) );
	}

	public function testNumberBeforeKoreanMonthMarkerIsTheMonth(): void {
		$this->assertSame( '2020-11-05', $this->readDate( '5 11월 2020' ) );
	}

	public function testNumberBeforeYearMarkerIsTheYear(): void {
		$this->assertSame( '7-11-05', $this->readDate( '7年11月5日' ) );
	}

	public function testNumberBeforeKoreanYearMarkerIsTheYear(): void {
		$this->assertSame( '7-11-05', $this->readDate( '7년 11월 5일' ) );
	}

	public function testKoreanDayMarkerEndsTheDay(): void {
		$this->assertSame( '2020-11-05', $this->readDate( '5일 11월 2020' ) );
	}

	public function testCantoneseDayMarkerEndsTheDay(): void {
		$this->assertSame( '2020-11-05', $this->readDate( '5號 11月 2020' ) );
	}

	public function testColloquialDayMarkerEndsTheDay(): void {
		$this->assertSame( '2020-11-05', $this->readDate( '5号 11月 2020' ) );
	}

	public function testYearAndMonthMarkersAfterASpaceSeparateTheParts(): void {
		$this->assertSame( '2020-11-05', $this->readDate( '2020 年 11 月 5 日' ) );
	}

	public function testNumberBeforeYearMarkerAfterAnUnknownWordIsAPlainNumber(): void {
		$this->assertSame( '5-11-07', $this->readDate( 'Xyz 7年11月5日' ) );
	}

	public function testNumberBeforeYearMarkerAfterATimeZoneLetterIsAPlainNumber(): void {
		$this->assertSame( '5-11-07', $this->readDate( 'Z7年11月5日' ) );
	}

	public function testMonthMarkerAfterANumberAboveTwelveIsAnError(): void {
		$this->assertFalse( $this->newTimeValue( '2020年13月5日' )->isValid() );
	}

	public function testJapaneseEraYearIsTheGregorianYear(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-04-30', $this->readDate( '平成31年4月30日' ) );
	}

	public function testFirstYearOfAnEraIsWrittenGannen(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-05-01', $this->readDate( '令和元年5月1日' ) );
	}

	public function testSpaceMayFollowTheEraName(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-04-30', $this->readDate( '平成 31年4月30日' ) );
	}

	public function testYearInWhichTheEraBeginsIsInTheEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-01-01', $this->readDate( '令和元年' ) );
	}

	public function testYearInWhichTheEraEndsIsInTheEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-01-01', $this->readDate( '平成31年' ) );
	}

	public function testDateAfterTheEraEndsIsAnError(): void {
		$this->contentLanguage = 'ja';

		$this->assertFalse( $this->newTimeValue( '平成31年5月1日' )->isValid() );
	}

	public function testYearAfterTheEraEndsIsAnError(): void {
		$this->contentLanguage = 'ja';

		$this->assertFalse( $this->newTimeValue( '平成32年' )->isValid() );
	}

	public function testMonthBeforeTheEraBeginsIsAnError(): void {
		$this->contentLanguage = 'ja';

		$this->assertFalse( $this->newTimeValue( '令和元年4月' )->isValid() );
	}

	public function testMeijiDateBeforeJapanAdoptedTheGregorianCalendarIsAnError(): void {
		$this->contentLanguage = 'ja';

		$this->assertFalse( $this->newTimeValue( '明治5年12月31日' )->isValid() );
	}

	public function testMeijiDateFromJapanAdoptingTheGregorianCalendarIsTheGregorianDate(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '1873-01-01', $this->readDate( '明治6年1月1日' ) );
	}

	public function testEraLetterJoinedToTheYearIsTheEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-04-30', $this->readDate( 'H31年4月30日' ) );
	}

	public function testEraLetterJoinedToGannenIsTheFirstYearOfTheEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-05-01', $this->readDate( 'R元年5月1日' ) );
	}

	public function testLowercaseEraLetterIsTheEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '2019-04-30', $this->readDate( 'h31年4月30日' ) );
	}

	public function testEraLetterSpacedFromTheYearIsNoEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '31-04-30', $this->readDate( 'H 31年4月30日' ) );
	}

	public function testEraLetterJoinedToTheYearIsTheEraWhereItIsAlsoADateWord(): void {
		$this->contentLanguage = 'hu';

		$this->assertSame( '2019-04-30', $this->readDate( 'H31年4月30日' ) );
	}

	public function testEraLetterOfADateAfterTheEraEndsIsAnError(): void {
		$this->contentLanguage = 'ja';

		$this->assertFalse( $this->newTimeValue( 'H31年5月1日' )->isValid() );
	}

	public function testEraLetterOfADateBeforeJapanAdoptedTheGregorianCalendarIsAnError(): void {
		$this->contentLanguage = 'ja';

		$this->assertFalse( $this->newTimeValue( 'M5年12月31日' )->isValid() );
	}

	public function testRepublicOfChinaYearIsTheGregorianYear(): void {
		$this->contentLanguage = 'zh-tw';

		$this->assertSame( '2020-11-05', $this->readDate( '民國109年11月5日' ) );
	}

	public function testRepublicOfChinaYearInSimplifiedChineseIsTheGregorianYear(): void {
		$this->contentLanguage = 'zh-cn';

		$this->assertSame( '2020-11-05', $this->readDate( '民国109年11月5日' ) );
	}

	public function testYearBeforeTheRepublicOfChinaIsAnError(): void {
		$this->contentLanguage = 'zh-tw';

		$this->assertFalse( $this->newTimeValue( '民國前1年' )->isValid() );
	}

	public function testGregorianEraNameBeforeChristIsBc(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( '-68-11-05', $this->readDate( '紀元前68年11月5日' ) );
	}

	public function testNumberAfterGregorianEraNameAnnoDominiIsTheYear(): void {
		$this->contentLanguage = 'zh-cn';

		$this->assertSame( '7-11-05', $this->readDate( '公元7年11月5日' ) );
	}

	public function testGregorianEraNameAnnoDominiStatesTheEra(): void {
		$this->contentLanguage = 'ja';

		$this->assertSame( 1, $this->newTimeValue( '西暦2020年11月5日' )->getDataItem()->getEra() );
	}

	public function testEraNameOfSeveralWordsAfterTheYearIsRead(): void {
		$this->contentLanguage = 'de';

		$this->assertSame( '-68-11-05', $this->readDate( '5. November 68 v. Chr.' ) );
	}

	public function testEraNameWithADashIsRead(): void {
		$this->contentLanguage = 'fr';

		$this->assertSame( '-68-11-05', $this->readDate( '5 novembre 68 av. J.-C.' ) );
	}

	public function testEraNameWithAZeroWidthJoinerIsRead(): void {
		$this->contentLanguage = 'si';

		$this->assertSame( '-68-01-01', $this->readDate( "ක්\u{200D}රි.පූ. 68" ) );
	}

	public function testEraNameOfALanguageTheContentLanguageFallsBackToIsRead(): void {
		$this->contentLanguage = 'bar';

		$this->assertSame( '-68-11-05', $this->readDate( '5. November 68 v. Chr.' ) );
	}

	public function testSpacedGregorianEraNameBeforeChristIsBc(): void {
		$this->contentLanguage = 'ko';

		$this->assertSame( '-68-11-05', $this->readDate( '기원전 68년 11월 5일' ) );
	}

	private function readDate( string $value ): string {
		$dataItem = $this->newTimeValue( $value )->getDataItem();

		return sprintf( '%d-%02d-%02d', $dataItem->getYear(), $dataItem->getMonth(), $dataItem->getDay() );
	}

	private function newTimeValue( string $value ): TimeValue {
		$dataValueServiceFactory = $this->createStub( DataValueServiceFactory::class );
		$dataValueServiceFactory->method( 'getValueParser' )->willReturn( new TimeValueParser() );
		$dataValueServiceFactory->method( 'getConstraintValueValidator' )
			->willReturn( $this->createStub( ConstraintValueValidator::class ) );

		$timeValue = new TimeValue( '_dat' );
		$timeValue->setDataValueServiceFactory( $dataValueServiceFactory );
		$timeValue->setOption( TimeValue::OPT_CONTENT_LANGUAGE, $this->contentLanguage );
		$timeValue->setUserValue( $value );

		return $timeValue;
	}

}
