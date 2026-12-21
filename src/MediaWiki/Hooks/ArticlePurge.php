<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Page\Hook\ArticlePurgeHook;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\EventDispatcher\EventDispatcher;
use SMW\MediaWiki\Jobs\ContentParserFactory;
use SMW\MediaWiki\Jobs\ParserDataFactory;
use SMW\MediaWiki\PurgedPages;
use SMW\MediaWiki\RevisionGuard;
use SMW\NamespaceExaminer;
use SMW\ParserData;
use SMW\Settings;
use SMW\Store;

/**
 * A function hook being executed before running "&action=purge"
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/ArticlePurge
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class ArticlePurge implements ArticlePurgeHook {

	/**
	 * @deprecated since 7.5.0, a purge no longer leaves an entry in this cache namespace
	 */
	const CACHE_NAMESPACE = 'smw:arc';

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly Store $store,
		private readonly ContentParserFactory $contentParserFactory,
		private readonly ParserDataFactory $parserDataFactory,
		private readonly NamespaceExaminer $namespaceExaminer,
		private readonly RevisionGuard $revisionGuard,
		private readonly PurgedPages $purgedPages,
		private readonly Settings $settings,
		private readonly EventDispatcher $eventDispatcher,
	) {
	}

	/**
	 * @since 7.0.0
	 */
	public function onArticlePurge( $wikiPage ) {
		$title = $wikiPage->getTitle();

		if ( $this->settings->get( 'smwgAutoRefreshOnPurge' ) && $this->hasRefreshableData( $title ) ) {
			$this->purgedPages->add( $title );

			// Not queued: the purging request expects the refreshed data, and a long-running job
			// runner can keep selecting a revision approved before it (SemanticApprovedRevs)
			DeferredUpdates::addCallableUpdate( fn () => $this->refreshData( $title ) );
		}

		if ( $this->settings->get( 'smwgQueryResultCacheRefreshOnPurge' ) ) {
			$this->invalidateResultCache( $title );
		}

		$context = [
			'context' => 'ArticlePurge',
			'title' => $title
		];

		$this->eventDispatcher->dispatch( 'InvalidateEntityCache', $context );

		return true;
	}

	private function hasRefreshableData( Title $title ): bool {
		// Storing a schema starts change propagation to every page that uses it, which
		// a purge, open to everyone, must not trigger
		return $title->getArticleID() > 0
			&& $this->namespaceExaminer->isSemanticEnabled( $title->getNamespace() )
			&& $title->getNamespace() !== SMW_NS_SCHEMA;
	}

	/**
	 * Has the data of the page's own revision stored, which no later parse of the title
	 * is guaranteed to render
	 */
	private function refreshData( Title $title ): void {
		$parserData = $this->newParserData( $title, $this->revisionGuard->getRevision( $title, null ) );

		if ( $parserData === null ) {
			return;
		}

		// A new timestamp makes the property table row differ compare the data, without
		// changing _MDAT
		$parserData->getSemanticData()->setOption( SemanticData::OPT_LAST_MODIFIED, wfTimestamp( TS_UNIX ) );

		// #3849
		if ( $this->settings->get( 'smwgCheckForRemnantEntities' ) === 'purge' ) {
			$parserData->getSemanticData()->setOption( SemanticData::OPT_CHECK_REMNANT_ENTITIES, true );
		}

		$parserData->setOption( ParserData::OPT_FORCED_UPDATE, true );
		$parserData->setOrigin( 'ArticlePurge' );
		$parserData->updateStore();
	}

	private function newParserData( Title $title, ?RevisionRecord $revision ): ?ParserData {
		// The request can have rendered the revision since the purge, as a purge with forcelinkupdate and
		// ParserCachePurgeJob do
		$semanticData = $this->purgedPages->takeData( $title, $revision?->getId() );

		if ( $semanticData !== null ) {
			$parserData = $this->parserDataFactory->newParserData( $title, new ParserOutput() );
			$parserData->setSemanticData( $semanticData );

			return $parserData;
		}

		$parserOutput = $this->contentParserFactory->newContentParser( $title )->setRevision( $revision )->parse()->getOutput();

		return $parserOutput === null ? null : $this->parserDataFactory->newParserData( $title, $parserOutput );
	}

	private function invalidateResultCache( Title $title ): void {
		$dependency_list = $this->store->getPropertyValues(
			WikiPage::newFromTitle( $title ),
			new Property( '_ASK' )
		);

		$context = [
			'context' => 'ArticlePurge',
			'title' => $title,
			'dependency_list' => $dependency_list
		];

		$this->eventDispatcher->dispatch( 'InvalidateResultCache', $context );
	}

}
