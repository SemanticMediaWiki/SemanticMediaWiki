<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Deferred\LinksUpdate\LinksDeletionUpdate;
use MediaWiki\Deferred\LinksUpdate\LinksUpdate;
use MediaWiki\Hook\LinksUpdateCompleteHook;
use MediaWiki\Parser\ParserOutputLinkTypes;
use MediaWiki\Title\Title;
use Psr\Log\LoggerInterface;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\CachedRenderings;
use SMW\MediaWiki\Jobs\ContentParserFactory;
use SMW\MediaWiki\PageRendering;
use SMW\MediaWiki\ParsoidAnnotationLinks;
use SMW\MediaWiki\PurgedPages;
use SMW\MediaWiki\RevisionGuard;
use SMW\NamespaceExaminer;
use SMW\ParserData;
use SMW\Protection\SavedRevisions;
use SMW\Settings;
use SMW\SiteReadiness;
use Wikimedia\Rdbms\IDBAccessObject;

/**
 * LinksUpdateComplete hook is called at the end of LinksUpdate()
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/LinksUpdateComplete
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class LinksUpdateComplete implements LinksUpdateCompleteHook {

	private bool $enabledDeferredUpdate = true;

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly NamespaceExaminer $namespaceExaminer,
		private readonly ContentParserFactory $contentParserFactory,
		private readonly RevisionGuard $revisionGuard,
		private readonly SiteReadiness $siteReadiness,
		private readonly ParsoidAnnotationLinks $parsoidAnnotationLinks,
		private readonly PurgedPages $purgedPages,
		private readonly CachedRenderings $cachedRenderings,
		private readonly SavedRevisions $savedRevisions,
		private readonly Settings $settings,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @since 2.4
	 */
	public function disableDeferredUpdate(): void {
		$this->enabledDeferredUpdate = false;
	}

	/**
	 * @since 7.0.0
	 */
	public function onLinksUpdateComplete( $linksUpdate, $ticket ) {
		$this->parsoidAnnotationLinks->removeFrom( $linksUpdate );

		if ( !$this->siteReadiness->isReady() ) {
			return $this->doAbort();
		}

		// ArticleDelete removes a deleted page's data. A parse here would read whichever page has the title by now,
		// and could record it as stored before that page's own update runs
		if ( $linksUpdate instanceof LinksDeletionUpdate ) {
			return true;
		}

		$title = $linksUpdate->getTitle();
		$parserOutput = $linksUpdate->getParserOutput();

		if ( $this->revisionGuard->isSkippableUpdate( $title ) ) {
			return true;
		}

		if ( $this->purgedPages->refreshStoresDataOf( $parserOutput ) ) {
			return true;
		}

		$parserData = new ParserData( $title, $parserOutput );
		$parserData->setLogger( $this->logger );

		if ( $this->namespaceExaminer->isSemanticEnabled( $title->getNamespace() ) ) {
			// #347 showed that an external process (e.g. RefreshLinksJob) can inject a
			// ParserOutput without/cleared SemanticData which forces the Store updater
			// to create an empty container that will clear all existing data.
			if ( $parserData->getSemanticData()->isEmpty() ) {
				$this->updateSemanticData( $parserData, $title, 'empty data' );
			}
		}

		$opts = [ 'defer' => $this->enabledDeferredUpdate ];

		// Push updates on properties directly without delay
		if ( $title->getNamespace() === SMW_NS_PROPERTY ) {
			$opts['defer'] = false;
		}

		// Scan the ParserOutput for a possible externally set option
		if ( $parserOutput->getExtensionData( $parserData::OPT_FORCED_UPDATE ) === true ) {
			$parserData->setOption( $parserData::OPT_FORCED_UPDATE, true );
		}

		// Update incurred by a template change and is signaled through
		// the following condition
		if ( $parserOutput->getLinkList( ParserOutputLinkTypes::TEMPLATE ) !== [] && $linksUpdate->isRecursive() === false ) {
			$parserData->setOption( $parserData::OPT_FORCED_UPDATE, true );
		}

		if ( $this->isNullEditOfTheLatestWikitext( $linksUpdate ) ) {
			$parserData->setOption( $parserData::OPT_FORCED_UPDATE, true );
		}

		// A rendering that MediaWiki did not cache, such as that of RefreshLinksJob, leaves an older one in the
		// cache, which shows what the queries found back then
		if ( $this->cachedRenderings->contains( $parserOutput ) ) {
			PageRendering::fromParserOutput( $parserOutput )->purgeOnlyForShownChanges(
				$parserData,
				$this->settings->get( 'smwgQueryDependencyPropertyExemptionList' )
			);
		}

		$parserData->setOrigin( 'LinksUpdateConstructed' );
		$parserData->updateStore( $opts );

		return true;
	}

	/**
	 * A null edit keeps the revision, whose data counts as stored already, but what the page's wikitext evaluates to can
	 * have changed. Other content has no such values, and storing a schema starts change propagation to every page that
	 * uses it. Data of an older revision must not replace that of a newer one.
	 */
	private function isNullEditOfTheLatestWikitext( LinksUpdate $linksUpdate ): bool {
		$title = $linksUpdate->getTitle();
		$revision = $linksUpdate->getRevisionRecord();

		return $revision !== null
			&& $linksUpdate->isRecursive() === false
			&& $title->hasContentModel( CONTENT_MODEL_WIKITEXT )
			&& $this->savedRevisions->contains( $revision->getId() )
			&& $revision->getId() === $title->getLatestRevID( IDBAccessObject::READ_LATEST );
	}

	/**
	 * To ensure that for a Title and its current revision a ParserOutput
	 * object is really meant to be "empty" (e.g. delete action initiated by a
	 * human) the content is re-parsed in order to fetch the newest available data
	 *
	 * @note Parsing is expensive but it is more expensive to loose data or to
	 * expect that an external process adheres the object contract
	 */
	private function updateSemanticData( ParserData $parserData, Title $title, string $reason = '' ): void {
		$this->logger->info(
			'LinksUpdateConstructed Required content re-parse due to '
				. $reason . ' ' . $title->getPrefixedDBKey(),
		);

		$semanticData = $this->reparseAndFetchSemanticData( $title );

		if ( $semanticData instanceof SemanticData ) {
			$parserData->setSemanticData( $semanticData );
		}
	}

	private function reparseAndFetchSemanticData( Title $title ) {
		$contentParser = $this->contentParserFactory->newContentParser( $title );
		$parserOutput = $contentParser->parse()->getOutput();

		if ( $parserOutput === null ) {
			return null;
		}

		return $parserOutput->getExtensionData( 'smwdata' );
	}

	private function doAbort(): bool {
		$this->logger->info(
			"LinksUpdateConstructed was invoked but the site isn't ready yet, aborting the processing."
		);

		return false;
	}

}
