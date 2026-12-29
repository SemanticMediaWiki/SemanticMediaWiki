<?php

namespace SMW\Tests\Integration\MediaWiki\Page\ListBuilder;

use DOMDocument;
use DOMXPath;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataValueFactory;
use SMW\MediaWiki\Page\ListBuilder\ValueListBuilder;
use SMW\PropertyRegistry;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as the store keeps the page of a predefined property under another key than the list does.
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @covers \SMW\MediaWiki\Page\ListBuilder\ValueListBuilder
 * @covers \SMW\SQLStore\EntityStore\PrefetchItemLookup
 * @covers \SMW\SQLStore\Lookup\MonolingualTextLookup
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class ValueListBuilderPredefinedPropertyIntegrationTest extends SMWIntegrationTestCase {

	private Property $property;

	protected function setUp(): void {
		parent::setUp();

		// The store keeps its entities between tests, so every test lists the pages of a property of its own
		$this->property = new Property( 'Listed_property_' . bin2hex( random_bytes( 4 ) ) );
	}

	public function testPropertyOfRemovedExtensionIsListedWithItsValue(): void {
		$this->store( new WikiPage( 'Annotated_page', NS_MAIN ), 'Value of annotated page' );
		$this->storePropertyOfRemovedExtension( 'Value of removed property' );
		$this->store( new WikiPage( 'Zebra_page', NS_MAIN ), 'Value of zebra page' );

		$this->assertEqualsCanonicalizing(
			[ 'Value of annotated page', 'Value of removed property', 'Value of zebra page' ],
			$this->getListedValues()
		);
	}

	public function testPropertyOfRemovedExtensionIsListedWithItsTextAndTheLanguage(): void {
		$this->editPage( $this->property->getDiWikiPage()->getTitle(), '[[Has type::Monolingual text]]' );
		$this->store( new WikiPage( 'Annotated_page', NS_MAIN ), 'Text of annotated page@en', 'Second text@en' );
		$this->storePropertyOfRemovedExtension( 'Text of removed property@en' );
		$this->store( new WikiPage( 'Modification_date', SMW_NS_PROPERTY ), 'Text of predefined property@en' );

		$this->assertEqualsCanonicalizing(
			[
				'Text of annotated page (en), Second text (en)',
				'Text of removed property (en)',
				'Text of predefined property (en)'
			],
			$this->getListedValues()
		);
	}

	public function testPredefinedPropertyAndItsSubobjectAreListedWithTheirOwnValues(): void {
		$semanticData = $this->newSemanticData(
			new WikiPage( 'Modification_date', SMW_NS_PROPERTY ),
			'Value of page'
		);

		$semanticData->addSubSemanticData( $this->newSemanticData(
			new WikiPage( 'Modification_date', SMW_NS_PROPERTY, '', 'Subobject' ),
			'Value of subobject'
		) );

		$this->getStore()->updateData( $semanticData );

		$this->assertSame(
			[ 'Value of page', 'Value of subobject' ],
			$this->getListedValues()
		);
	}

	public function testPredefinedPropertyLeavesValuesInTheirAnnotatedOrder(): void {
		$this->keepAnnotatedOrder();
		$this->store( new WikiPage( 'Annotated_page', NS_MAIN ), 'Zucchini', 'Apple', 'Mango' );
		$this->store( new WikiPage( 'Modification_date', SMW_NS_PROPERTY ), 'Mango', 'Zucchini', 'Apple' );

		$this->assertSame(
			[ 'Zucchini, Apple, Mango', 'Mango, Zucchini, Apple' ],
			$this->getListedValues()
		);
	}

	private function storePropertyOfRemovedExtension( string $value ): void {
		PropertyRegistry::getInstance()->registerProperty( '___REMOVED', '_txt', 'Removed property' );
		$this->store( new WikiPage( 'Removed_property', SMW_NS_PROPERTY ), $value );

		PropertyRegistry::clear();
	}

	private function keepAnnotatedOrder(): void {
		$this->editPage(
			Title::makeTitle( SMW_NS_SCHEMA, 'Profile:Annotated order' ),
			'{ "type": "PROPERTY_PROFILE_SCHEMA", "profile": { "sequence_map": true } }'
		);

		$this->editPage(
			$this->property->getDiWikiPage()->getTitle(),
			'[[Profile schema::Profile:Annotated order]]'
		);
	}

	private function store( WikiPage $subject, string ...$values ): void {
		$this->getStore()->updateData( $this->newSemanticData( $subject, ...$values ) );
	}

	private function newSemanticData( WikiPage $subject, string ...$values ): SemanticData {
		$semanticData = new SemanticData( $subject );

		foreach ( $values as $value ) {
			$semanticData->addDataValue(
				DataValueFactory::getInstance()->newDataValueByProperty( $this->property, $value, false, $subject )
			);
		}

		return $semanticData;
	}

	/**
	 * @return string[] What each row of the list shows as values, in the order shown
	 */
	private function getListedValues(): array {
		$document = new DOMDocument();

		$document->loadHTML(
			( new ValueListBuilder( $this->getStore() ) )->createHtml(
				$this->property,
				$this->property->getDiWikiPage(),
				[ 'limit' => 10 ]
			),
			LIBXML_NOERROR
		);

		$values = [];

		foreach ( ( new DOMXPath( $document ) )->query( '//div[contains( @class, "smwprops" )]' ) as $cell ) {
			// A "+" that links to Special:Browse follows each value
			$values[] = preg_replace( '/\s*\+/u', '', $cell->textContent );
		}

		return $values;
	}

}
