<?php

namespace SMW\MediaWiki;

use MediaWiki\Json\JsonCodec;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use SMW\DataModel\SemanticData;
use SMW\ParserData;
use WeakMap;
use WeakReference;

/**
 * The pages purged in the current request, each with a copy of the data that a render of it in the request holds,
 * until the refresh of the page's data takes it, and what the queries of the render named when MediaWiki cached it.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.1
 */
class PurgedPages {

	/**
	 * @var array<string,array{int,string,WeakReference,?PageRendering}|null> by prefixed DB key: the ID of the rendered
	 * revision, its data as JSON, the ParserOutput holding the data and the rendering when MediaWiki cached it
	 */
	private array $pages = [];

	/**
	 * @var WeakMap<ParserOutput,true>
	 */
	private WeakMap $refreshedOutputs;

	/**
	 * @since 7.5.1
	 */
	public function __construct( private readonly JsonCodec $jsonCodec ) {
		$this->refreshedOutputs = new WeakMap();
	}

	/**
	 * @since 7.5.1
	 */
	public function add( Title $title ): void {
		$this->pages[$title->getPrefixedDBkey()] ??= null;
	}

	/**
	 * Keeps a copy of the data as rendered: the output's own update goes on to store the same object
	 *
	 * @since 7.5.1
	 */
	public function addOutput( Title $title, int $revisionId, ParserOutput $parserOutput ): void {
		// A links update can carry an output without the page's data (#347)
		if ( $parserOutput->getExtensionData( ParserData::DATA_ID ) instanceof SemanticData ) {
			$this->addRendering( $title, $revisionId, $parserOutput );
		}
	}

	/**
	 * Keeps a copy of the data of a rendering of the whole page, which holds none where the page has none
	 *
	 * @since 7.5.3
	 */
	public function addCachedOutput( Title $title, int $revisionId, ParserOutput $parserOutput ): void {
		if ( $this->isPurged( $title ) ) {
			$this->keep( $title, $revisionId, $parserOutput, PageRendering::fromParserOutput( $parserOutput ) );
		}
	}

	/**
	 * Keeps a copy of the data of a rendering of the whole page that MediaWiki need not have cached
	 *
	 * @since 7.5.3
	 */
	public function addRendering( Title $title, int $revisionId, ParserOutput $parserOutput ): void {
		// With forcelinkupdate, the parser cache and the links update get the same output
		if ( $this->isPurged( $title ) && !$this->holds( $title, $parserOutput ) ) {
			$this->keep( $title, $revisionId, $parserOutput, null );
		}
	}

	private function holds( Title $title, ParserOutput $parserOutput ): bool {
		return ( $this->pages[$title->getPrefixedDBkey()][2] ?? null )?->get() === $parserOutput;
	}

	private function isPurged( Title $title ): bool {
		return array_key_exists( $title->getPrefixedDBkey(), $this->pages );
	}

	private function keep( Title $title, int $revisionId, ParserOutput $parserOutput, ?PageRendering $rendering ): void {
		$this->pages[$title->getPrefixedDBkey()] = [
			$revisionId,
			$this->jsonCodec->serialize( ( new ParserData( $title, $parserOutput ) )->getSemanticData() ),
			WeakReference::create( $parserOutput ),
			$rendering
		];
	}

	/**
	 * @since 7.5.3
	 */
	public function hasRendering( Title $title, int $revisionId ): bool {
		return ( $this->pages[$title->getPrefixedDBkey()][0] ?? null ) === $revisionId;
	}

	/**
	 * The rendering whose data takeData() returns, when MediaWiki cached it
	 *
	 * @since 7.5.3
	 */
	public function cachedRendering( Title $title ): ?PageRendering {
		return $this->pages[$title->getPrefixedDBkey()][3] ?? null;
	}

	/**
	 * The number of purged pages whose data is yet to be taken
	 *
	 * @since 7.5.3
	 */
	public function count(): int {
		return count( $this->pages );
	}

	/**
	 * Removes the page, returning the data rendered from the given revision
	 *
	 * @since 7.5.1
	 */
	public function takeData( Title $title, ?int $revisionId ): ?SemanticData {
		$key = $title->getPrefixedDBkey();
		[ $dataRevisionId, $json, $parserOutput ] = $this->pages[$key] ?? [ null, null, null ];
		unset( $this->pages[$key] );

		if ( $revisionId === null || $dataRevisionId !== $revisionId ) {
			return null;
		}

		if ( $parserOutput->get() !== null ) {
			$this->refreshedOutputs[$parserOutput->get()] = true;
		}

		return $this->jsonCodec->deserialize( $json, SemanticData::class );
	}

	/**
	 * Whether a refresh has taken the data of this output, which it stores as a purge asks
	 *
	 * @since 7.5.1
	 */
	public function refreshStoresDataOf( ParserOutput $parserOutput ): bool {
		return isset( $this->refreshedOutputs[$parserOutput] );
	}

}
