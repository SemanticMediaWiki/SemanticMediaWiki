<?php

namespace SMW\Tests\Unit\DataValues\Time;

use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\DateCaption;
use SMW\DataValues\Time\EraCaption;
use SMW\DataValues\Time\MonthNames;
use SMW\Localizer\LocalLanguage\LanguageContents;
use SMW\Localizer\LocalLanguage\LocalLanguage;

/**
 * @covers \SMW\DataValues\Time\DateCaption
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class DateCaptionTest extends TestCase {

	/**
	 * MediaWiki's month names, by month number
	 */
	private array $mediaWikiNames = [
		1 => 'január',
		2 => 'február',
		3 => 'marec',
		4 => 'apríl',
		5 => 'máj',
		6 => 'jún',
		7 => 'júl',
		8 => 'august',
		9 => 'september',
		10 => 'október',
		11 => 'november',
		12 => 'december',
	];

	private string $mediaWikiDateFormat = 'j F Y';

	private EraCaption $eraCaption;

	protected function setUp(): void {
		parent::setUp();

		$this->eraCaption = new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );
	}

	public function testPutsDayFirstWhenMonthNamesAreWords(): void {
		$this->assertSame( '5 marec 2020', $this->format( new Time( Time::CM_GREGORIAN, 2020, 3, 5 ) ) );
	}

	public function testPutsYearFirstWhenMonthNamesAreNumbers(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );

		$this->assertSame( '2020年11月5日', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ) );
	}

	public function testPutsYearFirstWhenOnlySomeMonthNamesAreNumbers(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );
		$this->mediaWikiNames[11] = '霜月';

		$this->assertSame( '2020年霜月5日', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ) );
	}

	public function testPutsYearFirstWithoutDay(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );

		$this->assertSame( '2020年11月', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11 ) ) );
	}

	public function testMarksYearWithoutMonthWhenMonthNamesAreNumbers(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );

		$this->assertSame( '2020年', $this->format( new Time( Time::CM_GREGORIAN, 2020 ) ) );
	}

	public function testSpacesThePartsOfAKoreanDate(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '월' );

		$this->assertSame( '2020년 11월 5일', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ) );
	}

	public function testTakesTheDayMarkerOfMediaWikiDateFormat(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );
		$this->mediaWikiDateFormat = 'Y年n月j號 (l)';

		$this->assertSame( '2020年11月5號', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ) );
	}

	public function testWritesTheEraWithTheYearWhenDayFirst(): void {
		$this->assertSame( '5 marec 68 BC', $this->format( new Time( Time::CM_JULIAN, -68, 3, 5 ) ) );
	}

	public function testWritesTheEraBeforeTheYearWhenYearFirst(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );

		$this->assertSame( 'BC 68年11月5日', $this->format( new Time( Time::CM_JULIAN, -68, 11, 5 ) ) );
	}

	public function testWritesTheEraWithTheYearAndItsMarkerWhenYearFirst(): void {
		$this->mediaWikiNames = $this->newNumberedNames( '月' );
		$this->eraCaption = new EraCaption( '前', '元', beforeYear: true, space: '' );

		$this->assertSame( '前68年11月5日', $this->format( new Time( Time::CM_JULIAN, -68, 11, 5 ) ) );
	}

	private function newNumberedNames( string $marker ): array {
		$names = [];

		for ( $number = 1; $number <= 12; $number++ ) {
			$names[$number] = $number . $marker;
		}

		return $names;
	}

	private function format( Time $dataItem ): string {
		$monthNames = new MonthNames( $this->newLanguage(), $this->newLocalLanguage() );

		return ( new DateCaption( $monthNames, $this->eraCaption ) )->format( $dataItem );
	}

	private function newLanguage(): Language {
		$name = fn ( int $number ): string => $this->mediaWikiNames[$number];

		$language = $this->createStub( Language::class );
		$language->method( 'getCode' )->willReturn( 'sk' );
		$language->method( 'getMonthName' )->willReturnCallback( $name );
		$language->method( 'getMonthNameGen' )->willReturnCallback( $name );
		$language->method( 'getMonthAbbreviation' )->willReturnCallback( $name );
		$language->method( 'getDateFormatString' )->willReturnCallback( fn (): string => $this->mediaWikiDateFormat );

		return $language;
	}

	private function newLocalLanguage(): LocalLanguage {
		$languageContents = $this->createStub( LanguageContents::class );
		$languageContents->method( 'getCanonicalFallbackLanguageCode' )->willReturn( 'en' );
		$languageContents->method( 'get' )->willReturnMap( [
			[ 'date.months', 'sk', [
				[ 'January' ], [ 'February' ], [ 'March' ], [ 'April' ], [ 'May' ], [ 'June' ],
				[ 'July' ], [ 'August' ], [ 'September' ], [ 'October' ], [ 'November' ], [ 'December' ],
			] ],
			[ 'date.months', 'en', [] ],
		] );

		return new LocalLanguage( $languageContents );
	}

}
