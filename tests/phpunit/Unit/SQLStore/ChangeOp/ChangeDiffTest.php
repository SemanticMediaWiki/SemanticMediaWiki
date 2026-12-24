<?php

namespace SMW\Tests\Unit\SQLStore\ChangeOp;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\ChangeOp\ChangeDiff;
use SMW\SQLStore\ChangeOp\TableChangeOp;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * @covers \SMW\SQLStore\ChangeOp\ChangeDiff
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ChangeDiffTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ChangeDiff::class,
			new ChangeDiff( WikiPage::newFromText( 'Foo' ), [], [], [] )
		);
	}

	public function testGetSubject() {
		$subject = WikiPage::newFromText( 'Foo' );
		$instance = new ChangeDiff(
			$subject,
			[],
			[],
			[]
		);

		$this->assertEquals(
			$subject,
			$instance->getSubject()
		);
	}

	public function testGetPropertyList() {
		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[],
			[],
			[ 'Foo' => 42 ]
		);

		$this->assertEquals(
			[ 'Foo' => 42 ],
			$instance->getPropertyList()
		);

		$this->assertEquals(
			[ 42 => 'Foo' ],
			$instance->getPropertyList( true )
		);
	}

	public function testGetPropertyList_SortById() {
		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[],
			[],
			[ 'Foo' => [ '_id' => 42, '_type' => '_foo' ] ]
		);

		$this->assertEquals(
			[ 42 => [ '_key' => 'Foo', '_type' => '_foo' ] ],
			$instance->getPropertyList( 'id' )
		);
	}

	public function testSave() {
		$cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();

		$tableChangeOp = $this->getMockBuilder( TableChangeOp::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[ $tableChangeOp ],
			[],
			[ 'Foo' => 42 ]
		);

		$cache->expects( $this->once() )
			->method( 'set' )
			->with(
				$this->stringContains( ChangeDiff::CACHE_NAMESPACE ),
				$instance->serialize() );

		$instance->save( $cache );
	}

	public function testFetch() {
		$subject = WikiPage::newFromText( 'Foo' );

		$cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();

		$tableChangeOp = $this->getMockBuilder( TableChangeOp::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[ $tableChangeOp ],
			[],
			[ 'Foo' => 42 ]
		);

		$cache->expects( $this->once() )
			->method( 'get' )
			->willReturn( $instance->serialize() );

		$this->assertEquals(
			$instance,
			ChangeDiff::fetch( $cache, $subject )
		);
	}

	public function testChangeList() {
		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[],
			[],
			[]
		);

		$instance->setChangeList( 'Foo', [ '42', 1001 ] );

		$this->assertEquals(
			[ '42', 1001 ],
			$instance->getChangeListByType( 'Foo' )
		);
	}

	public function testAssociatedRev() {
		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[],
			[],
			[]
		);

		$instance->setAssociatedRev( 42 );

		$this->assertEquals(
			42,
			$instance->getAssociatedRev()
		);
	}

	public function FetchFromCache() {
		$changeDiff = ChangeDiff::fetch(
			ApplicationFactory::getInstance()->getObjectCache(),
			WikiPage::newFromText( 'DifferentSort' )
		);

		$this->assertInstanceOf(
			ChangeDiff::class,
			$changeDiff
		);
	}

	public function testChangedPropertyKeysNameThePropertiesOfTheChangedRows(): void {
		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[
				new TableChangeOp( 'smw_fpt_mdat', [
					'property' => [ 'key' => '_MDAT', 'p_id' => 29 ],
					'insert' => [ [ 's_id' => 1000, 'o_serialized' => '1/2026/12/23' ] ],
				] ),
				new TableChangeOp( 'smw_di_blob', [
					'delete' => [ [ 's_id' => 1000, 'p_id' => 500, 'o_hash' => 'Open' ] ],
				] ),
			],
			[],
			[ '_MDAT' => [ '_id' => 29, '_type' => '_dat' ], 'Has_status' => [ '_id' => 500, '_type' => '_txt' ] ]
		);

		$this->assertSame( [ '_MDAT', 'Has_status' ], $instance->getChangedPropertyKeys() );
	}

	public function testChangedPropertyKeyOfAPropertyThePropertyListDoesNotNameIsNull(): void {
		$instance = new ChangeDiff(
			WikiPage::newFromText( 'Foo' ),
			[ new TableChangeOp( 'smw_di_blob', [ 'delete' => [ [ 's_id' => 1000, 'p_id' => 501, 'o_hash' => 'Open' ] ] ] ) ],
			[],
			[]
		);

		$this->assertSame( [ null ], $instance->getChangedPropertyKeys() );
	}

}
