<?php

namespace SMW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SMW\Property\SpecificationLookup;
use SMW\PropertyLabelFinder;
use SMW\Store;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\PropertyLabelFinder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class PropertyLabelFinderTest extends TestCase {

	private $store;
	private $testEnvironment;
	private $propertySpecificationLookup;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->propertySpecificationLookup = $this->getMockBuilder( SpecificationLookup::class )
			->disableOriginalConstructor()
			->getMock();

		$this->testEnvironment->registerObject( 'PropertySpecificationLookup', $this->propertySpecificationLookup );
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$languageIndependentPropertyLabels = [];
		$canonicalPropertyLabels = [];

		$this->assertInstanceOf(
			PropertyLabelFinder::class,
			new PropertyLabelFinder( $this->store, $languageIndependentPropertyLabels, $canonicalPropertyLabels )
		);
	}

	public function testPreLoadedPropertyLabel() {
		$languageIndependentPropertyLabels = [ '_Foo' => 'Bar' ];
		$canonicalPropertyLabels = [];

		$instance = new PropertyLabelFinder(
			$this->store,
			$languageIndependentPropertyLabels,
			$canonicalPropertyLabels
		);

		$this->assertEquals(
			'Bar',
			$instance->findPropertyLabelById( '_Foo' )
		);

		$this->assertEquals(
			'_Foo',
			$instance->searchPropertyIdByLabel( 'Bar' )
		);
	}

	public function testRegisterPropertyLabel() {
		$languageIndependentPropertyLabels = [];
		$canonicalPropertyLabels = [];

		$instance = new PropertyLabelFinder(
			$this->store,
			$languageIndependentPropertyLabels,
			$canonicalPropertyLabels
		);

		$instance->registerPropertyLabel(
			'_Foo',
			'Bar'
		);

		$this->assertEquals(
			[ '_Foo' => 'Bar' ],
			$instance->getKownPredefinedPropertyLabels()
		);

		$this->assertEquals(
			'Bar',
			$instance->findPropertyLabelById( '_Foo' )
		);

		$this->assertEquals(
			'_Foo',
			$instance->searchPropertyIdByLabel( 'Bar' )
		);

		$this->assertEquals(
			'Bar',
			$instance->findCanonicalPropertyLabelById( '_Foo' )
		);
	}

	public function testPreventKnownPropertyLabelToBeRegisteredAsCanonicalWithDifferentId() {
		$languageIndependentPropertyLabels = [];

		$canonicalPropertyLabels = [
			'Foo' => '_foo'
		];

		$instance = new PropertyLabelFinder(
			$this->store,
			$languageIndependentPropertyLabels,
			$canonicalPropertyLabels
		);

		$instance->registerPropertyLabel(
			'_bar',
			'Foo',
			true
		);

		$this->assertEquals(
			'Foo',
			$instance->findCanonicalPropertyLabelById( '_foo' )
		);
	}

	public function testSearchPropertyIdForNonRegisteredLabel() {
		$languageIndependentPropertyLabels = [];
		$canonicalPropertyLabels = [];

		$instance = new PropertyLabelFinder(
			$this->store,
			$languageIndependentPropertyLabels,
			$canonicalPropertyLabels
		);

		$this->assertFalse(
			$instance->searchPropertyIdByLabel( 'Bar' )
		);

		$this->assertSame(
			'',
			$instance->findPropertyLabelById( '_Foo' )
		);
	}

	public function testFindPropertyLabelByLanguageCode() {
		$languageIndependentPropertyLabels = [];
		$canonicalPropertyLabels = [];

		$instance = new PropertyLabelFinder(
			$this->store,
			$languageIndependentPropertyLabels,
			$canonicalPropertyLabels
		);

		$this->assertEquals(
			'Booléen',
			$instance->findPropertyLabelFromIdByLanguageCode( '_boo', 'fr' )
		);

		$this->assertEquals(
			'Boolean',
			$instance->findPropertyLabelFromIdByLanguageCode( '_boo', 'en' )
		);
	}

	public function testFindPropertyListFromLabelByLanguageCode() {
		$instance = new PropertyLabelFinder(
			$this->store
		);

		$this->assertEquals(
			[],
			$instance->findPropertyListFromLabelByLanguageCode( '~*unknownProp*', 'ja' )
		);
	}

	public function testFindPreferredPropertyLabelByLanguageCode() {
		$this->propertySpecificationLookup->expects( $this->once() )
			->method( 'getPreferredPropertyLabelByLanguageCode' )
			->with( 'Foo' )
			->willReturn( 'ABC' );

		$instance = new PropertyLabelFinder(
			$this->store
		);

		$this->assertEquals(
			'ABC',
			$instance->findPreferredPropertyLabelByLanguageCode( 'Foo', 'fr' )
		);
	}

}
