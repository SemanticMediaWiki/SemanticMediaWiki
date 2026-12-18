<?php

namespace SMW\Tests\Unit\DataValues\Time;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\DateCaption;
use SMW\DataValues\Time\EraCaption;
use SMW\DataValues\Time\MonthCaption;

/**
 * @covers \SMW\DataValues\Time\DateCaption
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class DateCaptionTest extends TestCase {

	/**
	 * Month names by month number
	 */
	private array $names = [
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

	private ?array $namesAfterDay = null;

	private ?array $dateMarkers = null;

	private EraCaption $eraCaption;

	protected function setUp(): void {
		parent::setUp();

		$this->eraCaption = new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );
	}

	public function testPutsDayFirstWithoutDateMarkers(): void {
		$this->assertSame( '5 marec 2020', $this->format( new Time( Time::CM_GREGORIAN, 2020, 3, 5 ) ) );
	}

	public function testWritesTheMonthNameAfterDayInADateWithADay(): void {
		$this->namesAfterDay = [ 3 => 'marca' ] + $this->names;

		$this->assertSame( '5 marca 2020', $this->format( new Time( Time::CM_GREGORIAN, 2020, 3, 5 ) ) );
	}

	public function testWritesTheMonthNameInADateWithoutADay(): void {
		$this->namesAfterDay = [ 3 => 'marca' ] + $this->names;

		$this->assertSame( 'marec 2020', $this->format( new Time( Time::CM_GREGORIAN, 2020, 3 ) ) );
	}

	public function testPutsYearFirstWithDateMarkers(): void {
		$this->useNumberedNames( '月', [ 'year' => '年', 'day' => '日', 'space' => '' ] );

		$this->assertSame( '2020年11月5日', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ) );
	}

	public function testPutsYearFirstWithoutDay(): void {
		$this->useNumberedNames( '月', [ 'year' => '年', 'day' => '日', 'space' => '' ] );

		$this->assertSame( '2020年11月', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11 ) ) );
	}

	public function testMarksYearWithoutMonthWithDateMarkers(): void {
		$this->useNumberedNames( '月', [ 'year' => '年', 'day' => '日', 'space' => '' ] );

		$this->assertSame( '2020年', $this->format( new Time( Time::CM_GREGORIAN, 2020 ) ) );
	}

	public function testSpacesThePartsOfAYearFirstDate(): void {
		$this->useNumberedNames( '월', [ 'year' => '년', 'day' => '일', 'space' => ' ' ] );

		$this->assertSame( '2020년 11월 5일', $this->format( new Time( Time::CM_GREGORIAN, 2020, 11, 5 ) ) );
	}

	public function testWritesTheEraWithTheYearWhenDayFirst(): void {
		$this->assertSame( '5 marec 68 BC', $this->format( new Time( Time::CM_JULIAN, -68, 3, 5 ) ) );
	}

	public function testWritesTheEraBeforeTheYearWhenYearFirst(): void {
		$this->useNumberedNames( '月', [ 'year' => '年', 'day' => '日', 'space' => '' ] );

		$this->assertSame( 'BC 68年11月5日', $this->format( new Time( Time::CM_JULIAN, -68, 11, 5 ) ) );
	}

	public function testWritesTheEraWithTheYearAndItsMarkerWhenYearFirst(): void {
		$this->useNumberedNames( '月', [ 'year' => '年', 'day' => '日', 'space' => '' ] );
		$this->eraCaption = new EraCaption( '前', '元', beforeYear: true, space: '' );

		$this->assertSame( '前68年11月5日', $this->format( new Time( Time::CM_JULIAN, -68, 11, 5 ) ) );
	}

	private function useNumberedNames( string $marker, array $dateMarkers ): void {
		for ( $number = 1; $number <= 12; $number++ ) {
			$this->names[$number] = $number . $marker;
		}

		$this->dateMarkers = $dateMarkers;
	}

	private function format( Time $dataItem ): string {
		$monthCaption = new MonthCaption( $this->names, $this->namesAfterDay ?? $this->names, $this->dateMarkers );

		return ( new DateCaption( $monthCaption, $this->eraCaption ) )->format( $dataItem );
	}

}
