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
 * until the refresh of the page's data takes it.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.1
 */
class PurgedPages {

	/**
	 * @var array<string,array{int,string,WeakReference}|null> by prefixed DB key: the ID of the rendered revision,
	 * its data as JSON and the ParserOutput holding the data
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
		$key = $title->getPrefixedDBkey();
		$semanticData = $parserOutput->getExtensionData( ParserData::DATA_ID );

		if ( !array_key_exists( $key, $this->pages ) || !$semanticData instanceof SemanticData ) {
			return;
		}

		// With forcelinkupdate, the parser cache and the links update get the same output
		if ( $this->pages[$key] !== null && $this->pages[$key][2]->get() === $parserOutput ) {
			return;
		}

		$this->pages[$key] = [
			$revisionId,
			$this->jsonCodec->serialize( $semanticData ),
			WeakReference::create( $parserOutput )
		];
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
