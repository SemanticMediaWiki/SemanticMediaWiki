<?php

namespace SMW\Tests\Unit\Exporter\Serializer;

use PHPUnit\Framework\TestCase;
use SMW\Export\ExpData;
use SMW\Exporter\Element\ExpLiteral;
use SMW\Exporter\Element\ExpNsResource;
use SMW\Exporter\Serializer\TurtleSerializer;

/**
 * @covers \SMW\Exporter\Serializer\TurtleSerializer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class TurtleSerializerTest extends TestCase {

	public function testFlushContent_Empty() {
		$instance = new TurtleSerializer();
		$instance->startSerialization();
		$instance->finishSerialization();

		$this->assertStringContainsString(
			'@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#>',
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

		$instance = new TurtleSerializer();

		$instance->startSerialization();
		$instance->serializeExpData( $expData );
		$instance->finishSerialization();

		$this->assertStringContainsString(
			"ns:Mo:Foobar\n" .
			" 	ns:Lu:Li  \"Foo\"^^<Bar> .\n",
			$instance->flushContent()
		);
	}

	public function testListCanHoldResourcesAndExpData() {
		$this->assertMatchesRegularExpression(
			'/Foo:members\s+\(\s*Foo:Berlin\s+Foo:Paris\s*\)/',
			$this->serializeList( [
				$this->newResource( 'Berlin' ),
				new ExpData( $this->newResource( 'Paris' ) )
			] )
		);
	}

	public function testListSeparatesANameWithDataFromTheNextName() {
		$berlin = new ExpData( $this->newResource( 'Berlin' ) );
		$berlin->addPropertyObjectValue( $this->newResource( 'in' ), $this->newResource( 'Germany' ) );

		$this->assertMatchesRegularExpression(
			'/Foo:members\s+\(\s*Foo:Berlin\s+Foo:Paris\s*\)/',
			$this->serializeList( [ $berlin, new ExpData( $this->newResource( 'Paris' ) ) ] )
		);
	}

	private function serializeList( array $members ): string {
		$expData = new ExpData( $this->newResource( 'Cities' ) );
		$expData->addPropertyObjectValue( $this->newResource( 'members' ), ExpData::makeCollection( $members ) );

		$instance = new TurtleSerializer();
		$instance->startSerialization();
		$instance->serializeExpData( $expData );
		$instance->finishSerialization();

		return $instance->flushContent();
	}

	private function newResource( string $name ): ExpNsResource {
		return new ExpNsResource( $name, 'Bar', 'Foo' );
	}

}
