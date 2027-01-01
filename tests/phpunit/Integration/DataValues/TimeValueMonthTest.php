<?php

namespace SMW\Tests\Integration\DataValues;

use SMW\DataItems\Time;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\Localizer\Localizer;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Uses the integration base class to set the wiki's content language.
 *
 * @covers \SMW\DataValues\ValueParsers\TimeValueParser
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class TimeValueMonthTest extends SMWIntegrationTestCase {

	protected function tearDown(): void {
		Localizer::clear();

		parent::tearDown();
	}

	/**
	 * @dataProvider dateProvider
	 */
	public function testCaptionReadsBackOnAPageInAnotherLanguage( Time $dataItem ): void {
		$this->setWikiLanguage( 'de' );

		$this->assertSame( $dataItem->getSerialization(), $this->readCaption( $dataItem, 'fr' ) );
	}

	public static function dateProvider(): iterable {
		yield 'day' => [ new Time( Time::CM_GREGORIAN, 2020, 3, 5 ) ];
		yield 'month' => [ new Time( Time::CM_GREGORIAN, 2020, 3 ) ];
		yield 'before Christ' => [ new Time( Time::CM_JULIAN, -68, 3, 5 ) ];
	}

	public function testCaptionWithAMonthNameOfSeveralWordsReadsBackOnAPageInAnotherLanguage(): void {
		$this->setWikiLanguage( 'ga' );

		$dataItem = new Time( Time::CM_GREGORIAN, 2020, 9, 5 );

		$this->assertSame( $dataItem->getSerialization(), $this->readCaption( $dataItem, 'en' ) );
	}

	/**
	 * @dataProvider icuDateProvider
	 */
	public function testDateAsIcuWritesItReadsAsItsDate( string $wikiLanguageCode, string $pageLanguageCode ): void {
		$this->setWikiLanguage( $wikiLanguageCode );

		$this->assertSame(
			( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) )->getSerialization(),
			$this->read( '5. marraskuuta 2020', $pageLanguageCode )
		);
	}

	public static function icuDateProvider(): iterable {
		yield 'page language' => [ 'en', 'fi' ];
		yield 'wiki language' => [ 'fi', 'en' ];
	}

	public function testCaptionWithAMonthNameOfSeveralWordsReadsBackWhereThePageLanguageNamesAMonthWithOneOfThem(): void {
		$this->setWikiLanguage( 'mn' );

		$dataItem = new Time( Time::CM_GREGORIAN, 2020, 1 );

		$this->assertSame( $dataItem->getSerialization(), $this->readCaption( $dataItem, 'nog' ) );
	}

	public function testMonthNameOfTheWikiLanguageIsNoMonthInADateWithAMonthNameOfThePageLanguage(): void {
		$this->setWikiLanguage( 'de' );

		$name = Localizer::getInstance()->getMonthNames( 'de' )->getMonthCaption()->getMonthName( 5 );

		$this->assertSame(
			( new Time( Time::CM_GREGORIAN, 2020, 1, 5 ) )->getSerialization(),
			$this->read( "$name 5 January 2020", 'en' )
		);
	}

	public function testIcuMonthNameIsNoMonthInADateWithAMonthNameOfThePageLanguage(): void {
		$this->setWikiLanguage( 'fi' );

		$this->assertSame(
			( new Time( Time::CM_GREGORIAN, 2020, 1, 5 ) )->getSerialization(),
			$this->read( 'marraskuuta 5 January 2020', 'en' )
		);
	}

	/**
	 * @dataProvider fallbackDateProvider
	 */
	public function testReadsTheMonthNamesOfTheLanguageThatThePageLanguageFallsBackTo( string $value, string $pageLanguageCode, Time $expected ): void {
		$this->setWikiLanguage( 'en' );

		$this->assertSame( $expected->getSerialization(), $this->read( $value, $pageLanguageCode ) );
	}

	public static function fallbackDateProvider(): iterable {
		yield 'Northern Sami reads Norwegian' => [ '5 desember 2020', 'se', new Time( Time::CM_GREGORIAN, 2020, 12, 5 ) ];
		yield 'first of two dates' => [ '5. Januar 2019 – 3. April 2020', 'gsw', new Time( Time::CM_GREGORIAN, 2019, 1, 5 ) ];
		yield 'name that the language gives to another month' => [ '5 май 2020', 'kum', new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ];
		yield 'after a weekday spelled like a month' => [ 'màr 5 febbraio 2020', 'lmo', new Time( Time::CM_GREGORIAN, 2020, 2, 5 ) ];
	}

	public function testCaptionInTheWikiLanguageReadsBackWhereAFallbackOfThePageLanguageGivesItsMonthNameToAnotherMonth(): void {
		$this->setWikiLanguage( 'pl' );

		$dataItem = new Time( Time::CM_GREGORIAN, 2020, 11, 5 );

		$this->assertSame( $dataItem->getSerialization(), $this->readCaption( $dataItem, 'sh' ) );
	}

	private function setWikiLanguage( string $languageCode ): void {
		$this->setService( 'ContentLanguage', $this->getServiceContainer()->getLanguageFactory()->getLanguage( $languageCode ) );
		Localizer::clear();
	}

	private function readCaption( Time $dataItem, string $pageLanguageCode ): string {
		return $this->read( DataValueFactory::getInstance()->newDataValueByItem( $dataItem )->getWikiValue(), $pageLanguageCode );
	}

	private function read( string $value, string $pageLanguageCode ): string {
		$timeValue = DataValueFactory::getInstance()->newDataValueByType( '_dat' );
		$timeValue->setOption( DataValue::OPT_CONTENT_LANGUAGE, $pageLanguageCode );
		$timeValue->setUserValue( $value );

		return $timeValue->getDataItem()->getSerialization();
	}

}
