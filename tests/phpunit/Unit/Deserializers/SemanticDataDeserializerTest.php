<?php

namespace SMW\Tests\Unit\Deserializers;

use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\DataModel\SemanticData;
use SMW\Deserializers\SemanticDataDeserializer;
use SMW\Exception\DataItemDeserializationException;

/**
 * @covers \SMW\Deserializers\SemanticDataDeserializer
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class SemanticDataDeserializerTest extends TestCase {

	public function testCanConstructor() {
		$this->assertInstanceOf(
			SemanticDataDeserializer::class,
			new SemanticDataDeserializer()
		);
	}

	public function testDeserializerInvalidVersionThrowsException() {
		$instance = new SemanticDataDeserializer();

		$this->expectException( OutOfBoundsException::class );

		$instance->deserialize(
			[ 'version' => 'Foo' ]
		);
	}

	public function testDeserializerForInvalidSubjectThrowsException() {
		$instance = new SemanticDataDeserializer();

		$this->expectException( DataItemDeserializationException::class );

		$instance->deserialize(
			[ 'subject' => '--#Foo' ]
		);
	}

	public function testDeserializerForMissingSubjectThrowsException() {
		$instance = new SemanticDataDeserializer();

		$this->expectException( RuntimeException::class );
		$instance->deserialize( [] );
	}

	public function testDeserializerForEmptyData() {
		$instance = new SemanticDataDeserializer();

		$this->assertInstanceOf(
			SemanticData::class,
			$instance->deserialize( [ 'subject' => 'Foo#0##' ] )
		);
	}

}
