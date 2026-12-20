<?php

namespace SMW\Tests\Integration\MediaWiki\Import;

use ImportStringSource;
use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Query;
use SMW\Services\ServicesFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
use WikiImporter;

/**
 * Turns the concept into a redirect through WikiImporter, which importDump.php also uses, because it
 * does not run the RevisionFromEditComplete hook that deletes the cache of a concept saved by an edit.
 *
 * @covers \SMW\SQLStore\RedirectUpdater
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ConceptRedirectImportTest extends SMWIntegrationTestCase {

	public function testImportedRedirectKeepsTheConceptsCachedMembersOutOfTheTarget(): void {
		$redirected = $this->newConceptWithCachedMember( 'Redirected' );
		$target = $this->newConceptWithCachedMember( 'Target' );

		$this->newImporter( $redirected, "#REDIRECT [[{$target->getPrefixedText()}]]" )->doImport();
		TestEnvironment::executePendingDeferredUpdates();

		$this->assertSame( [ $this->memberTitle( 'Target' )->getPrefixedText() ], $this->queryMembersOf( $target ) );
	}

	public function testRedirectStoredByAnUpdateJobKeepsTheConceptsCachedMembersOutOfTheTarget(): void {
		$redirected = $this->newConceptWithCachedMember( 'Redirected' );
		$target = $this->newConceptWithCachedMember( 'Target' );

		$importer = $this->newImporter( $redirected, "#REDIRECT [[{$target->getPrefixedText()}]]" );
		$importer->setNoUpdates( true );
		$importer->doImport();
		ServicesFactory::getInstance()->newJobFactory()->newUpdateJob( $redirected )->run();
		TestEnvironment::executePendingDeferredUpdates();

		$this->assertSame( [ $this->memberTitle( 'Target' )->getPrefixedText() ], $this->queryMembersOf( $target ) );
	}

	public function testConceptImportedAfterARedirectToItIgnoresTheRedirectedConceptsCache(): void {
		$redirected = $this->newConceptWithCachedMember( 'Redirected' );
		$this->editPage( $this->memberTitle( 'Target' ), "[[Category:{$this->pageName( 'Target' )}]]" );
		$target = Title::newFromText( $this->pageName( 'Target' ), SMW_NS_CONCEPT );

		$this->newImporter( $redirected, "#REDIRECT [[{$target->getPrefixedText()}]]" )->doImport();
		$this->newImporter( $target, $this->conceptText( 'Target' ) )->doImport();
		TestEnvironment::executePendingDeferredUpdates();

		$this->assertSame( [ $this->memberTitle( 'Target' )->getPrefixedText() ], $this->queryMembersOf( $target ) );
	}

	private function newConceptWithCachedMember( string $name ): Title {
		$this->editPage( $this->memberTitle( $name ), "[[Category:{$this->pageName( $name )}]]" );

		$concept = Title::newFromText( $this->pageName( $name ), SMW_NS_CONCEPT );
		$this->editPage( $concept, $this->conceptText( $name ) );
		TestEnvironment::executePendingDeferredUpdates();

		$this->getStore()->refreshConceptCache( $concept );

		return $concept;
	}

	private function memberTitle( string $conceptName ): Title {
		return Title::newFromText( $this->pageName( "$conceptName member" ) );
	}

	private function conceptText( string $conceptName ): string {
		return "{{#concept: [[Category:{$this->pageName( $conceptName )}]] }}";
	}

	private function pageName( string $name ): string {
		return "{$this->getName( false )} $name";
	}

	private function newImporter( Title $page, string $text ): WikiImporter {
		$xml = <<<XML
			<mediawiki>
				<page>
					<title>{$page->getPrefixedText()}</title>
					<revision>
						<text>$text</text>
					</revision>
				</page>
			</mediawiki>
			XML;

		return $this->getServiceContainer()->getWikiImporterFactory()->getWikiImporter(
			new ImportStringSource( $xml ),
			$this->getTestSysop()->getAuthority()
		);
	}

	/**
	 * @return string[]
	 */
	private function queryMembersOf( Title $concept ): array {
		$query = new Query( new ConceptDescription( WikiPage::newFromTitle( $concept ) ) );

		return array_map(
			static fn ( WikiPage $member ): string => $member->getTitle()->getPrefixedText(),
			$this->getStore()->getQueryResult( $query )->getResults()
		);
	}

}
