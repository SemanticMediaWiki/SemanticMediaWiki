<?php

namespace SMW;

use InvalidArgumentException;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use Onoi\MessageReporter\MessageReporterAwareTrait;
use Psr\Log\LoggerAwareTrait;
use SMW\Connection\ConnectionManager;
use SMW\DataItems\Concept;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Exception\PredefinedPropertyLabelMismatchException;
use SMW\Lookup\ListLookup;
use SMW\Query\Query;
use SMW\Query\QueryResult;
use SMW\Services\Exception\ServiceNotFoundException;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\ChangeOp\ChangeDiff;
use SMW\SQLStore\ChangeOp\ChangeOp;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\SQLStore\PropertyTableIdReferenceFinder;
use SMW\SQLStore\PropertyTableInfoFetcher;
use SMW\SQLStore\Rebuilder\Rebuilder;
use SMW\Utils\Timer;

/**
 * This group contains all parts of SMW that relate to storing and retrieving
 * semantic data. SMW components that relate to semantic querying only have
 * their own group.
 *
 * @defgroup SMWStore SMWStore
 * @ingroup SMW
 */

/**
 * The abstract base class for all classes that implement access to some
 * semantic store. Besides the relevant interface, this class provides default
 * implementations for some optional methods, which inform the caller that
 * these methods are not implemented.
 *
 * Every store must also have the following methods. SMW calls them on any store,
 * although this class does not declare them:
 *
 * @method EntityIdManager getObjectIds()
 * @method PropertyTableDefinition[] getPropertyTables()
 * @method PropertyTableInfoFetcher getPropertyTableInfoFetcher()
 * @method PropertyTableIdReferenceFinder getPropertyTableIdReferenceFinder()
 * @method string[] refreshConceptCache( Title $concept )
 * @method void deleteConceptCache( Title $concept )
 * @method Concept|null getConceptCacheStatus( Title|WikiPage $concept )
 *
 * @ingroup SMWStore
 *
 * @author Markus Krötzsch
 */
abstract class Store implements QueryEngine {

	use MessageReporterAwareTrait;
	use LoggerAwareTrait;

	/**
	 * Option to define whether creating updates jobs is allowed for a request
	 * or not.
	 */
	const OPT_CREATE_UPDATE_JOB = 'opt.create.update.job';

	/**
	 * @var ConnectionManager
	 */
	protected $connectionManager = null;

	/**
	 * @var Options
	 */
	protected $options = null;

///// Reading methods /////

	/**
	 * @see EntityLookup::getSemanticData
	 *
	 * @param WikiPage $subject
	 * @param RequestOptions|string[]|bool $filter
	 */
	abstract public function getSemanticData( WikiPage $subject, $filter = false );

	/**
	 * @see EntityLookup::getPropertyValues
	 *
	 * @param WikiPage|null $subject
	 * @param Property $property
	 * @param RequestOptions|null $requestoptions
	 *
	 * @return array of DataItem
	 */
	abstract public function getPropertyValues( $subject, Property $property, $requestoptions = null );

	/**
	 * @see EntityLookup::getPropertySubjects
	 *
	 * @return WikiPage[]
	 */
	abstract public function getPropertySubjects( Property $property, $value, $requestoptions = null );

	/**
	 * Get an array of all subjects that have some value for the given
	 * property. The result is an array of WikiPage objects.
	 *
	 * @return WikiPage[]
	 */
	abstract public function getAllPropertySubjects( Property $property, $requestoptions = null );

	/**
	 * @see EntityLookup::getProperties
	 *
	 * @param WikiPage $subject denoting the subject
	 * @param RequestOptions|null $requestOptions optionally defining further options
	 *
	 * @return DataItem[]|array
	 */
	abstract public function getProperties( WikiPage $subject, $requestOptions = null );

	/**
	 * @see EntityLookup::getInProperties
	 *
	 * @param DataItem $object
	 * @param RequestOptions|null $requestOptions
	 *
	 * @return DataItem[]|array
	 */
	abstract public function getInProperties( DataItem $object, $requestOptions = null );

	/**
	 * Convenience method to find the sortkey of a WikiPage. The
	 * result is based on the contents of this store, and may differ from
	 * the MediaWiki database entry about a Title objects sortkey. If no
	 * sortkey is stored, the default sortkey (title string) is returned.
	 *
	 * @param WikiPage $dataItem
	 *
	 * @return string sortkey
	 */
	public function getWikiPageSortKey( WikiPage $dataItem ) {
		$dataItems = $this->getPropertyValues( $dataItem, new Property( '_SKEY' ) );

		if ( is_array( $dataItems ) && count( $dataItems ) > 0 ) {
			return end( $dataItems )->getString();
		}

		return str_replace( '_', ' ', $dataItem->getDBkey() );
	}

	/**
	 * Convenience method to find the redirect target of a WikiPage
	 * or Property object. Returns a dataitem of the same type that
	 * the input redirects to, or the input itself if there is no redirect
	 * or if it leads to a predefined property that no extension registers
	 * any more.
	 *
	 * @param DataItem $dataItem
	 *
	 * @return DataItem
	 */
	public function getRedirectTarget( DataItem $dataItem ) {
		if ( $dataItem instanceof WikiPage ) {
			return $this->findRedirectTarget( $dataItem, $dataItem );
		}

		if ( !$dataItem instanceof Property ) {
			throw new InvalidArgumentException(
				'Store::getRedirectTarget expects a Property or WikiPage object.'
			);
		}

		if ( !$dataItem->isUserDefined() ) {
			return $dataItem;
		}

		$wikipage = $dataItem->getDiWikiPage();

		if ( !$wikipage instanceof WikiPage ) {
			return $dataItem;
		}

		$entityCache = ApplicationFactory::getInstance()->getEntityCache();

		try {
			return DataItem::newFromSerialization(
				DataItem::TYPE_PROPERTY,
				$entityCache->getWithSetCallback(
					$wikipage,
					self::makeRedirectCacheKey( $entityCache, $wikipage ),
					EntityCache::TTL_DAY,
					fn () => $this->findRedirectTarget( $dataItem, $wikipage )->getSerialization()
				)
			);
		} catch ( PredefinedPropertyLabelMismatchException ) {
			return $dataItem;
		}
	}

	/**
	 * @internal
	 * @since 7.5.3
	 */
	public static function makeRedirectCacheKey( EntityCache $entityCache, WikiPage $propertyPage ): string {
		return $entityCache->makeKey( 'redirect', $propertyPage->getHash() );
	}

	private function findRedirectTarget( DataItem $dataItem, WikiPage $wikipage ): DataItem {
		$dataItems = $this->getPropertyValues( $wikipage, new Property( '_REDI' ) );

		if ( !is_array( $dataItems ) || count( $dataItems ) === 0 ) {
			return $dataItem;
		}

		$redirectDataItem = end( $dataItems );

		if ( $dataItem instanceof Property && $redirectDataItem instanceof WikiPage ) {
			return Property::newFromUserLabel( $redirectDataItem->getDBkey() );
		}

		return $redirectDataItem;
	}

///// Writing methods /////

	/**
	 * Delete all semantic properties that the given subject has. This
	 * includes relations, attributes, and special properties. This does
	 * not delete the respective text from the wiki, but only clears the
	 * stored data.
	 *
	 * @param Title $subject
	 */
	abstract public function deleteSubject( Title $subject );

	/**
	 * Update the semantic data stored for some individual. The data is
	 * given as a SemanticData object, which contains all semantic data
	 * for one particular subject.
	 *
	 * @param SemanticData $data
	 *
	 * @return Status|null what the update changed, as the SQLStore names it with change_diff and sortkey_changed
	 */
	abstract protected function doDataUpdate( SemanticData $data );

	/**
	 * Update the semantic data stored for some individual. The data is
	 * given as a SemanticData object, which contains all semantic data
	 * for one particular subject.
	 *
	 * @param SemanticData $semanticData
	 */
	public function updateData( SemanticData $semanticData ) {
		Timer::start( __METHOD__ );

		$applicationFactory = ApplicationFactory::getInstance();
		$hookContainer = MediaWikiServices::getInstance()->getHookContainer();

		$subject = $semanticData->getSubject();
		$hash = $subject->getHash();

		$hookContainer->run( 'SMW::Store::BeforeDataUpdateComplete', [ $this, $semanticData ] );

		$status = $this->doDataUpdate( $semanticData );

		$hookContainer->run( 'SMW::Store::AfterDataUpdateComplete', [ $this, $semanticData ] );

		$rev = $semanticData->getExtensionData( 'revision_id' );
		$procTime = Timer::getElapsedTime( __METHOD__, 5 );

		$this->logger->info(
			'Store Update completed: {hash} rev: {rev} procTime: {procTime}',
			[
				'method' => __METHOD__,
				'role' => 'production',
				'hash' => $hash,
				'rev' => $rev,
				'procTime' => $procTime
			]
		);

		if ( !$this->getOption( 'smwgAutoRefreshSubject' ) ||
			$semanticData->getOption( Enum::OPT_SUSPEND_PURGE )
		) {
			$this->logger->info(
				'Store Skipping html, parser cache purge',
				[
					'role' => 'user'
				]
			);
			return;
		}

		$unshownProperties = $semanticData->getOption( Enum::OPT_UNSHOWN_PROPERTIES );

		if ( is_array( $unshownProperties ) && !$this->changesShownData( $status, $unshownProperties ) ) {
			$this->logger->info(
				'Store Skipping parser cache purge, the cached rendering cannot show the change',
				[
					'role' => 'user'
				]
			);
			return;
		}

		$pageUpdater = $applicationFactory->getPageUpdaterFactory()->newPageUpdater();

		$pageUpdater->addPage( $subject->getTitle() );

		// The cached rendering was made moments ago, so a purge in its second must cover it too
		if ( is_array( $unshownProperties ) ) {
			$pageUpdater->alsoPurgeTheCurrentSecond();
		}

		$pageUpdater->markAsPending();

		$pageUpdater->doPurgeParserCache();
		$pageUpdater->doPurgeHtmlCache();
		$pageUpdater->pushUpdate();
	}

	/**
	 * @param Status|null $status what doDataUpdate() returned, which names the changes for the SQLStore
	 * @param string[] $unshownProperties
	 */
	private function changesShownData( $status, array $unshownProperties ): bool {
		$changeDiff = $status instanceof Status && $status->has( 'change_diff' ) ? $status->get( 'change_diff' ) : null;

		if ( !$changeDiff instanceof ChangeDiff || ( $status->has( 'sortkey_changed' ) && $status->get( 'sortkey_changed' ) ) ) {
			return true;
		}

		$changedProperties = $changeDiff->getChangedPropertyKeys();

		// A page's first data counts in full, as its queries ran before it had any
		if ( $changeDiff->getChangeListByType( ChangeOp::OP_DELETE ) === [] ) {
			return $changedProperties !== [];
		}

		return array_diff( $changedProperties, $unshownProperties ) !== [];
	}

	/**
	 * Clear all semantic data specified for some page.
	 *
	 * @param WikiPage $di
	 */
	public function clearData( WikiPage $di ): void {
		$this->updateData( new SemanticData( $di ) );
	}

	/**
	 * Update the store to reflect a renaming of some article. Normally
	 * this happens when moving pages in the wiki, and in this case there
	 * is also a new redirect page generated at the old position. The title
	 * objects given are only used to specify the name of the title before
	 * and after the move -- do not use their IDs for anything! The ID of
	 * the moved page is given in $pageid, and the ID of the newly created
	 * redirect, if any, is given by $redirid. If no new page was created,
	 * $redirid will be 0.
	 */
	abstract public function changeTitle( Title $oldtitle, Title $newtitle, $pageid, $redirid = 0 );

///// Query answering /////

	/**
	 * @note Change the signature in 3.* to avoid for subclasses to manage the
	 * hooks; keep the current signature to adhere semver for the 2.* branch
	 *
	 * Execute the provided query and return the result as an
	 * QueryResult if the query was a usual instance retrieval query. In
	 * the case that the query asked for a plain string (querymode
	 * MODE_COUNT or MODE_DEBUG) a plain wiki and HTML-compatible string is
	 * returned.
	 *
	 * @param Query $query
	 *
	 * @return QueryResult
	 */
	abstract public function getQueryResult( Query $query );

	/**
	 * @note Change the signature to abstract for the 3.* branch
	 *
	 * @since  2.1
	 *
	 * @param Query $query
	 *
	 * @return QueryResult
	 */
	abstract protected function fetchQueryResult( Query $query );

///// Special page functions /////

	/**
	 * Return all properties that have been used on pages in the wiki. The
	 * result is an array of arrays, each containing a property data item
	 * and a count. The expected order is alphabetical w.r.t. to property
	 * names.
	 *
	 * If there is an error on creating some property object, then a
	 * suitable Error object might be returned in its place. Even if
	 * there are errors, the function should always return the number of
	 * results requested (otherwise callers might assume that there are no
	 * further results to ask for).
	 *
	 * @param RequestOptions|null $requestoptions
	 */
	abstract public function getPropertiesSpecial( $requestoptions = null ): ListLookup;

	/**
	 * Return all properties that have been declared in the wiki but that
	 * are not used on any page. Stores might restrict here to those
	 * properties that have been given a type if they have no efficient
	 * means of accessing the set of all pages in the property namespace.
	 *
	 * If there is an error on creating some property object, then a
	 * suitable Error object might be returned in its place. Even if
	 * there are errors, the function should always return the number of
	 * results requested (otherwise callers might assume that there are no
	 * further results to ask for).
	 *
	 * @param RequestOptions|null $requestoptions
	 */
	abstract public function getUnusedPropertiesSpecial( $requestoptions = null ): ListLookup;

	/**
	 * Return all properties that are used on some page but that do not
	 * have any page describing them. Stores that have no efficient way of
	 * accessing the set of all existing pages can extend this list to all
	 * properties that are used but do not have a type assigned to them.
	 *
	 * @param RequestOptions|null $requestoptions
	 */
	abstract public function getWantedPropertiesSpecial( $requestoptions = null ): ListLookup;

	/**
	 * Return statistical information as an associative array with the
	 * following keys:
	 * - 'PROPUSES': Number of property instances (value assignments) in the datatbase
	 * - 'USEDPROPS': Number of properties that are used with at least one value
	 * - 'DECLPROPS': Number of properties that have been declared (i.e. assigned a type)
	 * - 'OWNPAGE': Number of properties with their own page
	 * - 'QUERY': Number of inline queries
	 * - 'QUERYSIZE': Represents collective query size
	 * - 'CONCEPTS': Number of declared concepts
	 * - 'SUBOBJECTS': Number of declared subobjects
	 *
	 * @return array
	 */
	abstract public function getStatistics();

	/**
	 * Store administration
	 */

	/**
	 * @private
	 *
	 * Returns store specific services. Services are registered with the store
	 * implementation and may provide different services that are only available
	 * for a particular store.
	 *
	 * @since 3.0
	 *
	 * @param string $service
	 *
	 * @return mixed
	 * @throws ServiceNotFoundException
	 */
	public function service( $service, ...$args ) {
		throw new ServiceNotFoundException( $service );
	}

	/**
	 * Setup all storage structures properly for using the store. This
	 * function performs tasks like creation of database tables. It is
	 * called upon installation as well as on upgrade: hence it must be
	 * able to upgrade existing storage structures if needed. It should
	 * return "true" if successful and return a meaningful string error
	 * message otherwise.
	 *
	 * The parameter $verbose determines whether the procedure is allowed
	 * to report on its progress. This is doen by just using print and
	 * possibly ob_flush/flush. This is also relevant for preventing
	 * timeouts during long operations. All output must be valid in an HTML
	 * context, but should preferably be plain text, possibly with some
	 * linebreaks and weak markup.
	 *
	 * @param bool|Options $verbose
	 *
	 * @return bool Success indicator
	 */
	abstract public function setup( $verbose = true );

	/**
	 * Drop (delete) all storage structures created by setup(). This will
	 * delete all semantic data and possibly leave the wiki uninitialised.
	 *
	 * @param bool $verbose
	 */
	abstract public function drop( $verbose = true );

	/**
	 * Refresh some objects in the store, addressed by numerical ids. The
	 * meaning of the ids is private to the store, and does not need to
	 * reflect the use of IDs elsewhere (e.g. page ids). The store is to
	 * refresh $count objects starting from the given $index. Typically,
	 * updates are achieved by generating update jobs. After the operation,
	 * $index is set to the next index that should be used for continuing
	 * refreshing, or to -1 for signaling that no objects of higher index
	 * require refresh. The method returns a decimal number between 0 and 1
	 * to indicate the overall progress of the refreshing (e.g. 0.7 if 70%
	 * of all objects were refreshed).
	 *
	 * The optional parameter $namespaces may contain an array of namespace
	 * constants. If given, only objects from those namespaces will be
	 * refreshed. The default value FALSE disables this feature.
	 *
	 * The optional parameter $usejobs indicates whether updates should be
	 * processed later using MediaWiki jobs, instead of doing all updates
	 * immediately. The default is TRUE.
	 *
	 * @param &$index integer
	 * @param $count integer
	 * @param $namespaces mixed array or false
	 * @param $usejobs boolean
	 */
	abstract public function refreshData( &$index, $count, $namespaces = false, $usejobs = true ): Rebuilder;

	/**
	 * Setup the store.
	 *
	 * @since 1.8
	 *
	 * @param bool $verbose
	 * @param array|null $options
	 *
	 * @return bool Success indicator
	 */
	public static function setupStore( $verbose = true, $options = null ) {
		$store = StoreFactory::getStore();

		if ( isset( $options['verbose'] ) ) {
			$verbose = $options['verbose'];
		}

		if ( isset( $options['options'] ) ) {
			$options = $options['options'];
		}

		return $store->setup( $options );
	}

	/**
	 * @since 2.5
	 *
	 * @return Options
	 */
	public function getOptions(): Options {
		if ( $this->options === null ) {
			$this->options = new Options();
		}

		return $this->options;
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public function setOption( $key, $value ) {
		if ( $this->options === null ) {
			$this->options = new Options();
		}

		return $this->options->set( $key, $value );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $key
	 * @param mixed $default
	 *
	 * @return mixed
	 */
	public function getOption( $key, $default = null ) {
		if ( $this->options === null ) {
			$this->options = new Options();
		}

		return $this->options->safeGet( $key, $default );
	}

	/**
	 * @since 2.0
	 */
	public function clear(): void {
		ApplicationFactory::getInstance()->getEntityCache()->clearProcessCache();

		if ( $this->connectionManager !== null ) {
			$this->connectionManager->releaseConnections();
		}
	}

	/**
	 * @since 3.0
	 *
	 * @param string|null $type
	 *
	 * @return array
	 */
	public function getInfo( $type = null ): array|string {
		return [];
	}

	/**
	 * @since 2.1
	 *
	 * @param ConnectionManager $connectionManager
	 */
	public function setConnectionManager( ConnectionManager $connectionManager ): void {
		$this->connectionManager = $connectionManager;
	}

	/**
	 * @since 2.1
	 *
	 * @param int|string $type
	 *
	 * @return mixed
	 */
	public function getConnection( $type ) {
		if ( $this->connectionManager === null ) {
			$this->connectionManager = ApplicationFactory::getInstance()->getConnectionManager();
		}

		return $this->connectionManager->getConnection( $type );
	}

}
