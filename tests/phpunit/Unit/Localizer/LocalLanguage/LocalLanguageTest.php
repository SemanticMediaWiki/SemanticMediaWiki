<?php

namespace SMW\Tests\Unit\Localizer\LocalLanguage;

use LocalisationCache;
use PHPUnit\Framework\TestCase;
use SMW\Localizer\LocalLanguage\LanguageContents;
use SMW\Localizer\LocalLanguage\LocalLanguage;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \SMW\Localizer\LocalLanguage\LocalLanguage
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class LocalLanguageTest extends TestCase {

	private $languageContents;

	/**
	 * The messages MediaWiki ships, by language code and message key
	 */
	private array $shippedMessages = [];

	private array $fallbackLanguages = [];

	public function setUp(): void {
		parent::setUp();

		$this->languageContents = $this->getMockBuilder( LanguageContents::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function tearDown(): void {
		LocalLanguage::clear();
		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			LocalLanguage::class,
			new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() )
		);

		$this->assertInstanceOf(
			LocalLanguage::class,
			LocalLanguage::getInstance()
		);

		LocalLanguage::clear();
	}

	public function testGetDatatypeLabels() {
		$contents = [
			"Foo" => "Bar"
		];

		$this->languageContents->expects( $this->atLeastOnce() )
			->method( 'get' )
			->with(
				'datatype.labels',
				$this->anything() )
			->willReturn( $contents );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertEquals(
			[ "Foo" => 'Bar' ],
			$instance->getDatatypeLabels()
		);
	}

	public function testFindDatatypeByLabel() {
		$contents = [
			"Bar" => "_foo"
		];

		$this->languageContents->expects( $this->atLeastOnce() )
			->method( 'get' )
			->willReturn( $contents );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertEquals(
			'_foo',
			$instance->findDatatypeByLabel( 'Bar' )
		);
	}

	public function testGetPropertyIdByLabel() {
		$this->languageContents->expects( $this->exactly( 3 ) )
			->method( 'get' )
			->withConsecutive(
				[ $this->equalTo( 'property.labels' ), $this->anything() ],
				[ $this->equalTo( 'datatype.labels' ), $this->anything() ],
				[ $this->equalTo( 'property.aliases' ), $this->anything() ]
			)
			->willReturnOnConsecutiveCalls(
				[ "_FOO" => "Foo" ],
				[],
				[]
			);

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertEquals(
			'_FOO',
			$instance->getPropertyIdByLabel( 'Foo' )
		);
	}

	public function testGetPropertyIdByLabel_NoMatch() {
		// inverse testing - Mocking the data to ensure that the label does not match any property ID.
		$this->languageContents->expects( $this->exactly( 3 ) )
			->method( 'get' )
			->withConsecutive(
				[ $this->equalTo( 'property.labels' ), $this->anything() ],
				[ $this->equalTo( 'datatype.labels' ), $this->anything() ],
				[ $this->equalTo( 'property.aliases' ), $this->anything() ]
			)
			->willReturnOnConsecutiveCalls(
				[ '_FOO' => 'Bar' ],
				[],
				[]
		);

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		// Check that the label 'Foo' does not match any property ID
		$this->assertNull( $instance->getPropertyIdByLabel( 'Foo' ) );
	}

	public function testGetPropertyIdByLabel_AllSourcesEmpty() {
		// inverse testing - Mocking the data to simulate empty arrays from all sources
		$this->languageContents->expects( $this->exactly( 3 ) )
			->method( 'get' )
			->withConsecutive(
				[ $this->equalTo( 'property.labels' ), $this->anything() ],
				[ $this->equalTo( 'datatype.labels' ), $this->anything() ],
				[ $this->equalTo( 'property.aliases' ), $this->anything() ]
			)
			->willReturnOnConsecutiveCalls(
				[],
				[],
				[]
		);

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		// Check that when all data sources are empty, no property ID is found
		$this->assertNull( $instance->getPropertyIdByLabel( 'Foo' ) );
	}

	public function testGetPropertyLabelList() {
		$propertyLabels = [
			'_Foo'  => 'Bar',
			'_Foo2' => 'Baar',
			'_Foo3' => 'Abc'
		];

		$this->languageContents->expects( $this->any() )
			->method( 'get' )
			->willReturnOnConsecutiveCalls( $propertyLabels, [], [] );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$instance->fetch( 'foo' );

		$this->assertEquals(
			[ 'label' => [
				'Bar' => '_Foo',
				'Baar' => '_Foo2',
				'Abc' => '_Foo3'
			] ],
			$instance->getPropertyLabelList()
		);
	}

	/**
	 * @dataProvider canonicalPropertyAliasesProvider
	 */
	public function testGetCanonicalPropertyAliases( $languageCode, $canonicalMatch, $aliasMatch, $expected ) {
		$lang = LocalLanguage::getInstance()->fetch(
			$languageCode
		);

		$canonicalPropertyAliases = $lang->getCanonicalPropertyAliases();

		$this->assertEquals(
			$expected,
			$canonicalPropertyAliases[$canonicalMatch]
		);
	}

	/**
	 * @dataProvider canonicalPropertyAliasesProvider
	 */
	public function testGetPropertyAliases( $languageCode, $canonicalMatch, $aliasMatch, $expected ) {
		$lang = LocalLanguage::getInstance()->fetch(
			$languageCode
		);

		$propertyAliases = $lang->getPropertyAliases();

		$this->assertEquals(
			$expected,
			$propertyAliases[$aliasMatch]
		);
	}

	/**
	 * @dataProvider canonicalPropertyLabelsProvider
	 */
	public function testGetCanonicalPropertyLabels( $languageCode, $aliasMatch, $expected ) {
		$lang = LocalLanguage::getInstance()->fetch(
			$languageCode
		);

		$propertyLabels = $lang->getCanonicalPropertyLabels();

		$this->assertEquals(
			$expected,
			$propertyLabels[$aliasMatch]
		);
	}

	public function canonicalPropertyAliasesProvider() {
		$provider[] = [
			'fr',
			'Query size',
			'Taille de la requête',
			'_ASKSI'
		];

		return $provider;
	}

	public function canonicalPropertyLabelsProvider() {
		$provider[] = [
			'fr',
			'Boolean',
			'_boo'
		];

		$provider[] = [
			'en',
			'Float',
			'_num'
		];

		return $provider;
	}

	public function testGetDateFormats() {
		$contents = [
			[ 'SMW_Y' ],
			[ 'SMW_MY', 'SMW_YM' ]
		];

		$this->languageContents->expects( $this->atLeastOnce() )
			->method( 'get' )
			->with(
				'date.format',
				$this->anything() )
			->willReturn( $contents );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertEquals(
			[ [ 9 ], [ 97, 76 ] ],
			$instance->getDateFormats()
		);
	}

	public function testFindMonthNumberByLabelWithCaseInsensitiveSearch() {
		$contents = [
			[ 'January', 'Jan' ],
			[ 'February', 'Feb' ],
			[ 'March', 'Mar' ]
		];

		$this->languageContents->expects( $this->atLeastOnce() )
			->method( 'get' )
			->with(
				'date.months',
				$this->anything() )
			->willReturn( $contents );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertEquals(
			3,
			$instance->findMonthNumberByLabel( 'mar' )
		);
	}

	public function testFindMonthNumberByLabelIgnoresCaseOfNonAsciiLetters() {
		$this->languageContents->method( 'get' )->willReturn( [
			[ 'января', 'янв' ],
			[ 'февраля', 'фев' ],
		] );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertSame( 1, $instance->findMonthNumberByLabel( 'Января' ) );
	}

	public function testFindMonthNumberByLabelFallsBackToEnglishInAnyCase() {
		$instance = $this->newLocalLanguageWithMonths( [
			'de' => [ [ 'Januar', 'Jan' ], [ 'Februar', 'Feb' ], [ 'März', 'Mär' ] ],
			'en' => [ [ 'January', 'Jan' ], [ 'February', 'Feb' ], [ 'March', 'Mar' ] ]
		] )->fetch( 'de' );

		$this->assertSame( 2, $instance->findMonthNumberByLabel( 'february' ) );
	}

	public function testFindMonthNumberByLabelPrefersTheMonthNamesOfTheLanguageOverEnglish() {
		$instance = $this->newLocalLanguageWithMonths( [
			'foo' => [ [ 'Foo' ], [ 'May' ], [ 'Bar' ] ],
			'en' => [ [ 'March', 'Mar' ], [ 'April', 'Apr' ], [ 'May', 'May' ] ]
		] )->fetch( 'foo' );

		$this->assertSame( 2, $instance->findMonthNumberByLabel( 'may' ) );
	}

	public function testMonthLabelsAreThoseOfTheLanguage() {
		$instance = $this->newLocalLanguageWithMonths( [
			'de' => [ [ 'Januar', 'Jan' ], [ 'Februar', 'Feb' ] ],
			'en' => [ [ 'January', 'Jan' ], [ 'February', 'Feb' ] ]
		] )->fetch( 'de' );

		$this->assertSame( [ [ 'Januar', 'Jan' ], [ 'Februar', 'Feb' ] ], $instance->getMonthLabels() );
	}

	public function testCanonicalMonthLabelsAreThoseOfEnglish() {
		$instance = $this->newLocalLanguageWithMonths( [
			'de' => [ [ 'Januar', 'Jan' ], [ 'Februar', 'Feb' ] ],
			'en' => [ [ 'January', 'Jan' ], [ 'February', 'Feb' ] ]
		] )->fetch( 'de' );

		$this->assertSame( [ [ 'January', 'Jan' ], [ 'February', 'Feb' ] ], $instance->getCanonicalMonthLabels() );
	}

	public function testMonthLabelsStartWithTheNamesMediaWikiShips() {
		$this->shippedMessages['fr'] = [ 'january' => 'janvier', 'january-gen' => 'janvier', 'jan' => 'jan' ];

		$instance = $this->newLocalLanguageWithMonths( [ 'fr' => [ [ 'janv' ] ] ] )->fetch( 'fr' );

		$this->assertSame( [ [ 'janvier', 'jan', 'janv' ] ], $instance->getMonthLabels() );
	}

	public function testMonthLabelsHaveAnAbbreviationWithAndWithoutItsFullStop() {
		$this->shippedMessages['nb'] = [ 'january' => 'januar', 'january-gen' => 'januar', 'jan' => 'jan.' ];

		$instance = $this->newLocalLanguageWithMonths( [ 'nb' => [ [] ] ] )->fetch( 'nb' );

		$this->assertSame( [ [ 'januar', 'jan.', 'jan' ] ], $instance->getMonthLabels() );
	}

	public function testMonthLabelsLeaveOutTheFallbackNameThatTheLanguageGivesToAnotherMonth() {
		$this->fallbackLanguages = [ 'kum' => 'ru' ];
		$this->shippedMessages['kum'] = [ 'january' => 'Май', 'february' => 'Гюлжан' ];
		$this->shippedMessages['ru'] = [ 'january' => 'январь', 'february' => 'май', 'february-gen' => 'мая' ];

		$instance = $this->newLocalLanguageWithMonths( [ 'ru' => [ [], [] ] ] )->fetch( 'kum' );

		$this->assertSame( [ [ 'январь' ], [ 'мая' ] ], $instance->getMonthLabels() );
	}

	public function testMonthLabelsAreReadFromMediaWikiOnce() {
		$cache = new HashBagOStuff();
		$this->shippedMessages['fr'] = [ 'january' => 'janvier' ];
		$this->newLocalLanguageWithMonths( [ 'fr' => [ [] ] ], $cache )->fetch( 'fr' )->getMonthLabels();
		$this->shippedMessages = [];

		$instance = $this->newLocalLanguageWithMonths( [ 'fr' => [ [] ] ], $cache )->fetch( 'fr' );

		$this->assertSame( [ [ 'janvier' ] ], $instance->getMonthLabels() );
	}

	public function testMonthLabelsFollowAChangedLanguageFile() {
		$cache = new HashBagOStuff();
		$this->shippedMessages['fr'] = [ 'january' => 'janvier' ];
		$this->newLocalLanguageWithMonths( [ 'fr' => [ [] ] ], $cache )->fetch( 'fr' )->getMonthLabels();

		$instance = $this->newLocalLanguageWithMonths( [ 'fr' => [ [ 'janv' ] ] ], $cache )->fetch( 'fr' );

		$this->assertSame( [ [ 'janvier', 'janv' ] ], $instance->getMonthLabels() );
	}

	private function newLocalisationCache(): LocalisationCache {
		$localisationCache = $this->createStub( LocalisationCache::class );
		$localisationCache->method( 'getSubitem' )->willReturnCallback(
			fn ( string $code, string $item, string $key ) => $this->shippedMessages[$code][$key] ?? null
		);

		return $localisationCache;
	}

	private function newLocalLanguageWithMonths( array $monthsByLanguage, ?BagOStuff $cache = null ): LocalLanguage {
		$languageContents = $this->createStub( LanguageContents::class );
		$languageContents->method( 'getCanonicalFallbackLanguageCode' )->willReturn( 'en' );
		$languageContents->method( 'findLanguageWithSection' )->willReturnCallback(
			fn ( string $id, string $languageCode ) => $this->fallbackLanguages[$languageCode] ?? $languageCode
		);
		$languageContents->method( 'get' )->willReturnCallback(
			static fn ( string $id, string $languageCode ) => $monthsByLanguage[$languageCode]
		);

		return new LocalLanguage( $languageContents, $this->newLocalisationCache(), $cache ?? new HashBagOStuff() );
	}

	public function testGetMonthLabelByNumber() {
		$contents = [
			[ 'January', 'Jan' ],
			[ 'February', 'Feb' ],
			[ 'March', 'Mar' ]
		];

		$this->languageContents->expects( $this->atLeastOnce() )
			->method( 'get' )
			->with(
				'date.months',
				$this->anything() )
			->willReturn( $contents );

		$instance = new LocalLanguage( $this->languageContents, $this->newLocalisationCache(), new HashBagOStuff() );

		$this->assertEquals(
			'March',
			$instance->getMonthLabelByNumber( 3 )
		);
	}

}
