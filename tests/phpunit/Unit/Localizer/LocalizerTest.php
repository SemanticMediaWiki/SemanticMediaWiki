<?php

namespace SMW\Tests\Unit\Localizer;

use MediaWiki\Context\IContextSource;
use MediaWiki\Language\Language;
use MediaWiki\Title\NamespaceInfo;
use MediaWiki\Title\Title;
use MediaWiki\User\Options\UserOptionsLookup;
use MediaWiki\User\User;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\Localizer\Localizer;
use SMW\Localizer\LocalLanguage\LocalLanguage;
use SMW\MediaWiki\ExtendedDateTime;
use SMW\MediaWiki\LocalTime;

/**
 * @covers \SMW\Localizer\Localizer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class LocalizerTest extends TestCase {

	private $language;
	private $namespaceInfo;

	private UserOptionsLookup $userOptionsLookup;

	private IContextSource $context;

	protected function setUp(): void {
		parent::setUp();

		$this->language = $this->getMockBuilder( Language::class )
			->disableOriginalConstructor()
			->getMock();

		$this->namespaceInfo = $this->getMockBuilder( NamespaceInfo::class )
			->disableOriginalConstructor()
			->getMock();

		$this->userOptionsLookup = $this->createMock( UserOptionsLookup::class );
		$this->context = $this->createMock( IContextSource::class );
	}

	protected function tearDown(): void {
		Localizer::clear();
	}

	private function newLocalizer(): Localizer {
		return new Localizer(
			$this->language,
			$this->namespaceInfo,
			$this->userOptionsLookup,
			$this->context
		);
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			Localizer::class,
			$this->newLocalizer()
		);

		$this->assertInstanceOf(
			Localizer::class,
			Localizer::getInstance()
		);
	}

	public function testGetContentLanguage() {
		$instance = $this->newLocalizer();

		$this->assertSame(
			$this->language,
			$instance->getContentLanguage()
		);
	}

	public function testNamespaceTextById() {
		$this->language->expects( $this->any() )
			->method( 'getNsText' )
			->with( SMW_NS_PROPERTY )
			->willReturn( 'Property' );

		$instance = $this->newLocalizer();
		$this->assertEquals(
			'Property',
			$instance->getNsText( SMW_NS_PROPERTY )
		);
	}

	public function testNamespaceIndexByName() {
		$this->language->expects( $this->any() )
			->method( 'getNsIndex' )
			->with( 'property' )
			->willReturn( SMW_NS_PROPERTY );

		$instance = $this->newLocalizer();

		$this->assertEquals(
			SMW_NS_PROPERTY,
			$instance->getNsIndex( 'property' )
		);
	}

	public function testSupportedLanguageForLowerCaseLetter() {
		$this->assertTrue(
			Localizer::isKnownLanguageTag( 'en' )
		);
	}

	public function testSupportedLanguageForUpperCaseLetter() {
		$this->assertTrue(
			Localizer::isKnownLanguageTag( 'ZH-HANS' )
		);
	}

	public function testAsBCP47FormattedLanguageCode() {
		$this->assertEquals(
			'zh-Hans',
			Localizer::asBCP47FormattedLanguageCode( 'zh-hans' )
		);
	}

	public function testCanGetAnnotatedLanguageCodeOnValidMarkedValue() {
		$value = 'Foo@en';

		$this->assertEquals(
			'en',
			Localizer::getAnnotatedLanguageCodeFrom( $value )
		);

		$this->assertEquals(
			'Foo',
			$value
		);
	}

	public function testCanGetAnnotatedLanguageCodeOnDoubledMarkedValue() {
		$value = 'Foo@@en';

		$this->assertEquals(
			'en',
			Localizer::getAnnotatedLanguageCodeFrom( $value )
		);

		$this->assertEquals(
			'Foo@',
			$value
		);
	}

	public function testCanGetAnnotatedLanguageCodeOnValueWithDash() {
		$value = 'Foo@zh-Hans';

		$this->assertEquals(
			'zh-Hans',
			Localizer::getAnnotatedLanguageCodeFrom( $value )
		);

		$this->assertEquals(
			'Foo',
			$value
		);
	}

	public function testCanNotGetAnnotatedLanguageCodeThatContainsInvalidCharacter() {
		$value = 'Foo@en#bar';

		$this->assertFalse(
			Localizer::getAnnotatedLanguageCodeFrom( $value )
		);
	}

	public function testCanNotGetLanguageCodeOnNonMarkedValue() {
		$value = 'Fooen';

		$this->assertFalse(
			Localizer::getAnnotatedLanguageCodeFrom( $value )
		);

		$this->assertEquals(
			'Fooen',
			$value
		);
	}

	public function testCanNotGetLanguageCodeOnMissingLanguageCode() {
		$value = 'Foo@';

		$this->assertFalse(
			Localizer::getAnnotatedLanguageCodeFrom( $value )
		);

		$this->assertEquals(
			'Foo@',
			$value
		);
	}

	public function testGetLanguageCodeByRule_OnTitleExpectedToPageLanguage() {
		$instance = $this->newLocalizer();

		$pageLanguage = $this->getMockBuilder( Language::class )
			->disableOriginalConstructor()
			->getMock();

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->once() )
			->method( 'getPageLanguage' )
			->willReturn( $pageLanguage );

		$this->assertEquals(
			$pageLanguage,
			$instance->getPreferredContentLanguage( $title )
		);
	}

	public function testGetLanguageCodeByRule_OnNotProvidedTitlePageLanguageExpectedToReturnUserLanguage() {
		$instance = $this->newLocalizer();

		$this->assertEquals(
			$instance->getContentLanguage(),
			$instance->getPreferredContentLanguage( null )
		);
	}

	public function testGetPreferredContentLanguage_NullArgumentReturnsContentLanguageAndIsStable() {
		$instance = $this->newLocalizer();

		$first = $instance->getPreferredContentLanguage( null );
		$second = $instance->getPreferredContentLanguage( null );

		$this->assertSame( $instance->getContentLanguage(), $first );
		$this->assertSame( $first, $second );
	}

	public function testGetPreferredContentLanguage_MemoizesPerTitle() {
		$instance = $this->newLocalizer();

		$pageLanguage = $this->createMock( Language::class );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->method( 'getPrefixedDBkey' )
			->willReturn( 'Example' );

		// Resolved once even though the public method is called twice.
		$title->expects( $this->once() )
			->method( 'getPageLanguage' )
			->willReturn( $pageLanguage );

		$first = $instance->getPreferredContentLanguage( $title );
		$second = $instance->getPreferredContentLanguage( $title );

		$this->assertSame( $pageLanguage, $first );
		$this->assertSame( $pageLanguage, $second );
	}

	public function testGetPreferredContentLanguage_DistinctTitlesResolveIndependently() {
		$instance = $this->newLocalizer();

		$languageA = $this->createMock( Language::class );
		$languageB = $this->createMock( Language::class );

		$titleA = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();
		$titleA->method( 'getPrefixedDBkey' )->willReturn( 'A' );
		$titleA->method( 'getPageLanguage' )->willReturn( $languageA );

		$titleB = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();
		$titleB->method( 'getPrefixedDBkey' )->willReturn( 'B' );
		$titleB->method( 'getPageLanguage' )->willReturn( $languageB );

		$this->assertSame( $languageA, $instance->getPreferredContentLanguage( $titleA ) );
		$this->assertSame( $languageB, $instance->getPreferredContentLanguage( $titleB ) );
	}

	public function testGetPreferredContentLanguage_MemoizesPerWikiPage() {
		$instance = $this->newLocalizer();

		$pageLanguage = $this->createMock( Language::class );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();
		$title->method( 'getPageLanguage' )->willReturn( $pageLanguage );

		$wikiPage = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();
		$wikiPage->method( 'getNamespace' )->willReturn( NS_MAIN );
		$wikiPage->method( 'getDBkey' )->willReturn( 'Example' );
		$wikiPage->method( 'getInterwiki' )->willReturn( '' );

		// getTitle() (which builds a fresh Title) runs once across two calls.
		$wikiPage->expects( $this->once() )
			->method( 'getTitle' )
			->willReturn( $title );

		$this->assertSame( $pageLanguage, $instance->getPreferredContentLanguage( $wikiPage ) );
		$this->assertSame( $pageLanguage, $instance->getPreferredContentLanguage( $wikiPage ) );
	}

	public function testLang() {
		$instance = Localizer::getInstance();

		$this->assertInstanceOf(
			LocalLanguage::class,
			$instance->getLang()
		);

		$this->assertInstanceOf(
			LocalLanguage::class,
			$instance->getLang( 'en' )
		);

		$language = $this->getMockBuilder( Language::class )
			->disableOriginalConstructor()
			->getMock();

		$language->expects( $this->once() )
			->method( 'getCode' )
			->willReturn( 'en' );

		$this->assertInstanceOf(
			LocalLanguage::class,
			$instance->getLang( $language )
		);
	}

	public function testConvertDoubleWidth() {
		$this->assertSame(
			'2000',
			Localizer::convertDoubleWidth( '２０００' )
		);

		$this->assertEquals(
			'aBc',
			Localizer::getInstance()->convertDoubleWidth( 'ａＢｃ' )
		);
	}

	public function testCreateTextWithNamespacePrefix() {
		$this->language->expects( $this->any() )
			->method( 'getNsText' )
			->with( SMW_NS_PROPERTY )
			->willReturn( 'Property' );

		$instance = $this->newLocalizer();

		$this->assertEquals(
			'Property:foo bar',
			$instance->createTextWithNamespacePrefix( SMW_NS_PROPERTY, 'foo bar' )
		);
	}

	public function testNormalizeTitleText() {
		$this->language->expects( $this->once() )
			->method( 'ucfirst' )
			->willReturn( 'Fo_o' );

		$instance = $this->newLocalizer();

		$this->assertEquals(
			'Fo o',
			$instance->normalizeTitleText( 'fo_o' )
		);
	}

	/**
	 * @dataProvider textWithExtraUnderscoresOrSpacesProvider
	 */
	public function testNormalizeTitleTextRemovesExtraUnderscoresAndSpaces( string $text ) {
		$this->language->method( 'ucfirst' )
			->willReturnArgument( 0 );

		$this->assertSame(
			'Foo bar',
			$this->newLocalizer()->normalizeTitleText( $text )
		);
	}

	public static function textWithExtraUnderscoresOrSpacesProvider(): iterable {
		yield 'trailing underscore' => [ 'Foo bar_' ];
		yield 'run of underscores' => [ 'Foo_____bar' ];
		yield 'run of spaces' => [ 'Foo   bar' ];
		yield 'underscore between spaces' => [ 'Foo _ bar' ];
	}

	public function testNormalizeTitleTextKeepsALeadingUnderscoreAsASpace() {
		$this->language->method( 'ucfirst' )
			->willReturnArgument( 0 );

		$this->assertSame(
			' MDAT',
			$this->newLocalizer()->normalizeTitleText( '_MDAT' )
		);
	}

	public function testGetCanonicalizedUrlByNamespace() {
		$this->language->expects( $this->exactly( 3 ) )
			->method( 'getNsText' )
			->willReturn( 'Spécial' );

		$this->namespaceInfo->expects( $this->exactly( 3 ) )
			->method( 'getCanonicalName' )
			->willReturn( 'Special' );

		$instance = $this->newLocalizer();

		$this->assertEquals(
			'http://example.org/wiki/Special:URIResolver/Property-3AHas_query',
			$instance->getCanonicalizedUrlByNamespace( NS_SPECIAL, 'http://example.org/wiki/Sp%C3%A9cial:URIResolver/Property-3AHas_query' )
		);

		$this->assertEquals(
			'http://example.org/wiki/Special:URIResolver/Property-3AHas_query',
			$instance->getCanonicalizedUrlByNamespace( NS_SPECIAL, 'http://example.org/wiki/Spécial:URIResolver/Property-3AHas_query' )
		);

		$this->assertEquals(
			'http://example.org/index.php?title=Special:URIResolver&Property-3AHas_query',
			$instance->getCanonicalizedUrlByNamespace( NS_SPECIAL, 'http://example.org/index.php?title=Spécial:URIResolver&Property-3AHas_query' )
		);
	}

	public function testGetCanonicalName() {
		$this->namespaceInfo->expects( $this->once() )
			->method( 'getCanonicalName' )
			->willReturn( 'Help' );

		$instance = $this->newLocalizer();

		$this->assertEquals(
			'Property',
			$instance->getCanonicalNamespaceTextById( SMW_NS_PROPERTY )
		);

		$this->assertEquals(
			'Help',
			$instance->getCanonicalNamespaceTextById( NS_HELP )
		);
	}

	public function testHasLocalTimeOffsetPreference() {
		$user = $this->getMockBuilder( User::class )
			->disableOriginalConstructor()
			->getMock();

		$this->userOptionsLookup->expects( $this->once() )
			->method( 'getOption' )
			->with( $user, 'smw-prefs-general-options-time-correction' )
			->willReturn( true );

		$instance = $this->newLocalizer();

		$this->assertTrue(
			$instance->hasLocalTimeOffsetPreference( $user )
		);
	}

	public function testGetLocalTime() {
		$dataTime = new ExtendedDateTime();

		$user = $this->getMockBuilder( User::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = $this->newLocalizer();

		$this->assertInstanceOf(
			ExtendedDateTime::class,
			$instance->getLocalTime( $dataTime, $user )
		);
	}

	public function testGetWikiLocalTime() {
		$reset = $GLOBALS['wgLocalTZoffset'] ?? 0;
		$GLOBALS['wgLocalTZoffset'] = 60;

		try {
			$instance = $this->newLocalizer();
			$result = $instance->getWikiLocalTime( new ExtendedDateTime() );

			$this->assertInstanceOf(
				ExtendedDateTime::class,
				$result
			);

			// The wiki offset (60 min) was applied, independent of any user.
			$this->assertTrue(
				$result->hasLocalTimeCorrection ?? false
			);
		} finally {
			$GLOBALS['wgLocalTZoffset'] = $reset;
			// getWikiLocalTime mutated the LocalTime static offset; reset it to
			// the class default so it does not leak into later test classes.
			LocalTime::setLocalTimeOffset( 0 );
		}
	}

}
