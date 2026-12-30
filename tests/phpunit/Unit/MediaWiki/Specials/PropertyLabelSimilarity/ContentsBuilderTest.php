<?php

namespace SMW\Tests\Unit\MediaWiki\Specials\PropertyLabelSimilarity;

use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\Renderer\HtmlFormRenderer;
use SMW\MediaWiki\Specials\PropertyLabelSimilarity\ContentsBuilder;
use SMW\Property\SpecificationLookup;
use SMW\RequestOptions;
use SMW\SQLStore\Lookup\PropertyLabelSimilarityLookup;
use SMW\SQLStore\SQLStore;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Unit\MediaWiki\Connection\MockSelectQueryBuilderTrait;

/**
 * @covers \SMW\MediaWiki\Specials\PropertyLabelSimilarity\ContentsBuilder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class ContentsBuilderTest extends TestCase {

	use MockSelectQueryBuilderTrait;

	private $testEnvironment;
	private $propertyLabelSimilarityLookup;
	private $htmlFormRenderer;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->propertyLabelSimilarityLookup = $this->getMockBuilder( PropertyLabelSimilarityLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->htmlFormRenderer = $this->getMockBuilder( HtmlFormRenderer::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ContentsBuilder::class,
			new ContentsBuilder( $this->propertyLabelSimilarityLookup, $this->htmlFormRenderer )
		);
	}

	public function testGetHtml() {
		$requestOptions = $this->getMockBuilder( RequestOptions::class )
			->disableOriginalConstructor()
			->getMock();

		$requestOptions->expects( $this->atLeastOnce() )
			->method( 'getExtraConditions' )
			->willReturn( [ 'type' => 'Foo', 'threshold' => 50 ] );

		$this->makeFormRendererFluent();

		$this->htmlFormRenderer->expects( $this->atLeastOnce() )
			->method( 'getForm' );

		$instance = new ContentsBuilder(
			$this->propertyLabelSimilarityLookup,
			$this->htmlFormRenderer
		);

		$this->assertIsString(

			$instance->getHtml( $requestOptions )
		);
	}

	/**
	 * @dataProvider limitProvider
	 */
	public function testPagingMovesByTheNumberOfComparedProperties( int $requestedLimit, int $pagingLimit ): void {
		$requestOptions = new RequestOptions();
		$requestOptions->setLimit( $requestedLimit );

		$this->htmlFormRenderer->expects( $this->once() )
			->method( 'addPaging' )
			->with( $pagingLimit )
			->willReturnSelf();
		$this->makeFormRendererFluent();

		$instance = new ContentsBuilder(
			new PropertyLabelSimilarityLookup( $this->newStoreWithoutProperties(), $this->createMock( SpecificationLookup::class ) ),
			$this->htmlFormRenderer
		);

		$instance->getHtml( $requestOptions );
	}

	public static function limitProvider(): iterable {
		yield 'below the maximum' => [ 20, 20 ];
		yield 'above the maximum' => [ 250, 100 ];
		yield 'no limit' => [ 0, 100 ];
	}

	private function newStoreWithoutProperties(): SQLStore {
		$connection = $this->createMock( Database::class );
		$connection->method( 'newSelectQueryBuilder' )->willReturn( $this->createMockSelectQueryBuilder() );

		$store = $this->createMock( SQLStore::class );
		$store->method( 'getConnection' )->willReturn( $connection );

		return $store;
	}

	private function makeFormRendererFluent(): void {
		$methods = [
			'setName',
			'setMethod',
			'addHiddenField',
			'addHeader',
			'addParagraph',
			'addSubmitButton',
			'withFieldset',
			'addInputField',
			'addNonBreakingSpace',
			'addCheckbox',
			'addQueryParameter',
			'addPaging'
		];

		foreach ( $methods as $method ) {
			$this->htmlFormRenderer->expects( $this->any() )
				->method( $method )
				->willReturnSelf();
		}
	}

}
