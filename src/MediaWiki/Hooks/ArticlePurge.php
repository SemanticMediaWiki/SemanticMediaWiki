<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Context\RequestContext;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Page\Hook\ArticlePurgeHook;
use MediaWiki\Page\ParserOutputAccess;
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
use WikiPage as MediaWikiPage;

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
		private readonly ParserOutputAccess $parserOutputAccess,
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
			$this->queueRefresh( $wikiPage );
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
	 * The reader of a purged page reloads it once the purge responds, so a request that purges only that page renders
	 * it into the parser cache before it responds. A rendering made while other purged pages are yet to store their data
	 * can show their old data, so the pages of a request that purges several, or of a command-line script that purges
	 * one after another, are left to their next view.
	 */
	private function queueRefresh( MediaWikiPage $wikiPage ): void {
		$title = $wikiPage->getTitle();
		$queued = false;
		$rendersForTheReader = false;

		DeferredUpdates::addCallableUpdate(
			function () use ( $wikiPage, $title, &$queued, &$rendersForTheReader ): void {
				// On the command line, the update runs as soon as it is queued, during the purge. A category refreshes
				// its counts, which its rendering shows, after the purge.
				$rendersForTheReader = $queued
					&& $this->purgedPages->count() === 1
					&& $title->getNamespace() !== NS_CATEGORY;

				if ( $rendersForTheReader ) {
					$this->cacheRendering( $wikiPage, $this->revisionGuard->getRevision( $title, null ) );
				}
			},
			DeferredUpdates::PRESEND
		);

		// Not queued: the purging request expects the refreshed data, and a long-running job
		// runner can keep selecting a revision approved before it (SemanticApprovedRevs)
		DeferredUpdates::addCallableUpdate(
			function () use ( $title, &$rendersForTheReader ): void {
				$this->refreshData( $title, $rendersForTheReader );
			}
		);

		$queued = true;
	}

	private function cacheRendering( MediaWikiPage $wikiPage, ?RevisionRecord $revision ): void {
		$title = $wikiPage->getTitle();

		// Only a rendering of the latest revision goes to the parser cache, and SemanticApprovedRevs can select another
		if (
			$revision === null ||
			$revision->getId() !== $wikiPage->getLatest() ||
			$this->purgedPages->hasRendering( $title, $revision->getId() )
		) {
			return;
		}

		// The reload looks the rendering up with the options of the reader's view, in whose language SMW writes
		$parserOutput = $this->parserOutputAccess->getParserOutput(
			$wikiPage,
			$wikiPage->makeParserOptions( RequestContext::getMain() ),
			$revision,
			self::parseIgnoringTheCache()
		)->getValue();

		if ( $parserOutput instanceof ParserOutput ) {
			$this->purgedPages->addRendering( $title, $revision->getId(), $parserOutput );
		}
	}

	/**
	 * MediaWiki 1.45 takes the options as an array, and 1.47 deprecates them as bits
	 *
	 * @return int|array<int,bool>
	 */
	private static function parseIgnoringTheCache(): int|array {
		if ( version_compare( MW_VERSION, '1.45', '<' ) ) {
			return ParserOutputAccess::OPT_NO_CHECK_CACHE;
		}

		return [ ParserOutputAccess::OPT_NO_CHECK_CACHE => true ];
	}

	/**
	 * Has the data of the page's own revision stored, which no later parse of the title
	 * is guaranteed to render
	 */
	private function refreshData( Title $title, bool $rendersForTheReader ): void {
		$parserData = $this->newParserData( $title, $this->revisionGuard->getRevision( $title, null ), $rendersForTheReader );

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

	private function newParserData( Title $title, ?RevisionRecord $revision, bool $rendersForTheReader ): ?ParserData {
		// The request can have rendered the revision since the purge, as a purge with forcelinkupdate,
		// ParserCachePurgeJob and cacheRendering() do
		$cachedRendering = $rendersForTheReader ? $this->purgedPages->cachedRendering( $title ) : null;
		$semanticData = $this->purgedPages->takeData( $title, $revision?->getId() );

		if ( $semanticData !== null ) {
			$parserData = $this->parserDataFactory->newParserData( $title, new ParserOutput() );
			$parserData->setSemanticData( $semanticData );
			$cachedRendering?->purgeOnlyForShownChanges(
				$parserData,
				$this->settings->get( 'smwgQueryDependencyPropertyExemptionList' )
			);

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
