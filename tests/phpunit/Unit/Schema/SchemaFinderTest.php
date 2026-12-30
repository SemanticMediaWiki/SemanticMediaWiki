<?php

namespace SMW\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Blob;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Listener\ChangeListener\ChangeListeners\PropertyChangeListener;
use SMW\Listener\ChangeListener\ChangeRecord;
use SMW\Property\SpecificationLookup;
use SMW\Schema\SchemaFinder;
use SMW\Schema\SchemaList;
use SMW\Store;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \SMW\Schema\SchemaFinder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class SchemaFinderTest extends TestCase {

	private $store;
	private $propertySpecificationLookup;
	private $cache;

	protected function setUp(): void {
		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->propertySpecificationLookup = $this->getMockBuilder( SpecificationLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->cache = $this->getMockBuilder( BagOStuff::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			SchemaFinder::class,
			new SchemaFinder( $this->store, $this->propertySpecificationLookup, $this->cache )
		);
	}

	public function testGetSchemaListByType() {
		$data[] = new Blob( json_encode( [ 'Foo' => [ 'Bar' => 42 ], 1001 ] ) );
		$data[] = new Blob( json_encode( [ 'Foo' => [ 'Foobar' => 'test' ], [ 'Foo' => 'Bar' ] ] ) );

		$this->cache->expects( $this->any() )
			->method( 'get' )
			->willReturn( false );

		$this->store->expects( $this->any() )
			->method( 'getPropertySubjects' )
			->willReturn( [
				WikiPage::newFromText( 'Foo' ),
				WikiPage::newFromText( 'Bar' ) ] );

		$this->propertySpecificationLookup->expects( $this->any() )
			->method( 'getSpecification' )
			->with(
				$this->anyThing(),
				new Property( '_SCHEMA_DEF' ) )
			->willReturnOnConsecutiveCalls( [ $data[0] ], [ $data[1] ] );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$this->assertInstanceOf(
			SchemaList::class,
			$instance->getSchemaListByType( 'Foo' )
		);
	}

	public function testGetConstraintSchema() {
		$subject = WikiPage::newFromText( 'Bar', SMW_NS_PROPERTY );

		$data[] = new Blob( json_encode( [ 'Foo' => [ 'Bar' => 42 ], 1001 ] ) );
		$data[] = new Blob( json_encode( [ 'Foo' => [ 'Foobar' => 'test' ], [ 'Foo' => 'Bar' ] ] ) );

		$callCount = 0;
		$this->propertySpecificationLookup->expects( $this->exactly( 2 ) )
			->method( 'getSpecification' )
			->willReturnCallback( static function () use ( &$callCount, $subject, $data ) {
				return [ [ $subject ], [ $data[0] ] ][$callCount++];
			} );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$this->assertInstanceOf(
			SchemaList::class,
			$instance->getConstraintSchema( new Property( 'Foo' ) )
		);
	}

	public function testNewSchemaList() {
		$subject = WikiPage::newFromText( 'Bar', SMW_NS_PROPERTY );

		$data[] = new Blob( json_encode( [ 'Foo' => [ 'Bar' => 42 ], 1001 ] ) );

		$callCount = 0;
		$this->propertySpecificationLookup->expects( $this->exactly( 2 ) )
			->method( 'getSpecification' )
			->willReturnCallback( static function () use ( &$callCount, $subject, $data ) {
				return [ [ $subject ], [ $data[0] ] ][$callCount++];
			} );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$this->assertInstanceOf(
			SchemaList::class,
			$instance->newSchemaList( new Property( 'Foo' ), new Property( 'BAR' ) )
		);
	}

	public function testNewSchemaList_NoMatch() {
		$this->propertySpecificationLookup->expects( $this->once() )
			->method( 'getSpecification' )
			->willReturn( false );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$this->assertNull(
						$instance->newSchemaList( new Property( 'Foo' ), new Property( 'BAR' ) )
		);
	}

	public function testNewSchemaList_EmptyDefinition() {
		$subject = WikiPage::newFromText( 'Bar', SMW_NS_PROPERTY );
		$data[] = new Blob( '' );

		$callCount = 0;
		$this->propertySpecificationLookup->expects( $this->exactly( 2 ) )
			->method( 'getSpecification' )
			->willReturnCallback( static function () use ( &$callCount, $subject, $data ) {
				return [ [ $subject ], [ $data[0] ] ][$callCount++];
			} );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$this->assertInstanceOf(
			SchemaList::class,
			$instance->newSchemaList( new Property( 'Foo' ), new Property( 'BAR' ) )
		);
	}

	public function testRegisterPropertyChangeListener() {
		$propertyChangeListener = $this->getMockBuilder( PropertyChangeListener::class )
			->disableOriginalConstructor()
			->getMock();

		$propertyChangeListener->expects( $this->once() )
			->method( 'addListenerCallback' )
			->with(	'_SCHEMA_TYPE' );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$instance->registerPropertyChangeListener( $propertyChangeListener );
	}

	public function testInvalidateCacheFromChangeRecord() {
		$changeRecord = new ChangeRecord(
			[
				new ChangeRecord( [ 'row' => [ 'o_hash' => 'Foo' ] ] )
			]
		);

		$this->cache->expects( $this->once() )
			->method( 'delete' )
			->with( $this->stringContains( 'smw:schema:c3ddb092fa95e99be46cbbc922e04900' ) );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$instance->invalidateCache( new Property( '_SCHEMA_TYPE' ), $changeRecord );
	}

	public function testSchemaIsListedUnderItsNewTypeAfterTypeChange() {
		$subjectsByType = [ 'OLD_TYPE' => [ WikiPage::newFromText( 'Demo' ) ], 'NEW_TYPE' => [] ];

		$this->store->method( 'getPropertySubjects' )
			->willReturnCallback( static function ( $property, Blob $type ) use ( &$subjectsByType ) {
				return $subjectsByType[$type->getString()];
			} );

		$this->propertySpecificationLookup->method( 'getSpecification' )
			->willReturn( [ new Blob( '{}' ) ] );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			new HashBagOStuff()
		);

		$instance->getSchemaListByType( 'OLD_TYPE' );
		$instance->getSchemaListByType( 'NEW_TYPE' );

		$subjectsByType = [ 'OLD_TYPE' => [], 'NEW_TYPE' => [ WikiPage::newFromText( 'Demo' ) ] ];

		$instance->invalidateCache(
			new Property( '_SCHEMA_TYPE' ),
			new ChangeRecord( [
				new ChangeRecord( [ 'row' => [ 'o_hash' => 'OLD_TYPE' ] ] ),
				new ChangeRecord( [ 'row' => [ 'o_hash' => 'NEW_TYPE' ] ] )
			] )
		);

		$this->assertCount( 0, $instance->getSchemaListByType( 'OLD_TYPE' )->getList() );
		$this->assertCount( 1, $instance->getSchemaListByType( 'NEW_TYPE' )->getList() );
	}

	public function testInvalidateCacheFromChangeRecord_InvalidKey() {
		$changeRecord = new ChangeRecord(
			[
				new ChangeRecord( [ 'row' => [ 'o_hash' => 'Foo' ] ] )
			]
		);

		$this->cache->expects( $this->never() )
			->method( 'delete' );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$instance->invalidateCache( new Property( 'Foo' ), $changeRecord );
	}

	public function testInvalidateCacheFromChangeRecord_NoHashField() {
		$changeRecord = new ChangeRecord(
			[
				new ChangeRecord( [ 'row' => [ 'o_id' => 42 ] ] )
			]
		);

		$this->cache->expects( $this->never() )
			->method( 'delete' );

		$instance = new SchemaFinder(
			$this->store,
			$this->propertySpecificationLookup,
			$this->cache
		);

		$instance->invalidateCache( new Property( '_SCHEMA_TYPE' ), $changeRecord );
	}

}
