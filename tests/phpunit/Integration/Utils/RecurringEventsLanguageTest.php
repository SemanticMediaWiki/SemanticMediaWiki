<?php

namespace SMW\Tests\Integration\Utils;

use SMW\Localizer\Localizer;
use SMW\ParserParameterProcessor;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Utils\RecurringEvents;

/**
 * Uses the integration base class to set the wiki's content language.
 *
 * @covers \SMW\Utils\RecurringEvents
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class RecurringEventsLanguageTest extends SMWIntegrationTestCase {

	protected function tearDown(): void {
		Localizer::clear();

		parent::tearDown();
	}

	public function testSeriesInATimezoneEndsWhereTheWikiLanguageCannotReadItsOwnDates(): void {
		$this->setService( 'ContentLanguage', $this->getServiceContainer()->getLanguageFactory()->getLanguage( 'hu' ) );
		Localizer::clear();

		$recurringEvents = new RecurringEvents();
		$recurringEvents->parse( ( new ParserParameterProcessor( [
			'property=Has date',
			'start=2026-03-27 12:00 Europe/Berlin',
			'end=2026-03-29 12:00 Europe/Berlin',
			'unit=day',
		] ) )->toArray() );

		$this->assertCount( 3, $recurringEvents->getDates() );
	}

}
