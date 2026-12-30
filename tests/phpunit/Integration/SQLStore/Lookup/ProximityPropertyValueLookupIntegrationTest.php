<?php

namespace SMW\Tests\Integration\SQLStore\Lookup;

use SMW\DataItems\GeoCoord;
use SMW\DataItems\Property;
use SMW\RequestOptions;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\UtilityFactory;

/**
 * @covers \SMW\SQLStore\Lookup\ProximityPropertyValueLookup
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class ProximityPropertyValueLookupIntegrationTest extends SMWIntegrationTestCase {

	private $subject;

	protected function tearDown(): void {
		if ( $this->subject !== null ) {
			UtilityFactory::getInstance()->newPageDeleter()->doDeletePoolOfPages( [ $this->subject ] );
		}

		parent::tearDown();
	}

	public function testEmptySearchListsAllCoordinates(): void {
		$property = $this->storePropertyWithTwoCoordinates( __METHOD__ );

		$this->assertSame( [ '48.75,2.5', '52.5,13.25' ], $this->findValues( $property, '' ) );
	}

	public function testFindsCoordinatesByPartOfTheValue(): void {
		$property = $this->storePropertyWithTwoCoordinates( __METHOD__ );

		$this->assertSame( [ '52.5,13.25' ], $this->findValues( $property, '13.2' ) );
	}

	private function storePropertyWithTwoCoordinates( string $page ): Property {
		$property = new Property( 'ProximityCoordinates' );
		$property->setPropertyValueType( '_geo' );

		$semanticData = UtilityFactory::getInstance()->newSemanticDataFactory()->newEmptySemanticData( $page );
		$this->subject = $semanticData->getSubject();

		$semanticData->addPropertyObjectValue( $property, new GeoCoord( 52.5, 13.25 ) );
		$semanticData->addPropertyObjectValue( $property, new GeoCoord( 48.75, 2.5 ) );

		$this->getStore()->updateData( $semanticData );

		return $property;
	}

	private function findValues( Property $property, string $search ): array {
		$options = new RequestOptions();
		$options->setLimit( 10 );
		$options->sort = 'asc';

		return $this->getStore()->service( 'ProximityPropertyValueLookup' )->lookup( $property, $search, $options );
	}

}
