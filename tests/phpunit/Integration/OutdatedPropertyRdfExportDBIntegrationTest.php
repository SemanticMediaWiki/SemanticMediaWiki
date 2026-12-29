<?php

namespace SMW\Tests\Integration;

use SimpleXMLElement;
use SMW\Exporter\ExporterFactory;
use SMW\PropertyRegistry;
use SMW\Query\QueryProcessor;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\UtilityFactory;

/**
 * Needs the database, as a property counts as outdated when it is stored but no extension registers it any more.
 *
 * @covers \SMW\Export\ExportController
 * @covers \SMW\Export\Exporter
 * @covers \SMW\Query\ResultPrinters\RdfResultPrinter
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class OutdatedPropertyRdfExportDBIntegrationTest extends SMWIntegrationTestCase {

	public function testPageIsExportedWithoutOutdatedPropertyThatLinksToIt(): void {
		$this->createPagesAndRemoveProperty( [
			'Annotated page' => '[[Has target::Linked page]]',
			'Property:Outdated property' => '[[Has target::Linked page]] {{#subobject: |Has target=Linked page }}',
			'Zebra page' => '[[Has target::Linked page]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Linked page', 'Has target', 'Annotated page', 'Zebra page' ],
			$this->getLabels( $this->exportWithBacklinks( 'Linked page' ) )
		);
	}

	public function testCategoryWithOutdatedPropertyInItIsExported(): void {
		$this->createPagesAndRemoveProperty( [
			'Property:Outdated property' => '[[Category:Linking pages]]',
			'Zebra page in category' => '[[Category:Linking pages]]',
		] );

		$this->assertContains(
			'Zebra page in category',
			$this->getLabels( $this->exportWithBacklinks( 'Category:Linking pages' ) )
		);
	}

	public function testConceptIsExportedWithoutOutdatedPropertyThatMatchesIt(): void {
		$this->createPagesAndRemoveProperty( [
			'Concept:Linking pages' => '{{#concept: [[Has target::Page in concept]] }}',
			'Annotated page in concept' => '[[Has target::Page in concept]]',
			'Property:Outdated property' => '[[Has target::Page in concept]]',
			'Zebra page in concept' => '[[Has target::Page in concept]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Linking pages', 'Annotated page in concept', 'Zebra page in concept' ],
			$this->getLabels( $this->exportWithBacklinks( 'Concept:Linking pages' ) )
		);
	}

	public function testConceptWithPropertyThatRedirectsToOutdatedPropertyIsExported(): void {
		$this->createPagesAndRemoveProperty( [
			'Concept:Redirected pages' => '{{#concept: [[Redirecting property::1]] }}',
			'Property:Redirecting property' => '#REDIRECT [[Property:Outdated property]]',
		] );

		$this->assertSame(
			[ 'Redirected pages' ],
			$this->getLabels( $this->exportWithBacklinks( 'Concept:Redirected pages' ) )
		);
	}

	public function testPageIsExportedWithoutValueThatIsOutdatedProperty(): void {
		$this->createPagesAndRemoveProperty( [
			'Page with values' =>
				'[[Has target::First value]] [[Has target::Property:Outdated property]] [[Has target::Last value]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'First_value', 'Last_value' ],
			$this->getTargets( $this->exportWithBacklinks( 'Page with values' ) )
		);
	}

	public function testPageWithImproperValueForOutdatedPropertyIsExported(): void {
		$this->createPagesAndRemoveProperty( [
			'Page with improper value' => '[[Outdated property::not a number]]',
		] );

		$this->assertContains(
			'Page with improper value',
			$this->getLabels( $this->exportWithBacklinks( 'Page with improper value' ) )
		);
	}

	public function testQueryResultIsExportedWithoutOutdatedPropertyThatMatches(): void {
		$this->createPagesAndRemoveProperty( [
			'Annotated page in result' => '[[Has target::Page in query]]',
			'Property:Outdated property' => '[[Has target::Page in query]]',
			'Zebra page in result' => '[[Has target::Page in query]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Annotated page in result', 'Zebra page in result' ],
			$this->getLabels( $this->queryAsRdf( '[[Has target::Page in query]]' ) )
		);
	}

	public function testQueryResultIsExportedWithoutPrintedValueThatIsOutdatedProperty(): void {
		$this->createPagesAndRemoveProperty( [
			'Page with printed values' =>
				'[[Has target::First value]] [[Has target::Property:Outdated property]] [[Has target::Last value]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'First_value', 'Last_value' ],
			$this->getTargets( $this->queryAsRdf( '[[Page with printed values]]', '?Has target' ) )
		);
	}

	public function testQueryResultIsExportedWithoutOutdatedPropertyThatAnInversePropertyPrints(): void {
		$this->createPagesAndRemoveProperty( [
			'Annotated page in printout' => '[[Has target::Page with inverse printout]]',
			'Property:Outdated property' => '[[Has target::Page with inverse printout]]',
			'Zebra page in printout' => '[[Has target::Page with inverse printout]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Page with inverse printout', 'Annotated page in printout', 'Zebra page in printout' ],
			$this->getLabels( $this->queryAsRdf( '[[Page with inverse printout]]', '?-Has target' ) )
		);
	}

	/**
	 * Every test needs titles of its own, and its own data on the property's page: the entity table keeps its rows
	 * between tests, so SMW would take the page for one that it has stored already.
	 *
	 * @param string[] $pages Wikitext by title
	 */
	private function createPagesAndRemoveProperty( array $pages ): void {
		PropertyRegistry::getInstance()->registerProperty( '___OUTDATED', '_num', 'Outdated property' );

		foreach ( $pages as $title => $wikitext ) {
			UtilityFactory::getInstance()->newPageCreator()->createPage(
				$this->getServiceContainer()->getTitleFactory()->newFromText( $title ),
				$wikitext
			);
		}

		PropertyRegistry::clear();
		$this->getStore()->clear();
	}

	private function exportWithBacklinks( string $title ): SimpleXMLElement {
		$exporterFactory = new ExporterFactory();

		$exportController = $exporterFactory->newExportController(
			$exporterFactory->newRDFXMLSerializer()
		);

		$exportController->enableBacklinks( true );

		ob_start();
		$exportController->printPages( [ $title ] );
		return new SimpleXMLElement( ob_get_clean() );
	}

	private function queryAsRdf( string ...$conditionAndPrintouts ): SimpleXMLElement {
		[ $query, $params ] = QueryProcessor::getQueryAndParamsFromFunctionParams(
			[ ...$conditionAndPrintouts, 'format=rdf' ],
			SMW_OUTPUT_FILE,
			QueryProcessor::SPECIAL_PAGE,
			false
		);

		return new SimpleXMLElement(
			QueryProcessor::getResultFromQuery( $query, $params, SMW_OUTPUT_FILE, QueryProcessor::SPECIAL_PAGE )
		);
	}

	/**
	 * @return string[] Titles of the exported pages
	 */
	private function getLabels( SimpleXMLElement $rdf ): array {
		return array_map( 'strval', $rdf->xpath( '//rdfs:label' ) );
	}

	/**
	 * @return string[] Values of "Has target"
	 */
	private function getTargets( SimpleXMLElement $rdf ): array {
		return array_map( 'basename', $rdf->xpath( '//property:Has_target/@rdf:resource' ) );
	}

}
