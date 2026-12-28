<?php

namespace SMW\Tests\Integration;

use MediaWiki\Interwiki\ClassicInterwikiLookup;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Exporter\ExporterFactory;
use SMW\Query\Query;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\UtilityFactory;

/**
 * Needs the database, as annotations are saved and then read back through queries, the RDF export and redirect lookups.
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class InterwikiDBIntegrationTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->registerInterwikiPrefix();
	}

	private function registerInterwikiPrefix(): void {
		$this->overrideConfigValue(
			MainConfigNames::InterwikiCache,
			ClassicInterwikiLookup::buildCdbHash( [
				[
					'iw_prefix' => 'iw-test',
					'iw_url' => 'http://www.example.org/$1',
					'iw_api' => '',
					'iw_wikiid' => 'foo',
					'iw_local' => 1,
				],
			] )
		);

		$this->assertTrue(
			MediaWikiServices::getInstance()->getTitleFactory()->newFromText( 'iw-test:Foo' )->isExternal(),
			'iw-test must be an interwiki prefix'
		);
	}

	public function testRdfExportKeepsPrefixOfInterwikiValue() {
		$this->createPage( __METHOD__, '[[Has interwiki value::iw-test:Interwiki link]]' );

		// The export must read the stored value, not the one cached by the edit
		$this->getStore()->clear();

		$this->assertStringContainsString(
			'<property:Has_interwiki_value rdf:resource="&wiki;iw-2Dtest-3AInterwiki_link"/>',
			$this->exportToRdf( __METHOD__, 0 )
		);
	}

	public function testRecursiveRdfExportFollowsLocalValueButNotInterwikiValue() {
		$this->createPage(
			__METHOD__,
			'[[Has interwiki value::iw-test:Interwiki link]] [[Has local value::Local link]]'
		);

		$rdf = $this->exportToRdf( __METHOD__, 1 );

		$this->assertStringContainsString( '<rdfs:label>Local link</rdfs:label>', $rdf );
		$this->assertStringNotContainsString( '<rdfs:label>Interwiki link</rdfs:label>', $rdf );
	}

	private function exportToRdf( string $titleText, int $recursion ): string {
		$exporterFactory = new ExporterFactory();

		$exportController = $exporterFactory->newExportController(
			$exporterFactory->newRDFXMLSerializer()
		);

		ob_start();
		$exportController->printPages( [ $titleText ], $recursion );
		return ob_get_clean();
	}

	public function testQueryForInterwikiValueDoesNotFindLocalPageOfSameName() {
		$this->createPage( __METHOD__ . '-local', '[[Has interwiki value::Interwiki link]]' );
		$this->createPage( __METHOD__ . '-interwiki', '[[Has interwiki value::iw-test:Interwiki link]]' );

		$this->assertSame(
			[ __METHOD__ . '-interwiki' ],
			$this->findPagesWithValue( 'iw-test:Interwiki link' )
		);
	}

	public function testQueryForLocalPageDoesNotFindInterwikiValueOfSameName() {
		$this->createPage( __METHOD__ . '-local', '[[Has interwiki value::Interwiki link]]' );
		$this->createPage( __METHOD__ . '-interwiki', '[[Has interwiki value::iw-test:Interwiki link]]' );

		$this->assertSame(
			[ __METHOD__ . '-local' ],
			$this->findPagesWithValue( 'Interwiki link' )
		);
	}

	/**
	 * @return string[]
	 */
	private function findPagesWithValue( string $value ): array {
		$description = ApplicationFactory::getInstance()->getQueryFactory()->newQueryParser()
			->getQueryDescription( "[[Has interwiki value::$value]]" );

		return array_map(
			static fn ( WikiPage $page ) => $page->getDBkey(),
			$this->getStore()->getQueryResult( new Query( $description ) )->getResults()
		);
	}

	public function testInterwikiRedirectDoesNotResolveToLocalPage() {
		$this->createPage( 'Interwiki redirect target', '[[Has local value::Foo]]' );

		$subject = WikiPage::newFromTitle( $this->createInterwikiRedirect( __METHOD__ ) );

		$this->assertEquals(
			$subject,
			$this->getStore()->getRedirectTarget( $subject )
		);

		$this->assertSame(
			[],
			$this->getStore()->getPropertyValues( $subject, new Property( 'Has_local_value' ) )
		);
	}

	public function testInterwikiRedirectIsNotListedAsMissingAnnotation() {
		$redirectPage = $this->createInterwikiRedirect( __METHOD__ );

		$this->assertNotContains(
			$redirectPage->getDBkey(),
			$this->findMissingRedirectTitles( NS_MAIN )
		);
	}

	public function testLocalRedirectWithoutAnnotationIsListedAsMissingAnnotation() {
		// Talk pages have no semantic links, so their redirects get no annotation
		$redirectPage = $this->createPage( 'Talk:' . __METHOD__, '#REDIRECT [[Interwiki redirect target]]' );

		$this->assertContains(
			$redirectPage->getDBkey(),
			$this->findMissingRedirectTitles( NS_TALK )
		);
	}

	private function createInterwikiRedirect( string $titleText ): Title {
		return $this->createPage( $titleText, '#REDIRECT [[iw-test:Interwiki redirect target]]' );
	}

	private function createPage( string $titleText, string $wikitext ): Title {
		$title = MediaWikiServices::getInstance()->getTitleFactory()->newFromText( $titleText );

		UtilityFactory::getInstance()->newPageCreator()->createPage( $title, $wikitext );

		return $title;
	}

	/**
	 * @return string[]
	 */
	private function findMissingRedirectTitles( int $namespace ): array {
		$missingRedirectLookup = $this->getStore()->service( 'MissingRedirectLookup' );
		$missingRedirectLookup->setNamespaceMatrix( [ $namespace => true ] );

		return array_map(
			static fn ( $row ) => $row->page_title,
			iterator_to_array( $missingRedirectLookup->findMissingRedirects() )
		);
	}
}
