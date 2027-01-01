<?php

namespace SMW\Tests\Unit\DataValues\Time;

use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\EraCaption;
use SMW\DataValues\Time\IcuDateFormat;

/**
 * ICU versions differ in the words and spaces they put between a date and its
 * time, so tests with a time only check its parts.
 *
 * @covers \SMW\DataValues\Time\IcuDateFormat
 * @covers \SMW\DataValues\Time\IcuLocales
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class IcuDateFormatTest extends TestCase {

	private string $monthName = 'month-name';

	private string $monthNameGenitive = 'month-genitive';

	private string $dayMonthYearFormat = 'j F Y';

	/**
	 * @var string[]
	 */
	private array $fallbackLanguages = [];

	private function format( string $languageCode, Time $dataItem, string $timezone = '' ): string {
		return $this->newIcuDateFormat( $languageCode )->format( $dataItem, $timezone );
	}

	private function newIcuDateFormat( string $languageCode ): IcuDateFormat {
		$language = $this->createStub( Language::class );
		$language->method( 'getCode' )->willReturn( $languageCode );
		$language->method( 'getFallbackLanguages' )->willReturn( $this->fallbackLanguages );
		$language->method( 'getMonthName' )->willReturn( $this->monthName );
		$language->method( 'getMonthNameGen' )->willReturnCallback( fn ( int $number ) => "$this->monthNameGenitive-$number" );
		$language->method( 'getDateFormatString' )->willReturn( $this->dayMonthYearFormat );

		return new IcuDateFormat( $language, new EraCaption( 'before', 'after', beforeYear: false, space: ' ' ) );
	}

	private static function newDate( int|string $year, int|false $month = false, int|false $day = false ): Time {
		return new Time( Time::CM_GREGORIAN, $year, $month, $day );
	}

	/**
	 * @dataProvider precisionProvider
	 */
	public function testWritesThePartsTheDateHas( Time $dataItem, string $expected ): void {
		$this->assertSame( $expected, $this->format( 'es', $dataItem ) );
	}

	public static function precisionProvider(): iterable {
		yield 'year' => [ self::newDate( 2026 ), '2026' ];
		yield 'month' => [ self::newDate( 2026, 11 ), 'month-name de 2026' ];
		yield 'day' => [ self::newDate( 2026, 11, 5 ), '5 de month-name de 2026' ];
	}

	/**
	 * @dataProvider languageProvider
	 */
	public function testWritesTheDateInTheOrderOfTheLanguage( string $languageCode, string $expected ): void {
		$this->assertSame( $expected, $this->format( $languageCode, self::newDate( 2026, 11, 5 ) ) );
	}

	public static function languageProvider(): iterable {
		yield 'en' => [ 'en', 'month-name 5, 2026' ];
		yield 'fr' => [ 'fr', '5 month-name 2026' ];
		yield 'de' => [ 'de', '5. month-name 2026' ];
		yield 'ja has numbered months' => [ 'ja', '2026年11月5日' ];
		yield 'zh-tw' => [ 'zh-tw', '2026年11月5日' ];
	}

	public function testWritesTheGregorianOrderInALanguageWithAnotherCalendar(): void {
		$this->assertSame( 'month-name 2026', $this->format( 'fa', self::newDate( 2026, 11 ) ) );
	}

	public function testWritesWesternDigitsInALanguageWithOtherDigits(): void {
		$this->assertSame( '5 month-name 2026', $this->format( 'fa', self::newDate( 2026, 11, 5 ) ) );
	}

	public function testLanguageIcuLacksTakesTheOrderOfItsFallbackLanguage(): void {
		$this->fallbackLanguages = [ 'de', 'en' ];

		$this->assertSame( '5. month-name 2026', $this->format( 'bar', self::newDate( 2026, 11, 5 ) ) );
	}

	public function testWritesTheTimeIn24HoursWithSeconds(): void {
		$this->assertStringContainsString(
			'13:02:03',
			$this->format( 'en', new Time( Time::CM_GREGORIAN, 2026, 11, 5, 13, 2, 3 ) )
		);
	}

	public function testWritesTheTimezoneNextToTheTime(): void {
		$this->assertMatchesRegularExpression(
			'/13:02:03\s+America\/New_York/u',
			$this->format( 'en', new Time( Time::CM_GREGORIAN, 2026, 11, 5, 13, 2, 3 ), 'America/New_York' )
		);
	}

	public function testLeavesOutTheTimezoneOfADateWithoutTime(): void {
		$this->assertSame( '5 month-name 2026', $this->format( 'fr', self::newDate( 2026, 11, 5 ), 'UTC' ) );
	}

	/**
	 * @dataProvider yearProvider
	 */
	public function testWritesTheYearWithItsEra( Time $dataItem, string $languageCode, string $expected ): void {
		$this->assertSame( $expected, $this->format( $languageCode, $dataItem ) );
	}

	public static function yearProvider(): iterable {
		yield 'before Christ' => [ self::newDate( -68, 11, 5 ), 'fr', '5 month-name 68 before' ];
		yield 'before Christ, era first' => [ self::newDate( -68 ), 'ja', 'before68年' ];
		yield 'stated AD' => [ self::newDate( '+68' ), 'fr', '68 after' ];
		yield 'AD not stated' => [ self::newDate( 68 ), 'fr', '68' ];
		yield 'after 9999' => [ self::newDate( 12000, 11, 5 ), 'fr', '5 month-name 12000' ];
	}

	public function testKeepsTheDayOfAJulianDate(): void {
		$this->assertSame( '29 month-name 1500', $this->format( 'fr', new Time( Time::CM_JULIAN, 1500, 2, 29 ) ) );
	}

	public function testInflectsAMonthNameThatIcuSharesWithMediaWiki(): void {
		$this->monthName = 'marraskuu';

		$this->assertSame( '5. marraskuuta 2026', $this->format( 'fi', self::newDate( 2026, 11, 5 ) ) );
	}

	public function testDoesNotInflectTheMonthOfADateWithoutDay(): void {
		$this->monthName = 'marraskuu';

		$this->assertSame( 'marraskuu 2026', $this->format( 'fi', self::newDate( 2026, 11 ) ) );
	}

	public function testTakesTheMonthNameFromIcuWhereMediaWikiOnlyHasTheEnglishOne(): void {
		$this->monthName = 'November';

		$this->assertSame( '5 de novembro de 2026', $this->format( 'pt-pt', self::newDate( 2026, 11, 5 ) ) );
	}

	public function testWritesTheGenitiveWhereMediaWikiDoes(): void {
		$this->dayMonthYearFormat = 'j xg Y';

		$this->assertSame( '5 month-genitive-11 2026', $this->format( 'pl', self::newDate( 2026, 11, 5 ) ) );
	}

	public function testLanguageIcuLacksKeepsTheMonthNamesOfMediaWiki(): void {
		$this->fallbackLanguages = [ 'ru', 'en' ];
		$this->monthName = 'ноябрь';
		$this->dayMonthYearFormat = 'j xg Y';

		$this->assertStringStartsWith( '5 month-genitive-11 2026', $this->format( 'lbe', self::newDate( 2026, 11, 5 ) ) );
	}

	public function testWritesNoGenitiveWithoutDay(): void {
		$this->dayMonthYearFormat = 'j xg Y';
		$format = $this->newIcuDateFormat( 'pl' );

		$format->format( self::newDate( 2026, 11, 5 ) );

		$this->assertSame( 'month-name 2026', $format->format( self::newDate( 2026, 11 ) ) );
	}

}
