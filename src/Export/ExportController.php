<?php

namespace SMW\Export;

use Exception;
use MediaWiki\MediaWikiServices;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Exception\DataItemException;
use SMW\Exporter\Controller\Queue;
use SMW\Exporter\Element\ExpResource;
use SMW\Exporter\Escaper;
use SMW\Exporter\ExpDataFactory;
use SMW\Exporter\Serializer\Serializer;
use SMW\MediaWiki\DeepRedirectTargetResolver;
use SMW\NamespaceExaminer;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\RequestOptions;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\StoreFactory;
use SMW\Utils\PeriodicStatsFlusher;
use Throwable;
use Wikimedia\Rdbms\IDatabase;
use Wikimedia\Rdbms\IReadableDatabase;

/**
 * Class for controlling the export of SMW page data, supporting high-level
 * features such as recursive export and backlink inclusion. The class controls
 * export independent of the serialisation syntax that is used.
 *
 * @ingroup SMW
 * @author Markus Krötzsch
 */
class ExportController {

	protected Serializer $serializer;

	/**
	 * Boolean to indicate whether all objects that are exported in full (with
	 * all data) should also lead to the inclusion of all "inlinks" that they
	 * receive from other objects. If yes, these other objects are also
	 * serialised, but only with the relevant inlinking properties included.
	 * Setting this to true enables "browsable RDF".
	 */
	protected bool $add_backlinks = false;

	/**
	 * Controls how long to wait until flushing content to output. Flushing
	 * early may reduce the memory footprint of serialization functions.
	 * Flushing later has some advantages for export formats like RDF/XML where
	 * global namespace declarations are only possible by modifying the header,
	 * so that only local declarations are possible after the first flush.
	 */
	protected ?int $delay_flush = null;

	/**
	 * File handle for a potential output file to write to, or null if printing
	 * to standard output.
	 *
	 * @var resource|null|false|int
	 */
	protected $outputfile = null;

	private bool $contentSent = false;

	private ?DeepRedirectTargetResolver $deepRedirectTargetResolver = null;

	private ?NamespaceExaminer $namespaceExaminer = null;

	private ?PeriodicStatsFlusher $statsFlusher = null;

	/**
	 * @since 1.5.5
	 */
	public function __construct(
		Serializer $serializer,
		private readonly Queue $queue,
		private readonly ExpDataFactory $expDataFactory,
	) {
		$this->serializer = $serializer;
	}

	/**
	 * Enable or disable inclusion of backlinks into the output.
	 */
	public function enableBacklinks( bool $enable ): void {
		$this->add_backlinks = $enable;
	}

	/**
	 * @since 7.2.0
	 */
	public function setStatsFlusher( PeriodicStatsFlusher $statsFlusher ): void {
		$this->statsFlusher = $statsFlusher;
	}

	/**
	 * Initialize all internal structures to begin with some serialization.
	 * Returns true if initialization was successful (this means that the
	 * optional output file is writable).
	 *
	 * @param string $outfilename URL of the file that output should be written
	 * to, or empty string for writing to the standard output.
	 */
	protected function prepareSerialization( $outfilename = '' ): bool {
		$this->serializer->clear();
		$this->queue->clear();
		$this->contentSent = false;

		if ( $outfilename !== '' ) {
			$this->outputfile = fopen( $outfilename, 'w' );
			if ( !$this->outputfile ) { // TODO Rather throw an exception here.
				print "\nCannot open \"$outfilename\" for writing.\n";
				return false;
			}
		}
		return true;
	}

	/**
	 * Serialize data associated to a specific page. This method works on the
	 * level of pages, i.e. it serialises parts of SMW content and implements
	 * features like recursive export or backlinks that are available for this
	 * type of data.
	 *
	 * The recursion depth means the following. Depth of 1 or above means
	 * the object is serialised with all property values. Depth 0 means that
	 * only minimal declarations are serialised, so no dependencies are added.
	 * A depth of -1 encodes "infinite" depth, i.e. the pages that the object
	 * links to are serialised in the same way, without limit.
	 */
	protected function serializePage(
		WikiPage $diWikiPage,
		int $recursiondepth = 1
	): void {
		if ( $this->queue->isDone( $diWikiPage, $recursiondepth ) ) {
			return; // do not export twice
		}

		$this->queue->done( $diWikiPage, $recursiondepth );
		$semData = $this->getSemanticData( $diWikiPage, ( $recursiondepth == 0 ) );

		// Don't try to serialize an empty page that cause an incomplete exp-data set
		// (e.g. _REDI as no property page hence DBKey is empty)
		if ( $semData === null || $diWikiPage->getDBKey() === '' ) {
			return;
		}

		$this->serializeSemanticData( $semData, $recursiondepth );

		foreach ( $semData->getSubSemanticData() as $subSemanticData ) {

			// Mark SubSemanticData subjects as well to ensure that backlinks to
			// the same subject do not create duplicate XML export entities
			$this->queue->done(
				$subSemanticData->getSubject(),
				$recursiondepth
			);

			$this->serializeSemanticData( $subSemanticData, $recursiondepth );
		}

		// let other extensions add additional RDF data for this page
		$expDataList = [];

		MediaWikiServices::getInstance()
			->getHookContainer()
			->run(
				'SMW::Exporter::Controller::AddExpData',
				[
					$diWikiPage,
					&$expDataList,
					( $recursiondepth != 0 ),
					$this->add_backlinks
				]
			);

		// @phan-suppress-next-line PhanEmptyForeach $expDataList is set in a hook (above)
		foreach ( $expDataList as $data ) {

			if ( !$data instanceof ExpData ) {
				continue;
			}

			$this->serializer->serializeExpData( $data );
		}

		if ( $recursiondepth != 0 ) {
			// Add backlinks:
			// Note: Backlinks are different from recursive serialisations, since
			// stub declarations (recdepth==0) still need to have the property that
			// links back to the object. So objects that would be exported with
			// recdepth 0 cannot be put into the main queue but must be done right
			// away. They also might be required many times, if they link back to
			// many different objects in many ways (we cannot consider them "Done"
			// if they were serialised at recdepth 0 only).
			if ( $this->add_backlinks ) {
				$inprops = StoreFactory::getStore()->getInProperties( $diWikiPage );

				foreach ( $inprops as $inprop ) {
					$propWikiPage = $inprop->getCanonicalDiWikiPage();

					if ( $propWikiPage !== null ) {
						$this->queue->add( $propWikiPage, 0 ); // no real recursion along properties
					}

					$inSubs = StoreFactory::getStore()->getPropertySubjects( $inprop, $diWikiPage );

					foreach ( $inSubs as $inSub ) {
						// A page that a recursive export has queued is exported in full later
						if ( $inSub instanceof WikiPage &&
							!$this->queue->isDone( $inSub, 1 ) &&
							!$this->queue->isQueued( $inSub->asBase(), -1 )
						) {
							$semdata = $this->getSemanticData( $inSub, true );

							if ( !$semdata instanceof SemanticData ) {
								continue;
							}

							$semdata->addPropertyObjectValue( $inprop, $diWikiPage );
							$expData = Exporter::getInstance()->makeExportData( $semdata );
							$this->serializer->serializeExpData( $expData );
						}
					}
				}

				// also print elements of categories
				if ( NS_CATEGORY === $diWikiPage->getNamespace() ) {
					$options = new RequestOptions();
					$options->limit = 100; // Categories can be large, always use limit
					$instances = StoreFactory::getStore()->getPropertySubjects(
						new Property( '_INST' ),
						$diWikiPage,
						$options
					);
					$pinst = new Property( '_INST' );

					foreach ( $instances as $instance ) {
						if ( $instance instanceof WikiPage &&
							$this->queue->isNotDone( $instance )
						) {
							$semdata = $this->getSemanticData( $instance, true );

							if ( !$semdata instanceof SemanticData ) {
								continue;
							}

							$semdata->addPropertyObjectValue( $pinst, $diWikiPage );
							$expData = Exporter::getInstance()->makeExportData( $semdata );
							$this->serializer->serializeExpData( $expData );
						}
					}
				} elseif (
					// print concept members (slightly different code)
					SMW_NS_CONCEPT === $diWikiPage->getNamespace()
				) {
					$desc = new ConceptDescription( $diWikiPage );
					$desc->addPrintRequest( new PrintRequest( PrintRequest::PRINT_THIS, '' ) );
					$query = new Query( $desc );
					$query->setLimit( 100 );

					$res = StoreFactory::getStore()->getQueryResult( $query );
					$resarray = $res->getNext();
					$pinst = new Property( '_INST' );

					while ( $resarray !== false ) {
						$instance = end( $resarray )->getNextDataItem();

						if ( !$instance instanceof DataItem ) {
							$resarray = $res->getNext();
							continue;
						}

						if ( $instance instanceof WikiPage &&
							$this->queue->isNotDone( $instance )
						) {
							$semdata = $this->getSemanticData( $instance, true );

							if ( !$semdata instanceof SemanticData ) {
								$resarray = $res->getNext();
								continue;
							}

							$semdata->addPropertyObjectValue( $pinst, $diWikiPage );
							$expData = Exporter::getInstance()->makeExportData( $semdata );
							$this->serializer->serializeExpData( $expData );
						}

						$resarray = $res->getNext();
					}
				}
			}
		}
	}

	private function serializeSemanticData( SemanticData $semanticData, int $recursiondepth ): void {
		$expData = Exporter::getInstance()->makeExportData( $semanticData );
		$this->serializer->serializeExpData( $expData );

		if ( $recursiondepth == -1 ) {
			$this->queueLinkedPages( $expData );
		}
	}

	private function queueLinkedPages( ExpData $expData ): void {
		foreach ( $expData->getProperties() as $property ) {
			foreach ( $expData->getValues( $property ) as $value ) {
				$dataItem = $value->getDataItem();

				if ( $dataItem instanceof WikiPage && $dataItem->getInterwiki() === '' ) {
					// A page is exported together with its subobjects
					$this->queue->add( $dataItem->asBase(), -1 );
				}
			}
		}
	}

	/**
	 * Retrieve a copy of the semantic data for a wiki page, possibly filtering
	 * it so that only essential properties are included (in some cases, we only
	 * want to export stub information about a page).
	 * We make a copy of the object since we may want to add more data later on
	 * and we do not want to modify the store's result which may be used for
	 * caching purposes elsewhere.
	 */
	protected function getSemanticData( WikiPage $diWikiPage, $core_props_only ): ?SemanticData {
		// Issue 619
		// Resolve the redirect target and return a container with information
		// about the redirect
		if ( $diWikiPage->getTitle() !== null && $diWikiPage->getTitle()->isRedirect() ) {

			try {
				$redirectTarget = $this->getDeepRedirectTargetResolver()->findRedirectTargetFor( $diWikiPage->getTitle() );
			} catch ( Exception ) {
				$redirectTarget = null;
			}

			// Couldn't resolve the redirect which is most likely caused by a
			// circular redirect therefore we give up
			if ( $redirectTarget === null ) {
				return null;
			}

			$semData = new SemanticData( $diWikiPage );

			$semData->addPropertyObjectValue(
				new Property( '_REDI' ),
				WikiPage::newFromTitle( $redirectTarget )
			);

			return $semData;
		}

		// advise store to retrieve only core things
		$semdata = StoreFactory::getStore()->getSemanticData(
			$diWikiPage,
			$core_props_only ? [ '__spu', '__typ', '__imp' ] : false
		);
		if ( $core_props_only ) { // be sure to filter all non-relevant things that may still be present in the retrieved
			$result = new SemanticData( $diWikiPage );
			foreach ( [ '_URI', '_TYPE', '_IMPO' ] as $propid ) {
				$prop = new Property( $propid );
				$values = $semdata->getPropertyValues( $prop );
				foreach ( $values as $dv ) {
					$result->addPropertyObjectValue( $prop, $dv );
				}
			}
		} else {
			$result = clone $semdata;
		}

		return $result;
	}

	/**
	 * Send to the output what has been serialized so far. The flush might
	 * be deferred until later unless $force is true.
	 */
	protected function flush( $force = false ): void {
		if ( !$force && ( $this->delay_flush > 0 ) ) {
			$this->delay_flush -= 1;
		} elseif ( $this->outputfile !== null ) {
			fwrite( $this->outputfile, $this->serializer->flushContent() );
		} else {
			ob_start();
			print $this->serializer->flushContent();
			// Ship data in small chunks (even though browsers often do not display anything
			// before the file is complete -- this might be due to syntax highlighting features
			// for app/xml). You may want to sleep(1) here for debugging this.
			ob_flush();
			flush();
			// @phan-suppress-next-line PhanPluginUseReturnValueInternalKnown
			ob_get_clean();
			$this->contentSent = true;
		}
	}

	/**
	 * This function prints all selected pages, specified as an array of page
	 * names (strings with namespace identifiers).
	 *
	 * @todo Consider dropping the $revisiondate filtering and all associated
	 * functionality. Is anybody using this?
	 *
	 * @param string[] $pages
	 * @param int $recursion 1 to also export the pages that these pages link to, and so on, without limit
	 */
	public function printPages(
		array $pages,
		int $recursion = 0,
		string|bool $revisionDate = false
	): void {
		$mwServices = MediaWikiServices::getInstance();
		$titleFactory = $mwServices->getTitleFactory();
		$linkCache = $mwServices->getLinkCache();
		$revisionStore = $mwServices->getRevisionStore();

		$this->prepareSerialization();
		$this->delay_flush = 10; // flush only after (fully) printing 11 objects

		// transform pages into queued short titles
		foreach ( $pages as $page ) {
			$title = $titleFactory->newFromText( $page );
			if ( $title === null ) {
				continue; // invalid title name given
			}
			if ( is_string( $revisionDate ) && $revisionDate !== '' ) { // filter page list by revision date
				$rev = $revisionStore->getTimeStampFromID( $title->getLatestRevID() );
				if ( $rev < $revisionDate ) {
					continue;
				}
			}

			$diPage = WikiPage::newFromTitle( $title );
			$this->queue->add( $diPage, ( $recursion == 1 ? -1 : 1 ) );
		}

		$this->serializer->startSerialization();

		// ensure that ontologies that are retrieved as linked data are not confused with their subject!
		if ( count( $pages ) == 1 ) {
			$ontologyuri = Exporter::getInstance()->expandURI( '&export;' ) .
				'/' . Escaper::encodeUri( end( $pages ) );
		} else { // use empty URI, i.e. "location" as URI otherwise
			$ontologyuri = '';
		}
		$this->serializer->serializeExpData(
			$this->expDataFactory->newOntologyExpData( $ontologyuri )
		);

		while ( $this->queue->count() > 0 ) {
			if ( $this->statsFlusher !== null ) {
				$this->statsFlusher->tick();
			}

			$diPage = $this->queue->reset();

			try {
				$this->serializePage( $diPage, $diPage->recdepth );
			} catch ( Throwable $e ) {
				$this->reportIncompleteExport( $diPage );
				throw $e;
			}

			$this->flush();
			$linkCache->clear(); // avoid potential memory leak
		}
		$this->serializer->finishSerialization();
		$this->flush( true );
	}

	/**
	 * Once a part of the export is sent, the HTTP status can no longer tell that it failed
	 */
	private function reportIncompleteExport( WikiPage $page ): void {
		if ( $this->contentSent ) {
			$title = str_replace( '_', ' ', $page->getDBkey() );
			print "\nThe export failed at the page \"$title\". This file is incomplete.\n";
		}
	}

	/**
	 * Exports semantic data for all pages within the wiki to a file resource
	 *
	 * @since  2.0
	 *
	 * @param string $outfile the output file URI, or false if printing to stdout
	 * @param mixed $ns_restriction namespace restriction, see fitsNsRestriction()
	 * @param int $delay number of microseconds for which to sleep during
	 * export to reduce server load in long-running operations
	 * @param int $delayeach number of pages to process between two sleeps
	 */
	public function printAllToFile( $outfile, $ns_restriction, $delay, $delayeach ): void {
		if ( !$this->prepareSerialization( $outfile ) ) {
			return;
		}

		$this->printAll( $ns_restriction, $delay, $delayeach );
	}

	/**
	 * Exports semantic data for all pages within the wiki to the stdout
	 *
	 * @since  2.0
	 *
	 * @param mixed $ns_restriction namespace restriction, see fitsNsRestriction()
	 * @param int $delay number of microseconds for which to sleep during
	 * export to reduce server load in long-running operations
	 * @param int $delayeach number of pages to process between two sleeps
	 */
	public function printAllToOutput( $ns_restriction, $delay, $delayeach ): void {
		$this->prepareSerialization();
		$this->printAll( $ns_restriction, $delay, $delayeach );
	}

	/**
	 * Get a handle for performing database read operations.
	 *
	 * This is pretty much wfGetDB() in disguise with support for MW 1.39+
	 * _without_ triggering WMF CI warnings/errors.
	 *
	 * @see https://phabricator.wikimedia.org/T273239
	 *
	 * @return IDatabase|IReadableDatabase
	 */
	public static function getDBHandle(): IReadableDatabase {
		return MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
	}

	/**
	 * @since 2.0 made protected; use printAllToFile or printAllToOutput
	 */
	protected function printAll( $ns_restriction, $delay, $delayeach ): void {
		$mwServices = MediaWikiServices::getInstance();
		$titleFactory = $mwServices->getTitleFactory();
		$linkCache = $mwServices->getLinkCache();
		$dbr = self::getDBHandle();

		$this->delay_flush = 10;

		$this->serializer->startSerialization();
		$this->serializer->serializeExpData( $this->expDataFactory->newOntologyExpData( '' ) );

		$end = $dbr->newSelectQueryBuilder()
			->select( 'max(page_id)' )
			->from( 'page' )
			->caller( __METHOD__ )
			->fetchField();
		$a_count = 0; // DEBUG
		$d_count = 0; // DEBUG
		$delaycount = $delayeach;

		for ( $id = 1; $id <= $end; $id += 1 ) {
			if ( $this->statsFlusher !== null ) {
				$this->statsFlusher->tick();
			}

			$title = $titleFactory->newFromID( $id );
			if ( $title === null || !$this->isSemanticEnabled( $title->getNamespace() ) ) {
				continue;
			}
			if ( !self::fitsNsRestriction( $ns_restriction, $title->getNamespace() ) ) {
				continue;
			}
			$a_count += 1; // DEBUG

			$diPage = WikiPage::newFromTitle( $title );
			$this->queue->add( $diPage, 1 );

			while ( $this->queue->count() > 0 ) {
				$diPage = $this->queue->reset();
				$this->serializePage( $diPage, $diPage->recdepth );
				// resolve dependencies that will otherwise not be printed
				$members = $this->queue->getMembers();

				foreach ( $members as $key => $diaux ) {
					if ( !$this->isSemanticEnabled( $diaux->getNamespace() ) ||
						 !self::fitsNsRestriction( $ns_restriction, $diaux->getNamespace() ) ) {
						// Note: we do not need to check the cache to guess if an element was
						// already printed. If so, it would not be included in the queue in the
						// first place.
						$d_count += 1; // DEBUG
					} else { // don't carry values that you do not want to export (yet)
						$this->queue->remove( $key );
					}
				}
				// sleep each $delaycount for $delay µs to be nice to the server
				if ( ( $delaycount-- < 0 ) && ( $delayeach != 0 ) ) {
					usleep( $delay );
					$delaycount = $delayeach;
				}
			}

			$this->flush();
			$linkCache->clear();
			$this->queue->clear();
		}

		$this->serializer->finishSerialization();
		$this->flush( true );
	}

	/**
	 * Print basic definitions a list of pages ordered by their page id.
	 *
	 * Cursor mode is opt-in via the `$cursor` parameter (non-null). The
	 * keyset predicate `page_id > $cursor` replaces the legacy
	 * `OFFSET $offset`, avoiding the O(N) cost of deep OFFSET pagination
	 * for bot crawlers (SPARQL importers, OWL consumers) that walk the
	 * full export. `page_id` is unique in the MW `page` table so no
	 * tiebreak is needed. The next-page URL embedded in the RDF output
	 * reflects the mode of the request: `?cursor=<last_page_id>` in
	 * cursor mode, `?offset=<next_offset>` in legacy mode. Old crawlers
	 * that follow legacy `?offset=` URLs continue to work unchanged.
	 *
	 * @param int $offset the number of the first (existing) page to
	 * serialize a declaration for. Ignored in cursor mode.
	 * @param int $limit the number of pages to serialize
	 * @param int|null $cursor when non-null, switches to cursor mode.
	 *   `0` is the first page (no predicate); `> 0` is the previous
	 *   response's last `page_id` (the cursor anchor).
	 *
	 * @since 7.0.0 The `$cursor` parameter was added.
	 */
	public function printPageList( $offset = 0, $limit = 30, ?int $cursor = null ): void {
		global $smwgNamespacesWithSemanticLinks;

		$cursorMode = $cursor !== null;

		$dbr = self::getDBHandle();
		$this->prepareSerialization();
		$this->delay_flush = 35; // don't do intermediate flushes with default parameters
		$linkCache = MediaWikiServices::getInstance()->getLinkCache();

		$this->serializer->startSerialization();
		$this->serializer->serializeExpData( $this->expDataFactory->newOntologyExpData( '' ) );

		$query = '';
		foreach ( $smwgNamespacesWithSemanticLinks as $ns => $enabled ) {
			if ( $enabled ) {
				if ( $query !== '' ) {
					$query .= ' OR ';
				}
				$query .= 'page_namespace = ' . $dbr->addQuotes( $ns );
			}
		}

		$queryBuilder = $dbr->newSelectQueryBuilder()
			->select( [ 'page_id', 'page_title', 'page_namespace' ] )
			->from( 'page' )
			->orderBy( 'page_id', 'ASC' )
			->limit( $limit )
			->caller( 'SMW::RDF::PrintPageList' );

		if ( $cursorMode ) {
			if ( $cursor > 0 ) {
				$queryBuilder->where( 'page_id > ' . (int)$cursor );
			}
			// `$cursor === 0` is the first page in cursor mode: no predicate
			// added, just ORDER BY page_id ASC + LIMIT.
		} else {
			$queryBuilder->offset( $offset );
		}

		if ( $query !== '' ) {
			$queryBuilder->where( $query );
		}

		$res = $queryBuilder->fetchResultSet();
		$foundpages = false;
		$lastPageId = 0;

		foreach ( $res as $row ) {
			$foundpages = true;
			// Advance the cursor before serialization. A row that throws
			// `DataItemException` below should not be retried on the next
			// page request; matches the legacy OFFSET behaviour of always
			// advancing regardless of per-row outcome.
			$lastPageId = (int)$row->page_id;
			try {
				$diPage = new WikiPage( $row->page_title, $row->page_namespace, '' );
				$this->serializePage( $diPage, 0 );
				$this->flush();
				$linkCache->clear();
			} catch ( DataItemException ) {
				// strange data, who knows, not our DB table, keep calm and carry on
			}
		}

		if ( $foundpages ) { // add link to next result page
			$exporter = Exporter::getInstance();
			$continuationParam = $cursorMode
				? 'cursor=' . $lastPageId
				: 'offset=' . ( $offset + $limit );

			// check whether we have title as a first parameter or in URL
			if ( strpos( $exporter->expandURI( '&wikiurl;' ), '?' ) === false ) {
				$nexturl = $exporter->expandURI( '&export;?' ) . $continuationParam;
			} else {
				$nexturl = $exporter->expandURI( '&export;&amp;' ) . $continuationParam;
			}

			$expData = new ExpData( new ExpResource( $nexturl ) );
			$ed = new ExpData( $exporter->newExpNsResourceById( 'owl', 'Thing' ) );
			$expData->addPropertyObjectValue(
				$exporter->newExpNsResourceById( 'rdf', 'type' ),
				$ed
			);
			$ed = new ExpData( new ExpResource( $nexturl ) );
			$expData->addPropertyObjectValue(
				$exporter->newExpNsResourceById( 'rdfs', 'isDefinedBy' ),
				$ed
			);
			$this->serializer->serializeExpData( $expData );
		}

		$this->serializer->finishSerialization();
		$this->flush( true );
	}

	/**
	 * Print basic information about this site.
	 */
	public function printWikiInfo(): void {
		$this->prepareSerialization();
		$this->delay_flush = 35; // don't do intermediate flushes with default parameters

		$this->serializer->startSerialization();
		$this->serializer->serializeExpData( $this->expDataFactory->newOntologyExpData( '' ) );
		$this->serializer->serializeExpData( $this->expDataFactory->newSiteExpData() );
		$this->serializer->serializeExpData( $this->expDataFactory->newDefinedExpData() );
		$this->serializer->finishSerialization();

		$this->flush( true );
	}

	/**
	 * This function checks whether some article fits into a given namespace
	 * restriction. Restrictions are encoded as follows: a non-negative number
	 * requires the namespace to be identical to the given number; "-1"
	 * requires the namespace to be different from Category, Property, and
	 * Type; "false" means "no restriction".
	 *
	 * @param $res mixed encoding the restriction as described above
	 * @param $ns integer the namespace constant to be checked
	 *
	 * @return bool
	 */
	public static function fitsNsRestriction( $res, $ns ): bool {
		if ( $res === false ) {
			return true;
		}
		if ( is_array( $res ) ) {
			return in_array( $ns, $res );
		}
		if ( $res >= 0 ) {
			return ( $res == $ns );
		}
		return ( ( $res != NS_CATEGORY ) && ( $res != SMW_NS_PROPERTY ) );
	}

	private function getDeepRedirectTargetResolver(): DeepRedirectTargetResolver {
		if ( $this->deepRedirectTargetResolver === null ) {
			$this->deepRedirectTargetResolver = ApplicationFactory::getInstance()
				->newMwCollaboratorFactory()
				->newDeepRedirectTargetResolver();
		}

		return $this->deepRedirectTargetResolver;
	}

	private function isSemanticEnabled( $namespace ) {
		if ( $this->namespaceExaminer === null ) {
			$this->namespaceExaminer = ApplicationFactory::getInstance()->getNamespaceExaminer();
		}

		return $this->namespaceExaminer->isSemanticEnabled( $namespace );
	}

}

/**
 * @deprecated since 7.0.0
 */
class_alias( ExportController::class, 'SMWExportController' );
