<?php

namespace SMW\Tests\Unit\SQLStore\QueryEngine\DescriptionInterpreters;

use PHPUnit\Framework\TestCase;
use SMW\DataItemFactory;
use SMW\DataItems\Property;
use SMW\DataItems\Uri;
use SMW\MediaWiki\Connection\Database;
use SMW\Query\DescriptionFactory;
use SMW\Query\Language\Description;
use SMW\Query\Language\ValueDescription;
use SMW\SQLStore\EntityStore\DataItemHandler;
use SMW\SQLStore\EntityStore\DataItemHandlers\DIUriHandler;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\QueryEngine\ConditionBuilder;
use SMW\SQLStore\QueryEngine\DescriptionInterpreters\SomePropertyInterpreter;
use SMW\SQLStore\QueryEngine\Fulltext\ValueMatchConditionBuilder;
use SMW\SQLStore\QueryEngineFactory;
use SMW\SQLStore\SQLStore;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\Validators\QuerySegmentValidator;
use stdClass;

/**
 * @covers \SMW\SQLStore\QueryEngine\DescriptionInterpreters\SomePropertyInterpreter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class SomePropertyInterpreterTest extends TestCase {

	private $store;
	private $connection;
	private $conditionBuilder;
	private $valueMatchConditionBuilder;
	private $descriptionFactory;
	private $dataItemFactory;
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

		$this->conditionBuilder = $this->getMockBuilder( ConditionBuilder::class )
			->disableOriginalConstructor()
			->getMock();

		$this->valueMatchConditionBuilder = $this->getMockBuilder( ValueMatchConditionBuilder::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->descriptionFactory = new DescriptionFactory();
		$this->dataItemFactory = new DataItemFactory();

		$testEnvironment = new TestEnvironment();
		$this->querySegmentValidator = $testEnvironment->getUtilityFactory()->newValidatorFactory()->newQuerySegmentValidator();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			SomePropertyInterpreter::class,
			new SomePropertyInterpreter( $this->store, $this->conditionBuilder, $this->valueMatchConditionBuilder )
		);
	}

	/**
	 * @dataProvider missingTableIdProvider
	 */
	public function testinterpretDescriptionForUnknownTablePropertyId( ?string $tableId ) {
		$this->store->expects( $this->once() )
			->method( 'findPropertyTableID' )
			->willReturn( $tableId );

		$description = $this->descriptionFactory->newSomeProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' ),
			$this->descriptionFactory->newThingDescription()
		);

		$expected = new stdClass;
		$expected->type = 0;

		$queryEngineFactory = new QueryEngineFactory( $this->store );

		$instance = new SomePropertyInterpreter(
			$this->store,
			$queryEngineFactory->newConditionBuilder(),
			$this->valueMatchConditionBuilder
		);

		$this->assertTrue(
			$instance->canInterpretDescription( $description )
		);

		$this->querySegmentValidator->assertThatContainerHasProperties(
			$expected,
			$instance->interpretDescription( $description )
		);
	}

	public static function missingTableIdProvider(): iterable {
		yield 'type without a table' => [ '' ];
		yield 'property that is never stored in a table' => [ null ];
	}

	public function testinterpretDescriptionForNonIdSubject() {
		$proptable = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'usesIdSubject' ] )
			->getMock();

		$proptable->expects( $this->any() )
			->method( 'usesIdSubject' )
			->willReturn( false );

		$this->store->expects( $this->once() )
			->method( 'findPropertyTableID' )
			->willReturn( 'Foo' );

		$this->store->expects( $this->once() )
			->method( 'getPropertyTables' )
			->willReturn( [ 'Foo' => $proptable ] );

		$description = $this->descriptionFactory->newSomeProperty(
			$this->dataItemFactory->newDIProperty( 'Foo' ),
			$this->descriptionFactory->newThingDescription()
		);

		$expected = new stdClass;
		$expected->type = 0;

		$queryEngineFactory = new QueryEngineFactory( $this->store );

		$instance = new SomePropertyInterpreter(
			$this->store,
			$queryEngineFactory->newConditionBuilder(),
			$this->valueMatchConditionBuilder
		);

		$this->assertTrue(
			$instance->canInterpretDescription( $description )
		);

		$this->querySegmentValidator->assertThatContainerHasProperties(
			$expected,
			$instance->interpretDescription( $description )
		);
	}

	public function testinterpretDescriptionForNonWikiPageTypeInverseProperty() {
		$property = $this->getMockBuilder( Property::class )
			->disableOriginalConstructor()
			->getMock();

		$property->expects( $this->once() )
			->method( 'isInverse' )
			->willReturn( true );

		$property->expects( $this->once() )
			->method( 'findPropertyValueType' )
			->willReturn( '_txt' );

		$proptable = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'usesIdSubject' ] )
			->getMock();

		$proptable->expects( $this->any() )
			->method( 'usesIdSubject' )
			->willReturn( true );

		$this->store->expects( $this->once() )
			->method( 'findPropertyTableID' )
			->willReturn( 'Foo' );

		$this->store->expects( $this->once() )
			->method( 'getPropertyTables' )
			->willReturn( [ 'Foo' => $proptable ] );

		$description = $this->descriptionFactory->newSomeProperty(
			$property,
			$this->descriptionFactory->newThingDescription()
		);
		$expected = new stdClass;
		$expected->type = 0;

		$queryEngineFactory = new QueryEngineFactory( $this->store );

		$instance = new SomePropertyInterpreter(
			$this->store,
			$queryEngineFactory->newConditionBuilder(),
			$this->valueMatchConditionBuilder
		);

		$this->assertTrue(
			$instance->canInterpretDescription( $description )
		);

		$this->querySegmentValidator->assertThatContainerHasProperties(
			$expected,
			$instance->interpretDescription( $description )
		);
	}

	/**
	 * @dataProvider descriptionProvider
	 */
	public function testinterpretDescription( $description, $isFixedPropertyTable, $indexField, $sortKeys, $expected ) {
		$dataItemHandler = $this->getMockBuilder( DataItemHandler::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$dataItemHandler->expects( $this->any() )
			->method( 'getIndexField' )
			->willReturn( $indexField );

		$dataItemHandler->expects( $this->any() )
			->method( 'getTableFields' )
			->willReturn( [ 'one', 'two' ] );

		$dataItemHandler->expects( $this->any() )
			->method( 'getWhereConds' )
			->willReturn( [ $indexField => 'fixedFooWhereCond' ] );

		$this->assertInterpretedContainer( $description, $isFixedPropertyTable, $sortKeys, $dataItemHandler, $expected );
	}

	/**
	 * @dataProvider legacyUriConditionProvider
	 */
	public function testValuesStoredBeforeTheUriFormatChangeAreMatchedByEqualityOnly( int $comparator, string $where ): void {
		$descriptionFactory = new DescriptionFactory();
		$dataItemFactory = new DataItemFactory();

		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_uri' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newValueDescription(
				new Uri( 'http', 'example.org/a%7Bb%7D', '', '' ), null, $comparator
			)
		);

		$expected = new stdClass;
		$expected->where = $where;

		$this->assertInterpretedContainer(
			$description,
			false,
			[],
			new DIUriHandler( $this->store ),
			$expected
		);
	}

	public static function legacyUriConditionProvider(): iterable {
		yield 'equal matches either form' => [
			SMW_CMP_EQ,
			'(t0.o_serialized=http://example.org/a%7Bb%7D OR t0.o_serialized=http://example.org/a{b})'
		];

		yield 'not equal excludes both forms' => [
			SMW_CMP_NEQ,
			'(t0.o_serialized!=http://example.org/a%7Bb%7D AND t0.o_serialized!=http://example.org/a{b})'
		];

		yield 'like pattern matches the current form only' => [
			SMW_CMP_LIKE,
			'(t0.o_serialized LIKE %example.org/a\\%7Bb\\%7D)'
		];
	}

	private function assertInterpretedContainer(
		Description $description,
		bool $isFixedPropertyTable,
		array $sortKeys,
		DataItemHandler $dataItemHandler,
		stdClass $expected
	): void {
		$objectIds = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'getSMWPropertyID', 'getSMWPageID' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPropertyID' )
			->willReturn( 42 );

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 91 );

		$this->connection->expects( $this->any() )
			->method( 'addQuotes' )
			->willReturnArgument( 0 );

		$proptable = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		$proptable->expects( $this->any() )
			->method( 'usesIdSubject' )
			->willReturn( true );

		$proptable->expects( $this->any() )
			->method( 'getName' )
			->willReturn( 'FooPropTable' );

		$proptable->expects( $this->any() )
			->method( 'isFixedPropertyTable' )
			->willReturn( $isFixedPropertyTable );

		$this->store->expects( $this->once() )
			->method( 'findPropertyTableID' )
			->willReturn( 'Foo' );

		$this->store->expects( $this->once() )
			->method( 'getPropertyTables' )
			->willReturn( [ 'Foo' => $proptable ] );

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$this->store->expects( $this->any() )
			->method( 'getDataItemHandlerForDIType' )
			->willReturn( $dataItemHandler );

		$queryEngineFactory = new QueryEngineFactory( $this->store );

		$conditionBuilder = $queryEngineFactory->newConditionBuilder();
		$conditionBuilder->setSortKeys( $sortKeys );

		$instance = new SomePropertyInterpreter(
			$this->store,
			$conditionBuilder,
			$this->valueMatchConditionBuilder
		);

		$this->assertTrue(
			$instance->canInterpretDescription( $description )
		);

		$this->querySegmentValidator->assertThatContainerHasProperties(
			$expected,
			$instance->interpretDescription( $description )
		);
	}

	public function descriptionProvider() {
		$descriptionFactory = new DescriptionFactory();
		$dataItemFactory = new DataItemFactory();

		# 0 Blob + wildcard
		$isFixedPropertyTable = false;
		$indexField = '';
		$sortKeys = [];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_txt' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newThingDescription()
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id" ];
		$expected->sortfields = [];

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		# 1 WikiPage + SMW_CMP_EQ
		$isFixedPropertyTable = false;
		$indexField = 'wikipageIndex';
		$sortKeys = [];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_wpg' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newValueDescription( $dataItemFactory->newDIWikiPage( 'Bar', NS_MAIN ), null, SMW_CMP_EQ )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id", 2 => "t0.wikipageIndex" ];
		$expected->queryNumber = 0;
		$expected->where = '';
		$expected->sortfields = [];

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		# 2 WikiPage + SMW_CMP_EQ + sort
		$isFixedPropertyTable = false;
		$indexField = 'wikipageIndex';
		$sortKeys = [ 'Foo' => 'DESC' ];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_wpg' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newValueDescription( $dataItemFactory->newDIWikiPage( 'Bar', NS_MAIN ), null, SMW_CMP_EQ )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id", 2 => "t0.wikipageIndex" ];
		$expected->queryNumber = 0;
		$expected->where = '';
		$expected->sortfields = [ 'Foo' => 'idst0.smw_sort' ];
		$expected->from = ' INNER JOIN  AS idst0 ON idst0.smw_id=t0.wikipageIndex';
		$expected->sortLinkField = 'wikipageIndex';

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		# 3 Blob + SMW_CMP_EQ
		$isFixedPropertyTable = false;
		$indexField = 'blobIndex';
		$sortKeys = [];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_txt' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newValueDescription( $dataItemFactory->newDIBlob( 'Bar' ), null, SMW_CMP_EQ )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id" ];
		$expected->queryNumber = 0;
		$expected->where = '(t0.blobIndex=fixedFooWhereCond)';
		$expected->sortfields = [];

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		# 4 Blob + SMW_CMP_EQ + sort
		$isFixedPropertyTable = false;
		$indexField = 'blobIndex';
		$sortKeys = [ 'Foo' => 'ASC' ];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_txt' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newValueDescription( $dataItemFactory->newDIBlob( 'Bar' ), null, SMW_CMP_EQ )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id" ];
		$expected->queryNumber = 0;
		$expected->where = '(t0.blobIndex=fixedFooWhereCond)';
		$expected->sortfields = [ 'Foo' => 't0.blobIndex' ];
		$expected->from = '';

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		# 5 Check SemanticMaps compatibility mode (invokes `getSQLCondition`)
		$isFixedPropertyTable = false;
		$indexField = 'blobIndex';
		$sortKeys = [];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_txt' );

		$valueDescription = $this->getMockBuilder( ValueDescription::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getSQLCondition', 'getDataItem' ] )
			->getMock();

		$valueDescription->expects( $this->any() )
			->method( 'getDataItem' )
			->willReturn( $dataItemFactory->newDIBlob( '13,56' ) );

		$valueDescription->expects( $this->once() )
			->method( 'getSQLCondition' )
			->willReturn( 'foo AND bar' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$valueDescription
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id" ];
		$expected->queryNumber = 0;
		$expected->where = '(foo AND bar)';
		$expected->sortfields = [];
		$expected->from = '';

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		# 6, see 556
		$isFixedPropertyTable = false;
		$indexField = '';
		$sortKeys = [];
		$property = $dataItemFactory->newDIProperty( 'Foo' );
		$property->setPropertyValueType( '_txt' );

		$description = $descriptionFactory->newSomeProperty(
			$property,
			$descriptionFactory->newDisjunction( [
				$descriptionFactory->newValueDescription( $dataItemFactory->newDIBlob( 'Bar' ) ),
				$descriptionFactory->newValueDescription( $dataItemFactory->newDIBlob( 'Baz' ) )
			] )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinTable = 'FooPropTable';
		$expected->components = [ 1 => "t0.p_id" ];
		$expected->queryNumber = 0;
		$expected->where = '((t0.=fixedFooWhereCond) OR (t0.=fixedFooWhereCond))';
		$expected->sortfields = [];
		$expected->from = '';

		$provider[] = [
			$description,
			$isFixedPropertyTable,
			$indexField,
			$sortKeys,
			$expected
		];

		return $provider;
	}

}
