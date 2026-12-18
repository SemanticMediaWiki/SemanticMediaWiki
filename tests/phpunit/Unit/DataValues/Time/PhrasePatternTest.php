<?php

namespace SMW\Tests\Unit\DataValues\Time;

use PHPUnit\Framework\TestCase;
use SMW\DataValues\Time\PhrasePattern;

/**
 * @covers \SMW\DataValues\Time\PhrasePattern
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class PhrasePatternTest extends TestCase {

	public function testReplacesAPhrase(): void {
		$this->assertSame( '5 <de gener> 2020', $this->replace( [ 'de gener' ], '5 de gener 2020' ) );
	}

	public function testReplacesThePhraseInAnyLetterCase(): void {
		$this->assertSame( '5 <De Gener> 2020', $this->replace( [ 'de gener' ], '5 De Gener 2020' ) );
	}

	public function testReplacesTheLongestOfOverlappingPhrases(): void {
		$this->assertSame( '68 <да н.э.>', $this->replace( [ 'н.э.', 'да н.э.' ], '68 да н.э.' ) );
	}

	public function testKeepsAPhraseThatIsPartOfALongerWord(): void {
		$this->assertSame( '5 de generació', $this->replace( [ 'de gener' ], '5 de generació' ) );
	}

	public function testKeepsAPhraseForWhichTheReplacementGivesNothing(): void {
		$pattern = new PhrasePattern( [ 'de gener' ], spacesMayBeLeftOut: false, mayBeJoinedToNumbers: false );

		$this->assertSame( '5 de gener 2020', $pattern->replace( '5 de gener 2020', static fn (): ?string => null ) );
	}

	public function testKeepsTheTextWithoutPhrases(): void {
		$this->assertSame( '5 de gener 2020', $this->replace( [], '5 de gener 2020' ) );
	}

	public function testReplacesAPhraseWithMoreSpacesBetweenItsWords(): void {
		$this->assertSame( '5 <de  gener> 2020', $this->replace( [ 'de gener' ], '5 de  gener 2020' ) );
	}

	public function testKeepsAPhraseWithoutItsSpacesWhereTheyAreNeeded(): void {
		$this->assertSame( '5 degener 2020', $this->replace( [ 'de gener' ], '5 degener 2020' ) );
	}

	public function testReplacesAPhraseWithoutItsSpacesWhereTheyMayBeLeftOut(): void {
		$pattern = new PhrasePattern( [ 'v. Chr.' ], spacesMayBeLeftOut: true, mayBeJoinedToNumbers: false );

		$this->assertSame( '68 <v.Chr.>', $pattern->replace( '68 v.Chr.', static fn ( string $match ): string => "<$match>" ) );
	}

	public function testReplacesAPhraseWithSpacesAfterItsPeriodsWhereSpacesMayBeLeftOut(): void {
		$pattern = new PhrasePattern( [ 'v.Chr.' ], spacesMayBeLeftOut: true, mayBeJoinedToNumbers: false );

		$this->assertSame( '68 <v. Chr.>', $pattern->replace( '68 v. Chr.', static fn ( string $match ): string => "<$match>" ) );
	}

	public function testKeepsAPhraseJoinedToANumberWhereItMayNotBe(): void {
		$this->assertSame( '5de gener 2020', $this->replace( [ 'de gener' ], '5de gener 2020' ) );
	}

	public function testReplacesAPhraseJoinedToANumberWhereItMayBe(): void {
		$pattern = new PhrasePattern( [ '紀元前' ], spacesMayBeLeftOut: false, mayBeJoinedToNumbers: true );

		$this->assertSame( '<紀元前>68年', $pattern->replace( '紀元前68年', static fn ( string $match ): string => "<$match>" ) );
	}

	/**
	 * @param string[] $phrases
	 */
	private function replace( array $phrases, string $text ): string {
		$pattern = new PhrasePattern( $phrases, spacesMayBeLeftOut: false, mayBeJoinedToNumbers: false );

		return $pattern->replace( $text, static fn ( string $match ): string => "<$match>" );
	}

}
