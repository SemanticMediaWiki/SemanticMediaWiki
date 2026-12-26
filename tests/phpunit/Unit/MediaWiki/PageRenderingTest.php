<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\Concept;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataValueFactory;
use SMW\Enum;
use SMW\MediaWiki\PageRendering;
use SMW\ParserData;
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

	public function testExemptPropertiesOfAQueryThatNamesNoPropertyAreUnshown(): void {
		$rendering = $this->renderingWith( new Query( new NamespaceDescription( NS_MAIN ) ) );

		$this->assertSame( self::EXEMPT_PROPERTY_KEYS, $this->unshown( $rendering ) );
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

		$this->assertSame( [ '_MDAT' ], $this->unshownAmong( $rendering, [ '_MDAT', '_INST' ] ) );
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

		$this->assertSame( [ '_MDAT' ], $this->unshownAmong( $rendering, [ '_MDAT', 'Has_project' ] ) );
	}

	/**
	 * @dataProvider categoryPrintoutProvider
	 */
	public function testExemptCategoryMembershipThatACategoryPrintoutNamesIsShown( string $printout ): void {
		$description = $this->condition( 'Has_status' );
		$description->addPrintRequest( PrintRequest::newFromText( $printout ) );

		$rendering = $this->renderingWith( new Query( $description ) );

		$this->assertSame( [ '_MDAT' ], $this->unshownAmong( $rendering, [ '_MDAT', '_INST' ] ) );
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

		$this->assertSame( [], $this->unshownAmong( $rendering, [ 'Has status' ] ) );
	}

	public function testStoreUpdateOfARenderingWithoutQueriesLeavesItCached(): void {
		$parserData = $this->parserDataOf( NS_MAIN );

		PageRendering::fromParserOutput( new ParserOutput() )->purgeOnlyForShownChanges( $parserData, self::EXEMPT_PROPERTY_KEYS );

		$this->assertTrue( $parserData->getOption( Enum::OPT_SUSPEND_PURGE ) );
	}

	public function testStoreUpdateOfAPropertyPagePurgesItsRenderingForAnyChange(): void {
		$parserData = $this->parserDataOf( SMW_NS_PROPERTY );

		PageRendering::fromParserOutput( new ParserOutput() )->purgeOnlyForShownChanges( $parserData, self::EXEMPT_PROPERTY_KEYS );

		$this->assertSame( [], $parserData->getSemanticData()->getOption( Enum::OPT_UNSHOWN_PROPERTIES ) );
	}

	private function parserDataOf( int $namespace ): ParserData {
		return new ParserData( Title::makeTitle( $namespace, 'Rendered' ), new ParserOutput() );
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
	 * @return string[]|null the exempt properties whose changes leave the rendering cached
	 */
	private function unshown( PageRendering $rendering ): ?array {
		return $this->unshownAmong( $rendering, self::EXEMPT_PROPERTY_KEYS );
	}

	/**
	 * @param PageRendering $rendering
	 * @param string[] $exemptPropertyKeys
	 *
	 * @return string[]|null
	 */
	private function unshownAmong( PageRendering $rendering, array $exemptPropertyKeys ): ?array {
		$parserData = $this->parserDataOf( NS_MAIN );
		$rendering->purgeOnlyForShownChanges( $parserData, $exemptPropertyKeys );

		return $parserData->getSemanticData()->getOption( Enum::OPT_UNSHOWN_PROPERTIES );
	}

}
