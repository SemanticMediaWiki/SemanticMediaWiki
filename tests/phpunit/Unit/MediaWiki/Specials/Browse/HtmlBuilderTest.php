<?php

namespace SMW\Tests\Unit\MediaWiki\Specials\Browse;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\Specials\Browse\HtmlBuilder;
use SMW\MediaWiki\Specials\Browse\ValueFormatter;
use SMW\Store;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\MediaWiki\Specials\Browse\HtmlBuilder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class HtmlBuilderTest extends TestCase {

	private $testEnvironment;
	private $store;
	private ValueFormatter $valueFormatter;

	protected function setUp(): void {
		parent::setUp();

		// Disable a possible active hook execution
		$this->testEnvironment = new TestEnvironment( [
			'smwgEnabledQueryDependencyLinksStore' => false
		] );

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->store->expects( $this->any() )
			->method( 'getPropertySubjects' )
			->willReturn( [] );

		$this->valueFormatter = new ValueFormatter( $this->store );
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$instance = new HtmlBuilder(
			$this->store,
			WikiPage::newFromText( 'Foo' ),
			$this->valueFormatter
		);

		$this->assertInstanceOf(
			HtmlBuilder::class,
			$instance
		);
	}

	public function testOptions() {
		$subject = WikiPage::newFromText( 'Foo' );

		$instance = new HtmlBuilder(
			$this->store,
			$subject,
			$this->valueFormatter
		);

		$options = [
			'Foo' => 42
		];

		$instance->setOptions(
			$options
		);

		$instance->setOption(
			'Bar',
			1001
		);

		$this->assertEquals(
			42,
			$instance->getOption( 'Foo' )
		);

		$this->assertEquals(
			1001,
			$instance->getOption( 'Bar' )
		);
	}

	/**
	 * @dataProvider buildHTMLProvider
	 */
	public function testBuildHTML( $options ) {
		$subject = WikiPage::newFromText( 'Foo' );

		$this->store->expects( $this->any() )
			->method( 'getSemanticData' )
			->willReturn( new SemanticData( $subject ) );

		$this->store->expects( $this->any() )
			->method( 'getInProperties' )
			->willReturn( [] );

		$instance = new HtmlBuilder(
			$this->store,
			$subject,
			$this->valueFormatter
		);

		$instance->setOptions(
			$options
		);

		$this->assertIsString(
			$instance->buildHTML()
		);
	}

	public function buildHTMLProvider(): array {
		return [
			'noOptions' => [
				[
				]
			],
			'basicOptionsShowAll' => [
				[
					'offset' => 0,
					'showAll' => true,
					'showInverse' => false,
					'dir' => 'both',
					'printable' => ''
				]
			],
			'offsetAndPrintableYes' => [
				[
					'offset' => 10,
					'showAll' => false,
					'showInverse' => true,
					'dir' => 'incoming',
					'printable' => 'yes'
				]
			],
			'showInverseEnabled' => [
				[
					'offset' => 5,
					'showAll' => false,
					'showInverse' => true,
					'dir' => 'outgoing',
					'printable' => 'no'
				]
			],
			'differentDirection' => [
				[
					'offset' => 15,
					'showAll' => false,
					'showInverse' => false,
					'dir' => 'incoming',
					'printable' => ''
				]
			],
			'printableEmptyString' => [
				[
					'offset' => 20,
					'showAll' => true,
					'showInverse' => false,
					'dir' => 'both',
					'printable' => ''
				]
			],
			'maximumOffset' => [
				[
					'offset' => 100,
					'showAll' => false,
					'showInverse' => false,
					'dir' => 'both',
					'printable' => 'no'
				]
			],
			'allFeaturesEnabled' => [
				[
					'offset' => 0,
					'showAll' => true,
					'showInverse' => true,
					'dir' => 'both',
					'printable' => 'yes'
				]
			]
		];
	}

	/**
	 * @dataProvider invalidNumberProvider
	 */
	public function testInvalidNumbersInOptionsAreIgnored( array $options ): void {
		$this->assertStringContainsString(
			'Foo',
			$this->newInstanceWithIncomingProperties( 5, $options )->buildHTML()
		);
	}

	public static function invalidNumberProvider(): iterable {
		yield 'offset is text' => [ [ 'dir' => 'both', 'offset' => 'abc' ] ];
		yield 'offset is too large' => [ [ 'dir' => 'both', 'offset' => '99999999999999999999' ] ];
		yield 'limit of outgoing values is text' => [ [ 'valuelistlimit.out' => 'abc' ] ];
		yield 'limit of incoming values is text' => [ [ 'showAll' => true, 'valuelistlimit.in' => 'abc' ] ];
	}

	public function testFirstPageLinksToTheNextPage(): void {
		$html = $this->newInstanceWithIncomingProperties( 21, [ 'dir' => 'both' ] )->buildHTML();

		$this->assertMatchesRegularExpression( '/<a [^>]*offset=20&[^>]*class="smw_result_next"/', $html );
		$this->assertStringNotContainsString( 'class="smw_result_prev"', $html );
	}

	public function testLastPageLinksToThePreviousPage(): void {
		$html = $this->newInstanceWithIncomingProperties( 5, [ 'dir' => 'both', 'offset' => '40' ] )->buildHTML();

		$this->assertMatchesRegularExpression( '/<a [^>]*offset=20&[^>]*class="smw_result_prev"/', $html );
		$this->assertStringNotContainsString( 'class="smw_result_next"', $html );
	}

	public function testOnlyPageHasNoPageLinks(): void {
		$html = $this->newInstanceWithIncomingProperties( 5, [ 'dir' => 'both' ] )->buildHTML();

		$this->assertStringNotContainsString( 'smw_result_', $html );
	}

	public function testPropertiesAreShownWithoutTheShowInverseOption(): void {
		$subject = WikiPage::newFromText( 'Foo' );
		$semanticData = new SemanticData( $subject );
		$semanticData->addPropertyObjectValue( new Property( 'Has_page' ), WikiPage::newFromText( 'Bar' ) );
		$this->store->method( 'getSemanticData' )->willReturn( $semanticData );

		$instance = new HtmlBuilder( $this->store, $subject, $this->valueFormatter );

		$this->assertStringContainsString( 'Bar', $instance->buildHTML() );
	}

	private function newInstanceWithIncomingProperties( int $count, array $options ): HtmlBuilder {
		$subject = WikiPage::newFromText( 'Foo' );

		$this->store->method( 'getSemanticData' )->willReturn( new SemanticData( $subject ) );
		$this->store->method( 'getInProperties' )->willReturn(
			array_fill( 0, $count, new Property( 'Has_page' ) )
		);

		$instance = new HtmlBuilder( $this->store, $subject, $this->valueFormatter );
		$instance->setOptions( $options );

		return $instance;
	}

	public function testLegacy() {
		$subject = WikiPage::newFromText( 'Foo' );

		$this->store->expects( $this->any() )
			->method( 'getSemanticData' )
			->willReturn( new SemanticData( $subject ) );

		$instance = new HtmlBuilder(
			$this->store,
			$subject,
			$this->valueFormatter
		);

		$this->assertIsString(

			$instance->legacy()
		);
	}

	public function testGetPlaceholderData() {
		$subject = WikiPage::newFromText( 'Foo' );

		$this->store->expects( $this->any() )
			->method( 'getSemanticData' )
			->willReturn( new SemanticData( $subject ) );

		$instance = new HtmlBuilder(
			$this->store,
			$subject,
			$this->valueFormatter
		);

		$options = [
			'lang' => 'fr',
			'showAll' => true,
			'printable' => 'no',
			'including' => false
		];

		$instance->setOptions( $options );

		$placeholderData = $instance->getPlaceholderData();

		// Assert that the result is an array
		$this->assertIsArray( $placeholderData );

		// Assert specific keys exist in the result
		$this->assertArrayHasKey( 'subject', $placeholderData );
		$this->assertArrayHasKey( 'options', $placeholderData );
		$this->assertArrayHasKey( 'html-noscript', $placeholderData );
		$this->assertArrayHasKey( 'data-factbox', $placeholderData );

		// Assert that 'subject' is correctly encoded
		$expectedSubject = [
			'dbkey' => $subject->getDBKey(),
			'ns' => $subject->getNamespace(),
			'iw' => $subject->getInterwiki(),
			'subobject' => $subject->getSubobjectName(),
		];
		$this->assertEquals(
			json_encode( $expectedSubject, JSON_UNESCAPED_UNICODE ),
			$placeholderData['subject']
		);

		// Assert that 'options' are correctly encoded
		$this->assertEquals(
			json_encode( $options ),
			$placeholderData['options']
		);

		// Assert that 'html-noscript' contains the noscript link
		// Since Html::errorBox output can be different depending on the MW version and language
		$this->assertStringContainsString(
			'<a rel="nofollow" class="external text" href="https://www.semantic-mediawiki.org/wiki/Help:Noscript">',
			$placeholderData['html-noscript']
		);

		// Assert that 'data-factbox' contains expected structure
		$this->assertArrayHasKey( 'is-loading', $placeholderData['data-factbox'] );
		$this->assertTrue( $placeholderData['data-factbox']['is-loading'] );

		// Check if 'data-form' is present when 'printable' is not 'yes' and 'including' is false
		$this->assertArrayHasKey( 'data-form', $placeholderData );
		// Define the expected keys from getQueryFormData
		$expectedDataFormKeys = [
			'button-value',
			'form-action',
			'form-title',
			'input-placeholder',
			'input-value'
		];
		// Check if all expected keys are present in the data-form array
		foreach ( $expectedDataFormKeys as $key ) {
			$this->assertArrayHasKey( $key, $placeholderData['data-form'] );
		}
	}

}
