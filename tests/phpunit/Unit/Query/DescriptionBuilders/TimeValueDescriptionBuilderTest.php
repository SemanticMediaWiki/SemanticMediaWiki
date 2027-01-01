<?php

namespace SMW\Tests\Unit\Query\DescriptionBuilders;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Property;
use SMW\DataItems\Time;
use SMW\DataValues\TimeValue;
use SMW\Query\DescriptionBuilders\TimeValueDescriptionBuilder;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Disjunction;
use SMW\Query\Language\ThingDescription;
use SMW\Query\Language\ValueDescription;

/**
 * @covers \SMW\Query\DescriptionBuilders\TimeValueDescriptionBuilder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.3
 *
 * @author mwjames
 */
class TimeValueDescriptionBuilderTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			TimeValueDescriptionBuilder::class,
			new TimeValueDescriptionBuilder()
		);
	}

	public function testIsBuilderForTimeValue() {
		$dataValue = $this->getMockBuilder( TimeValue::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$instance = new TimeValueDescriptionBuilder();

		$this->assertTrue(
			$instance->isBuilderFor( $dataValue )
		);
	}

	/**
	 * @dataProvider valueProvider
	 */
	public function testNewDescription( $value, $decription ) {
		$timeValue = $this->getMockBuilder( TimeValue::class )
			->disableOriginalConstructor()
			->getMock();

		$timeValue->expects( $this->any() )
			->method( 'isValid' )
			->willReturn( true );

		$timeValue->expects( $this->any() )
			->method( 'getDataItem' )
			->willReturn( new Time( 1, '1970' ) );

		$timeValue->expects( $this->any() )
			->method( 'getProperty' )
			->willReturn( new Property( 'Foo' ) );

		$instance = new TimeValueDescriptionBuilder();

		$this->assertInstanceOf(
			$decription,
			$instance->newDescription( $timeValue, $value )
		);
	}

	/**
	 * @dataProvider rangeProvider
	 */
	public function testRangeIsAsLongAsTheSmallestPartOfTheTimeAsWritten( string $serialization, string $expectedEnd ): void {
		$timeValue = $this->createMock( TimeValue::class );
		$timeValue->method( 'isValid' )->willReturn( true );
		$timeValue->method( 'getDataItem' )->willReturn( Time::doUnserialize( $serialization ) );
		$timeValue->method( 'getProperty' )->willReturn( new Property( 'Foo' ) );

		$reset = date_default_timezone_get();
		date_default_timezone_set( 'Europe/Berlin' );

		try {
			$range = ( new TimeValueDescriptionBuilder() )->newDescription( $timeValue, '~Foo' );
		} finally {
			date_default_timezone_set( $reset );
		}

		$this->assertInstanceOf( Conjunction::class, $range );
		[ , $end ] = array_values( $range->getDescriptions() );
		$this->assertInstanceOf( ValueDescription::class, $end );
		$this->assertSame( $expectedEnd, $end->getDataItem()->getSerialization() );
	}

	public static function rangeProvider(): iterable {
		yield 'hour' => [ '1/2026/7/15/12/0/0/0', '1/2026/7/15/13/0/0/0' ];
		yield 'hour in a zone with half an hour' => [ '1/2026/7/15/6/30/0/Asia/Kolkata', '1/2026/7/15/7/30/0/0' ];
		yield 'hour in local mean time' => [ '1/1850/1/1/11/6/32/Europe/Berlin', '1/1850/1/1/12/6/32/0' ];
		yield 'hour that is midnight in UTC' => [ '1/2026/7/15/0/0/0/Europe/Berlin', '1/2026/7/15/1/0/0/0' ];
		yield 'minute' => [ '1/2026/7/15/10/15/0/Europe/Berlin', '1/2026/7/15/10/16/0/0' ];
		yield 'second' => [ '1/2026/7/15/10/15/30/Europe/Berlin', '1/2026/7/15/10/15/31/0' ];
		yield 'fraction of a second' => [ '1/2026/7/15/12/0/0.5/0', '1/2026/7/15/12/0/1/0' ];
		yield 'day' => [ '1/2026/7/14/22/0/0/Europe/Berlin', '1/2026/7/15/22/0/0/0' ];
		yield 'hour that a clock change repeats' => [ '1/2026/10/25/0/0/0/Europe/Berlin', '1/2026/10/25/1/0/0/0' ];
		yield 'last minute before a repeated hour' => [ '1/2026/10/25/0/59/0/Europe/Berlin', '1/2026/10/25/1/0/0/0' ];
		yield 'day of 25 hours' => [ '1/2026/10/24/22/0/0/Europe/Berlin', '1/2026/10/25/23/0/0/0' ];
		yield 'time that the zone of the wiki skips' => [ '1/2026/3/29/2/0/0/0', '1/2026/3/29/3/0/0/0' ];
	}

	public function testInvalidTimeValueReturnsThingDescription() {
		$timeValue = $this->getMockBuilder( TimeValue::class )
			->disableOriginalConstructor()
			->getMock();

		$timeValue->expects( $this->any() )
			->method( 'isValid' )
			->willReturn( false );

		$instance = new TimeValueDescriptionBuilder();

		$this->assertInstanceOf(
			ThingDescription::class,
			$instance->newDescription( $timeValue, 'Foo' )
		);
	}

	public function testNonStringThrowsException() {
		$timeValue = $this->getMockBuilder( TimeValue::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new TimeValueDescriptionBuilder();

		$this->expectException( InvalidArgumentException::class );
		$instance->newDescription( $timeValue, [] );
	}

	public function valueProvider() {
		$provider[] = [
			'Jan 1970',
			ValueDescription::class
		];

		$provider[] = [
			'~Jan 1970',
			Conjunction::class
		];

		$provider[] = [
			'!~Jan 1970',
			Disjunction::class
		];

		return $provider;
	}

}
