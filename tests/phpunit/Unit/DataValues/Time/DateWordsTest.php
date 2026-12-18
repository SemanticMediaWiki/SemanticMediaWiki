<?php

namespace SMW\Tests\Unit\DataValues\Time;

use PHPUnit\Framework\TestCase;
use SMW\DataValues\Time\DateWords;

/**
 * @covers \SMW\DataValues\Time\DateWords
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class DateWordsTest extends TestCase {

	public function testQuotedTextOfAnIcuPatternIsAFiller(): void {
		$this->assertTrue( $this->newFromIcuPattern( "d 'de' MMMM 'de' y" )->isFiller( 'de' ) );
	}

	public function testEachWordOfQuotedTextIsAFiller(): void {
		$dateWords = $this->newFromIcuPattern( "'den' d. MMMM 'im Jahr' y" );

		$this->assertSame( [ true, true ], [ $dateWords->isFiller( 'im' ), $dateWords->isFiller( 'Jahr' ) ] );
	}

	public function testLetterOutsideQuotesThatIcuReadsAsTextIsAFiller(): void {
		$this->assertTrue( $this->newFromIcuPattern( 'd MMMM y г.' )->isFiller( 'г' ) );
	}

	public function testLetterOfAnIcuFieldIsNoFiller(): void {
		$this->assertFalse( $this->newFromIcuPattern( "y 'm'. MMMM d 'd'." )->isFiller( 'y' ) );
	}

	public function testFillerIsFoundInAnyCase(): void {
		$this->assertTrue( $this->newFromIcuPattern( "d 'de' MMMM 'de' y" )->isFiller( 'De' ) );
	}

	public function testQuotedTextOfAMediaWikiFormatIsAFiller(): void {
		$this->assertTrue( $this->newFromMediaWikiFormat( 'j "de" F "de" Y' )->isFiller( 'de' ) );
	}

	public function testEscapedLettersOfAMediaWikiFormatAreOneFiller(): void {
		$this->assertTrue( $this->newFromMediaWikiFormat( 'Y. \g\a\d\a j. F' )->isFiller( 'gada' ) );
	}

	public function testLetterOutsideQuotesThatMediaWikiWritesAsTextIsAFiller(): void {
		$this->assertTrue( $this->newFromMediaWikiFormat( 'j F Y г.' )->isFiller( 'г' ) );
	}

	public function testMediaWikiFormatOfAnotherCalendarGivesNoFillers(): void {
		$this->assertFalse( $this->newFromMediaWikiFormat( 'j F "de" xkY' )->isFiller( 'de' ) );
	}

	public function testWordOfAWeekdayNameIsAFiller(): void {
		$this->assertTrue( ( new DateWords( weekdayNames: [ 'Chủ nhật' ] ) )->isFiller( 'nhật' ) );
	}

	public function testQuotedTextOfAnIcuPatternWithATimeIsATimeWord(): void {
		$this->assertTrue( ( new DateWords( dateTimePatterns: [ "d. MMMM y 'kl'. HH.mm" ] ) )->isTimeWord( 'kl' ) );
	}

	public function testQuotedTextOfAMediaWikiFormatWithATimeIsATimeWord(): void {
		$this->assertTrue( ( new DateWords( dateTimeFormats: [ 'j.n.Y "kello" H.i' ] ) )->isTimeWord( 'kello' ) );
	}

	public function testWordAfterAnOrdinalNumberIsAnOrdinalEnding(): void {
		$this->assertTrue( $this->newFromOrdinals( [ '1er', '2e' ] )->isOrdinalEnding( 'er' ) );
	}

	public function testWordAfterAPeriodAfterAnOrdinalNumberIsAnOrdinalEnding(): void {
		$this->assertTrue( $this->newFromOrdinals( [ '1.º' ] )->isOrdinalEnding( 'º' ) );
	}

	public function testOrdinalEndingIsFoundInAnyCase(): void {
		$this->assertTrue( $this->newFromOrdinals( [ '1st' ] )->isOrdinalEnding( 'ST' ) );
	}

	public function testWordAfterPunctuationAfterAnOrdinalNumberIsAnOrdinalEnding(): void {
		$this->assertTrue( $this->newFromOrdinals( [ "1'инчи" ] )->isOrdinalEnding( 'инчи' ) );
	}

	public function testWordBeforeAnOrdinalNumberIsNoOrdinalEnding(): void {
		$this->assertFalse( $this->newFromOrdinals( [ '第1' ] )->isOrdinalEnding( '第' ) );
	}

	private function newFromIcuPattern( string $pattern ): DateWords {
		return new DateWords( datePatterns: [ $pattern ] );
	}

	private function newFromMediaWikiFormat( string $format ): DateWords {
		return new DateWords( dateFormats: [ $format ] );
	}

	private function newFromOrdinals( array $ordinals ): DateWords {
		return new DateWords( ordinals: $ordinals );
	}

}
