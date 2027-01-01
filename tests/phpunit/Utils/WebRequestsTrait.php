<?php

namespace SMW\Tests\Utils;

use MediaWiki\Api\ApiMain;
use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\PageIdentity;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;
use SMW\Listener\EventListener\EventHandler;
use SMW\Services\ServicesFactory as ApplicationFactory;
use Wikimedia\Rdbms\IDBAccessObject;
use WikiPage;

/**
 * The requests of a wiki, for integration tests that extend SMWIntegrationTestCase
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
trait WebRequestsTrait {

	/**
	 * A change of configuration replaces MediaWiki's services
	 */
	private function useReplacedServices(): void {
		$this->reseatHookHandlers();

		// Its listeners hold the services of the test that first dispatched an event, including an EntityCache other
		// than the one this test reads
		EventHandler::clear();

		// The tests run with a query result cache, which keeps results from before the change a test makes
		ApplicationFactory::getInstance()->getResultCache()->disableCache();
	}

	private function reseatHookHandlers(): void {
		( new SMWDeclarativeHookReseater(
			MediaWikiServices::getInstance()->getHookContainer()
		) )->reseatDeclarativeHandlers();
	}

	/**
	 * Deferred updates wait for the end of a web request, and those of its response come first
	 */
	private function purgeUntilTheResponse( PageIdentity ...$pages ): void {
		$updatesWait = DeferredUpdates::preventOpportunisticUpdates();

		foreach ( $pages as $page ) {
			$this->newWikiPage( $page )->doPurge();
		}

		unset( $updatesWait );

		DeferredUpdates::doUpdates( DeferredUpdates::PRESEND );
	}

	/**
	 * What api.php?action=purge&forcelinkupdate=1 does, as the purge of a page with outdated query results does
	 */
	private function purgeWithLinksUpdateUntilTheResponse( PageIdentity ...$pages ): void {
		$titleFormatter = $this->getServiceContainer()->getTitleFormatter();
		$titles = array_map( static fn ( PageIdentity $page ): string => $titleFormatter->getPrefixedText( $page ), $pages );
		$context = new RequestContext();
		$context->setRequest( new FauxRequest(
			[ 'action' => 'purge', 'titles' => implode( '|', $titles ), 'forcelinkupdate' => true ],
			true
		) );
		$context->setUser( $this->getTestSysop()->getUser() );

		$updatesWait = DeferredUpdates::preventOpportunisticUpdates();
		( new ApiMain( $context, true ) )->execute();
		unset( $updatesWait );

		DeferredUpdates::doUpdates( DeferredUpdates::PRESEND );
	}

	private function finishTheRequest(): void {
		DeferredUpdates::doUpdates( DeferredUpdates::POSTSEND );
	}

	private function countParses( int &$parses ): void {
		$this->setTemporaryHook( 'ContentAlterParserOutput', static function () use ( &$parses ): void {
			$parses++;
		}, false );
	}

	private function parsesToView( PageIdentity $page ): int {
		$parses = 0;
		$this->countParses( $parses );

		$this->view( $page );

		return $parses;
	}

	private function viewText( PageIdentity $page ): string {
		return $this->view( $page )->getContentHolderText();
	}

	/**
	 * A view is a request of its own, which starts without the caches this one filled
	 */
	private function view( PageIdentity $page ): ParserOutput {
		$this->getStore()->clear();
		$viewedPage = $this->viewedPage( $page );

		return $this->getServiceContainer()->getParserOutputAccess()
			->getParserOutput( $viewedPage, $this->readerOptions() )
			->getValue();
	}

	private function readerOptions(): ParserOptions {
		return ParserOptions::newFromContext( RequestContext::getMain() );
	}

	private function viewedPage( PageIdentity $page ): WikiPage {
		$viewedPage = $this->newWikiPage( $page );
		$viewedPage->loadPageData( IDBAccessObject::READ_LATEST );
		$this->getServiceContainer()->resetServiceForTesting( 'ParserOutputAccess' );

		return $viewedPage;
	}

	/**
	 * Without the state that a WikiPage it is given gathered, which WikiPageFactory::newFromTitle() returns as it is
	 */
	private function newWikiPage( PageIdentity $page ): WikiPage {
		return $this->getServiceContainer()->getWikiPageFactory()->newFromTitle( Title::newFromPageReference( $page ) );
	}

	/**
	 * Deferred updates wait for the end of a web request
	 */
	private function editInWebRequest( WikiPage $page, string $text ): void {
		$updatesWait = DeferredUpdates::preventOpportunisticUpdates();
		$this->editPage( $page, $text );
		unset( $updatesWait );

		DeferredUpdates::doUpdates( DeferredUpdates::PRESEND );
		$this->finishTheRequest();
	}

}
