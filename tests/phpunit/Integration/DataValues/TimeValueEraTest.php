<?php

namespace SMW\Tests\Integration\DataValues;

use SMW\DataItems\Time;
use SMW\DataValueFactory;
use SMW\DataValues\DataValue;
use SMW\Localizer\Localizer;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @covers \SMW\DataValues\Time\GregorianEraNames
 * @covers \SMW\DataValues\Time\DateCaption
 * @covers \SMW\DataValues\ValueParsers\TimeValueParser
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class TimeValueEraTest extends SMWIntegrationTestCase {

	protected function tearDown(): void {
		Localizer::clear();

		parent::tearDown();
	}

	/**
	 * @dataProvider languageProvider
	 */
	public function testCaptionReadsBackInTheWikiLanguage( string $languageCode ): void {
		$this->setWikiLanguage( $languageCode );

		$beforeChrist = new Time( Time::CM_JULIAN, -68, 11, 5 );
		$annoDomini = new Time( Time::CM_GREGORIAN, '+2020', 11, 5 );

		$this->assertSame(
			[ $beforeChrist->getSerialization(), $annoDomini->getSerialization() ],
			[ $this->readCaption( $beforeChrist, $languageCode ), $this->readCaption( $annoDomini, $languageCode ) ]
		);
	}

	public static function languageProvider(): iterable {
		yield 'BC and AD' => [ 'en' ];
		yield 'name of several words' => [ 'de' ];
		yield 'name with a dash' => [ 'fr' ];
		yield 'name with a hyphen' => [ 'hi' ];
		yield 'name of one letter' => [ 'ar' ];
		yield 'name with a gershayim' => [ 'he' ];
		yield 'name with a zero-width joiner' => [ 'si' ];
		yield 'name with combining marks' => [ 'th' ];
		yield 'era before the year' => [ 'tr' ];
		yield 'full names' => [ 'id' ];
		yield 'year first, era joined to the year' => [ 'ja' ];
		yield 'year first, era spaced from the year' => [ 'ko' ];
		yield 'year first, English names' => [ 'ryu' ];
	}

	public function testCaptionReadsBackOnAPageInAnotherLanguage(): void {
		$this->setWikiLanguage( 'de' );

		$dataItem = new Time( Time::CM_JULIAN, -68 );

		$this->assertSame( $dataItem->getSerialization(), $this->readCaption( $dataItem, 'en' ) );
	}

	public function testLongerEraNameOfTheWikiLanguageWinsOverAShorterOneOfThePageLanguageInsideIt(): void {
		$this->setWikiLanguage( 'be' );

		$dataItem = new Time( Time::CM_JULIAN, -68 );

		$this->assertSame( $dataItem->getSerialization(), $this->readCaption( $dataItem, 'ru' ) );
	}

	public function testEraNameOfTheWikiLanguageIsReadWhereThePageLanguageWritesItWithoutASpace(): void {
		$this->setWikiLanguage( 'hi' );

		$this->assertSame( 1, $this->newTimeValue( '2020 ईसवी सन', 'mr' )->getDataItem()->getEra() );
	}

	public function testCaptionTakesTheEraNamesOfTheWikiLanguage(): void {
		$this->setWikiLanguage( 'de' );

		$this->assertSame( '68 v. Chr.', $this->newCaption( new Time( Time::CM_GREGORIAN, -68 ) ) );
	}

	public function testCaptionTakesTheEraNamesOfALanguageTheWikiLanguageFallsBackTo(): void {
		$dataItem = new Time( Time::CM_JULIAN, -68 );

		$this->setWikiLanguage( 'de' );
		$german = $this->newCaption( $dataItem );

		$this->setWikiLanguage( 'bar' );

		$this->assertSame( $german, $this->newCaption( $dataItem ) );
	}

	public function testCaptionTakesTheEraNamesOfALanguageTheWikiLanguageFallsBackToWhereIcuHasNoneOfItsOwn(): void {
		$dataItem = new Time( Time::CM_JULIAN, -68 );

		$this->setWikiLanguage( 'it' );
		$italian = $this->newCaption( $dataItem );

		$this->setWikiLanguage( 'lij' );

		$this->assertSame( $italian, $this->newCaption( $dataItem ) );
	}

	public function testCaptionTakesFullEraNamesWhereAbbreviationsWouldNotReadBack(): void {
		$this->setWikiLanguage( 'id' );

		$this->assertSame( '2020 Masehi', $this->newCaption( new Time( Time::CM_GREGORIAN, '+2020' ) ) );
	}

	public function testCaptionPutsTheEraBeforeTheYearWhereTheWikiLanguageDoes(): void {
		$this->setWikiLanguage( 'tr' );

		$this->assertSame( 'MÖ 68', $this->newCaption( new Time( Time::CM_GREGORIAN, -68 ) ) );
	}

	public function testCaptionJoinsTheEraToTheYearWhereTheWikiLanguageDoes(): void {
		$this->setWikiLanguage( 'ja' );

		$this->assertSame( '紀元前68年', $this->newCaption( new Time( Time::CM_GREGORIAN, -68 ) ) );
	}

	private function setWikiLanguage( string $languageCode ): void {
		$this->setService( 'ContentLanguage', $this->getServiceContainer()->getLanguageFactory()->getLanguage( $languageCode ) );
		Localizer::clear();
	}

	private function newCaption( Time $dataItem ): string {
		return DataValueFactory::getInstance()->newDataValueByItem( $dataItem )->getWikiValue();
	}

	private function readCaption( Time $dataItem, string $pageLanguageCode ): string {
		return $this->newTimeValue( $this->newCaption( $dataItem ), $pageLanguageCode )->getDataItem()->getSerialization();
	}

	private function newTimeValue( string $value, string $pageLanguageCode ): DataValue {
		$timeValue = DataValueFactory::getInstance()->newDataValueByType( '_dat' );
		$timeValue->setOption( DataValue::OPT_CONTENT_LANGUAGE, $pageLanguageCode );
		$timeValue->setUserValue( $value );

		return $timeValue;
	}

}
