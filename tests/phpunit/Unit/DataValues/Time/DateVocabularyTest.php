<?php

namespace SMW\Tests\Unit\DataValues\Time;

use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;
use SMW\DataValues\Time\DateVocabulary;
use SMW\DataValues\Time\DateWords;
use SMW\DataValues\Time\EraNames;
use SMW\DataValues\Time\GregorianEraNames;
use SMW\DataValues\Time\MonthNames;

/**
 * Names of BC and AD and ICU's month names come from the ICU data of PHP's intl
 * extension, which the languages here are chosen from.
 *
 * @covers \SMW\DataValues\Time\DateVocabulary
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class DateVocabularyTest extends TestCase {

	private string $pageLanguageCode = 'qqx';

	private string $wikiLanguageCode = 'qqy';

	/**
	 * @var string[][] SMW's month labels of the page language, from January
	 */
	private array $pageLabels = [];

	/**
	 * @var string[][] SMW's month labels of the wiki language, from January
	 */
	private array $wikiLabels = [];

	/**
	 * @var array<int,string> MediaWiki's month names of the wiki language, by month number
	 */
	private array $wikiMediaWikiNames = [];

	private ?DateWords $wikiDateWords = null;

	public function testPageLanguageMonthNameTakesPrecedenceOverTheWikiLanguages(): void {
		$this->pageLabels = [ 2 => [ 'maj' ] ];
		$this->wikiLabels = [ 4 => [ 'maj' ] ];

		$this->assertSame( 3, $this->newVocabulary()->findMonthNumber( 'maj' ) );
	}

	public function testFindsMonthNameOfTheWikiLanguage(): void {
		$this->wikiLabels = [ 10 => [ 'listopad' ] ];

		$this->assertSame( 11, $this->newVocabulary()->findMonthNumber( 'listopad' ) );
	}

	public function testPageLanguageMonthIsNoMonthNameOfTheWikiLanguage(): void {
		$this->wikiLabels = [ 10 => [ 'listopad' ] ];

		$this->assertFalse( $this->newVocabulary()->findPageLanguageMonthNumber( 'listopad' ) );
	}

	public function testFindsIcuMonthNameOfThePageLanguage(): void {
		$this->pageLanguageCode = 'ru';

		$this->assertSame( 11, $this->newVocabulary()->findMonthNumber( 'ноября' ) );
	}

	public function testPageLanguageMonthIsNoIcuMonthName(): void {
		$this->pageLanguageCode = 'ru';

		$this->assertFalse( $this->newVocabulary()->findPageLanguageMonthNumber( 'ноября' ) );
	}

	public function testWikiLanguageMonthNameTakesPrecedenceOverIcuMonthNameOfThePageLanguage(): void {
		$this->pageLanguageCode = 'ru';
		$this->wikiLabels = [ 2 => [ 'ноября' ] ];

		$this->assertSame( 3, $this->newVocabulary()->findMonthNumber( 'ноября' ) );
	}

	public function testReplacesMonthNameOfSeveralWordsOfTheWikiLanguage(): void {
		$this->wikiMediaWikiNames = [ 1 => 'de gener' ];

		$this->assertSame(
			'5 <1> 2020',
			$this->newVocabulary()->replaceMonthPhrases( '5 de gener 2020', static fn ( int $number ): string => "<$number>" )
		);
	}

	public function testReplacesEraNameOfTheWikiLanguage(): void {
		$this->wikiLanguageCode = 'de';

		$this->assertSame( '68 <BC>', $this->replaceEraNames( '68 v. Chr.' ) );
	}

	public function testReplacesTheLongestEraNameAcrossLanguages(): void {
		$this->pageLanguageCode = 'ru';
		$this->wikiLanguageCode = 'be';

		$this->assertSame( '68 <BC>', $this->replaceEraNames( '68 да н.э.' ) );
	}

	public function testWordBetweenThePartsOfADateOfTheWikiLanguageIsAFiller(): void {
		$this->wikiDateWords = new DateWords( datePatterns: [ "d 'de' MMMM 'de' y" ] );

		$this->assertTrue( $this->newVocabulary()->isFiller( 'de' ) );
	}

	public function testOrdinalEndingOfTheWikiLanguageIsAnOrdinalEnding(): void {
		$this->wikiDateWords = new DateWords( ordinals: [ '1er' ] );

		$this->assertTrue( $this->newVocabulary()->isOrdinalEnding( 'er' ) );
	}

	public function testWordBeforeATimeOfTheWikiLanguageIsATimeWord(): void {
		$this->wikiDateWords = new DateWords( dateTimePatterns: [ "d. MMMM y 'kl'. HH.mm" ] );

		$this->assertTrue( $this->newVocabulary()->isTimeWord( 'kl' ) );
	}

	public function testEraLetterNamesAnEraWhereItIsJoinedToTheYear(): void {
		$this->pageLanguageCode = 'ja';

		$this->assertNotNull( $this->newVocabulary()->findEra( 'H', joinedToYear: true ) );
	}

	public function testEraLetterNamesNoEraWhereItIsNotJoinedToTheYear(): void {
		$this->pageLanguageCode = 'ja';

		$this->assertNull( $this->newVocabulary()->findEra( 'H', joinedToYear: false ) );
	}

	private function replaceEraNames( string $text ): string {
		return $this->newVocabulary()->replaceEraNames(
			$text,
			static fn ( bool $beforeChrist ): string => $beforeChrist ? '<BC>' : '<AD>'
		);
	}

	private function newVocabulary(): DateVocabulary {
		$pageLanguage = $this->newLanguage( $this->pageLanguageCode, [] );
		$wikiLanguage = $this->newLanguage( $this->wikiLanguageCode, $this->wikiMediaWikiNames );

		return new DateVocabulary(
			[ new MonthNames( $pageLanguage, $this->pageLabels, [] ), new MonthNames( $wikiLanguage, $this->wikiLabels, [] ) ],
			[ new GregorianEraNames( $pageLanguage ), new GregorianEraNames( $wikiLanguage ) ],
			new EraNames( $pageLanguage ),
			[ new DateWords(), $this->wikiDateWords ?? new DateWords() ]
		);
	}

	/**
	 * @param string $code
	 * @param array<int,string> $mediaWikiNames by month number
	 */
	private function newLanguage( string $code, array $mediaWikiNames ): Language {
		$name = static fn ( int $number ): string => $mediaWikiNames[$number] ?? '';

		$language = $this->createStub( Language::class );
		$language->method( 'getCode' )->willReturn( $code );
		$language->method( 'getFallbackLanguages' )->willReturn( [] );
		$language->method( 'getMonthName' )->willReturnCallback( $name );
		$language->method( 'getMonthNameGen' )->willReturnCallback( $name );
		$language->method( 'getMonthAbbreviation' )->willReturnCallback( $name );

		return $language;
	}

}
