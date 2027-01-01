<?php

namespace SMW\Tests\Unit\Localizer\LocalLanguage;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\Localizer\LocalLanguage\FallbackFinder;
use SMW\Localizer\LocalLanguage\JsonContentsFileReader;
use SMW\Localizer\LocalLanguage\LanguageContents;

/**
 * @covers \SMW\Localizer\LocalLanguage\LanguageContents
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class LanguageContentsTest extends TestCase {

	public function testLabelsMissingFromALanguageComeFromTheNextLanguageInTheFallbackChain() {
		$languageContents = $this->newLanguageContents(
			[
				'pt' => [ 'property' => [ 'labels' => [ '_TYPE' => 'pt type' ] ] ],
				'pt-br' => [ 'property' => [ 'labels' => [ '_TYPE' => 'pt-br type', '_SUBP' => 'pt-br subproperty' ] ] ],
				'en' => [ 'property' => [ 'labels' => [ '_TYPE' => 'en type', '_SUBP' => 'en subproperty', '_URI' => 'en URI' ] ] ],
			],
			[ 'pt', 'pt-br', 'en' ]
		);

		$this->assertSame(
			[ '_TYPE' => 'pt type', '_SUBP' => 'pt-br subproperty', '_URI' => 'en URI' ],
			$languageContents->get( 'property.labels', 'pt' )
		);
	}

	public function testLanguagesWithoutFileAreSkipped() {
		$languageContents = $this->newLanguageContents(
			[
				'de' => [ 'datatype' => [ 'aliases' => [ 'de date' => '_dat' ] ] ],
				'en' => [ 'datatype' => [ 'aliases' => [ 'en date' => '_dat' ] ] ],
			],
			[ 'gsw', 'de', 'en' ]
		);

		$this->assertSame(
			[ 'de date' => '_dat', 'en date' => '_dat' ],
			$languageContents->get( 'datatype.aliases', 'gsw' )
		);
	}

	public function testDateSectionComesWholeFromTheFirstLanguageThatHasIt() {
		$languageContents = $this->newLanguageContents(
			[
				'gsw' => [ 'property' => [ 'labels' => [ '_TYPE' => 'gsw type' ] ] ],
				'de' => [ 'date' => [ 'format' => [ [ 'SMW_Y' ] ] ] ],
				'en' => [ 'date' => [ 'format' => [ [ 'SMW_Y' ], [ 'SMW_MY' ] ] ] ],
			],
			[ 'gsw', 'de', 'en' ]
		);

		$this->assertSame(
			[ [ 'SMW_Y' ] ],
			$languageContents->get( 'date.format', 'gsw' )
		);
	}

	public function testEmptySectionCountsAsMissing() {
		$languageContents = $this->newLanguageContents(
			[
				'ko' => [ 'date' => [ 'format' => [] ] ],
				'en' => [ 'date' => [ 'format' => [ [ 'SMW_Y' ] ] ] ],
			],
			[ 'ko', 'en' ]
		);

		$this->assertSame(
			[ [ 'SMW_Y' ] ],
			$languageContents->get( 'date.format', 'ko' )
		);
	}

	public function testSectionThatIsEmptyInEveryLanguageIsEmpty() {
		$languageContents = $this->newLanguageContents(
			[
				'de' => [ 'namespace' => [ 'aliases' => [] ] ],
				'en' => [ 'namespace' => [ 'aliases' => [] ] ],
			],
			[ 'de', 'en' ]
		);

		$this->assertSame(
			[],
			$languageContents->get( 'namespace.aliases', 'de' )
		);
	}

	public function testSectionNoLanguageHasThrowsException() {
		$languageContents = $this->newLanguageContents(
			[
				'de' => [ 'date' => [ 'format' => [ [ 'SMW_Y' ] ] ] ],
				'en' => [ 'date' => [ 'format' => [ [ 'SMW_Y' ] ] ] ],
			],
			[ 'de', 'en' ]
		);

		$this->expectException( RuntimeException::class );
		$languageContents->get( 'date.months', 'de' );
	}

	public function testFindsTheFirstLanguageInTheFallbackChainThatHasTheSection() {
		$languageContents = $this->newLanguageContents(
			[ 'hsb' => [], 'de' => [ 'date' => [] ], 'en' => [ 'date' => [] ] ],
			[ 'dsb', 'hsb', 'de', 'en' ]
		);

		$this->assertSame( 'de', $languageContents->findLanguageWithSection( 'date', 'dsb' ) );
	}

	private function newLanguageContents( array $filesByLanguage, array $fallbackChain ): LanguageContents {
		$jsonContentsFileReader = $this->createStub( JsonContentsFileReader::class );

		$jsonContentsFileReader->method( 'canReadByLanguageCode' )->willReturnCallback(
			static fn ( string $languageCode ) => isset( $filesByLanguage[$languageCode] )
		);

		$jsonContentsFileReader->method( 'readByLanguageCode' )->willReturnCallback(
			static fn ( string $languageCode ) => $filesByLanguage[$languageCode] ?? throw new RuntimeException()
		);

		$fallbackFinder = $this->createStub( FallbackFinder::class );
		$fallbackFinder->method( 'getFallbackChain' )->willReturn( $fallbackChain );

		return new LanguageContents( $jsonContentsFileReader, $fallbackFinder );
	}

}
