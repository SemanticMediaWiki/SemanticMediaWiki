<?php

namespace SMW\Tests\Unit\Property\Annotators;

use MediaWiki\Parser\ParserOutput;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\PageCreator;
use SMW\ParserData;
use SMW\Property\Annotators\CategoryPropertyAnnotator;
use SMW\Property\Annotators\NullPropertyAnnotator;
use SMW\Store;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\Mock\MockTitle;
use WikiPage as MediaWikiPage;

/**
 * @covers \SMW\Property\Annotators\CategoryPropertyAnnotator
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class CategoryPropertyAnnotatorTest extends TestCase {

	private $semanticDataFactory;
	private $semanticDataValidator;
	private $testEnvironment;
	private $store;
	private $pageCreator;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->semanticDataFactory = $this->testEnvironment->getUtilityFactory()->newSemanticDataFactory();
		$this->semanticDataValidator = $this->testEnvironment->getUtilityFactory()->newValidatorFactory()->newSemanticDataValidator();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		$instance = new CategoryPropertyAnnotator(
			new NullPropertyAnnotator( $semanticData ),
			[],
			$this->store,
			$this->pageCreator
		);

		$this->assertInstanceOf(
			CategoryPropertyAnnotator::class,
			$instance
		);
	}

	/**
	 * @dataProvider categoriesDataProvider
	 */
	public function testAddCategoriesAnnotation( array $parameters, array $expected ) {
		$semanticData = $this->semanticDataFactory
			->setSubject( new WikiPage( __METHOD__, $parameters['namespace'], '' ) )
			->newEmptySemanticData();

		$instance = new CategoryPropertyAnnotator(
			new NullPropertyAnnotator( $semanticData ),
			$parameters['categories'],
			$this->store,
			$this->pageCreator
		);

		$instance->showHiddenCategories(
			$parameters['settings']['showHiddenCategories']
		);

		$instance->useCategoryInstance(
			$parameters['settings']['categoriesAsInstances']
		);

		$instance->useCategoryHierarchy(
			$parameters['settings']['categoryHierarchy']
		);

		$instance->useCategoryRedirect(
			false
		);

		$instance->addAnnotation();

		$this->semanticDataValidator->assertThatPropertiesAreSet(
			$expected,
			$instance->getSemanticData()
		);
	}

	/**
	 * @dataProvider categoriesDataProvider
	 */
	public function testAddCategoriesWithParserDataUpdate( array $parameters, array $expected ) {
		$semanticData = $this->semanticDataFactory
			->setSubject( new WikiPage( __METHOD__, $parameters['namespace'], '' ) )
			->newEmptySemanticData();

		$title        = $semanticData->getSubject()->getTitle();
		$parserOutput = new ParserOutput();
		$parserData   = new ParserData( $title, $parserOutput );

		$instance = new CategoryPropertyAnnotator(
			new NullPropertyAnnotator( $parserData->getSemanticData() ),
			$parameters['categories'],
			$this->store,
			$this->pageCreator
		);

		$instance->showHiddenCategories(
			$parameters['settings']['showHiddenCategories']
		);

		$instance->useCategoryInstance(
			$parameters['settings']['categoriesAsInstances']
		);

		$instance->useCategoryHierarchy(
			$parameters['settings']['categoryHierarchy']
		);

		$instance->useCategoryRedirect(
			false
		);

		$instance->addAnnotation();
		$parserData->copyToParserOutput();

		$parserDataAfterAnnotation = new ParserData( $title, $parserOutput );

		$this->semanticDataValidator->assertThatPropertiesAreSet(
			$expected,
			$parserDataAfterAnnotation->getSemanticData()
		);
	}

	/**
	 * @dataProvider hiddenCategoriesDataProvider
	 */
	public function testAddCategoriesWithHiddenCategories( array $parameters, array $expected ) {
		$expectedPageLookup = $parameters['settings']['showHiddenCategories'] ? $this->never() : $this->atLeastOnce();

		$wikiPage = $this->getMockBuilder( MediaWikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$wikiPage->expects( $expectedPageLookup )
			->method( 'getHiddenCategories' )
			->willReturn( $parameters['hidCategories'] );

		$pageCreator = $this->getMockBuilder( PageCreator::class )
			->disableOriginalConstructor()
			->getMock();

		$pageCreator->expects( $expectedPageLookup )
			->method( 'createPage' )
			->willReturn( $wikiPage );

		$semanticData = $this->semanticDataFactory
			->setSubject( new WikiPage( __METHOD__, $parameters['namespace'], '' ) )
			->newEmptySemanticData();

		$instance = new CategoryPropertyAnnotator(
			new NullPropertyAnnotator( $semanticData ),
			$parameters['categories'],
			$this->store,
			$pageCreator
		);

		$instance->showHiddenCategories(
			$parameters['settings']['showHiddenCategories']
		);

		$instance->useCategoryInstance(
			$parameters['settings']['categoriesAsInstances']
		);

		$instance->useCategoryHierarchy(
			$parameters['settings']['categoryHierarchy']
		);

		$instance->useCategoryRedirect(
			false
		);

		$instance->addAnnotation();

		$this->semanticDataValidator->assertThatPropertiesAreSet(
			$expected,
			$semanticData
		);
	}

	public function testAddCategoryOnInvalidRedirect() {
		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getRedirectTarget' ] )
			->getMockForAbstractClass();

		$store->expects( $this->atLeastOnce() )
			->method( 'getRedirectTarget' )
			->willReturn( new WikiPage( 'Foo', NS_MAIN ) );

		$semanticData = $this->semanticDataFactory
			->setSubject( new WikiPage( __METHOD__, NS_MAIN ) )
			->newEmptySemanticData();

		$instance = new CategoryPropertyAnnotator(
			new NullPropertyAnnotator( $semanticData ),
			[ 'Bar' ],
			$store,
			$this->pageCreator
		);

		$instance->useCategoryRedirect(
			true
		);

		$instance->addAnnotation();

		$expected = [
			'propertyCount'  => 1,
			'propertyKeys'   => '_ERRC'
		];

		$this->semanticDataValidator->assertThatPropertiesAreSet(
			$expected,
			$instance->getSemanticData()
		);
	}

	public function categoriesDataProvider() {
		$provider = [];

		// Standard category
		$provider[] = [
			[
				'namespace'  => NS_MAIN,
				'categories' => [ 'Foo', 'Bar' ],
				'settings'   => [
					'categoryHierarchy'  => false,
					'categoriesAsInstances' => true,
					'showHiddenCategories'  => true
				]
			],
			[
				'propertyCount'  => 1,
				'propertyKeys'   => '_INST',
				'propertyValues' => [ 'Category:Foo', 'Category:Bar' ],
			]
		];

		// Category hierarchy or Sub-category
		$provider[] = [
			[
				'namespace'  => NS_CATEGORY,
				'categories' => [ 'Foo', 'Bar' ],
				'settings'   => [
					'categoryHierarchy'  => true,
					'categoriesAsInstances' => false,
					'showHiddenCategories'  => true
				]
			],
			[
				'propertyCount'  => 1,
				'propertyKeys'   => '_SUBC',
				'propertyValues' => [ 'Category:Foo', 'Category:Bar' ],
			]
		];

		return $provider;
	}

	/**
	 * @return array
	 */
	public function hiddenCategoriesDataProvider() {
		$provider = [];

		$hidCategory = MockTitle::buildMock( __METHOD__ );

		$hidCategory->expects( $this->any() )
			->method( 'getNamespace' )
			->willReturn( NS_CATEGORY );

		$hidCategory->expects( $this->any() )
			->method( 'getText' )
			->willReturn( 'Bar' );

		// #0 Standard category, show hidden category
		$provider[] = [
			[
				'namespace'     => NS_MAIN,
				'categories'    => [ 'Foo', 'Bar' ],
				'hidCategories' => [ $hidCategory ],
				'settings'   => [
					'categoryHierarchy'  => false,
					'categoriesAsInstances' => true,
					'showHiddenCategories'  => true
				]
			],
			[
				'propertyCount'  => 1,
				'propertyKeys'   => '_INST',
				'propertyValues' => [ 'Category:Foo', 'Category:Bar' ],
			]
		];

		// #1 Standard category, omit hidden category
		$provider[] = [
			[
				'namespace'     => NS_MAIN,
				'categories'    => [ 'Foo', 'Bar' ],
				'hidCategories' => [ $hidCategory ],
				'settings'   => [
					'categoryHierarchy'  => false,
					'categoriesAsInstances' => true,
					'showHiddenCategories'  => false
				]
			],
			[
				'propertyCount'  => 1,
				'propertyKeys'   => '_INST',
				'propertyValues' => [ 'Category:Foo' ],
			]
		];

		// #2 Category hierarchy or Sub-category, show hidden category
		$provider[] = [
			[
				'namespace'     => NS_CATEGORY,
				'categories'    => [ 'Foo', 'Bar' ],
				'hidCategories' => [ $hidCategory ],
				'settings'   => [
					'categoryHierarchy'  => true,
					'categoriesAsInstances' => false,
					'showHiddenCategories'  => true
				]
			],
			[
				'propertyCount'  => 1,
				'propertyKeys'   => '_SUBC',
				'propertyValues' => [ 'Category:Foo', 'Category:Bar' ],
			]
		];

		// #3 Category hierarchy or Sub-category, omit hidden category
		$provider[] = [
			[
				'namespace'     => NS_CATEGORY,
				'categories'    => [ 'Foo', 'Bar' ],
				'hidCategories' => [ $hidCategory ],
				'settings'   => [
					'categoryHierarchy'  => true,
					'categoriesAsInstances' => false,
					'showHiddenCategories'  => false
				]
			],
			[
				'propertyCount'  => 1,
				'propertyKeys'   => '_SUBC',
				'propertyValues' => [ 'Category:Foo' ],
			]
		];

		return $provider;
	}

}
