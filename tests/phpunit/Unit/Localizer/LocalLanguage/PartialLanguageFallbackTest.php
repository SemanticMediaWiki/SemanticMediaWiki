<?php

namespace SMW\Tests\Unit\Localizer\LocalLanguage;

use LocalisationCache;
use MediaWiki\Languages\LanguageFallback;
use PHPUnit\Framework\TestCase;
use SMW\Localizer\LocalLanguage\FallbackFinder;
use SMW\Localizer\LocalLanguage\JsonContentsFileReader;
use SMW\Localizer\LocalLanguage\LanguageContents;
use SMW\Localizer\LocalLanguage\LocalLanguage;
use SMW\Tests\TestEnvironment;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \SMW\Localizer\LocalLanguage\LanguageContents
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class PartialLanguageFallbackTest extends TestCase {

	private $testEnvironment;

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment = new TestEnvironment();
		JsonContentsFileReader::clear();
	}

	protected function tearDown(): void {
		$this->testEnvironment->tearDown();
		JsonContentsFileReader::clear();

		parent::tearDown();
	}

	public function testLabelsMissingFromALanguageComeFromItsFallback() {
		$localLanguage = $this->newLocalLanguage()->fetch( 'foo-partial' );

		$this->assertEquals(
			[
				'dataTypeLabels-partial' => 'bar',
				'dataTypeLabels-fallback' => 'bar'
			],
			$localLanguage->getDatatypeLabels()
		);
	}

	public function testSectionMissingFromALanguageComesFromItsFallback() {
		$localLanguage = $this->newLocalLanguage()->fetch( 'foo-partial' );

		$this->assertEquals(
			[
				'dataTypeAliases-fallback' => 'bar'
			],
			$localLanguage->getDatatypeAliases()
		);
	}

	private function newLocalLanguage(): LocalLanguage {
		$languageFallback = $this->createStub( LanguageFallback::class );
		$languageFallback->method( 'getAll' )->willReturnCallback(
			static fn ( string $languageCode ) => $languageCode === 'foo-partial' ? [ 'foo-fallback', 'en' ] : []
		);

		return new LocalLanguage(
			new LanguageContents(
				new JsonContentsFileReader( null, \SMW_PHPUNIT_DIR . '/Fixtures/Localizer/LocalLanguage/' ),
				new FallbackFinder( $languageFallback )
			),
			$this->createStub( LocalisationCache::class ),
			new HashBagOStuff()
		);
	}

}
