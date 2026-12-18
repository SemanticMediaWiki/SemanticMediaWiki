<?php

namespace SMW\Tests\Integration\DataValues;

use IntlDateFormatter;
use MediaWiki\Language\LanguageCode;
use NumberFormatter;
use SMW\DataItems\Time;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\Localizer\Localizer;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Dates as ICU and MediaWiki write them, read in the language of the wiki or the page
 *
 * @covers \SMW\DataValues\Time\DateWords
 * @covers \SMW\DataValues\ValueParsers\TimeValueParser
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class TimeValueDateWordsTest extends SMWIntegrationTestCase {

	private const TIMESTAMP = '20201105000000';

	protected function tearDown(): void {
		Localizer::clear();

		parent::tearDown();
	}

	/**
	 * @dataProvider icuDateProvider
	 */
	public function testReadsTheDateIcuWritesInTheWikiLanguage( string $languageCode ): void {
		$this->setWikiLanguage( $languageCode );

		$this->assertSame(
			$this->newDate( 5 ),
			$this->read( $this->formatWithIcu( $languageCode, 5 ), $languageCode )
		);
	}

	public static function icuDateProvider(): iterable {
		yield 'word between the parts' => [ 'es' ];
		yield 'different words between the parts' => [ 'ca' ];
		yield 'word after the year' => [ 'lv' ];
		yield 'words of one letter' => [ 'lt' ];
	}

	public function testReadsTheDateIcuWritesInALanguageTheWikiLanguageFallsBackTo(): void {
		$this->setWikiLanguage( 'ext' );

		$this->assertSame( $this->newDate( 5 ), $this->read( $this->formatWithIcu( 'es', 5 ), 'ext' ) );
	}

	public function testReadsTheDateMediaWikiWritesInTheWikiLanguage(): void {
		$this->setWikiLanguage( 'vi' );

		$date = $this->getServiceContainer()->getLanguageFactory()->getLanguage( 'vi' )
			->date( self::TIMESTAMP, false, 'vi spelloutmonth' );

		$this->assertSame( $this->newDate( 5 ), $this->read( $date, 'vi' ) );
	}

	public function testReadsTheWikiLanguagesDateOnAPageInAnotherLanguage(): void {
		$this->setWikiLanguage( 'es' );

		$this->assertSame( $this->newDate( 5 ), $this->read( $this->formatWithIcu( 'es', 5 ), 'en' ) );
	}

	public function testReadsThePageLanguagesDateOnAWikiInAnotherLanguage(): void {
		$this->setWikiLanguage( 'en' );

		$this->assertSame( $this->newDate( 5 ), $this->read( $this->formatWithIcu( 'es', 5 ), 'es' ) );
	}

	/**
	 * @dataProvider ordinalProvider
	 */
	public function testReadsAnOrdinalDayIcuWritesInTheWikiLanguage( string $languageCode ): void {
		$this->setWikiLanguage( $languageCode );

		$date = preg_replace(
			'/(?<![0-9])1(?![0-9])/',
			NumberFormatter::create( LanguageCode::bcp47( $languageCode ), NumberFormatter::ORDINAL )->format( 1 ),
			$this->formatWithIcu( $languageCode, 1 )
		);

		$this->assertSame( $this->newDate( 1 ), $this->read( $date, $languageCode ) );
	}

	public static function ordinalProvider(): iterable {
		yield 'ending of several letters' => [ 'fr' ];
		yield 'ending of one letter' => [ 'nl' ];
		yield 'ending after a period' => [ 'es' ];
		yield 'ending without a period' => [ 'it' ];
		yield 'ending after an apostrophe' => [ 'ky' ];
	}

	/**
	 * Afrikaans ends ordinal days with "de", as in "2de", which Spanish writes between the parts of a date
	 */
	public function testReadsAWordBetweenThePartsThatEndsOrdinalDaysInTheWikiLanguage(): void {
		$this->setWikiLanguage( 'af' );

		$this->assertSame( $this->newDate( 5 ), $this->read( $this->formatWithIcu( 'es', 5 ), 'es' ) );
	}

	public function testReadsADateAfterAWeekdayAsMediaWikiWritesThem(): void {
		$this->setWikiLanguage( 'vi' );
		$language = $this->getServiceContainer()->getLanguageFactory()->getLanguage( 'vi' );

		// 17 March 1850 was a Sunday, MediaWiki's first weekday
		$date = $language->getWeekdayName( 1 ) . ', ' . $language->date( '18500317000000' );

		$this->assertSame( ( new Time( Time::CM_GREGORIAN, 1850, 3, 17 ) )->getSerialization(), $this->read( $date, 'vi' ) );
	}

	/**
	 * Taroko's date format writes the weekday after the date, with a name that only MediaWiki has
	 */
	public function testReadsADateWithAWeekdayInMediaWikisDateFormat(): void {
		$this->setWikiLanguage( 'trv' );

		$date = $this->getServiceContainer()->getLanguageFactory()->getLanguage( 'trv' )->date( self::TIMESTAMP );

		$this->assertSame( $this->newDate( 5 ), $this->read( $date, 'trv' ) );
	}

	public function testReadsADateWithAWordBeforeItsTimeAsIcuWritesThem(): void {
		$this->setWikiLanguage( 'da' );

		$formatter = new IntlDateFormatter( 'da@calendar=gregorian', IntlDateFormatter::LONG, IntlDateFormatter::SHORT, 'UTC', IntlDateFormatter::GREGORIAN );

		$this->assertSame( [], $this->findErrors( $formatter->format( gmmktime( 14, 30, 0, 11, 5, 2020 ) ), 'da' ) );
	}

	public function testReadsAnEnglishOrdinalDayInAnyWikiLanguage(): void {
		$this->setWikiLanguage( 'de' );

		$this->assertSame( $this->newDate( 1 ), $this->read( '1st November 2020', 'de' ) );
	}

	private function setWikiLanguage( string $languageCode ): void {
		$this->setService( 'ContentLanguage', $this->getServiceContainer()->getLanguageFactory()->getLanguage( $languageCode ) );
		Localizer::clear();
	}

	private function formatWithIcu( string $languageCode, int $day ): string {
		$formatter = new IntlDateFormatter(
			LanguageCode::bcp47( $languageCode ) . '@calendar=gregorian',
			IntlDateFormatter::LONG,
			IntlDateFormatter::NONE,
			'UTC',
			IntlDateFormatter::GREGORIAN
		);

		return $formatter->format( gmmktime( 0, 0, 0, 11, $day, 2020 ) );
	}

	private function newDate( int $day ): string {
		return ( new Time( Time::CM_GREGORIAN, 2020, 11, $day ) )->getSerialization();
	}

	private function read( string $date, string $pageLanguageCode ): string {
		return $this->newTimeValue( $date, $pageLanguageCode )->getDataItem()->getSerialization();
	}

	private function findErrors( string $date, string $pageLanguageCode ): array {
		return $this->newTimeValue( $date, $pageLanguageCode )->getErrors();
	}

	private function newTimeValue( string $date, string $pageLanguageCode ): DataValue {
		$timeValue = DataValueFactory::getInstance()->newDataValueByType( '_dat' );
		$timeValue->setOption( DataValue::OPT_CONTENT_LANGUAGE, $pageLanguageCode );
		$timeValue->setUserValue( $date );

		return $timeValue;
	}

}
