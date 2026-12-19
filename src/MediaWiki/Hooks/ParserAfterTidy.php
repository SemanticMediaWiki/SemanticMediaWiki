<?php

namespace SMW\MediaWiki\Hooks;

use MediaWiki\Hook\ParserAfterTidyHook;
use MediaWiki\Parser\Parser;
use Psr\Log\LoggerInterface;
use SMW\MediaWiki\Outputs;
use SMW\MediaWiki\PageCompleter;
use SMW\MediaWiki\ParsoidUse;
use SMW\NamespaceExaminer;
use SMW\Site;
use WeakMap;

/**
 * Hook: ParserAfterTidy to add some final processing to the
 * fully-rendered page output
 *
 * @see https://www.mediawiki.org/wiki/Manual:Hooks/ParserAfterTidy
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class ParserAfterTidy implements ParserAfterTidyHook {

	const CACHE_NAMESPACE = PageCompleter::CACHE_NAMESPACE;

	/**
	 * In-flight `Parser::parse()` calls, keyed by Parser instance and mapped
	 * to the title prefixed-DB key being parsed. Used to distinguish the
	 * outermost ParserAfterTidy fire from inner fires triggered by extensions
	 * that clone the parser and recurse on the same title (see #5923).
	 * Populated by `onParserClearState()` and drained in `process()`.
	 *
	 * Keyed by Parser instance so that short-lived clones are reclaimed by GC
	 * automatically if `Parser::parse()` throws between `clearState` and
	 * `ParserAfterTidy` (no `finally`-equivalent at the parser level). For a
	 * long-lived parser whose entry survives an exception, the next successful
	 * `process()` call for that parser re-runs the normal flow and clears the
	 * entry, so the leak does not compound across requests.
	 */
	private static ?WeakMap $inFlightParses = null;

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly NamespaceExaminer $namespaceExaminer,
		private readonly LoggerInterface $logger,
		private readonly PageCompleter $pageCompleter,
	) {
	}

	/**
	 * Hook handler for `ParserClearState`. Called at the start of every
	 * `Parser::parse()` invocation (when `clearState` is true). Records the
	 * parser as in-flight so a subsequent inner parse on the same title can
	 * detect that it is nested and skip the update (see #5923).
	 *
	 * @since 7.0.0
	 */
	public static function onParserClearState( Parser $parser ): void {
		if ( $parser->getOptions()->getInterfaceMessage() ) {
			return;
		}
		// `Parser::clearState()` can be invoked outside of an actual
		// `Parser::parse()` (test helpers, manual state resets, etc.); in those
		// cases `isLocked()` is `false` and the parser is not really competing
		// for the title, so we must not record it as in-flight or we mark
		// every later, unrelated parse of the same title as "nested".
		if ( !$parser->isLocked() ) {
			return;
		}
		if ( self::$inFlightParses === null ) {
			self::$inFlightParses = new WeakMap();
		}
		// Re-setting for the same Parser is idempotent and self-healing if a
		// previous parse on this instance leaked an entry by throwing.
		self::$inFlightParses[$parser] = $parser->getTitle()->getPrefixedDBKey();
	}

	/**
	 * Reset the in-flight tracker. Intended for tests.
	 *
	 * @since 7.0.0
	 */
	public static function resetInFlightParses(): void {
		self::$inFlightParses = null;
	}

	/**
	 * Count active in-flight parses for the given title (excluding the
	 * supplied parser, if any).
	 */
	private static function countActiveParsesForTitle( string $titleKey, ?Parser $excluding ): int {
		if ( self::$inFlightParses === null || $titleKey === '' ) {
			return 0;
		}
		$count = 0;
		foreach ( self::$inFlightParses as $parser => $parsedTitleKey ) {
			if ( $parser === $excluding ) {
				continue;
			}
			if ( $parsedTitleKey !== $titleKey ) {
				continue;
			}
			// A leftover entry whose Parser is no longer locked is stale: the
			// parse it represented has long ended (or never started). It must
			// not be counted as a competing in-flight parse, otherwise the
			// current outermost fire would be wrongly classified as nested.
			if ( !$parser->isLocked() ) {
				continue;
			}
			$count++;
		}
		return $count;
	}

	/**
	 * @since 7.0.0
	 */
	public function onParserAfterTidy( $parser, &$text ) {
		if ( !Site::isReady() ) {
			Outputs::onParseEnd( $parser );
			$this->doAbort();
			return true;
		}

		// `(string)` defends against unit-test mocks where `getTitle()` returns
		// a Title mock whose `getPrefixedDBKey()` is not stubbed and resolves
		// to `null` rather than the production `string`.
		$key = (string)$parser->getTitle()->getPrefixedDBKey();

		// #5923: When an extension clones the parser and re-enters `Parser::parse()`
		// on the same title (e.g. DPL `<dpl>`, TabberNeue `<tabber>`), the inner
		// parse fires its own `ParserAfterTidy`. Without this guard, the inner
		// fire (which only sees a partial `ParserOutput`) would consume the
		// `ArticlePurge` cache key in `checkPurgeRequest()` and persist incomplete
		// data, while the outermost fire (with complete data) would skip because
		// the key has been deleted. Skip processing for inner fires and let the
		// outermost run with the full state. Interface-message parses are
		// excluded from the tracker by `onParserClearState`, so they pass
		// through here untouched.
		$isNestedParse = $key !== ''
			&& self::countActiveParsesForTitle( $key, $parser ) > 0;

		try {
			// Parsoid renders tags it has no implementation of with the legacy
			// parser, one tag at a time; completeParsoidOutput() completes the page
			if ( !$isNestedParse && !ParsoidUse::isFragmentParser( $parser ) && $this->canPerformUpdate( $parser ) ) {
				$this->performUpdate( $parser );
			}
		} finally {
			if ( self::$inFlightParses !== null ) {
				unset( self::$inFlightParses[$parser] );
			}

			Outputs::onParseEnd( $parser );
		}

		return true;
	}

	private function canPerformUpdate( Parser $parser ): bool {
		// #2432 avoid access to the DBLoadBalancer while being in readOnly mode
		// when for example Title::isProtected is accessed
		if ( !Site::isReady() ) {
			return $this->doAbort();
		}

		$title = $parser->getTitle();

		if ( !$this->namespaceExaminer->isSemanticEnabled( $title->getNamespace() ) ) {
			return false;
		}

		// Avoid an update for the SCHEMA NS to ensure errors remain present without
		// the need the rerun the schema validator again.
		if ( $title->getNamespace() === SMW_NS_SCHEMA ) {
			return false;
		}

		// ParserOptions::getInterfaceMessage is being used to identify whether a
		// parse was initiated by `Message::parse`
		if ( $title->isSpecialPage() || $parser->getOptions()->getInterfaceMessage() ) {
			return false;
		}

		return $this->pageCompleter->hasPageData( $title, $parser->getOutput() );
	}

	private function performUpdate( Parser $parser ): void {
		$this->pageCompleter->complete( $parser->getTitle(), $parser->getOutput() );
	}

	private function doAbort(): bool {
		$this->logger->info(
			"ParserAfterTidy was invoked but the site isn't ready yet, aborting the processing."
		);

		return false;
	}

}
