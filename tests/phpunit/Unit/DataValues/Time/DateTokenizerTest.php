<?php

namespace SMW\Tests\Unit\DataValues\Time;

use PHPUnit\Framework\TestCase;
use SMW\DataValues\Time\DateTokenizer;

/**
 * @covers \SMW\DataValues\Time\DateTokenizer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class DateTokenizerTest extends TestCase {

	public function testMonthWordOfAbbreviationLeavesOutItsPeriod(): void {
		$this->assertSame( 'Jan', DateTokenizer::findMonthWord( 'Jan.' ) );
	}

	public function testMonthWordKeepsCombiningMarks(): void {
		$this->assertSame( 'मार्च', DateTokenizer::findMonthWord( 'मार्च' ) );
	}

	public function testTwoWordsAreNoMonthWord(): void {
		$this->assertNull( DateTokenizer::findMonthWord( 'de gener' ) );
	}

	public function testMonthNameSpelledLikeATimezoneIsAMonthWord(): void {
		$this->assertSame( 'Awst', DateTokenizer::findMonthWord( 'Awst' ) );
	}

	public function testNumberBeforeMonthMarkerIsANumberedMonth(): void {
		$this->assertSame( 11, DateTokenizer::findNumberedMonth( '11月' ) );
	}

	public function testNumberAboveTwelveBeforeMonthMarkerIsNoNumberedMonth(): void {
		$this->assertNull( DateTokenizer::findNumberedMonth( '13月' ) );
	}

	public function testBcIsBeforeChrist(): void {
		$this->assertSame( '-', DateTokenizer::findEra( 'BC' ) );
	}

	public function testCeIsAnnoDomini(): void {
		$this->assertSame( '+', DateTokenizer::findEra( 'CE' ) );
	}

	public function testEraNameOfSeveralTokensIsNoEra(): void {
		$this->assertNull( DateTokenizer::findEra( 'v. Chr.' ) );
	}

	public function testTokensLeaveOutSpacesAndPeriods(): void {
		$this->assertSame( [ '5', 'de', 'noviembre' ], DateTokenizer::tokenizeWithoutSpaces( '5. de  noviembre' ) );
	}

	public function testCleanRemovesInvisibleCharacters(): void {
		$this->assertSame( 'November', DateTokenizer::clean( "No\u{200B}vember" ) );
	}

	public function testCleanTurnsSpecialSpacesIntoSpaces(): void {
		$this->assertSame( '5 November', DateTokenizer::clean( "5\u{2007}November" ) );
	}

	public function testEraIsNoMonthWord(): void {
		$this->assertNull( DateTokenizer::findMonthWord( 'BC' ) );
	}

}
