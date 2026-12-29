<?php

namespace SMW\Tests\Integration;

use RuntimeException;
use SimpleXMLElement;
use SMW\DataItems\WikiPage;
use SMW\Exporter\ExporterFactory;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as the export reads the links that were stored when each page was saved.
 *
 * @covers \SMW\Export\ExportController
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class RecursiveRdfExportDBIntegrationTest extends SMWIntegrationTestCase {

	public function testRecursiveExportFollowsLinksFromPageToPage(): void {
		$this->createPages( [
			'Kreuzberg' => '[[Has target::Berlin]] [[Has target::Spree]]',
			'Berlin' => '[[Has target::Germany]]',
			'Germany' => 'No links',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Kreuzberg', 'Berlin', 'Spree', 'Germany' ],
			$this->getExportedSubjects( 'Kreuzberg', recursion: 1, backlinks: false )
		);
	}

	public function testRecursiveExportFollowsLinksOfPageAndAllItsSubobjects(): void {
		$this->createPages( [
			'Atlas' =>
				'[[Has target::Europe]]' .
				'{{#subobject: first |Has target=France }}' .
				'{{#subobject: last |Has target=Spain }}',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Atlas', 'Atlas-23first', 'Atlas-23last', 'Europe', 'France', 'Spain' ],
			$this->getExportedSubjects( 'Atlas', recursion: 1, backlinks: false )
		);
	}

	public function testLinkToSubobjectLeadsToItsPage(): void {
		$this->createPages( [
			'Guide' => '[[Has target::Museum#tickets]]',
			'Museum' => '{{#subobject: tickets |Has target=Entrance }}',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Guide', 'Museum', 'Museum-23tickets', 'Entrance' ],
			$this->getExportedSubjects( 'Guide', recursion: 1, backlinks: false )
		);
	}

	public function testRecursiveExportFollowsRedirect(): void {
		$this->createPages( [
			'Constantinople' => '#REDIRECT [[Istanbul]]',
			'Istanbul' => 'No links',
		] );

		$this->assertSame(
			[ 'Constantinople', 'Istanbul' ],
			$this->getExportedSubjects( 'Constantinople', recursion: 1, backlinks: false )
		);
	}

	public function testRecursiveExportFollowsCategory(): void {
		$this->createPages( [
			'Violin' => '[[Category:Instruments]]',
			'Category:Instruments' => '[[Has target::Orchestra]]',
		] );

		$this->assertSame(
			[ 'Violin', 'Orchestra' ],
			$this->getExportedSubjects( 'Violin', recursion: 1, backlinks: false )
		);
	}

	public function testPagesThatLinkToEachOtherAreExportedOnce(): void {
		$this->createPages( [
			'Chicken' => '[[Has target::Egg]]',
			'Egg' => '[[Has target::Chicken]] {{#subobject: yolk |Has target=Chicken }}',
		] );

		$this->assertSame(
			[ 'Chicken', 'Egg', 'Egg-23yolk' ],
			$this->getExportedSubjects( 'Chicken', recursion: 1, backlinks: true )
		);
	}

	public function testRecursiveExportDoesNotFollowOtherLinksOfPagesThatLinkBack(): void {
		$this->createPages( [
			'River' => '[[Has target::Sea]]',
			'Harbour' => '[[Has target::Sea]] [[Has target::Ship]]',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'River', 'Sea', 'Harbour' ],
			$this->getExportedSubjects( 'River', recursion: 1, backlinks: true )
		);
	}

	public function testRecursiveExportContainsLinksOfPropertyPagesToExportedPages(): void {
		$this->createPages( [
			'Property:Flows into' => '[[Flows into::Delta]] [[Flows into::Lagoon]]',
			'Spring' => '[[Flows into::Brook]]',
			'Brook' => '[[Flows into::Delta]]',
			'Delta' => '[[Flows into::Lagoon]]',
		] );

		$rdf = $this->exportToRdf( 'Brook', recursion: 1, backlinks: true );

		$this->assertSame(
			[ 'Delta', 'Lagoon' ],
			array_map( 'basename', $rdf->xpath( '//owl:ObjectProperty/property:Flows_into/@rdf:resource' ) )
		);
	}

	public function testRecursiveExportListsPagesOfTheSameCategoryOnce(): void {
		$this->createPages( [
			'Trumpet' => '[[Has target::Trombone]] [[Category:Brass]]',
			'Trombone' => '[[Category:Brass]]',
			'Category:Brass' => 'No links',
		] );

		$this->assertSame(
			[ 'Trumpet', 'Trombone' ],
			$this->getExportedSubjects( 'Trumpet', recursion: 1, backlinks: true )
		);
	}

	public function testExportOfCategoryListsEachMemberOnce(): void {
		$this->createPages( [
			'Oak' => '[[Category:Trees]]',
			'Birch' => '[[Category:Trees]]',
			'Category:Trees' => 'No links',
		] );

		$this->assertEqualsCanonicalizing(
			[ 'Oak', 'Birch' ],
			$this->getExportedSubjects( 'Category:Trees', recursion: 0, backlinks: true )
		);
	}

	public function testSubobjectThatLinksToItsPageIsExportedOnce(): void {
		$this->createPages( [
			'Tree' => '{{#subobject: root |Has target=Tree }}',
		] );

		$this->assertSame(
			[ 'Tree', 'Tree-23root' ],
			$this->getExportedSubjects( 'Tree', recursion: 0, backlinks: true )
		);
	}

	/**
	 * @dataProvider provideConceptQueriesThatNamePages
	 */
	public function testConceptThatNamesPagesIsExportedWithThem( string $title, string $query, string $syntax, string $pattern ): void {
		$this->createPages( [
			"Concept:$title" => "{{#concept: $query }}",
		] );

		$this->assertMatchesRegularExpression(
			$pattern,
			$this->getExport( "Concept:$title", recursion: 0, backlinks: false, syntax: $syntax )
		);
	}

	public static function provideConceptQueriesThatNamePages(): iterable {
		yield 'one page, RDF/XML' => [ 'One page', '[[Lisbon]]', 'rdfxml', '/oneOf[^>]*>\s*<[^>]*Lisbon/' ];
		yield 'one page, Turtle' => [ 'One page in Turtle', '[[Lisbon]]', 'turtle', '/oneOf\s*\(\s*wiki:Lisbon/' ];
		yield 'alternatives of a property, RDF/XML' => [ 'Two targets', '[[Has target::Porto||Lisbon]]', 'rdfxml', '/oneOf[^>]*>\s*<[^>]*Lisbon/' ];
		yield 'alternatives of a property, Turtle' => [ 'Two targets in Turtle', '[[Has target::Porto||Lisbon]]', 'turtle', '/oneOf\s*\(\s*wiki:Lisbon/' ];
	}

	public function testFailedExportSaysThatItIsIncomplete(): void {
		$this->createPages( [
			'Hub' => implode( ' ', array_map( static fn ( int $i ) => "[[Has target::Spoke $i]]", range( 1, 20 ) ) ),
		] );

		$this->setTemporaryHook(
			'SMW::Exporter::Controller::AddExpData',
			static function ( WikiPage $page ): void {
				if ( $page->getDBkey() === 'Spoke_20' ) {
					throw new RuntimeException( 'Spoke 20 cannot be exported' );
				}
			}
		);

		ob_start();

		try {
			$this->printPages( 'Hub', recursion: 1, backlinks: false, syntax: 'turtle' );
			$this->fail( 'The error has to reach the caller' );
		} catch ( RuntimeException ) {
			$this->assertStringEndsWith(
				"\nThe export failed at the page \"Spoke 20\". This file is incomplete.\n",
				ob_get_contents()
			);
		} finally {
			ob_end_clean();
		}
	}

	public function testExportWithoutRecursionContainsOnlyTheRequestedPage(): void {
		$this->createPages( [
			'Sender' => '[[Has target::Recipient]]',
		] );

		$this->assertSame(
			[ 'Sender' ],
			$this->getExportedSubjects( 'Sender', recursion: 0, backlinks: false )
		);
	}

	/**
	 * @param string[] $pages Wikitext by title
	 */
	private function createPages( array $pages ): void {
		foreach ( $pages as $title => $wikitext ) {
			$this->editPage( $title, $wikitext );
		}
	}

	/**
	 * @return string[] Names of the exported pages and subobjects, in the order of the export
	 */
	private function getExportedSubjects( string $title, int $recursion, bool $backlinks ): array {
		$rdf = $this->exportToRdf( $title, $recursion, $backlinks );

		return array_map( 'basename', $rdf->xpath( '//swivt:Subject/@rdf:about' ) );
	}

	private function exportToRdf( string $title, int $recursion, bool $backlinks ): SimpleXMLElement {
		return new SimpleXMLElement( $this->getExport( $title, $recursion, $backlinks, 'rdfxml' ) );
	}

	private function getExport( string $title, int $recursion, bool $backlinks, string $syntax ): string {
		ob_start();
		$this->printPages( $title, $recursion, $backlinks, $syntax );

		return ob_get_clean();
	}

	private function printPages( string $title, int $recursion, bool $backlinks, string $syntax ): void {
		$exporterFactory = new ExporterFactory();

		$exportController = $exporterFactory->newExportController(
			$syntax === 'turtle' ? $exporterFactory->newTurtleSerializer() : $exporterFactory->newRDFXMLSerializer()
		);

		$exportController->enableBacklinks( $backlinks );
		$exportController->printPages( [ $title ], $recursion );
	}

}
