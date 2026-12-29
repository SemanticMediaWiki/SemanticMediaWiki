<?php

namespace SMW\Tests\Unit\Exporter\Serializer;

use PHPUnit\Framework\TestCase;
use SMW\Export\ExpData;
use SMW\Exporter\Element\ExpLiteral;
use SMW\Exporter\Element\ExpNsResource;
use SMW\Exporter\Serializer\RDFXMLSerializer;

/**
 * @covers \SMW\Exporter\Serializer\RDFXMLSerializer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class RDFXMLSerializerTest extends TestCase {

	public function testFlushContent_Empty() {
		$instance = new RDFXMLSerializer();
		$instance->startSerialization();
		$instance->finishSerialization();

		$this->assertStringContainsString(
			'<?xml version="1.0" encoding="UTF-8"?>',
			$instance->flushContent()
		);
	}

	public function testFlushContent_EmptyElement() {
		$expData = new ExpData(
			new ExpNsResource( 'Foobar', 'Bar', 'Mo', null )
		);

		$instance = new RDFXMLSerializer();

		$instance->startSerialization();
		$instance->serializeExpData( $expData );
		$instance->finishSerialization();

		$this->assertStringContainsString(
			'<rdf:Resource rdf:about="BarFoobar" />',
			$instance->flushContent()
		);
	}

	public function testFlushContent_SingleElement() {
		$expData = new ExpData(
			new ExpNsResource( 'Foobar', 'Bar', 'ns:Mo', null )
		);

		$expData->addPropertyObjectValue(
			new ExpNsResource( 'Li', 'La', 'ns:Lu', null ),
			new ExpLiteral( 'Foo', 'Bar' )
		);

		$instance = new RDFXMLSerializer();

		$instance->startSerialization();
		$instance->serializeExpData( $expData );
		$instance->finishSerialization();

		$this->assertStringContainsString(
			"	<rdf:Resource rdf:about=\"BarFoobar\">\n" .
			"		<ns:Lu:Li rdf:datatype=\"Bar\">Foo</ns:Lu:Li>\n" .
			"	</rdf:Resource>\n" .
			"	<owl:DatatypeProperty rdf:about=\"LaLi\" />\n",
			$instance->flushContent()
		);
	}

	public function testClassDeclarationEscapesUri() {
		$rdfType = new ExpNsResource( 'type', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#', 'rdf' );

		$expData = new ExpData(
			new ExpNsResource( 'Foo', 'http://example.org/id/', 'wiki' )
		);

		$expData->addPropertyObjectValue(
			$rdfType,
			new ExpNsResource( 'Subject', 'http://semantic-mediawiki.org/swivt/1.0#', 'swivt' )
		);

		$expData->addPropertyObjectValue(
			$rdfType,
			new ExpNsResource( 'Person', 'http://example.net/onto?v=1&ns=', 'onto' )
		);

		$instance = new RDFXMLSerializer();

		$instance->startSerialization();
		$instance->serializeExpData( $expData );
		$instance->finishSerialization();

		$this->assertStringContainsString(
			'<owl:Class rdf:about="http://example.net/onto?v=1&amp;ns=Person" />',
			$instance->flushContent()
		);
	}

}
