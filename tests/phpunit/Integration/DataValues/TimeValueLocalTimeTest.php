<?php

namespace SMW\Tests\Integration\DataValues;

use DateTime;
use DateTimeZone;
use MediaWiki\User\Options\StaticUserOptionsLookup;
use SMW\DataItems\Time;
use SMW\DataValues\Time\IntlTimeFormatter;
use SMW\Localizer\Localizer;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @covers \SMW\DataValues\Time\IntlTimeFormatter
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class TimeValueLocalTimeTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->setMwGlobals( 'wgLocalTZoffset', 60 );
		$this->setService( 'UserOptionsLookup', new StaticUserOptionsLookup( [], [ 'timecorrection' => 'Offset|120' ] ) );
		Localizer::clear();
	}

	protected function tearDown(): void {
		Localizer::clear();

		parent::tearDown();
	}

	public function testWritesTheTimeOfTheViewer(): void {
		$formatter = $this->newFormatter();

		$this->assertStringContainsString( '16:00:00', $formatter->getLocalizedFormat( IntlTimeFormatter::LOCL_TIMEOFFSET ) );
		$this->assertTrue( $formatter->hasLocalTimeCorrection() );
	}

	public function testWritesTheTimeOfTheWikiWhateverTheViewerPrefers(): void {
		$this->assertStringContainsString(
			'15:00:00',
			$this->newFormatter()->getLocalizedFormat( IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET )
		);
	}

	/**
	 * One of the two dates has another offset than today, whatever the season
	 *
	 * @testWith [ 1, "15:00:00" ]
	 *           [ 7, "16:00:00" ]
	 */
	public function testReaderWithoutAPreferenceGetsTheTimezoneOfTheWikiOnTheDateItself( int $month, string $expectedTime ): void {
		$this->setMwGlobals( [
			'wgLocaltimezone' => 'Europe/Berlin',
			'wgLocalTZoffset' => ( new DateTimeZone( 'Europe/Berlin' ) )->getOffset( new DateTime() ) / 60,
		] );
		$this->setService( 'UserOptionsLookup', new StaticUserOptionsLookup( [], [ 'timecorrection' => 'System|0' ] ) );
		Localizer::clear();

		$formatter = $this->newFormatter( $month );

		$this->assertStringContainsString( $expectedTime, $formatter->getLocalizedFormat( IntlTimeFormatter::LOCL_TIMEOFFSET ) );
		$this->assertStringContainsString( $expectedTime, $formatter->getLocalizedFormat( IntlTimeFormatter::LOCL_WIKI_TIMEOFFSET ) );
	}

	private function newFormatter( int $month = 6 ): IntlTimeFormatter {
		return new IntlTimeFormatter(
			new Time( Time::CM_GREGORIAN, 2024, $month, 1, 14, 0, 0 ),
			Localizer::getInstance()->getLanguage( 'en' )
		);
	}

}
