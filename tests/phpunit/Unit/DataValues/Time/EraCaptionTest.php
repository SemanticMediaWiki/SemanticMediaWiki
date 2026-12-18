<?php

namespace SMW\Tests\Unit\DataValues\Time;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Time;
use SMW\DataValues\Time\EraCaption;

/**
 * @covers \SMW\DataValues\Time\EraCaption
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class EraCaptionTest extends TestCase {

	public function testWritesBeforeChristAfterTheYear(): void {
		$eraCaption = new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );

		$this->assertSame( '68 BC', $eraCaption->addTo( '68', new Time( Time::CM_JULIAN, -68 ) ) );
	}

	public function testWritesBeforeChristBeforeTheYear(): void {
		$eraCaption = new EraCaption( 'BC', 'AD', beforeYear: true, space: ' ' );

		$this->assertSame( 'BC 68', $eraCaption->addTo( '68', new Time( Time::CM_JULIAN, -68 ) ) );
	}

	public function testJoinsTheEraToTheYear(): void {
		$eraCaption = new EraCaption( '前', '元', beforeYear: true, space: '' );

		$this->assertSame( '前68年', $eraCaption->addTo( '68年', new Time( Time::CM_JULIAN, -68 ) ) );
	}

	public function testAddsTheEraBeforeTheYearWhereItGoesAfter(): void {
		$eraCaption = new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );

		$this->assertSame( 'BC 68', $eraCaption->addBefore( '68', new Time( Time::CM_JULIAN, -68 ) ) );
	}

	public function testWritesStatedAnnoDomini(): void {
		$eraCaption = new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );

		$this->assertSame( '2020 AD', $eraCaption->addTo( '2020', new Time( Time::CM_GREGORIAN, '+2020' ) ) );
	}

	public function testLeavesOutAnnoDominiTheValueDoesNotState(): void {
		$eraCaption = new EraCaption( 'BC', 'AD', beforeYear: false, space: ' ' );

		$this->assertSame( '2020', $eraCaption->addTo( '2020', new Time( Time::CM_GREGORIAN, 2020 ) ) );
	}

}
