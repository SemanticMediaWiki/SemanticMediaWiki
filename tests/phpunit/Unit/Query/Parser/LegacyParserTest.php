<?php

namespace SMW\Tests\Unit\Query\Parser;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Query\DescriptionFactory;
use SMW\Query\Parser;
use SMW\Query\Parser\DescriptionProcessor;
use SMW\Query\Parser\LegacyParser as QueryParser;
use SMW\Query\Parser\Tokenizer;
use SMW\Query\QueryToken;

/**
 * @covers \SMW\Query\Parser\LegacyParser
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class LegacyParserTest extends TestCase {

	private $descriptionFactory;
	private $queryParser;
	private $originalMaxDepth;

	protected function setUp(): void {
		parent::setUp();

		$this->originalMaxDepth = $GLOBALS['smwgQMaxDepth'] ?? null;

		$this->descriptionFactory = new DescriptionFactory();

		$this->queryParser = new QueryParser(
			new DescriptionProcessor(),
			new Tokenizer(),
			new QueryToken()
		);
	}

	protected function tearDown(): void {
		if ( $this->originalMaxDepth === null ) {
			unset( $GLOBALS['smwgQMaxDepth'] );
		} else {
			$GLOBALS['smwgQMaxDepth'] = $this->originalMaxDepth;
		}

		parent::tearDown();
	}

	public function testCanConstruct() {
		$descriptionProcessor = $this->getMockBuilder( DescriptionProcessor::class )
			->disableOriginalConstructor()
			->getMock();

		$tokenizer = $this->getMockBuilder( Tokenizer::class )
			->disableOriginalConstructor()
			->getMock();

		$queryToken = $this->getMockBuilder( QueryToken::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			Parser::class,
			new QueryParser( $descriptionProcessor, $tokenizer, $queryToken )
		);
	}

	public function testCreateCondition() {
		$this->assertEquals(
			'[[Foo::Bar]]',
			$this->queryParser->createCondition( 'Foo', 'Bar' )
		);

		$this->assertEquals(
			'[[Foo::Bar]]',
			$this->queryParser->createCondition( new Property( 'Foo' ), 'Bar' )
		);
	}

	public function testPropertyWildardDescription() {
		$description = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'Foo' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newThingDescription()
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Foo::+]]' )
		);
	}

	public function testNamespaceWildardDescription() {
		$description = $this->descriptionFactory->newNamespaceDescription(
			NS_MAIN
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[:+]]' )
		);
	}

	public function testPageDescription() {
		$description = $this->descriptionFactory->newValueDescription(
			new WikiPage( 'Foo', NS_MAIN, '' )
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Foo]]' )
		);
	}

	public function testPropertyNotEqualValueDescription() {
		$description = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'Has foo' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newValueDescription(
				new WikiPage( 'Bar', NS_MAIN, '' ),
				Property::newFromUserLabel( 'Has foo' )->setPropertyValueType( '_wpg' ),
				SMW_CMP_NEQ
			)
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Has foo::!Bar]]' )
		);
	}

	public function testInversePropertyDescription() {
		$description = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'Has foo', true )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newValueDescription(
				new WikiPage( 'Bar', NS_MAIN, '' ),
				Property::newFromUserLabel( 'Has foo', true )->setPropertyValueType( '_wpg' ),
				SMW_CMP_EQ
			)
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[-Has foo::Bar]]' )
		);
	}

	public function testConjunctionForCategoryPropertyValueGreaterThanOrEqualLessThanOrEqual() {
		$someGreaterThanOrEqualProperty = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'One' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newValueDescription(
				new WikiPage( 'A', NS_MAIN, '' ),
				Property::newFromUserLabel( 'One' )->setPropertyValueType( '_wpg' ), SMW_CMP_GEQ )
		);

		$someLessThanOrEqualProperty = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newValueDescription(
				new WikiPage( 'D', NS_MAIN, '' ),
				Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ), SMW_CMP_LEQ )
		);

		$classDescription = $this->descriptionFactory->newClassDescription(
			new WikiPage( 'Foo', NS_CATEGORY, '' )
		);

		$description = $this->descriptionFactory->newConjunction();
		$description->addDescription( $classDescription );
		$description->addDescription( $someGreaterThanOrEqualProperty );
		$description->addDescription( $someLessThanOrEqualProperty );

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo]] [[One::>A]] [[Two::<D]]' )
		);
	}

	public function testConjunctionForCategoryPropertyChainDescription() {
		$someProperty = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'One' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newSomeProperty(
				Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ),
				$this->descriptionFactory->newValueDescription(
					new WikiPage( 'Bar', NS_MAIN, '' ),
					Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ), SMW_CMP_EQ
				)
			)
		);

		$classDescription = $this->descriptionFactory->newClassDescription(
			new WikiPage( 'Foo', NS_CATEGORY, '' )
		);

		$description = $this->descriptionFactory->newConjunction();
		$description->addDescription( $classDescription );
		$description->addDescription( $someProperty );

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo]] [[One.Two::Bar]]' )
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo]] [[One::<q>[[Two::Bar]]</q>]]' )
		);
	}

	public function testDisjunctionForCategoryPropertyChainDescription() {
		$someProperty = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'One' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newSomeProperty(
				Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ),
				$this->descriptionFactory->newValueDescription(
					new WikiPage( 'Bar', NS_MAIN, '' ),
					Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ), SMW_CMP_EQ
				)
			)
		);

		$classDescription = $this->descriptionFactory->newClassDescription(
			new WikiPage( 'Foo', NS_CATEGORY, '' )
		);

		$description = $this->descriptionFactory->newDisjunction();
		$description->addDescription( $classDescription );
		$description->addDescription( $someProperty );

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo]] OR [[One.Two::Bar]]' )
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo]] OR [[One::<q>[[Two::Bar]]</q>]]' )
		);
	}

	public function testDisjunctionForCategoryChainDescription() {
		$classFooDescription = $this->descriptionFactory->newClassDescription(
			new WikiPage( 'Foo', NS_CATEGORY, '' )
		);

		$classBarDescription = $this->descriptionFactory->newClassDescription(
			new WikiPage( 'Bar', NS_CATEGORY, '' )
		);

		$description = $this->descriptionFactory->newDisjunction();
		$description->addDescription( $classFooDescription );
		$description->addDescription( $classBarDescription );

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo||Bar]]' )
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[Category:Foo]] OR [[Category:Bar]]' )
		);
	}

	public function testCombinedSubobjectPropertyChainDescription() {
		$description = $this->descriptionFactory->newSomeProperty(
			Property::newFromUserLabel( 'One' )->setPropertyValueType( '_wpg' ),
			$this->descriptionFactory->newSomeProperty(
				Property::newFromUserLabel( '_SOBJ' )->setPropertyValueType( '__sob' ),
				$this->descriptionFactory->newSomeProperty(
					Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ),
					$this->descriptionFactory->newValueDescription(
						new WikiPage( 'Bar', NS_MAIN, '' ),
						Property::newFromUserLabel( 'Two' )->setPropertyValueType( '_wpg' ), SMW_CMP_EQ
					)
				)
			)
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[One.Has subobject.Two::Bar]]' )
		);
	}

	public function testSubqueryDisjunction() {
		$property = new Property( 'HasSomeProperty' );
		$property->setPropertyValueType( '_wpg' );

		$disjunction = $this->descriptionFactory->newDisjunction( [
			$this->descriptionFactory->newValueDescription( new WikiPage( 'Foo', NS_MAIN ), $property ),
			$this->descriptionFactory->newValueDescription( new WikiPage( 'Bar', NS_MAIN ), $property )
		] );

		$description = $this->descriptionFactory->newSomeProperty(
			$property,
			$disjunction
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[HasSomeProperty::Foo||Bar]]' )
		);
	}

	public function testNestedPropertyConjunction() {
		$property = Property::newFromUserLabel( 'Born in' );
		$property->setPropertyValueType( '_wpg' );

		$conjunction = $this->descriptionFactory->newConjunction( [
			$this->descriptionFactory->newClassDescription( new WikiPage( 'City', NS_CATEGORY ) ),
			$this->descriptionFactory->newSomeProperty(
				Property::newFromUserLabel( 'Located in' )->setPropertyValueType( '_wpg' ),
				$this->descriptionFactory->newValueDescription(
					new WikiPage( 'Outback', NS_MAIN ),
					Property::newFromUserLabel( 'Located in' )->setPropertyValueType( '_wpg' ) )
				)
			]
		);

		$description = $this->descriptionFactory->newSomeProperty(
			$property,
			$conjunction
		);

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '[[born in::<q>[[Category:City]] [[located in::Outback]]</q>]]' )
		);
	}

	public function testRestrictedDefaultNamespace() {
		$property = Property::newFromUserLabel( 'Foo' );
		$property->setPropertyValueType( '_wpg' );

		$description = $this->descriptionFactory->newSomeProperty(
			$property,
			$this->descriptionFactory->newValueDescription( new WikiPage( 'Bar', NS_MAIN ), $property )
		);

		$description = $this->descriptionFactory->newConjunction( [
			$description,
			$this->descriptionFactory->newNamespaceDescription( NS_MAIN )
		] );

		$this->queryParser->setDefaultNamespaces( [ NS_MAIN ] );

		$this->assertEquals(
			$description,
			$this->queryParser->getQueryDescription( '<q>[[Foo::Bar]]</q>[[:+]]' )
		);

		$this->assertEmpty(
			$this->queryParser->getErrors()
		);
	}

	public function testSubqueryNestingDeeperThanMaxDepthIsRejected() {
		$this->setMaxQueryDepth( 1 );

		$this->queryParser->getQueryDescription( '<q><q>[[Category:Foo]]</q></q>' );

		$this->assertStringContainsString(
			'smw-query-nesting-level-exceeded',
			implode( ' ', $this->queryParser->getErrors() )
		);
	}

	public function testSubqueryNestingWithinMaxDepthParsesToExpectedDescription() {
		$this->setMaxQueryDepth( 1 );

		$property = Property::newFromUserLabel( 'Born in' );
		$property->setPropertyValueType( '_wpg' );

		$conjunction = $this->descriptionFactory->newConjunction( [
			$this->descriptionFactory->newClassDescription( new WikiPage( 'City', NS_CATEGORY ) ),
			$this->descriptionFactory->newSomeProperty(
				Property::newFromUserLabel( 'Located in' )->setPropertyValueType( '_wpg' ),
				$this->descriptionFactory->newValueDescription(
					new WikiPage( 'Outback', NS_MAIN ),
					Property::newFromUserLabel( 'Located in' )->setPropertyValueType( '_wpg' ) )
				)
			]
		);

		$expected = $this->descriptionFactory->newSomeProperty(
			$property,
			$conjunction
		);

		$description = $this->queryParser->getQueryDescription(
			'[[born in::<q>[[Category:City]] [[located in::Outback]]</q>]]'
		);

		$this->assertEquals( $expected, $description );
		$this->assertEmpty( $this->queryParser->getErrors() );
	}

	public function testConjunctionsDoNotCountTowardSubqueryDepthLimit() {
		$this->setMaxQueryDepth( 1 );

		// One <q> level (permitted at depth 1) but several AND conjuncts. A
		// conjunction stays at the same nesting level, so it must not consume
		// depth; the query parses without a nesting error rather than being
		// truncated.
		$this->queryParser->getQueryDescription(
			'[[Category:Foo]] AND <q>[[One::A]] AND [[Two::B]]</q>'
		);

		$this->assertEmpty( $this->queryParser->getErrors() );
	}

	// 1000 is LegacyParser::MAX_PARSE_CONDITIONS; the parser stops reading after
	// the condition that passes it, so a query well beyond the cap still yields
	// exactly cap+1 parts. Feeding far more than cap+1 is what pins the early
	// stop (the work bound), not merely that the error is reported.
	public function testFlatConjunctionBeyondTheParseLimitStopsWithAnError() {
		$description = $this->queryParser->getQueryDescription(
			$this->flatConjunction( 2000 )
		);

		$this->assertStringContainsString(
			'smw-query-condition-count-exceeded',
			implode( ' ', $this->queryParser->getErrors() )
		);

		$this->assertCount(
			1001,
			$description->getDescriptions()
		);
	}

	public function testFlatConjunctionAtTheParseLimitParsesEveryCondition() {
		$description = $this->queryParser->getQueryDescription(
			$this->flatConjunction( 1000 )
		);

		$this->assertCount(
			1000,
			$description->getDescriptions()
		);

		$this->assertEmpty( $this->queryParser->getErrors() );
	}

	public function testLargeInlineCategoryDisjunctionKeepsEveryAlternative() {
		$description = $this->queryParser->getQueryDescription(
			'[[Category:' . $this->disjunction( 5000 ) . ']]'
		);

		// Same-state categories merge into a single ClassDescription by appending;
		// every alternative must survive the merge, however many there are.
		$merged = array_values( $description->getDescriptions() );

		$this->assertCount( 1, $merged );
		$this->assertCount( 5000, $merged[0]->getCategories() );
		$this->assertEmpty( $this->queryParser->getErrors() );
	}

	private function flatConjunction( int $count ): string {
		$query = '';

		for ( $i = 0; $i < $count; $i++ ) {
			$query .= "[[Category:C$i]]";
		}

		return $query;
	}

	private function disjunction( int $count ): string {
		$alternatives = [];

		for ( $i = 0; $i < $count; $i++ ) {
			$alternatives[] = "C$i";
		}

		return implode( '||', $alternatives );
	}

	private function setMaxQueryDepth( int $depth ): void {
		$GLOBALS['smwgQMaxDepth'] = $depth;
	}

}
