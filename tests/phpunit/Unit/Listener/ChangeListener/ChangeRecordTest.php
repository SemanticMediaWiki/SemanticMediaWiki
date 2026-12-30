<?php

namespace SMW\Tests\Unit\Listener\ChangeListener;

use LimitIterator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\Listener\ChangeListener\ChangeRecord;

/**
 * @covers \SMW\Listener\ChangeListener\ChangeRecord
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class ChangeRecordTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ChangeRecord::class,
			new ChangeRecord()
		);
	}

	public function testGet() {
		$changeRecord = new ChangeRecord(
			[
				's_id' => 1000,
				'p_id' => 2000,
				'o_id' => 42
			]
		);

		$this->assertEquals(
			42,
			$changeRecord->get( 'o_id' )
		);
	}

	public function testGetFromInnerRecord() {
		$changeRecord = new ChangeRecord(
			[
				new ChangeRecord( [ 's_id' => 42 ] ),
				new ChangeRecord( [ 's_id' => 1001 ] ),
				new ChangeRecord( [ 's_id' => 9000 ] ),
			]
		);

		$this->assertEquals(
			1001,
			$changeRecord->get( 1 )->get( 's_id' )
		);
	}

	public function testGetFromInnerMultiRecord() {
		$changeRecord = new ChangeRecord(
			[
				new ChangeRecord( [ 'row' => [ 's_id' => 42 ] ] ),
				new ChangeRecord( [ 'row' => [ 's_id' => 1001 ] ] ),
				new ChangeRecord( [ 'row' => [ 's_id' => 9000 ] ] ),
			]
		);

		$this->assertEquals(
			1001,
			$changeRecord->get( 1 )->get( 'row.s_id' )
		);
	}

	public function testIterateOuterRecord() {
		$changeRecord = new ChangeRecord(
			[
				new ChangeRecord( [ 's_id' => 42 ] ),
				new ChangeRecord( [ 's_id' => 1001 ] ),
				new ChangeRecord( [ 's_id' => 9000 ] ),
			]
		);

		$ids = [];

		foreach ( $changeRecord as $record ) {
			$ids[] = $record->get( 's_id' );
		}

		$this->assertSame(
			[ 42, 1001, 9000 ],
			$ids
		);
	}

	public function testReadingAnotherKeyDoesNotDisturbIteration() {
		$changeRecord = new ChangeRecord( [ 's_id' => 1000, 'p_id' => 2000, 'o_id' => 42 ] );

		$keys = [];

		foreach ( new LimitIterator( $changeRecord, 0, 5 ) as $key => $value ) {
			$keys[] = $key;
			$changeRecord->has( 's_id' );
			$changeRecord->get( 's_id' );
		}

		$this->assertSame(
			[ 's_id', 'p_id', 'o_id' ],
			$keys
		);
	}

	public function testHas_NonExistingKey() {
		$changeRecord = new ChangeRecord();

		$this->assertFalse(
			$changeRecord->has( 'foo' )
		);
	}

	public function testGetOnNonExistingKey_ThrowsException() {
		$changeRecord = new ChangeRecord();

		$this->expectException( RuntimeException::class );
		$changeRecord->get( 'foo' );
	}

}
