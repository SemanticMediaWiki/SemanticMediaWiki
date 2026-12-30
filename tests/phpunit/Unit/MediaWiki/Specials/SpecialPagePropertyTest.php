<?php

namespace SMW\Tests\Unit\MediaWiki\Specials;

use MediaWiki\MediaWikiServices;
use MediaWiki\Request\FauxRequest;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Specials\SpecialPageProperty;
use SMW\Property\SpecificationLookup;
use SMW\SQLStore\SQLStore;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\MediaWiki\Specials\SpecialPageProperty
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class SpecialPagePropertyTest extends TestCase {

	private $testEnvironment;
	private $store;
	private $stringValidator;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->store = $this->getMockBuilder( SQLStore::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getPropertyValues', 'service' ] )
			->getMock();

		$this->store->expects( $this->any() )
			->method( 'getPropertyValues' )
			->willReturn( [] );

		$this->stringValidator = $this->testEnvironment->newValidatorFactory()->newStringValidator();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			SpecialPageProperty::class,
			new SpecialPageProperty( $this->store )
		);
	}

	/**
	 * @dataProvider queryParameterProvider
	 */
	public function testQueryParameter( $query, $expected ) {
		$instance = new SpecialPageProperty( $this->store );

		$instance->getContext()->setTitle(
			MediaWikiServices::getInstance()->getTitleFactory()->newFromText( 'PageProperty' )
		);

		$instance->execute( $query );

		$this->stringValidator->assertThatStringContains(
			$expected,
			$instance->getOutput()->getHtml()
		);
	}

	public function testRequestParameter() {
		$request = [
			'type' => 'Has subobject',
			'from' => 'Bar'
		];

		$expected = [
			'value="Has subobject"', 'value="Bar"'
		];

		$instance = new SpecialPageProperty( $this->store );

		$instance->getContext()->setTitle(
			MediaWikiServices::getInstance()->getTitleFactory()->newFromText( 'PageProperty' )
		);

		$instance->getContext()->setRequest(
			new FauxRequest( $request, true )
		);

		$instance->execute( null );

		$this->stringValidator->assertThatStringContains(
			$expected,
			$instance->getOutput()->getHtml()
		);
	}

	public function testPropertyWithAPreferredLabelIsLookedUpByItsName() {
		$specificationLookup = $this->createMock( SpecificationLookup::class );
		$specificationLookup->method( 'getPreferredPropertyLabelByLanguageCode' )->willReturn( 'No. of pages' );
		$this->testEnvironment->registerObject( 'PropertySpecificationLookup', $specificationLookup );

		$instance = new SpecialPageProperty( $this->store );

		$instance->getContext()->setTitle(
			MediaWikiServices::getInstance()->getTitleFactory()->newFromText( 'PageProperty' )
		);

		$instance->getContext()->setRequest(
			new FauxRequest( [ 'type' => 'Number of pages', 'from' => 'Bar' ], true )
		);

		$instance->execute( null );

		$this->assertStringContainsString(
			'value="Number of pages"',
			$instance->getOutput()->getHTML()
		);
	}

	public function queryParameterProvider() {
		# 0
		$provider[] = [
			'Has page::Has prop',
			[ 'type=Has+prop', 'from=Has+page' ]
		];

		return $provider;
	}

}
