<?php

namespace SMW\Tests\Integration\Protection;

use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\SMWDeclarativeHookReseater;

/**
 * Needs the database: pages are saved, protected and refreshed through the job queue as in a wiki, and the jobs run
 * in the request of a chosen user as MediaWiki runs them at the end of web requests.
 *
 * @covers \SMW\DataUpdater
 * @covers \SMW\MediaWiki\Hooks\PageSaveComplete
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class AnnotationDrivenProtectionTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgEditProtectionRight', 'smw-pageedit' );
		$this->reseatHookHandlers();
	}

	public function testTemplateEditByAnEditorLeavesThePageProtectionWhenTheRefreshRunsInAnAdminsRequest(): void {
		$page = $this->newSysopProtectedPageWithTemplate( __FUNCTION__ );

		$this->savePage( $page['template'], 'box {{#set:Is edit protected=false}}', $this->getTestUser()->getUser() );
		$this->runQueuedJobsInTheRequestOf( $this->getTestSysop()->getUser() );

		$this->assertSame( [ 'sysop' ], $this->editRestrictions( $page['page'] ) );
	}

	public function testTemplateEditByAnEditorLeavesUnprotectedAPageAnAdminSavedEarlierInTheSameProcess(): void {
		$editor = $this->getTestUser()->getUser();
		$page = $this->newPageWithTemplateSavedByAnAdmin( __FUNCTION__ );

		$this->savePage( $page['template'], 'box {{#set:Is edit protected=true}}', $editor );
		$this->runQueuedJobsInTheRequestOf( $editor );

		$this->assertSame( [], $this->editRestrictions( $page['page'] ) );
	}

	public function testAdminProtectingAPageIsNotUndoneByTheAnnotationOfATemplateItUses(): void {
		$sysop = $this->getTestSysop()->getUser();
		$page = $this->newPageWithTemplateSavedByAnAdmin( __FUNCTION__ );
		$this->savePage( $page['template'], 'box {{#set:Is edit protected=false}}', $this->getTestUser()->getUser() );
		$this->runQueuedJobsInTheRequestOf( $this->getTestUser()->getUser() );

		$this->protect( $page['page'], $sysop );

		$this->assertSame( [ 'sysop' ], $this->editRestrictions( $page['page'] ) );
	}

	public function testAdminMovingAPageIsNotUndoneByTheAnnotationOfATemplateItUses(): void {
		$sysop = $this->getTestSysop()->getUser();
		$page = $this->newSysopProtectedPageWithTemplate( __FUNCTION__ );
		$this->savePage( $page['template'], 'box {{#set:Is edit protected=false}}', $this->getTestUser()->getUser() );
		$this->runQueuedJobsInTheRequestOf( $this->getTestUser()->getUser() );
		$target = $this->getNonexistingTestPage( 'Moved protected page ' . __FUNCTION__ )->getTitle();

		$this->move( $page['page'], $target, $sysop );

		$this->assertSame( [ 'sysop' ], $this->editRestrictions( $target ) );
	}

	public function testSavingAPageAnnotatedAsEditProtectedProtectsItWhenTheEditorHoldsTheRight(): void {
		$sysop = $this->getTestSysop()->getUser();
		$page = $this->getNonexistingTestPage( 'Annotated as edit protected ' . __FUNCTION__ )->getTitle();

		$this->savePage( $page, 'content [[Is edit protected::true]]', $sysop );
		$this->runQueuedJobsInTheRequestOf( $sysop );

		$this->assertSame( [ 'smw-pageedit' ], $this->editRestrictions( $page ) );
	}

	public function testNullEditByAnAdminAppliesTheAnnotationATemplateAddsToThePage(): void {
		$sysop = $this->getTestSysop()->getUser();
		$page = $this->newSysopProtectedPageWithTemplate( __FUNCTION__ );
		$this->savePage( $page['template'], 'box {{#set:Is edit protected=false}}', $this->getTestUser()->getUser() );
		$this->runQueuedJobsInTheRequestOf( $this->getTestUser()->getUser() );

		$this->savePage( $page['page'], $page['text'], $sysop );
		$this->runQueuedJobsInTheRequestOf( $sysop );

		$this->assertSame( [], $this->editRestrictions( $page['page'] ) );
	}

	/**
	 * @return array{page: Title, template: Title, text: string}
	 */
	private function newSysopProtectedPageWithTemplate( string $name ): array {
		$sysop = $this->getTestSysop()->getUser();
		$page = $this->newPageWithTemplateSavedByAnAdmin( $name );
		$this->protect( $page['page'], $sysop );

		return $page;
	}

	private function protect( Title $title, User $sysop ): void {
		RequestContext::getMain()->setUser( $sysop );
		$cascade = false;
		$this->getServiceContainer()->getWikiPageFactory()->newFromTitle( $title )->doUpdateRestrictions(
			[ 'edit' => 'sysop', 'move' => 'sysop' ],
			[ 'edit' => 'infinity', 'move' => 'infinity' ],
			$cascade,
			'Protected by an admin',
			$sysop
		);
		DeferredUpdates::doUpdates();
		$this->runQueuedJobsInTheRequestOf( $sysop );
	}

	/**
	 * @return array{page: Title, template: Title, text: string}
	 */
	private function newPageWithTemplateSavedByAnAdmin( string $name ): array {
		$sysop = $this->getTestSysop()->getUser();
		$template = $this->getNonexistingTestPage( Title::makeTitle( NS_TEMPLATE, 'Protection box ' . $name ) )->getTitle();
		$page = $this->getNonexistingTestPage( 'Uses the protection box ' . $name )->getTitle();
		$text = '{{' . $template->getPrefixedText() . '}} protected content';

		$this->savePage( $template, 'box', $sysop );
		$this->savePage( $page, $text, $sysop );

		return [ 'page' => $page, 'template' => $template, 'text' => $text ];
	}

	private function move( Title $from, Title $to, User $sysop ): void {
		RequestContext::getMain()->setUser( $sysop );
		$this->getServiceContainer()->getMovePageFactory()->newMovePage( $from, $to )->move( $sysop, 'Moved by an admin', false );
		DeferredUpdates::doUpdates();
		$this->runQueuedJobsInTheRequestOf( $sysop );
	}

	private function savePage( Title $title, string $text, User $user ): void {
		RequestContext::getMain()->setUser( $user );
		$this->editPage( $title, $text, '', NS_MAIN, $user );
		DeferredUpdates::doUpdates();
	}

	private function runQueuedJobsInTheRequestOf( User $user ): void {
		RequestContext::getMain()->setUser( $user );
		$this->runJobs( [ 'minJobs' => 0 ] );
	}

	/**
	 * @return string[]
	 */
	private function editRestrictions( Title $title ): array {
		$restrictionStore = $this->getServiceContainer()->getRestrictionStore();
		$restrictionStore->flushRestrictions( $title );

		return $restrictionStore->getRestrictions( $title, 'edit' );
	}

	private function reseatHookHandlers(): void {
		( new SMWDeclarativeHookReseater(
			$this->getServiceContainer()->getHookContainer()
		) )->reseatDeclarativeHandlers();
	}

}
