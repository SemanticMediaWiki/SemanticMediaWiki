<?php

namespace SMW\Tests\Unit\SQLStore\QueryEngine;

use InvalidArgumentException;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Connection\Database;
use SMW\Query\Language\ClassDescription;
use SMW\Query\Language\Description;
use SMW\Query\Language\Disjunction;
use SMW\Query\Language\NamespaceDescription;
use SMW\Query\Language\ValueDescription;
use SMW\Query\Query;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\QueryEngine\ConditionBuilder;
use SMW\SQLStore\QueryEngine\DescriptionInterpreterFactory;
use SMW\SQLStore\QueryEngine\OrderCondition;
use SMW\SQLStore\QueryEngine\QuerySegment;
use SMW\SQLStore\SQLStore;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\Validators\QuerySegmentValidator;
use SMW\Utils\CircularReferenceGuard;
use stdClass;

/**
 * @covers \SMW\SQLStore\QueryEngine\ConditionBuilder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class ConditionBuilderTest extends TestCase {

	private $store;
	private $connection;
	private $orderCondition;
	private $circularReferenceGuard;
	private $descriptionInterpreterFactory;
	private QuerySegmentValidator $querySegmentValidator;

	protected function setUp(): void {
		parent::setUp();

		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->getMock();

		$this->connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$this->store->expects( $this->any() )
			->method( 'getConnection' )
			->willReturn( $this->connection );

		$this->orderCondition = $this->getMockBuilder( OrderCondition::class )
			->disableOriginalConstructor()
			->getMock();

		$this->circularReferenceGuard = $this->getMockBuilder( CircularReferenceGuard::class )
			->disableOriginalConstructor()
			->getMock();

		$this->descriptionInterpreterFactory = new DescriptionInterpreterFactory(
			$this->store,
			$this->circularReferenceGuard
		);

		$testEnvironment = new TestEnvironment();
		$this->querySegmentValidator = $testEnvironment->getUtilityFactory()->newValidatorFactory()->newQuerySegmentValidator();
	}

	public function testCanConstruct() {
		$descriptionInterpreterFactory = $this->getMockBuilder( DescriptionInterpreterFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			ConditionBuilder::class,
			new ConditionBuilder( $this->store, $this->orderCondition, $descriptionInterpreterFactory, $this->circularReferenceGuard )
		);
	}

	public function testBuildCondition() {
		$description = $this->getMockBuilder( Description::class )
			->disableOriginalConstructor()
			->getMock();

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->atLeastOnce() )
			->method( 'getDescription' )
			->willReturn( $description );

		$this->orderCondition->expects( $this->once() )
			->method( 'addConditions' );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildCondition( $query );
	}

	public function testNamespaceDescription() {
		$description = new NamespaceDescription( NS_HELP );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildFromDescription( $description );

		$expected = new stdClass;
		$expected->type = 1;
		$expected->where = "t0.smw_namespace=";

		$this->assertSame( 0, $instance->getLastQuerySegmentId() );
		$this->assertEmpty( $instance->getErrors() );

		$this->querySegmentValidator->assertThatContainerContains(
			$expected,
			$instance->getQuerySegmentList()
		);
	}

	public function testDisjunctiveNamespaceDescription() {
		$description = new Disjunction();
		$description->addDescription( new NamespaceDescription( NS_HELP ) );
		$description->addDescription( new NamespaceDescription( NS_MAIN ) );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildFromDescription( $description );

		$expectedDisjunction = new stdClass;
		$expectedDisjunction->type = 3;

		$expectedHelpNs = new stdClass;
		$expectedHelpNs->type = 1;
		$expectedHelpNs->where = "t1.smw_namespace=";

		$expectedMainNs = new stdClass;
		$expectedMainNs->type = 1;
		$expectedMainNs->where = "t2.smw_namespace=";

		$this->assertSame(
			0,
			$instance->getLastQuerySegmentId()
		);

		$this->assertEmpty(
			$instance->getErrors()
		);

		$expected = [
			$expectedDisjunction,
			$expectedHelpNs,
			$expectedMainNs
		];

		$this->querySegmentValidator->assertThatContainerContains(
			$expected,
			$instance->getQuerySegmentList()
		);
	}

	public function testClassDescription() {
		$objectIds = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'getSMWPageID' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 42 );

		$this->store->expects( $this->once() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$description = new ClassDescription( new WikiPage( 'Foo', NS_CATEGORY ) );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildFromDescription( $description );

		$expectedClass = new stdClass;
		$expectedClass->type = 1;
		$expectedClass->alias = "t0";
		$expectedClass->queryNumber = 0;

		$expectedHierarchy = new stdClass;
		$expectedHierarchy->type = 5;
		$expectedHierarchy->joinfield = [ 0 => 42 ];
		$expectedHierarchy->alias = "t1";
		$expectedHierarchy->queryNumber = 1;

		$this->assertSame(
			0,
			$instance->getLastQuerySegmentId()
		);

		$this->assertEmpty(
			$instance->getErrors()
		);

		$expected = [
			$expectedClass,
			$expectedHierarchy
		];

		$this->querySegmentValidator->assertThatContainerContains(
			$expected,
			$instance->getQuerySegmentList()
		);
	}

	public function testBuildConditionWarmsEntityCacheForLargeConditionEntitySet() {
		// A condition carrying many page-typed entities (here: a category
		// disjunction past the warm-up threshold) should resolve their ids in a
		// single batch up front rather than one lookup per value (#6559).
		$disjunction = new Disjunction();
		$categories = [];

		for ( $i = 1; $i <= 10; $i++ ) {
			$category = new WikiPage( "Cat $i", NS_CATEGORY );
			$categories[] = $category;
			$disjunction->addDescription( new ClassDescription( $category ) );
		}

		$warmed = null;

		$objectIds = $this->getMockBuilder( EntityIdManager::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getSMWPageID', 'warmUpCache' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 42 );

		$objectIds->expects( $this->once() )
			->method( 'warmUpCache' )
			->willReturnCallback( static function ( $list ) use ( &$warmed ) {
				$warmed = $list;
			} );

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->atLeastOnce() )
			->method( 'getDescription' )
			->willReturn( $disjunction );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildCondition( $query );

		$this->assertSame( $categories, $warmed );
	}

	public function testBuildConditionWarmsEntityCacheForWikiPageValueDisjunction() {
		// The primary target shape: [[Property::A||B||...]] parses to
		// SomeProperty( Disjunction( ValueDescription, ... ) ); here the
		// disjunction of WikiPage values is exercised directly.
		$disjunction = new Disjunction();
		$values = [];

		for ( $i = 1; $i <= 10; $i++ ) {
			$value = new WikiPage( "Value $i", NS_MAIN );
			$values[] = $value;
			$disjunction->addDescription( new ValueDescription( $value ) );
		}

		$warmed = null;

		$objectIds = $this->getMockBuilder( EntityIdManager::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getSMWPageID', 'warmUpCache' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 42 );

		$objectIds->expects( $this->once() )
			->method( 'warmUpCache' )
			->willReturnCallback( static function ( $list ) use ( &$warmed ) {
				$warmed = $list;
			} );

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->atLeastOnce() )
			->method( 'getDescription' )
			->willReturn( $disjunction );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildCondition( $query );

		$this->assertSame( $values, $warmed );
	}

	public function testBuildConditionDoesNotWarmEntityCacheBelowThreshold() {
		// One below the threshold of ten pins the `>=` boundary.
		$disjunction = new Disjunction();

		for ( $i = 1; $i <= 9; $i++ ) {
			$disjunction->addDescription( new ClassDescription( new WikiPage( "Cat $i", NS_CATEGORY ) ) );
		}

		$objectIds = $this->getMockBuilder( EntityIdManager::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getSMWPageID', 'warmUpCache' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 42 );

		$objectIds->expects( $this->never() )
			->method( 'warmUpCache' );

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->atLeastOnce() )
			->method( 'getDescription' )
			->willReturn( $disjunction );

		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$instance->buildCondition( $query );
	}

	public function testGivenNonInteger_getQuerySegmentThrowsException() {
		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$this->expectException( InvalidArgumentException::class );
		$instance->findQuerySegment( null );
	}

	public function testGivenUnknownId_getQuerySegmentThrowsException() {
		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$this->expectException( OutOfBoundsException::class );
		$instance->findQuerySegment( 1 );
	}

	public function testGivenKnownId_getQuerySegmentReturnsCorrectPart() {
		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$querySegment = new QuerySegment();

		$instance->addQuerySegment( $querySegment );

		$this->assertSame(
			$querySegment,
			$instance->findQuerySegment( $querySegment->queryNumber )
		);
	}

	public function testWhenNoQuerySegments_getQuerySegmentListReturnsEmptyArray() {
		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$this->assertSame(
			[],
			$instance->getQuerySegmentList()
		);
	}

	public function testWhenSomeQuerySegments_getQuerySegmentListReturnsThemAll() {
		$instance = new ConditionBuilder(
			$this->store,
			$this->orderCondition,
			$this->descriptionInterpreterFactory,
			$this->circularReferenceGuard
		);

		$firstQuerySegment = new QuerySegment();
		$instance->addQuerySegment( $firstQuerySegment );

		$secondQuerySegment = new QuerySegment();
		$instance->addQuerySegment( $secondQuerySegment );

		$expected = [
			0 => $firstQuerySegment,
			1 => $secondQuerySegment
		];

		$this->assertSame(
			$expected,
			$instance->getQuerySegmentList()
		);
	}

}
