<?php

namespace SMW\Tests\Integration\Maintenance;

use SMW\DataItems\Blob;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\SQLStore\SQLStore;
use SMW\StoreFactory;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as the rebuild compares the entity table with the property tables.
 *
 * @covers \SMW\SQLStore\Rebuilder\Rebuilder
 * @covers \SMW\SQLStore\PropertyTableIdReferenceFinder
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class RebuildDataDisabledNamespaceTest extends SMWIntegrationTestCase {

	public function testRebuildRemovesThePropertyRowsOfAPageInADisabledNamespace(): void {
		$page = new WikiPage( 'Page_with_data', NS_HELP );
		$this->storeText( $page );
		$id = $this->findId( $page );

		$this->disableHelpNamespace();
		$this->rebuild( $id );

		$this->assertNull( $this->findId( $page ) );
		$this->assertSame( 0, $this->countRows( $this->newTextProperty(), 's_id', $id ) );
	}

	public function testRebuildRemovesTheRowsThatLinkToARemovedPage(): void {
		$value = new WikiPage( 'Value_of_disabled_page', NS_HELP );
		$this->storeLink( new WikiPage( 'Disabled_page_with_link', NS_HELP ), $value );
		$id = $this->findId( $value );

		$this->disableHelpNamespace();
		$this->rebuild( $id );

		$this->assertNull( $this->findId( $value ) );
		$this->assertSame( 0, $this->countRows( $this->newPageProperty(), 'o_id', $id ) );
	}

	public function testOwnLinkDoesNotHideTheLinkFromAnEnabledPage(): void {
		$value = new WikiPage( 'Value_with_link', NS_HELP );
		$this->storeLink( $value, new WikiPage( 'Anything', NS_MAIN ) );
		$this->storeLink( new WikiPage( 'Enabled_page_linking_back', NS_MAIN ), $value );
		$id = $this->findId( $value );

		$this->disableHelpNamespace();
		$this->rebuild( $id );

		$this->assertSame( $id, $this->findId( $value ) );
	}

	public function testLinkFromADisabledPageDoesNotHideTheLinkFromAnEnabledPage(): void {
		$value = new WikiPage( 'Shared_value', NS_HELP );
		$this->storeLink( new WikiPage( 'First_disabled_page', NS_HELP ), $value );
		$this->storeLink( new WikiPage( 'Second_enabled_page', NS_MAIN ), $value );
		$this->storeLink( new WikiPage( 'Third_disabled_page', NS_HELP ), $value );
		$id = $this->findId( $value );

		$this->disableHelpNamespace();
		$this->rebuild( $id );

		$this->assertSame( $id, $this->findId( $value ) );
	}

	public function testRebuildKeepsTheTargetOfARedirect(): void {
		$target = new WikiPage( 'Redirect_target', NS_HELP );
		$this->storeText( $target );
		$this->storeValue( new WikiPage( 'Redirect', NS_MAIN ), new Property( '_REDI' ), $target );
		$id = $this->findId( $target );

		$this->disableHelpNamespace();
		$this->rebuild( $id );

		$this->assertSame( $id, $this->findId( $target ) );
	}

	public function testRebuildKeepsAPropertyThatAnEnabledPageUses(): void {
		$this->storeLink( new WikiPage( 'Page_using_property', NS_MAIN ), new WikiPage( 'Any_value', NS_MAIN ) );
		$property = $this->newPageProperty()->getDiWikiPage();
		$id = $this->findId( $property );

		$this->rebuild( $id );

		$this->assertSame( $id, $this->findId( $property ) );
	}

	public function testRebuildRemovesAPageWhenNoNamespaceIsEnabled(): void {
		$page = new WikiPage( 'Page_without_enabled_namespace', NS_HELP );
		$this->storeText( $page );
		$id = $this->findId( $page );

		$this->setSemanticNamespaces( [ NS_HELP => false ] );
		$this->rebuild( $id );

		$this->assertNull( $this->findId( $page ) );
	}

	public function testRemovedValueCanBecomeAValueAgainLaterInTheSameRun(): void {
		$value = new WikiPage( 'Later_value', NS_HELP );
		$this->storeLink( new WikiPage( 'Disabled_page', NS_HELP ), $value );
		$removedId = $this->findId( $value );

		$this->disableHelpNamespace();
		$this->rebuild( $removedId );
		$this->storeLink( new WikiPage( 'Page_linking_later', NS_MAIN ), $value );

		$this->assertSame( 1, $this->countRows( $this->newPageProperty(), 'o_id', (int)$this->findId( $value ) ) );
	}

	private function disableHelpNamespace(): void {
		$this->setSemanticNamespaces( [ NS_HELP => false ] + $GLOBALS['smwgNamespacesWithSemanticLinks'] );
	}

	/**
	 * @param array<int, bool> $namespaces
	 */
	private function setSemanticNamespaces( array $namespaces ): void {
		$this->testEnvironment->addConfiguration( 'smwgNamespacesWithSemanticLinks', $namespaces );
		$this->testEnvironment->resetMediaWikiService( 'SMW.NamespaceExaminer' );

		// The store keeps services that hold the earlier setting
		StoreFactory::clear();
	}

	private function rebuild( int $id ): void {
		$this->getStore()->refreshData( $id, 1, false, false )->rebuild( $id );
	}

	private function storeText( WikiPage $subject ): void {
		$this->storeValue( $subject, $this->newTextProperty(), new Blob( 'Some text' ) );
	}

	private function storeLink( WikiPage $subject, WikiPage $value ): void {
		$this->storeValue( $subject, $this->newPageProperty(), $value );
	}

	private function storeValue( WikiPage $subject, Property $property, DataItem $value ): void {
		$semanticData = new SemanticData( $subject );
		$semanticData->addPropertyObjectValue( $property, $value );
		$this->getStore()->updateData( $semanticData );
	}

	private function countRows( Property $property, string $field, int $id ): int {
		return $this->getDb()->newSelectQueryBuilder()
			->select( $field )
			->from( $this->getStore()->findPropertyTableID( $property ) )
			->where( [ $field => $id ] )
			->caller( __METHOD__ )
			->fetchRowCount();
	}

	private function findId( WikiPage $page ): ?int {
		$id = $this->getDb()->newSelectQueryBuilder()
			->select( 'smw_id' )
			->from( SQLStore::ID_TABLE )
			->where( [ 'smw_title' => $page->getDBkey(), 'smw_namespace' => $page->getNamespace() ] )
			->caller( __METHOD__ )
			->fetchField();

		return $id === false ? null : (int)$id;
	}

	private function newTextProperty(): Property {
		return new Property( '_ERRT' );
	}

	private function newPageProperty(): Property {
		return new Property( 'Has_disabled_namespace_link' );
	}

}
