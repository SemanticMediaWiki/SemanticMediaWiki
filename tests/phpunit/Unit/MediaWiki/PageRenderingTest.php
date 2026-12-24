<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Parser\ParserOutput;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Concept;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\MediaWiki\PageRendering;
use SMW\Query\Language\ClassDescription;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Description;
use SMW\Query\Language\Disjunction;
use SMW\Query\Language\NamespaceDescription;
use SMW\Query\Language\SomeProperty;
use SMW\Query\Language\ThingDescription;
use SMW\Query\Language\ValueDescription;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\Store;

/**
 * @covers \SMW\MediaWiki\PageRendering
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class PageRenderingTest extends TestCase {

	private const EXEMPT_PROPERTY_KEYS = [ '_MDAT', '_SOBJ' ];

	private const CONCEPT_DEFINITIONS = [
		'Items' => '[[Concept:Open items]] OR [[Concept:Closed items]]',
		'Open_items' => '[[Concept:Shared items]] [[Has status::Open]]',
		'Closed_items' => '[[Concept:Shared items]] [[Has status::Closed]]',
		'Shared_items' => '[[Has project::+]]',
	];

	public function testRenderingWithoutAQueryRanNoQueries(): void {
		$this->assertFalse( PageRendering::fromParserOutput( new ParserOutput() )->ranQueries() );
	}

	public function testRenderingWithAQueryThatNamesNoPropertyRanQueries(): void {
		$rendering = $this->renderingWith( new Query( new NamespaceDescription( NS_MAIN ) ) );

		$this->assertTrue( $rendering->ranQueries() );
	}

	public function testExemptPropertiesThatNoQueryNamesAreUnshown(): void {
		$rendering = $this->renderingWith( new Query( $this->condition( 'Has_status' ) ) );

		$this->assertSame( self::EXEMPT_PROPERTY_KEYS, $this->unshown( $rendering ) );
	}

	public function testExemptPropertyThatAConditionNamesIsShown(): void {
		$rendering = $this->renderingWith( new Query( $this->condition( '_MDAT' ) ) );

		$this->assertSame( [ '_SOBJ' ], $this->unshown( $rendering ) );
	}

	public function testExemptPropertyThatANestedConditionNamesIsShown(): void {
		$rendering = $this->renderingWith( new Query( new Conjunction( [
			new ClassDescription( new WikiPage( 'Items', NS_CATEGORY ) ),
			new Disjunction( [ $this->condition( 'Has_status' ), $this->condition( '_MDAT' ) ] ),
		] ) ) );

		$this->assertSame( [ '_SOBJ' ], $this->unshown( $rendering ) );
	}

	public function testExemptPropertyThatAChainedConditionNamesIsShown(): void {
		$rendering = $this->renderingWith( new Query(
			new SomeProperty( new Property( 'Has_project' ), $this->condition( '_MDAT' ) )
		) );

		$this->assertSame( [ '_SOBJ' ], $this->unshown( $rendering ) );
	}

	public function testExemptPropertyThatAConceptNamesIsShown(): void {
		$concept = new WikiPage( 'Recent items', SMW_NS_CONCEPT );
		$store = $this->createStub( Store::class );
		$store->method( 'getPropertyValues' )->willReturn( [ new Concept( '[[Modification date::+]]', '', 0, -1, -1 ) ] );

		$rendering = $this->renderingWith( new Query( new ConceptDescription( $concept ) ), $store );

		$this->assertSame( [ '_SOBJ' ], $this->unshown( $rendering ) );
	}

	public function testExemptCategoryMembershipThatACategoryConditionNamesIsShown(): void {
		$rendering = $this->renderingWith( new Query( new ClassDescription( new WikiPage( 'Open', NS_CATEGORY ) ) ) );

		$this->assertSame( [ '_MDAT' ], $rendering->unshownPropertyKeys( [ '_MDAT', '_INST' ] ) );
	}

	public function testConceptThatSeveralConceptsOfAQueryShareIsReadOnce(): void {
		$reads = [];
		$store = $this->createStub( Store::class );
		$store->method( 'getPropertyValues' )->willReturnCallback(
			static function ( WikiPage $concept ) use ( &$reads ): array {
				$reads[] = $concept->getDBkey();

				return [ new Concept( self::CONCEPT_DEFINITIONS[$concept->getDBkey()], '', 0, -1, -1 ) ];
			}
		);

		$this->renderingWith( new Query( new ConceptDescription( new WikiPage( 'Items', SMW_NS_CONCEPT ) ) ), $store );

		$this->assertSame( [ 'Items', 'Open_items', 'Shared_items', 'Closed_items' ], $reads );
	}

	public function testExemptPropertyThatAPrintoutNamesIsShown(): void {
		$description = $this->condition( 'Has_status' );
		$description->addPrintRequest( new PrintRequest(
			PrintRequest::PRINT_PROP,
			'',
			DataValueFactory::getInstance()->newPropertyValueByItem( new Property( '_MDAT' ) )
		) );

		$rendering = $this->renderingWith( new Query( $description ) );

		$this->assertSame( [ '_SOBJ' ], $this->unshown( $rendering ) );
	}

	public function testExemptPropertyThatAChainedPrintoutNamesBeforeItsLastPropertyIsShown(): void {
		$description = $this->condition( 'Has_status' );
		$description->addPrintRequest( PrintRequest::newFromText( 'Has project.Has status' ) );

		$rendering = $this->renderingWith( new Query( $description ) );

		$this->assertSame( [ '_MDAT' ], $rendering->unshownPropertyKeys( [ '_MDAT', 'Has_project' ] ) );
	}

	/**
	 * @dataProvider categoryPrintoutProvider
	 */
	public function testExemptCategoryMembershipThatACategoryPrintoutNamesIsShown( string $printout ): void {
		$description = $this->condition( 'Has_status' );
		$description->addPrintRequest( PrintRequest::newFromText( $printout ) );

		$rendering = $this->renderingWith( new Query( $description ) );

		$this->assertSame( [ '_MDAT' ], $rendering->unshownPropertyKeys( [ '_MDAT', '_INST' ] ) );
	}

	public static function categoryPrintoutProvider(): iterable {
		yield 'the categories of each result' => [ 'Category' ];
		yield 'whether each result is in a category' => [ 'Category:Open' ];
	}

	public function testExemptPropertyThatASortKeyNamesIsShown(): void {
		$query = new Query( $this->condition( 'Has_status' ) );
		$query->setSortKeys( [ '_MDAT' => 'DESC' ] );

		$rendering = $this->renderingWith( $query );

		$this->assertSame( [ '_SOBJ' ], $this->unshown( $rendering ) );
	}

	public function testExemptPropertiesOfAQueryThatSearchesTheTextOfPagesAreShown(): void {
		$rendering = $this->renderingWith( new Query(
			new ValueDescription( new WikiPage( '~*fox*', NS_MAIN ), null, SMW_CMP_LIKE )
		) );

		$this->assertSame( [], $this->unshown( $rendering ) );
	}

	public function testExemptPropertyListedByItsLabelIsShownWhereAQueryNamesIt(): void {
		$rendering = $this->renderingWith( new Query( $this->condition( 'Has_status' ) ) );

		$this->assertSame( [], $rendering->unshownPropertyKeys( [ 'Has status' ] ) );
	}

	private function renderingWith( Query $query, ?Store $store = null ): PageRendering {
		$parserOutput = new ParserOutput();
		PageRendering::addQuery( $parserOutput, $query, $store ?? $this->createStub( Store::class ) );

		return PageRendering::fromParserOutput( $parserOutput );
	}

	private function condition( string $propertyKey ): Description {
		return new SomeProperty( new Property( $propertyKey ), new ThingDescription() );
	}

	/**
	 * @return string[]
	 */
	private function unshown( PageRendering $rendering ): array {
		return $rendering->unshownPropertyKeys( self::EXEMPT_PROPERTY_KEYS );
	}

}
