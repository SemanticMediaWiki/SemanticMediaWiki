<?php

namespace SMW\Tests\Integration\Query\ResultPrinters;

use SimpleXMLElement;
use SMW\Query\QueryProcessor;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;

/**
 * Needs stored pages, because the store looks up what an inverse property
 * prints. JSONScript only compares strings, which do not show the page that a
 * statement belongs to.
 *
 * @covers \SMW\Query\ResultPrinters\RdfResultPrinter
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class RdfResultPrinterInversePropertyTest extends SMWIntegrationTestCase {

	public function testInversePropertyIsExportedForThePagesThatItPrints() {
		$this->editPage( 'Berlin', '[[Has country::Germany]]' );
		$this->editPage( 'Hamburg', '[[Has country::Germany]]' );
		$this->editPage( 'Germany', 'A country' );

		$rdf = $this->export( '[[Germany]]', '?-Has country' );

		$this->assertEqualsCanonicalizing(
			[ 'Berlin -> Germany', 'Hamburg -> Germany' ],
			$this->getStatements( $rdf, 'property:Has_country' )
		);
	}

	public function testPageThatAnInversePropertyPrintsHasItsLabel() {
		$this->editPage( 'Rome', '[[Has country::Italy]]' );
		$this->editPage( 'Italy', 'A country' );

		$rdf = $this->export( '[[Italy]]', '?-Has country' );

		$this->assertEqualsCanonicalizing(
			[ 'Italy', 'Rome' ],
			array_map( 'strval', $rdf->xpath( '//rdfs:label' ) )
		);
	}

	public function testPageThatTwoInversePropertiesPrintKeepsBothStatements() {
		$this->editPage( 'Vienna', '[[Has country::Austria]] [[Has region::Austria]]' );
		$this->editPage( 'Austria', 'A country' );

		$rdf = $this->export( '[[Austria]]', '?-Has country', '?-Has region' );

		$this->assertSame( [ 'Vienna -> Austria' ], $this->getStatements( $rdf, 'property:Has_country' ) );
		$this->assertSame( [ 'Vienna -> Austria' ], $this->getStatements( $rdf, 'property:Has_region' ) );
	}

	public function testPageInPropertyNamespaceThatIsNoPropertyIsExported() {
		$this->editPage( 'Property:-Has capital', '[[Has country::Portugal]]' );
		$this->editPage( 'Portugal', 'A country' );

		$rdf = $this->export( '[[Portugal]]', '?-Has country' );

		$this->assertSame(
			[ 'Property-3A-2DHas_capital -> Portugal' ],
			$this->getStatements( $rdf, 'property:Has_country' )
		);
	}

	public function testRecordFieldThatAnInversePropertyPrintsIsNotExported() {
		$this->editPage( 'Property:Has name', '[[Has type::Text]]' );
		$this->editPage( 'Property:Has age', '[[Has type::Number]]' );
		$this->editPage( 'Property:Has person', '[[Has type::Record]] [[Has fields::Has name;Has age]]' );
		TestEnvironment::executePendingDeferredUpdates();

		$this->editPage( 'Lisbon', '[[Has person::Alice;5]] [[Has name::Bob]]' );

		$rdf = $this->export( '[[Has name::Alice]]', '?-Has person', '+index=1' );

		$this->assertSame( [], $this->getStatements( $rdf, 'property:Has_person' ) );
	}

	public function testPropertyBesideAnInverseOneIsExportedForTheResultPage() {
		$this->editPage( 'Paris', '[[Has country::France]]' );
		$this->editPage( 'France', '[[Has capital::Paris]]' );

		$rdf = $this->export( '[[France]]', '?-Has country', '?Has capital' );

		$this->assertSame(
			[ 'France -> Paris' ],
			$this->getStatements( $rdf, 'property:Has_capital' )
		);
	}

	private function export( string ...$parameters ): SimpleXMLElement {
		TestEnvironment::executePendingDeferredUpdates();

		[ $query, $params ] = QueryProcessor::getQueryAndParamsFromFunctionParams(
			[ ...$parameters, 'format=rdf' ],
			SMW_OUTPUT_FILE,
			QueryProcessor::SPECIAL_PAGE,
			false
		);

		return new SimpleXMLElement(
			QueryProcessor::getResultFromQuery( $query, $params, SMW_OUTPUT_FILE, QueryProcessor::SPECIAL_PAGE )
		);
	}

	private function getStatements( SimpleXMLElement $rdf, string $property ): array {
		return array_map(
			static fn ( SimpleXMLElement $statement ): string =>
				basename( $statement->xpath( '../@rdf:about' )[0] ) . ' -> ' .
				basename( $statement->xpath( '@rdf:resource' )[0] ),
			$rdf->xpath( "//$property" )
		);
	}

}
