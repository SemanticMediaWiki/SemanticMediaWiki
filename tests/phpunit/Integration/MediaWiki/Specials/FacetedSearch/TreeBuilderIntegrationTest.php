<?php

namespace SMW\Tests\Integration\MediaWiki\Specials\FacetedSearch;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Localizer\Localizer;
use SMW\MediaWiki\Specials\FacetedSearch\TreeBuilder;
use SMW\PropertyRegistry;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as the store keeps the page of a predefined property under another key than the tree does.
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @covers \SMW\MediaWiki\Specials\FacetedSearch\TreeBuilder
 * @covers \SMW\SQLStore\EntityStore\PrefetchItemLookup
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class TreeBuilderIntegrationTest extends SMWIntegrationTestCase {

	public function testPredefinedPropertyWithLocalizedLabelIsPlacedBelowItsParent(): void {
		$this->setWikiLanguage( 'de' );
		$this->storeAsSubproperty( new WikiPage( 'Modification_date', SMW_NS_PROPERTY ), 'Parent_property' );

		$this->assertSame(
			'<ul><li>Parent property<ul class="child"><li>Zuletzt geändert</li></ul></li></ul>',
			$this->buildPropertyTree( 'Parent property', 'Zuletzt geändert' )
		);
	}

	private function setWikiLanguage( string $languageCode ): void {
		$this->setService(
			'ContentLanguage',
			$this->getServiceContainer()->getLanguageFactory()->getLanguage( $languageCode )
		);

		Localizer::clear();
		PropertyRegistry::clear();
	}

	private function storeAsSubproperty( WikiPage $subject, string $parent ): void {
		$semanticData = new SemanticData( $subject );
		$semanticData->addPropertyObjectValue( new Property( '_SUBP' ), new WikiPage( $parent, SMW_NS_PROPERTY ) );

		$this->getStore()->updateData( $semanticData );
	}

	private function buildPropertyTree( string ...$labels ): string {
		$items = [];
		$subjects = [];

		foreach ( $labels as $label ) {
			$items[$label] = "<li>$label</li>";
			$subjects[] = WikiPage::newFromText( $label, SMW_NS_PROPERTY );
		}

		$treeBuilder = new TreeBuilder( $this->getStore() );
		$treeBuilder->setNodes( $items );
		$treeBuilder->buildFrom( $subjects, TreeBuilder::TYPE_PROPERTY );

		return $treeBuilder->getTree();
	}

}
