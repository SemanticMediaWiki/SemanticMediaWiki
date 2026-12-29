<?php

namespace SMW\Tests\Unit\SQLStore\QueryEngine\DescriptionInterpreters;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\QueryEngine\ConditionBuilder;
use SMW\SQLStore\QueryEngine\DescriptionInterpreterFactory;
use SMW\SQLStore\QueryEngine\DescriptionInterpreters\ConceptDescriptionInterpreter;
use SMW\SQLStore\QueryEngineFactory;
use SMW\SQLStore\SQLStore;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Unit\MediaWiki\Connection\MockSelectQueryBuilderTrait;
use SMW\Utils\CircularReferenceGuard;
use SMW\Utils\ConceptExpansionGuard;
use stdClass;

/**
 * @covers \SMW\SQLStore\QueryEngine\DescriptionInterpreters\ConceptDescriptionInterpreter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class ConceptDescriptionInterpreterTest extends TestCase {

	use MockSelectQueryBuilderTrait;

	private $querySegmentValidator;
	private $descriptionInterpreterFactory;
	private $queryParser;
	private $conditionBuilder;
	private $store;
	private $circularReferenceGuard;

	private $descriptionFactory;
	private $dataItemFactory;

	protected function setUp(): void {
		parent::setUp();

		$applicationFactory = ApplicationFactory::getInstance();
		$queryFactory = $applicationFactory->getQueryFactory();

		$this->descriptionFactory = $queryFactory->newDescriptionFactory();
		$this->queryParser = $queryFactory->newQueryParser();
		$this->dataItemFactory = $applicationFactory->getDataItemFactory();

		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->getMock();

		$this->conditionBuilder = $this->getMockBuilder( ConditionBuilder::class )
			->disableOriginalConstructor()
			->getMock();

		$this->circularReferenceGuard = $this->getMockBuilder( CircularReferenceGuard::class )
			->disableOriginalConstructor()
			->getMock();

		$this->descriptionInterpreterFactory = $this->getMockBuilder( DescriptionInterpreterFactory::class )
			->disableOriginalConstructor()
			->getMock();

		$testEnvironment = new TestEnvironment();
		$this->querySegmentValidator = $testEnvironment->getUtilityFactory()->newValidatorFactory()->newQuerySegmentValidator();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ConceptDescriptionInterpreter::class,
			new ConceptDescriptionInterpreter( $this->store, $this->conditionBuilder, $this->circularReferenceGuard, new ConceptExpansionGuard( ConceptExpansionGuard::DEFAULT_MAX_EXPANSIONS ) )
		);
	}

	public function testCheckForCircularReference() {
		$this->circularReferenceGuard->expects( $this->once() )
			->method( 'isCircular' )
			->with( 'concept-42' )
			->willReturn( true );

		$objectIds = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'getSMWPageID' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 42 );

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$instance = new ConceptDescriptionInterpreter(
			$this->store,
			$this->conditionBuilder,
			$this->circularReferenceGuard,
			new ConceptExpansionGuard( ConceptExpansionGuard::DEFAULT_MAX_EXPANSIONS )
		);

		$description = $this->descriptionFactory->newConceptDescription(
			$this->dataItemFactory->newDIWikiPage( 'Foo', SMW_NS_CONCEPT )
		);

		$instance->interpretDescription(
			$description
		);
	}

	/**
	 * @dataProvider descriptionProvider
	 */
	public function testInterpretDescription( $description, $concept, $expected ) {
		$objectIds = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'getSMWPageID' ] )
			->getMock();

		$objectIds->expects( $this->any() )
			->method( 'getSMWPageID' )
			->willReturn( 42 );

		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$connection->expects( $this->any() )
			->method( 'addQuotes' )
			->willReturnArgument( 0 );

		$concept_rows = $concept === false ? [] : [ $concept ];
		$connection->method( 'newSelectQueryBuilder' )
			->willReturnCallback( fn () => $this->createMockSelectQueryBuilder( $concept_rows ) );

		$this->store->expects( $this->any() )
			->method( 'getConnection' )
			->willReturn( $connection );

		$this->store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $objectIds );

		$queryEngineFactory = new QueryEngineFactory(
			$this->store
		);

		$instance = new ConceptDescriptionInterpreter(
			$this->store,
			$queryEngineFactory->newConditionBuilder(),
			$this->circularReferenceGuard,
			new ConceptExpansionGuard( ConceptExpansionGuard::DEFAULT_MAX_EXPANSIONS )
		);

		$instance->setQueryParser(
			$this->queryParser
		);

		$this->assertTrue(
			$instance->canInterpretDescription( $description )
		);

		$this->querySegmentValidator->assertThatContainerHasProperties(
			$expected,
			$instance->interpretDescription( $description )
		);
	}

	public function testInterpretDescriptionBoundsConceptFanOut() {
		// A budget of 4, with a harness that would otherwise expand 10 concepts.
		// The circular reference guard is stubbed to never fire, so only the
		// per-build expansion budget can stop the fan-out.
		$maxExpansions = 4;
		$harnessDepthLimit = 10;
		$expansions = 0;

		$conditionBuilder = $this->newConditionBuilderForComputableConcept();

		$instance = new ConceptDescriptionInterpreter(
			$this->store,
			$conditionBuilder,
			$this->circularReferenceGuard,
			new ConceptExpansionGuard( $maxExpansions )
		);

		$instance->setQueryParser( $this->queryParser );

		// Each built concept recurses into a fresh concept up to the harness
		// limit, so nothing but the budget bounds the expansion.
		$conditionBuilder->method( 'buildFromDescription' )
			->willReturnCallback( function () use ( $instance, &$expansions, $harnessDepthLimit ) {
				$expansions++;

				if ( $expansions < $harnessDepthLimit ) {
					$instance->interpretDescription( $this->newConceptDescription( 'Nested' . $expansions ) );
				}

				return -1;
			} );

		$instance->interpretDescription( $this->newConceptDescription( 'Top' ) );

		$this->assertSame( $maxExpansions, $expansions );
	}

	public function testInterpretDescriptionReleasesBudgetBetweenTopLevelConcepts() {
		// Budget of 1 with no nested expansion: each top-level concept must still
		// expand. If release() were not called, the first build would never
		// return the budget and the second concept would be wrongly rejected.
		$expansions = 0;

		$conditionBuilder = $this->newConditionBuilderForComputableConcept();

		$conditionBuilder->method( 'buildFromDescription' )
			->willReturnCallback( static function () use ( &$expansions ) {
				$expansions++;

				return -1;
			} );

		$instance = new ConceptDescriptionInterpreter(
			$this->store,
			$conditionBuilder,
			$this->circularReferenceGuard,
			new ConceptExpansionGuard( 1 )
		);

		$instance->setQueryParser( $this->queryParser );

		$instance->interpretDescription( $this->newConceptDescription( 'First' ) );
		$instance->interpretDescription( $this->newConceptDescription( 'Second' ) );

		$this->assertSame( 2, $expansions );
	}

	private function newConditionBuilderForComputableConcept() {
		$this->circularReferenceGuard->method( 'isCircular' )->willReturn( false );

		$objectIds = $this->getMockBuilder( stdClass::class )
			->setMethods( [ 'getSMWPageID' ] )
			->getMock();

		$objectIds->method( 'getSMWPageID' )->willReturn( 42 );

		$this->store->method( 'getObjectIds' )->willReturn( $objectIds );

		$concept = new stdClass;
		$concept->concept_txt = '[[Category:Foo]]';
		$concept->concept_size = 1;
		$concept->concept_features = 1;
		$concept->concept_depth = 1;
		$concept->cache_date = false;

		$connection = $this->getMockBuilder( Database::class )
			->disableOriginalConstructor()
			->getMock();

		$connection->method( 'addQuotes' )->willReturnArgument( 0 );
		$connection->method( 'newSelectQueryBuilder' )
			->willReturnCallback( fn () => $this->createMockSelectQueryBuilder( [ $concept ] ) );

		$this->store->method( 'getConnection' )->willReturn( $connection );

		return $this->getMockBuilder( ConditionBuilder::class )
			->disableOriginalConstructor()
			->getMock();
	}

	private function newConceptDescription( string $name ) {
		return $this->descriptionFactory->newConceptDescription(
			$this->dataItemFactory->newDIWikiPage( $name, SMW_NS_CONCEPT )
		);
	}

	public function descriptionProvider() {
		$applicationFactory = ApplicationFactory::getInstance();

		$descriptionFactory = $applicationFactory->getQueryFactory()->newDescriptionFactory();
		$dataItemFactory = $applicationFactory->getDataItemFactory();

		# 0 No concept
		$concept = false;

		$description = $descriptionFactory->newConceptDescription(
			$dataItemFactory->newDIWikiPage( 'Foo', SMW_NS_CONCEPT )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinfield = '';

		$provider[] = [
			$description,
			$concept,
			$expected
		];

		# 1 Cached concept
		$concept = new stdClass;
		$concept->concept_size = 1;
		$concept->concept_features = 1;
		$concept->concept_depth = 1;
		$concept->cache_date = strtotime( "now" );

		$description = $descriptionFactory->newConceptDescription(
			$dataItemFactory->newDIWikiPage( 'Foo', SMW_NS_CONCEPT )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinfield = 't0.s_id';
		$expected->where = 't0.o_id=42';
		$expected->queryNumber = 0;

		$provider[] = [
			$description,
			$concept,
			$expected
		];

		# 2 Non cached concept
		$concept = new stdClass;
		$concept->concept_txt = "[[Category:Foo]]";
		$concept->concept_size = 1;
		$concept->concept_features = 1;
		$concept->concept_depth = 1;
		$concept->cache_date = false;

		$description = $descriptionFactory->newConceptDescription(
			$dataItemFactory->newDIWikiPage( 'Foo', SMW_NS_CONCEPT )
		);

		$expected = new stdClass;
		$expected->type = 1;
		$expected->joinfield = 't1.s_id';
		$expected->components = [ 2 => 't1.o_id' ];
		$expected->queryNumber = 1;

		$provider[] = [
			$description,
			$concept,
			$expected
		];

		return $provider;
	}

}
