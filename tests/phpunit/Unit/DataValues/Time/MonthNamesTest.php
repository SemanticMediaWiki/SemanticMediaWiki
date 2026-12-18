<?php

namespace SMW\Tests\Unit\DataValues\Time;

use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;
use SMW\DataValues\Time\MonthNames;

/**
 * @covers \SMW\DataValues\Time\MonthNames
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class MonthNamesTest extends TestCase {

	/**
	 * Name, genitive and abbreviation, by month number
	 */
	private array $mediaWikiMonths = [
		1 => [ 'január', 'januára', 'jan' ],
		2 => [ 'február', 'februára', 'feb' ],
		3 => [ 'marec', 'marca', 'mar' ],
		4 => [ 'apríl', 'apríla', 'apr' ],
		5 => [ 'máj', 'mája', 'máj' ],
		6 => [ 'jún', 'júna', 'jún' ],
		7 => [ 'júl', 'júla', 'júl' ],
		8 => [ 'august', 'augusta', 'aug' ],
		9 => [ 'september', 'septembra', 'sep' ],
		10 => [ 'október', 'októbra', 'okt' ],
		11 => [ 'november', 'novembra', 'nov' ],
		12 => [ 'december', 'decembra', 'dec' ],
	];

	private string $dayMonthYearFormat = 'j. F Y';

	private string $defaultDateFormat = 'j. F Y';

	private string $languageCode = 'sk';

	private array $fallbackLanguages = [];

	/**
	 * The `date.months` of SMW's language file
	 */
	private array $localMonths = [
		[ 'January' ],
		[ 'February' ],
		[ 'March' ],
		[ 'April' ],
		[ 'May' ],
		[ 'June' ],
		[ 'July' ],
		[ 'August' ],
		[ 'September' ],
		[ 'October' ],
		[ 'November' ],
		[ 'December' ],
	];

	/**
	 * The `date.months` of SMW's English language file
	 */
	private array $canonicalMonths = [];

	public function testFindsMonthByMediaWikiName(): void {
		$this->assertSame( 3, $this->newMonthNames()->findMonthNumber( 'marec' ) );
	}

	public function testFindsMonthByMediaWikiGenitive(): void {
		$this->assertSame( 3, $this->newMonthNames()->findMonthNumber( 'marca' ) );
	}

	public function testFindsMonthByMediaWikiAbbreviationWithoutItsPeriod(): void {
		$this->mediaWikiMonths[8][2] = 'aug.';

		$this->assertSame( 8, $this->newMonthNames()->findMonthNumber( 'aug' ) );
	}

	public function testFindsMonthByMediaWikiNameInAnyLetterCase(): void {
		$this->assertSame( 4, $this->newMonthNames()->findMonthNumber( 'APRÍLA' ) );
	}

	public function testFindsMonthByLocalLanguageForm(): void {
		$this->localMonths[10][] = 'lis';

		$this->assertSame( 11, $this->newMonthNames()->findMonthNumber( 'lis' ) );
	}

	public function testFindsMonthByEnglishAbbreviation(): void {
		$this->assertSame( 10, $this->newMonthNames()->findMonthNumber( 'Oct' ) );
	}

	public function testFindsMonthByLocalLanguageFormInAnyLetterCase(): void {
		$this->localMonths[10][] = 'lis';

		$this->assertSame( 11, $this->newMonthNames()->findMonthNumber( 'LIS' ) );
	}

	public function testFindsMonthByCanonicalForm(): void {
		$this->canonicalMonths = [ 8 => [ 'Sept' ] ];

		$this->assertSame( 9, $this->newMonthNames()->findMonthNumber( 'sept' ) );
	}

	public function testLocalLanguageFormKeepsItsMonthWhenTheCanonicalFormIsAnother(): void {
		$this->localMonths[0][] = 'Sept';
		$this->canonicalMonths = [ 8 => [ 'Sept' ] ];

		$this->assertSame( 1, $this->newMonthNames()->findMonthNumber( 'Sept' ) );
	}

	public function testLocalLanguageFormKeepsItsMonthWhenMediaWikiUsesItForAnother(): void {
		$this->localMonths[0][] = 'nov';

		$this->assertSame( 1, $this->newMonthNames()->findMonthNumber( 'nov' ) );
	}

	public function testEnglishNameKeepsItsMonthWhenMediaWikiUsesItForAnother(): void {
		$this->mediaWikiMonths[10][0] = 'May';

		$this->assertSame( 5, $this->newMonthNames()->findMonthNumber( 'May' ) );
	}

	public function testMediaWikiFormOfTwoMonthsIsNoMonth(): void {
		$this->mediaWikiMonths[6][2] = 'jú';
		$this->mediaWikiMonths[7][2] = 'jú';

		$this->assertFalse( $this->newMonthNames()->findMonthNumber( 'jú' ) );
	}

	public function testFindsMonthByMediaWikiPhrase(): void {
		$this->mediaWikiMonths[1][1] = 'de januára';

		$this->assertSame( 1, $this->newMonthNames()->findMonthNumber( 'de januára' ) );
	}

	public function testReplacesMediaWikiPhrase(): void {
		$this->mediaWikiMonths[1][1] = 'de januára';

		$this->assertSame( '15 <1> 2020', $this->replacePhrases( '15 de januára 2020' ) );
	}

	public function testReplacesLongestMediaWikiPhrase(): void {
		$this->mediaWikiMonths[1][1] = 'Buleuen Sa';
		$this->mediaWikiMonths[12][1] = 'Buleuen Sa Blah';

		$this->assertSame( '1 <12> 2020', $this->replacePhrases( '1 Buleuen Sa Blah 2020' ) );
	}

	public function testReplacesMediaWikiPhraseInAnyLetterCaseAndSpacing(): void {
		$this->mediaWikiMonths[1][1] = 'de januára';

		$this->assertSame( '15 <1> 2020', $this->replacePhrases( '15 DE  JANUÁRA 2020' ) );
	}

	public function testReplacesMediaWikiPhraseWithoutItsInvisibleCharacters(): void {
		$this->mediaWikiMonths[9][1] = "de \u{200B}sep";

		$this->assertSame( '15 <9> 2020', $this->replacePhrases( '15 de sep 2020' ) );
	}

	public function testKeepsMediaWikiPhraseThatIsPartOfALongerWord(): void {
		$this->mediaWikiMonths[1][1] = 'de januára';

		$this->assertSame( '15 de januárach 2020', $this->replacePhrases( '15 de januárach 2020' ) );
	}

	public function testKeepsMediaWikiNameWithDigits(): void {
		$this->mediaWikiMonths[1][1] = '1. januára';

		$this->assertSame( '1. januára 2020', $this->replacePhrases( '1. januára 2020' ) );
	}

	public function testKeepsMediaWikiPhraseOfTwoMonths(): void {
		$this->mediaWikiMonths[6][1] = 'de jú';
		$this->mediaWikiMonths[7][1] = 'de jú';

		$this->assertSame( 'de jú 2020', $this->replacePhrases( 'de jú 2020' ) );
	}

	public function testMonthNameIsMediaWikiName(): void {
		$this->assertSame( 'marec', $this->newMonthNames()->getMonthCaption()->getMonthName( 3 ) );
	}

	public function testMonthNameIsMediaWikiPhrase(): void {
		$this->mediaWikiMonths[1][0] = 'de január';

		$this->assertSame( 'de január', $this->newMonthNames()->getMonthCaption()->getMonthName( 1 ) );
	}

	public function testMonthNameIsMediaWikiNameOfMonthNumberAndMonthMarker(): void {
		$this->mediaWikiMonths = $this->newNumberedMonths( '月' );

		$this->assertSame( '11月', $this->newMonthNames()->getMonthCaption()->getMonthName( 11 ) );
	}

	public function testMonthNameIsLocalLabelWhenMediaWikiNameHasDigits(): void {
		$this->mediaWikiMonths[1][0] = '1. január';

		$this->assertSame( 'January', $this->newMonthNames()->getMonthCaption()->getMonthName( 1 ) );
	}

	public function testMonthNameIsLocalLabelWhenMediaWikiNameReadsAsAnotherMonth(): void {
		$this->mediaWikiMonths[10][0] = 'May';

		$this->assertSame( 'October', $this->newMonthNames()->getMonthCaption()->getMonthName( 10 ) );
	}

	public function testAllMonthNamesAreLocalLabelsWhenOneMediaWikiNameCannotBeRead(): void {
		$this->mediaWikiMonths[1][0] = '1. január';

		$this->assertSame( 'March', $this->newMonthNames()->getMonthCaption()->getMonthName( 3 ) );
	}

	public function testMonthNameAfterDayIsGenitiveWhereMediaWikiDayMonthYearFormatUsesIt(): void {
		$this->dayMonthYearFormat = 'j xg Y';

		$this->assertSame( 'marca', $this->newMonthNames()->getMonthCaption()->getMonthNameAfterDay( 3 ) );
	}

	public function testMonthNameAfterDayIsMonthNameWhereMediaWikiDayMonthYearFormatHasNoGenitive(): void {
		$this->assertSame( 'marec', $this->newMonthNames()->getMonthCaption()->getMonthNameAfterDay( 3 ) );
	}

	public function testMonthNameAfterDayIsLocalLabelWhenOneMediaWikiGenitiveCannotBeRead(): void {
		$this->dayMonthYearFormat = 'j xg Y';
		$this->mediaWikiMonths[1][1] = '1. januára';

		$this->assertSame( 'March', $this->newMonthNames()->getMonthCaption()->getMonthNameAfterDay( 3 ) );
	}

	public function testHasNoDateMarkersWhenMonthNamesAreWords(): void {
		$this->assertNull( $this->newMonthNames()->getMonthCaption()->getDateMarkers() );
	}

	public function testHasTheDateMarkersOfTheMonthMarkerWhenMonthNamesAreNumbers(): void {
		$this->mediaWikiMonths = $this->newNumberedMonths( '月' );

		$this->assertEquals(
			[ 'year' => '年', 'day' => '日', 'space' => '' ],
			$this->newMonthNames()->getMonthCaption()->getDateMarkers()
		);
	}

	public function testHasDateMarkersWhenOnlySomeMonthNamesAreNumbers(): void {
		$this->mediaWikiMonths = $this->newNumberedMonths( '月' );
		$this->mediaWikiMonths[11] = [ '霜月', '霜月', '霜月' ];

		$this->assertEquals(
			[ 'year' => '年', 'day' => '日', 'space' => '' ],
			$this->newMonthNames()->getMonthCaption()->getDateMarkers()
		);
	}

	public function testSpacesThePartsOfAKoreanDate(): void {
		$this->mediaWikiMonths = $this->newNumberedMonths( '월' );

		$this->assertEquals(
			[ 'year' => '년', 'day' => '일', 'space' => ' ' ],
			$this->newMonthNames()->getMonthCaption()->getDateMarkers()
		);
	}

	public function testTakesTheDayMarkerOfMediaWikiDateFormat(): void {
		$this->mediaWikiMonths = $this->newNumberedMonths( '月' );
		$this->defaultDateFormat = 'Y年n月j號 (l)';

		$this->assertSame( '號', $this->newMonthNames()->getMonthCaption()->getDateMarkers()['day'] );
	}

	/**
	 * @testWith ["ноября"]
	 *           ["ноябрь"]
	 *           ["нояб"]
	 */
	public function testFindsMonthByIcuName( string $name ): void {
		$this->languageCode = 'ru';

		$this->assertSame( 11, $this->newMonthNames()->findIcuMonthNumber( $name ) );
	}

	public function testFindsMonthByIcuNameOfALanguageTheLanguageFallsBackTo(): void {
		$this->languageCode = 'qqx';
		$this->fallbackLanguages = [ 'ru' ];

		$this->assertSame( 11, $this->newMonthNames()->findIcuMonthNumber( 'ноября' ) );
	}

	public function testMediaWikiNameIsNoIcuName(): void {
		$this->languageCode = 'ru';

		$this->assertFalse( $this->newMonthNames()->findIcuMonthNumber( 'marec' ) );
	}

	public function testReplacesIcuPhrase(): void {
		$this->languageCode = 'ca';

		$this->assertSame(
			'5 <11> 2020',
			$this->newMonthNames()->replaceIcuPhrases( '5 de novembre 2020', static fn ( int $number ): string => "<$number>" )
		);
	}

	private function newNumberedMonths( string $marker ): array {
		$months = [];

		for ( $number = 1; $number <= 12; $number++ ) {
			$months[$number] = array_fill( 0, 3, $number . $marker );
		}

		return $months;
	}

	private function replacePhrases( string $text ): string {
		return $this->newMonthNames()->replacePhrases( $text, static fn ( int $number ): string => "<$number>" );
	}

	private function newMonthNames(): MonthNames {
		return new MonthNames( $this->newLanguage(), $this->localMonths, $this->canonicalMonths );
	}

	private function newLanguage(): Language {
		$language = $this->createStub( Language::class );
		$language->method( 'getCode' )->willReturnCallback( fn () => $this->languageCode );
		$language->method( 'getFallbackLanguages' )->willReturnCallback( fn () => $this->fallbackLanguages );
		$language->method( 'getMonthName' )->willReturnCallback( fn ( $number ) => $this->mediaWikiMonths[$number][0] );
		$language->method( 'getMonthNameGen' )->willReturnCallback( fn ( $number ) => $this->mediaWikiMonths[$number][1] );
		$language->method( 'getMonthAbbreviation' )->willReturnCallback( fn ( $number ) => $this->mediaWikiMonths[$number][2] );
		$language->method( 'getDateFormatString' )->willReturnMap( [
			[ 'date', 'dmy', $this->dayMonthYearFormat ],
			[ 'date', 'default', $this->defaultDateFormat ],
		] );

		return $language;
	}

}
