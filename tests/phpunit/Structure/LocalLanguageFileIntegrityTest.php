<?php

namespace SMW\Tests\Structure;

use PHPUnit\Framework\TestCase;
use SMW\Localizer\Localizer;
use SMW\Localizer\LocalLanguage\LocalLanguage;
use SMW\Tests\Utils\UtilityFactory;

/**
 * @group semantic-mediawiki
 * @group system-test
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class LocalLanguageFileIntegrityTest extends TestCase {

	protected function tearDown(): void {
		LocalLanguage::clear();
		parent::tearDown();
	}

	/**
	 * @dataProvider i18nFileProvider
	 */
	public function testPropertyLabelsTrailingSpaces( $file ) {
		$jsonFileReader = UtilityFactory::getInstance()->newJsonFileReader( $file );
		$contents = $jsonFileReader->read();
		$isComplete = true;
		$missedLabelPair = [];

		if ( !isset( $contents['property']['labels'] ) ) {
			return $this->markTestSkipped( 'No property labels for ' . basename( $file ) . ' available.' );
		}

		foreach ( $contents['property']['labels'] as $key => $label ) {
			if ( $label !== trim( $label ) ) {
				$isComplete = false;
				$missedLabelPair[$key] = $label;
			}
		}

		$this->assertTrue(
			$isComplete,
			'Failed on ' . basename( $file ) . ' with trailing spaces ' . json_encode( $missedLabelPair, JSON_UNESCAPED_UNICODE )
		);
	}

	/**
	 * @dataProvider i18nFileProvider
	 */
	public function testPropertyAliasesTrailingSpaces( $file ) {
		$jsonFileReader = UtilityFactory::getInstance()->newJsonFileReader( $file );
		$contents = $jsonFileReader->read();
		$isComplete = true;
		$missedAliasPair = [];

		if ( !isset( $contents['property']['aliases'] ) ) {
			return $this->markTestSkipped( 'No property aliases for ' . basename( $file ) . ' available.' );
		}

		foreach ( $contents['property']['aliases'] as $label => $key ) {
			if ( $label !== trim( $label ) ) {
				$isComplete = false;
				$missedAliasPair[$label] = $key;
			}
		}

		$this->assertTrue(
			$isComplete,
			'Failed on ' . basename( $file ) . ' with trailing spaces ' . json_encode( $missedAliasPair, JSON_UNESCAPED_UNICODE )
		);
	}

	/**
	 * @dataProvider i18nFileProvider
	 */
	public function testEachPropertyNameMapsToOneId( $file ) {
		$localLanguage = $this->fetchLocalLanguage( $file );

		// Datatype names also work as property names, but a property with the same name takes precedence
		$names = array_merge(
			$this->namesFromLabels( $localLanguage->getPropertyLabels() ),
			$this->namesFromAliases( $localLanguage->getPropertyAliases() ),
			$this->namesFromAliases( $localLanguage->getCanonicalPropertyAliases() )
		);

		$this->assertSame(
			[],
			$this->findNamesWithSeveralIds( $names, static fn ( $name ) => Localizer::getInstance()->normalizeTitleText( $name ) ),
			'Property names that map to several IDs in ' . basename( $file )
		);
	}

	/**
	 * @dataProvider i18nFileProvider
	 */
	public function testEachDatatypeNameMapsToOneId( $file ) {
		$localLanguage = $this->fetchLocalLanguage( $file );

		$names = array_merge(
			$this->namesFromLabels( $localLanguage->getDatatypeLabels() ),
			$this->namesFromAliases( $localLanguage->getDatatypeAliases() )
		);

		$this->assertSame(
			[],
			$this->findNamesWithSeveralIds( $names, static fn ( $name ) => mb_strtolower( Localizer::getInstance()->normalizeTitleText( $name ) ) ),
			'Datatype names that map to several IDs in ' . basename( $file )
		);
	}

	public function i18nFileProvider() {
		return array_filter( $this->findFilesIn( $GLOBALS['smwgExtraneousLanguageFileDir'] ), static function ( $args ) {
			$file = $args[0];
			$jsonFileReader = UtilityFactory::getInstance()->newJsonFileReader( $file );
			$contents = $jsonFileReader->read();
			if ( isset( $contents['isLanguageRedirect'] ) && $contents['isLanguageRedirect'] ) {
				return false;
			}
			return true;
		} );
	}

	private function fetchLocalLanguage( string $file ): LocalLanguage {
		return LocalLanguage::getInstance()->fetch( basename( $file, '.json' ) );
	}

	/**
	 * @return array[] [ name, ID ] pairs
	 */
	private function namesFromLabels( array $labelsById ): array {
		return array_map( null, array_values( $labelsById ), array_keys( $labelsById ) );
	}

	/**
	 * @return array[] [ name, ID ] pairs
	 */
	private function namesFromAliases( array $idsByAlias ): array {
		return array_map( null, array_map( 'strval', array_keys( $idsByAlias ) ), array_values( $idsByAlias ) );
	}

	/**
	 * @param array[] $names [ name, ID ] pairs
	 *
	 * @return string[][] IDs by normalized name, for names with more than one ID
	 */
	private function findNamesWithSeveralIds( array $names, callable $normalize ): array {
		$idsByName = [];

		foreach ( $names as [ $name, $id ] ) {
			$idsByName[$normalize( $name )][$id] = $id;
		}

		$namesWithSeveralIds = array_map(
			static fn ( $ids ) => array_values( $ids ),
			array_filter( $idsByName, static fn ( $ids ) => count( $ids ) > 1 )
		);

		ksort( $namesWithSeveralIds );

		return $namesWithSeveralIds;
	}

	private function findFilesIn( $location ) {
		$provider = [];

		$bulkFileProvider = UtilityFactory::getInstance()->newBulkFileProvider( $location );
		$bulkFileProvider->searchByFileExtension( 'json' );

		foreach ( $bulkFileProvider->getFiles() as $id => $file ) {
			$provider[$id] = [ $file ];
		}

		return $provider;
	}

}
