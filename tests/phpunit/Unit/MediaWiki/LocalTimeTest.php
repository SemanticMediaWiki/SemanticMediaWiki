<?php

namespace SMW\Tests\Unit\MediaWiki;

use DateTimeZone;
use MediaWiki\User\UserTimeCorrection;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\ExtendedDateTime;
use SMW\MediaWiki\LocalTime;

/**
 * @covers \SMW\MediaWiki\LocalTime
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since   3.0
 *
 * @author mwjames
 */
class LocalTimeTest extends TestCase {

	/**
	 * @dataProvider timeCorrectionProvider
	 */
	public function testAppliesTheTimeCorrection( string $timeCorrection, string $utc, string $expected, bool $isCorrected ): void {
		$dateTime = LocalTime::getLocalizedTime(
			new ExtendedDateTime( $utc, new DateTimeZone( 'UTC' ) ),
			new UserTimeCorrection( $timeCorrection )
		);

		$this->assertSame( $expected, $dateTime->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( $isCorrected, $dateTime->hasLocalTimeCorrection );
	}

	public static function timeCorrectionProvider(): iterable {
		yield 'no offset' => [ 'Offset|0', '2017-08-01 10:00:00', '2017-08-01 10:00:00', false ];
		yield 'offset ahead of UTC' => [ 'Offset|60', '2017-08-01 10:00:00', '2017-08-01 11:00:00', true ];
		yield 'offset behind UTC' => [ 'Offset|-60', '2017-08-01 10:00:00', '2017-08-01 09:00:00', true ];
		yield 'zone in summer' => [ 'ZoneInfo|60|Europe/Berlin', '2017-08-01 10:00:00', '2017-08-01 12:00:00', true ];
		yield 'zone in winter' => [ 'ZoneInfo|120|Europe/Berlin', '2017-01-01 10:00:00', '2017-01-01 11:00:00', true ];
		yield 'zone without an offset on the date' => [ 'ZoneInfo|60|Europe/London', '2017-01-01 10:00:00', '2017-01-01 10:00:00', false ];
		yield 'zone that PHP does not know' => [ 'ZoneInfo|125|Foo', '2017-08-01 10:00:00', '2017-08-01 12:05:00', true ];
		yield 'before 1970' => [ 'Offset|60', '1500-12-31 23:30:00', '1501-01-01 00:30:00', true ];
		yield 'before the year 0' => [ 'Offset|60', '-0044-03-15 23:30:00', '-0044-03-16 00:30:00', true ];
	}

}
