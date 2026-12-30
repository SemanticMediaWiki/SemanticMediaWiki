<?php

namespace SMW\Tests\Unit\SQLStore\EntityStore\DataItemHandlers;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\DataItem;
use SMW\DataItems\Error;
use SMW\DataItems\Time;
use SMW\SQLStore\EntityStore\DataItemHandler;
use SMW\SQLStore\EntityStore\DataItemHandlerFactory;
use SMW\SQLStore\EntityStore\Exception\DataItemHandlerException;
use SMW\SQLStore\SQLStore;

/**
 * @covers \SMW\SQLStore\EntityStore\DataItemHandlers\DIBlobHandler
 * @covers \SMW\SQLStore\EntityStore\DataItemHandlers\DIBooleanHandler
 * @covers \SMW\SQLStore\EntityStore\DataItemHandlers\DIConceptHandler
 * @covers \SMW\SQLStore\EntityStore\DataItemHandlers\DIGeoCoordinateHandler
 * @covers \SMW\SQLStore\EntityStore\DataItemHandlers\DINumberHandler
 * @covers \SMW\SQLStore\EntityStore\DataItemHandlers\DIWikiPageHandler
 * @covers \SMW\SQLStore\EntityStore\Exception\DataItemHandlerException
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class UnexpectedDataItemTest extends TestCase {

	/**
	 * @dataProvider insertedTypeProvider
	 */
	public function testInsertValuesRejectAnotherType( int $type ) {
		$handler = $this->newHandler( $type );

		$this->expectException( DataItemHandlerException::class );
		$handler->getInsertValues( $this->newTime() );
	}

	public static function insertedTypeProvider(): iterable {
		yield 'geo' => [ DataItem::TYPE_GEO ];
		yield from self::matchedTypeProvider();
	}

	/**
	 * @dataProvider matchedTypeProvider
	 */
	public function testWhereCondsRejectAnotherType( int $type ) {
		$handler = $this->newHandler( $type );

		$this->expectException( DataItemHandlerException::class );
		$handler->getWhereConds( $this->newTime() );
	}

	public static function matchedTypeProvider(): iterable {
		yield 'blob' => [ DataItem::TYPE_BLOB ];
		yield 'boolean' => [ DataItem::TYPE_BOOLEAN ];
		yield 'concept' => [ DataItem::TYPE_CONCEPT ];
		yield 'number' => [ DataItem::TYPE_NUMBER ];
		yield 'page' => [ DataItem::TYPE_WIKIPAGE ];
	}

	public function testInvalidValueCanBeLookedUpAsText() {
		$this->assertSame(
			[ 'o_hash' => 'a:0:{}' ],
			$this->newHandler( DataItem::TYPE_BLOB )->getWhereConds( new Error( [] ) )
		);
	}

	private function newHandler( int $type ): DataItemHandler {
		return ( new DataItemHandlerFactory( $this->createMock( SQLStore::class ) ) )->getHandlerByType( $type );
	}

	private function newTime(): Time {
		return new Time( Time::CM_GREGORIAN, 2020, 1, 2 );
	}

}
