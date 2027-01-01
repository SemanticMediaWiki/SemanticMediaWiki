<?php

namespace SMW\Tests\Integration\DataValues;

use MediaWiki\User\Options\StaticUserOptionsLookup;
use SMW\DataItems\Time;
use SMW\DataValues\Time\IntlTimeFormatter;
use SMW\Localizer\Localizer;
use SMW\MediaWiki\LocalTime;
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
		LocalTime::setLocalTimeOffset( 0 );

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

	private function newFormatter(): IntlTimeFormatter {
		return new IntlTimeFormatter(
			new Time( Time::CM_GREGORIAN, 2024, 6, 1, 14, 0, 0 ),
			Localizer::getInstance()->getLanguage( 'en' )
		);
	}

}
