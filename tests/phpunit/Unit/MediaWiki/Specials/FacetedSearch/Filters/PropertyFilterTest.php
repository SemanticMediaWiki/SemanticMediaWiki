<?php

namespace SMW\Tests\Unit\MediaWiki\Specials\FacetedSearch\Filters;

use MediaWiki\Html\TemplateParser;
use PHPUnit\Framework\TestCase;
use SMW\Localizer\MessageLocalizer;
use SMW\MediaWiki\Specials\FacetedSearch\Filters\PropertyFilter;
use SMW\MediaWiki\Specials\FacetedSearch\TreeBuilder;
use SMW\Utils\UrlArgs;

/**
 * @covers \SMW\MediaWiki\Specials\FacetedSearch\Filters\PropertyFilter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class PropertyFilterTest extends TestCase {

	private $templateParser;
	private $treeBuilder;
	private $urlArgs;
	private $messageLocalizer;

	protected function setUp(): void {
		parent::setUp();

		$this->messageLocalizer = $this->getMockBuilder( MessageLocalizer::class )
			->disableOriginalConstructor()
			->getMock();

		$this->templateParser = $this->getMockBuilder( TemplateParser::class )
			->disableOriginalConstructor()
			->getMock();

		$this->treeBuilder = $this->getMockBuilder( TreeBuilder::class )
			->disableOriginalConstructor()
			->getMock();

		$this->urlArgs = $this->getMockBuilder( UrlArgs::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			PropertyFilter::class,
			new PropertyFilter( $this->templateParser, $this->treeBuilder, [] )
		);
	}

	public function testCreate_NoFilter() {
		$this->templateParser->expects( $this->any() )
			->method( 'processTemplate' )
			->willReturn( '' );

		$params = [
			'min_item' => 1
		];

		$instance = new PropertyFilter(
			$this->templateParser,
			$this->treeBuilder,
			$params
		);

		$instance->setMessageLocalizer(
			$this->messageLocalizer
		);

		$filters = [];

		$this->assertIsString(

			$instance->create( $this->urlArgs, $filters )
		);
	}

	public function testCreate_OneFilter() {
		$this->templateParser->expects( $this->any() )
			->method( 'processTemplate' )
			->willReturn( '' );

		$params = [
			'min_item' => 1,
			'hierarchy_tree' => false
		];

		$instance = new PropertyFilter(
			$this->templateParser,
			$this->treeBuilder,
			$params
		);

		$instance->setMessageLocalizer(
			$this->messageLocalizer
		);

		$filters = [
			'Foo' => 42
		];

		$this->assertIsString(

			$instance->create( $this->urlArgs, $filters )
		);
	}

	public function testPropertyOfRemovedExtensionIsLeftOut(): void {
		$html = $this->createFilterList(
			[ 'First_property' => 1, '___REMOVED' => 2, 'Last_property' => 3 ],
			10
		);

		$this->assertSame(
			'First property 1 Last property 3',
			trim( preg_replace( '/(<[^>]*>|\s)+/', ' ', $html ) )
		);
	}

	public function testSearchFieldAppearsAboveMoreFiltersThanMinItem(): void {
		$this->assertStringContainsString(
			'filter-items-input',
			$this->createFilterList( [ 'First_property' => 1, '___REMOVED' => 2, 'Last_property' => 3 ], 1 )
		);
	}

	public function testPropertyOfRemovedExtensionDoesNotCountForTheSearchField(): void {
		$this->assertStringNotContainsString(
			'filter-items-input',
			$this->createFilterList( [ 'First_property' => 1, '___REMOVED' => 2 ], 1 )
		);
	}

	public function testSelectedPropertyWithoutResultsCountsForTheSearchField(): void {
		$this->assertStringContainsString(
			'filter-items-input',
			$this->createFilterList( [ 'First_property' => 1 ], 1, [ 'Selected property' => [ '' ] ] )
		);
	}

	private function createFilterList( array $propertyFilters, int $minItem, array $selectedProperties = [] ): string {
		$instance = new PropertyFilter(
			new TemplateParser( __DIR__ . '/../../../../../../../templates/FacetedSearch' ),
			$this->treeBuilder,
			[ 'min_item' => $minItem, 'hierarchy_tree' => false ]
		);

		$instance->setMessageLocalizer( $this->messageLocalizer );

		return $instance->create( new UrlArgs( [ 'pv' => $selectedProperties ] ), $propertyFilters );
	}

}
