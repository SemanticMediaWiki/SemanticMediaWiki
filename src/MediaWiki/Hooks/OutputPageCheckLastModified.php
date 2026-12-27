<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Context\IContextSource;
use MediaWiki\Output\Hook\OutputPageCheckLastModifiedHook;
use MediaWiki\Page\ParserOutputAccess;
use MediaWiki\Request\WebRequest;
use SMW\DataItems\WikiPage as DIWikiPage;
use SMW\DependencyValidatorFactory;
use SMW\MediaWiki\RevisionGuard;
use SMW\Settings;
use SMW\SetupFile;
use WikiPage;

/**
 * Adds the time of the newest change to what SMW shows on a page to the times that MediaWiki compares with those of
 * a browser's copy
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/OutputPageCheckLastModified
 *
 * @license GPL-2.0-or-later
 * @since 7.0.0
 */
class OutputPageCheckLastModified implements OutputPageCheckLastModifiedHook {

	/**
	 * @since 7.5.3
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly DependencyValidatorFactory $dependencyValidatorFactory,
		private readonly ParserOutputAccess $parserOutputAccess,
		private readonly PersonalUrls $personalUrls,
		private readonly SetupFile $setupFile,
		private readonly RevisionGuard $revisionGuard,
	) {
	}

	/**
	 * @since 7.0.0
	 */
	public function onOutputPageCheckLastModified( &$modifiedTimes, $out ): void {
		$changedAt = $this->changedAt( $out );

		if ( $changedAt !== null ) {
			$modifiedTimes['smw'] = $changedAt;
		}
	}

	/**
	 * @return string|null null where SMW shows nothing that changes without the page
	 */
	private function changedAt( IContextSource $context ): ?string {
		if (
			$this->personalUrls->showsJobQueueWatchlist( $context->getUser() ) ||
			$this->showsIncompleteSetupNotice( $context ) ||
			$this->expandsTemplates( $context )
		) {
			return wfTimestampNow();
		}

		if ( !$context->canUseWikiPage() || $context->getActionName() !== 'view' ) {
			return null;
		}

		$page = $context->getWikiPage();

		if ( $this->showsUndatedContent( $page, $context->getRequest() ) ) {
			return wfTimestampNow();
		}

		return $this->renderedAt( $page, $context );
	}

	private function showsIncompleteSetupNotice( IContextSource $context ): bool {
		return $context->getAuthority()->isAllowed( 'smw-admin' ) && $this->setupFile->findIncompleteTasks() !== [];
	}

	/**
	 * The raw text with expanded templates runs the queries of the page
	 */
	private function expandsTemplates( IContextSource $context ): bool {
		return $context->getActionName() === 'raw' && $context->getRequest()->getRawVal( 'templates' ) === 'expand';
	}

	/**
	 * Old revisions and diffs, which the parser cache leaves out, and what SMW builds on each view: the lists of
	 * property and concept pages, and the banner of a category whose subcategory changes propagate
	 */
	private function showsUndatedContent( WikiPage $page, WebRequest $request ): bool {
		$title = $page->getTitle();

		return $request->getCheck( 'oldid' ) ||
			$request->getCheck( 'diff' ) ||
			$title->inNamespaces( SMW_NS_PROPERTY, SMW_NS_CONCEPT ) ||
			( $title->inNamespace( NS_CATEGORY ) && $this->propagatesSubcategoryChanges() ) ||
			$this->showsAnOlderRevision( $page );
	}

	private function propagatesSubcategoryChanges(): bool {
		return in_array( '_SUBC', $this->settings->get( 'smwgChangePropagationWatchlist' ) ?: [], true );
	}

	/**
	 * Such as the approved revision that SemanticApprovedRevs shows, where the parser cache holds the latest
	 */
	private function showsAnOlderRevision( WikiPage $page ): bool {
		$latestRevisionId = $page->getLatest();

		return $this->revisionGuard->isSkippableUpdate( $page->getTitle(), $latestRevisionId );
	}

	private function renderedAt( WikiPage $page, IContextSource $context ): string {
		// Before the lookup: the view reuses the rendering it finds, and only this check makes the parser cache refuse an
		// outdated one
		$dependencyValidator = $this->dependencyValidatorFactory->newDependencyValidator();

		if ( $dependencyValidator->hasArchaicDependencies( DIWikiPage::newFromTitle( $page->getTitle() ) ) ) {
			return wfTimestampNow();
		}

		$rendering = $this->parserOutputAccess->getCachedParserOutput( $page, $page->makeParserOptions( $context ) );

		return $rendering === null ? wfTimestampNow() : $rendering->getCacheTime();
	}

}
