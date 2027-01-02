<?php

namespace SMW\Tests\Integration\MediaWiki\Hooks;

use MediaWiki\Content\WikitextContent;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Deferred\LinksUpdate\LinksUpdate;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;
use RefreshLinksJob;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage as WikiPageItem;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\WebRequestsTrait;
use WikiPage;

/**
 * Needs the database: follows saves and jobs through MediaWiki's links update to the stored values.
 *
 * @covers \SMW\MediaWiki\Hooks\LinksUpdateComplete
 * @covers \SMW\MediaWiki\Hooks\PageSaveComplete
 * @covers \SMW\Protection\SavedRevisions
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class NullEditDataUpdateTest extends SMWIntegrationTestCase {

	use WebRequestsTrait;

	private const COPYING_THE_SOURCE = '{{#set: Null edit copy={{#show: Null edit source |?Null edit value |link=none }} }}';

	public function testNullEditStoresTheValuesThePageHasNow(): void {
		$page = $this->createPageWithAnOutdatedCopy( 'Null edit page' );

		$this->editInWebRequest( $page, self::COPYING_THE_SOURCE );

		$this->assertSame( [ 'New' ], $this->storedCopy( $page ) );
	}

	public function testJobRepeatingTheUpdateOfAnEditIsSkipped(): void {
		$page = $this->createPageWithAnOutdatedCopy( 'Null edit repeated update' );

		RefreshLinksJob::newPrioritized( $page->getTitle(), [ 'useRecursiveLinksUpdate' => true ] )->run();
		DeferredUpdates::doUpdates();

		$this->assertSame( [ 'Old' ], $this->storedCopy( $page ) );
	}

	public function testLateUpdateOfANullEditKeepsTheDataOfANewerRevision(): void {
		$page = $this->getNonexistingTestPage( 'Null edit overtaken' );
		$this->editInWebRequest( $page, '[[Null edit copy::Old]]' );
		$savedAgain = $page->getRevisionRecord();
		$this->editInWebRequest( $page, '[[Null edit copy::New]]' );

		$this->runLateLinksUpdate( $page, $savedAgain, '[[Null edit copy::Old]]', false );

		$this->assertSame( [ 'New' ], $this->storedCopy( $page ) );
	}

	public function testLateUpdateOfAnEditKeepsTheDataStoredSince(): void {
		$page = $this->getNonexistingTestPage( 'Null edit late edit' );
		$this->editInWebRequest( $page, '[[Null edit copy::New]]' );

		$this->runLateLinksUpdate( $page, $page->getRevisionRecord(), '[[Null edit copy::Old]]', true );

		$this->assertSame( [ 'New' ], $this->storedCopy( $page ) );
	}

	public function testNullEditOfASchemaDoesNotStartChangePropagation(): void {
		$schema = '{ "type": "PROPERTY_PROFILE_SCHEMA", "profile": { "sequence_map": true } }';
		$page = $this->getNonexistingTestPage( Title::makeTitle( SMW_NS_SCHEMA, 'Profile:Null edit' ) );
		$propagations = $this->getServiceContainer()->getJobQueueGroup()->get( 'smw.changePropagationDispatch' );
		$this->editInWebRequest( $page, $schema );
		$this->assertSame( 1, $propagations->getSize() );
		$this->runJobs();

		$this->editInWebRequest( $page, $schema );

		$this->assertSame( 0, $propagations->getSize() );
	}

	/**
	 * The update of a save in this request, which runs after the data that the page has by now was stored
	 */
	private function runLateLinksUpdate( WikiPage $page, RevisionRecord $revision, string $rendered, bool $recursive ): void {
		$services = $this->getServiceContainer();
		$parserOutput = $services->getContentRenderer()->getParserOutput( new WikitextContent( $rendered ), $page->getTitle() );
		$services->getService( 'SMW.SavedRevisions' )->add( $revision->getId(), $this->getTestUser()->getUser() );

		$linksUpdate = new LinksUpdate( $page->getTitle(), $parserOutput, $recursive );
		$linksUpdate->setRevisionRecord( $revision );
		$services->getHookContainer()->run( 'LinksUpdateComplete', [ $linksUpdate, null ] );
		DeferredUpdates::doUpdates();
	}

	private function createPageWithAnOutdatedCopy( string $name ): WikiPage {
		$source = $this->getNonexistingTestPage( 'Null edit source' );
		$this->editInWebRequest( $source, '[[Null edit value::Old]]' );

		$page = $this->getNonexistingTestPage( $name );
		$this->editInWebRequest( $page, self::COPYING_THE_SOURCE );
		$this->assertSame( [ 'Old' ], $this->storedCopy( $page ) );

		$this->editInWebRequest( $source, '[[Null edit value::New]]' );

		return $page;
	}

	/**
	 * @return string[]
	 */
	private function storedCopy( WikiPage $page ): array {
		$store = $this->getStore();
		$store->clear();

		return array_map(
			static fn ( WikiPageItem $value ): string => $value->getTitle()->getText(),
			$store->getPropertyValues( WikiPageItem::newFromTitle( $page->getTitle() ), new Property( 'Null_edit_copy' ) )
		);
	}

}
