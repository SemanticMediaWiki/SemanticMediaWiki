<?php

use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use Psr\Log\LoggerInterface;
use SMW\CacheFactory;
use SMW\Connection\ConnectionManager;
use SMW\ConstraintFactory;
use SMW\DataItemFactory;
use SMW\DataTypeRegistry;
use SMW\DependencyValidatorFactory;
use SMW\DisplayTitleFinder;
use SMW\Elastic\ElasticFactory;
use SMW\EntityCache;
use SMW\EventDispatcher\EventDispatcher;
use SMW\Factbox\FactboxFactory;
use SMW\Factbox\FactboxText;
use SMW\HierarchyLookup;
use SMW\Indicator\EntityExaminerIndicatorsFactory;
use SMW\InMemoryPoolCache;
use SMW\IteratorFactory;
use SMW\Listener\EventListener\EventListeners\InvalidateEntityCacheEventListener;
use SMW\Listener\EventListener\EventListeners\InvalidatePropertySpecificationLookupCacheEventListener;
use SMW\Listener\EventListener\EventListeners\InvalidateResultCacheEventListener;
use SMW\Localizer\Localizer;
use SMW\Maintenance\MaintenanceFactory;
use SMW\MediaWiki\Api\TaskFactory;
use SMW\MediaWiki\CachedRenderings;
use SMW\MediaWiki\Connection\ConnectionProvider;
use SMW\MediaWiki\Hooks\ArticleDelete;
use SMW\MediaWiki\Hooks\PersonalUrls;
use SMW\MediaWiki\Hooks\UserChange;
use SMW\MediaWiki\IndicatorRegistryFactory;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\JobQueue;
use SMW\MediaWiki\Jobs\ContentParserFactory;
use SMW\MediaWiki\Jobs\PageUpdaterFactory;
use SMW\MediaWiki\Jobs\ParserDataFactory;
use SMW\MediaWiki\LinkBatch;
use SMW\MediaWiki\MediaWikiNsContentReader;
use SMW\MediaWiki\MwCollaboratorFactory;
use SMW\MediaWiki\PageCompleter;
use SMW\MediaWiki\PageCreator;
use SMW\MediaWiki\ParsoidAnnotationLinks;
use SMW\MediaWiki\Permission\TitlePermissions;
use SMW\MediaWiki\PermissionManager;
use SMW\MediaWiki\PostProcHandlerFactory;
use SMW\MediaWiki\PurgedPages;
use SMW\MediaWiki\RevisionGuard;
use SMW\NamespaceExaminer;
use SMW\Parser\InTextAnnotationParserFactory;
use SMW\ParserFunctionFactory;
use SMW\Property\AnnotatorFactory;
use SMW\Property\SpecificationLookup;
use SMW\PropertyLabelFinder;
use SMW\Protection\ProtectionValidator;
use SMW\Protection\SavedRevisions;
use SMW\Query\Cache\ResultCache;
use SMW\Query\Processor\ParamListProcessor;
use SMW\Query\Processor\QueryCreator;
use SMW\Query\QuerySourceFactory;
use SMW\QueryFactory;
use SMW\Schema\SchemaFactory;
use SMW\SerializerFactory;
use SMW\Services\DataValueServiceFactory;
use SMW\Services\ImporterServiceFactory;
use SMW\Services\ServicesFactory;
use SMW\Settings;
use SMW\SetupFile;
use SMW\SiteReadiness;
use SMW\SQLStore\QueryDependencyLinksStoreFactory;
use SMW\SQLStore\QueryEngine\FulltextSearchTableFactory;
use SMW\Store;
use SMW\StoreFactory;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * Service wiring for SMW. Registered via `extension.json`'s
 * `ServiceWiringFiles`; each callback registers an `SMW.<Name>` service on
 * MediaWiki's `ServiceContainer`.
 *
 * The callbacks resolve their dependencies as follows:
 *
 * - MediaWiki-core service: `$services->getXxx()`.
 *
 * - SMW factory-method services defined on `ServicesFactory` directly (not in
 *   this file): `ServicesFactory::getInstance()->newX()` or similar.
 *
 * - Sibling SMW service: the matching `ServicesFactory::getX()` accessor or
 *   `$services->getService( 'SMW.X' )`. These return the same instance, except
 *   for ObjectCache and EventDispatcher, whose accessors bypass the container.
 *
 * @codeCoverageIgnore
 *
 * @license GPL-2.0-or-later
 * @since 7.0.0
 */
return [

	'SMW.Settings' => static function ( MediaWikiServices $services ): Settings {
		$settings = new Settings();

		$settings->setHookContainer(
			$services->getHookContainer()
		);

		$settings->loadFromGlobals();

		return $settings;
	},

	'SMW.Store' => static function ( MediaWikiServices $services ): Store {
		$servicesFactory = ServicesFactory::getInstance();

		$settings = $servicesFactory->getSettings();

		$store = $settings->get( 'smwgDefaultStore' );
		$instance = StoreFactory::getStore( $store );

		$configs = [
			'smwgDefaultStore',
			'smwgAutoRefreshSubject',
			'smwgEnableUpdateJobs',
			'smwgQEqualitySupport',
			'smwgElasticsearchConfig',
		];

		foreach ( $configs as $config ) {
			$instance->setOption( $config, $settings->get( $config ) );
		}

		$instance->setLogger(
			LoggerFactory::getInstance( 'smw' )
		);

		return $instance;
	},

	'SMW.ObjectCache' => static function ( MediaWikiServices $services ): BagOStuff {
		// MediaWiki-native BagOStuff over the configured $smwgMainCacheType,
		// resolved through ServicesFactory.
		return ServicesFactory::getInstance()->getObjectCache();
	},

	'SMW.EntityCache' => static function ( MediaWikiServices $services ): EntityCache {
		$servicesFactory = ServicesFactory::getInstance();

		return new EntityCache(
			$servicesFactory->getObjectCache(),
			new MapCacheLRU( 1000 )
		);
	},

	'SMW.JobQueue' => static function ( MediaWikiServices $services ): JobQueue {
		return new JobQueue(
			$services->getJobQueueGroup()
		);
	},

	'SMW.LinkBatch' => static function ( MediaWikiServices $services ): LinkBatch {
		return new LinkBatch(
			$services->getLinkBatchFactory()->newLinkBatch()
		);
	},

	'SMW.PermissionManager' => static function ( MediaWikiServices $services ): PermissionManager {
		return new PermissionManager( $services->getPermissionManager() );
	},

	'SMW.RevisionGuard' => static function ( MediaWikiServices $services ): RevisionGuard {
		$revisionGuard = new RevisionGuard(
			$services->getRevisionLookup()
		);

		$revisionGuard->setHookContainer(
			$services->getHookContainer()
		);

		return $revisionGuard;
	},

	'SMW.ConnectionManager' => static function ( MediaWikiServices $services ): ConnectionManager {
		return new ConnectionManager();
	},

	'SMW.SetupFile' => static function ( MediaWikiServices $services ): SetupFile {
		return new SetupFile();
	},

	'SMW.SiteReadiness' => static function ( MediaWikiServices $services ): SiteReadiness {
		return new SiteReadiness();
	},

	'SMW.MediaWikiNsContentReader' => static function ( MediaWikiServices $services ): MediaWikiNsContentReader {
		$servicesFactory = ServicesFactory::getInstance();

		$mediaWikiNsContentReader = new MediaWikiNsContentReader();

		$mediaWikiNsContentReader->setRevisionGuard(
			$servicesFactory->getRevisionGuard()
		);

		return $mediaWikiNsContentReader;
	},

	'SMW.InMemoryPoolCache' => static function ( MediaWikiServices $services ): InMemoryPoolCache {
		return InMemoryPoolCache::getInstance();
	},

	'SMW.PropertyAnnotatorFactory' => static function ( MediaWikiServices $services ): AnnotatorFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new AnnotatorFactory( $servicesFactory->getStore(), $servicesFactory->getPageCreator() );
	},

	'SMW.ConnectionProvider' => static function ( MediaWikiServices $services ): ConnectionProvider {
		$connectionProvider = new ConnectionProvider();

		$connectionProvider->setLogger(
			LoggerFactory::getInstance( 'smw' )
		);

		return $connectionProvider;
	},

	'SMW.SchemaFactory' => static function ( MediaWikiServices $services ): SchemaFactory {
		return new SchemaFactory();
	},

	'SMW.ConstraintFactory' => static function ( MediaWikiServices $services ): ConstraintFactory {
		return new ConstraintFactory();
	},

	'SMW.ElasticFactory' => static function ( MediaWikiServices $services ): ElasticFactory {
		return new ElasticFactory();
	},

	'SMW.QueryCreator' => static function ( MediaWikiServices $services ): QueryCreator {
		$servicesFactory = ServicesFactory::getInstance();

		$settings = $servicesFactory->getSettings();

		$queryCreator = new QueryCreator(
			$servicesFactory->getQueryFactory(),
			$settings->get( 'smwgQDefaultNamespaces' ),
			$settings->get( 'smwgQDefaultLimit' )
		);

		$queryCreator->setQFeatures(
			$settings->get( 'smwgQFeatures' )
		);

		$queryCreator->setQConceptFeatures(
			$settings->get( 'smwgQConceptFeatures' )
		);

		return $queryCreator;
	},

	'SMW.ParamListProcessor' => static function ( MediaWikiServices $services ): ParamListProcessor {
		return new ParamListProcessor();
	},

	'SMW.FactboxText' => static function ( MediaWikiServices $services ): FactboxText {
		return new FactboxText();
	},

	'SMW.IteratorFactory' => static function ( MediaWikiServices $services ): IteratorFactory {
		return new IteratorFactory();
	},

	'SMW.JobFactory' => static function ( MediaWikiServices $services ): JobFactory {
		return new JobFactory( $services->getJobFactory() );
	},

	'SMW.TaskFactory' => static function ( MediaWikiServices $services ): TaskFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new TaskFactory(
			$servicesFactory->getStore(),
			$servicesFactory->getJobQueue(),
			$servicesFactory->getObjectCache(),
			$servicesFactory->getSettings(),
			$servicesFactory->getJobFactory(),
			$services->getHookContainer()
		);
	},

	'SMW.FactboxFactory' => static function ( MediaWikiServices $services ): FactboxFactory {
		return new FactboxFactory();
	},

	'SMW.QuerySourceFactory' => static function ( MediaWikiServices $services ): QuerySourceFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new QuerySourceFactory(
			$servicesFactory->getStore(),
			$servicesFactory->getSettings()->get( 'smwgQuerySources' )
		);
	},

	'SMW.QueryFactory' => static function ( MediaWikiServices $services ): QueryFactory {
		return new QueryFactory();
	},

	'SMW.DataItemFactory' => static function ( MediaWikiServices $services ): DataItemFactory {
		return new DataItemFactory();
	},

	'SMW.DataTypeRegistry' => static function ( MediaWikiServices $services ): DataTypeRegistry {
		return DataTypeRegistry::getInstance();
	},

	'SMW.QueryDependencyLinksStoreFactory' => static function ( MediaWikiServices $services ): QueryDependencyLinksStoreFactory {
		return new QueryDependencyLinksStoreFactory();
	},

	'SMW.PropertySpecificationLookup' => static function ( MediaWikiServices $services ): SpecificationLookup {
		$servicesFactory = ServicesFactory::getInstance();

		$contentLanguage = Localizer::getInstance()->getContentLanguage();

		$propertySpecificationLookup = new SpecificationLookup(
			$servicesFactory->getStore(),
			$servicesFactory->getEntityCache()
		);

		$propertySpecificationLookup->setLanguageCode(
			$contentLanguage->getCode()
		);

		return $propertySpecificationLookup;
	},

	'SMW.ProtectionValidator' => static function ( MediaWikiServices $services ): ProtectionValidator {
		$servicesFactory = ServicesFactory::getInstance();

		$settings = $servicesFactory->getSettings();

		$protectionValidator = new ProtectionValidator(
			$servicesFactory->getStore(),
			$servicesFactory->getEntityCache(),
			$servicesFactory->getPermissionManager(),
			$servicesFactory->getPageCreator(),
			$services->getRestrictionStore()
		);

		$protectionValidator->setImportPerformers(
			$settings->get( 'smwgImportPerformers' )
		);

		$protectionValidator->setEditProtectionRight(
			$settings->get( 'smwgEditProtectionRight' )
		);

		$protectionValidator->setCreateProtectionRight(
			$settings->get( 'smwgCreateProtectionRight' )
		);

		$protectionValidator->setChangePropagationProtection(
			$settings->get( 'smwgChangePropagationProtection' )
		);

		return $protectionValidator;
	},

	'SMW.TitlePermissions' => static function ( MediaWikiServices $services ): TitlePermissions {
		$servicesFactory = ServicesFactory::getInstance();

		return new TitlePermissions(
			$servicesFactory->getProtectionValidator(),
			$servicesFactory->getPermissionManager()
		);
	},

	'SMW.PageCompleter' => static function ( MediaWikiServices $services ): PageCompleter {
		return new PageCompleter(
			$services->getService( 'SMW.NamespaceExaminer' ),
			$services->getService( 'SMW.ObjectCache' ),
			$services->getService( 'SMW.ApplicationFactory' ),
			$services->getHookContainer(),
			$services->getRestrictionStore()
		);
	},

	'SMW.ParsoidAnnotationLinks' => static function ( MediaWikiServices $services ): ParsoidAnnotationLinks {
		return new ParsoidAnnotationLinks( $services->getConnectionProvider(), $services->getLinkTargetLookup() );
	},

	'SMW.ContentParserFactory' => static function ( MediaWikiServices $services ): ContentParserFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new ContentParserFactory(
			static fn (): Parser => $services->getParser(),
			$servicesFactory->getRevisionGuard()
		);
	},

	'SMW.ParserDataFactory' => static function ( MediaWikiServices $services ): ParserDataFactory {
		return new ParserDataFactory(
			LoggerFactory::getInstance( 'smw' )
		);
	},

	'SMW.PageUpdaterFactory' => static function ( MediaWikiServices $services ): PageUpdaterFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new PageUpdaterFactory( $servicesFactory );
	},

	'SMW.Logger' => static function ( MediaWikiServices $services ): LoggerInterface {
		return LoggerFactory::getInstance( 'smw' );
	},

	'SMW.PropertyLabelFinder' => static function ( MediaWikiServices $services ): PropertyLabelFinder {
		$servicesFactory = ServicesFactory::getInstance();

		$lang = Localizer::getInstance()->getLang();

		return new PropertyLabelFinder(
			$servicesFactory->getStore(),
			$lang->getPropertyLabels(),
			$lang->getCanonicalPropertyLabels(),
			$lang->getCanonicalDatatypeLabels()
		);
	},

	'SMW.ResultCache' => static function ( MediaWikiServices $services ): ResultCache {
		$servicesFactory = ServicesFactory::getInstance();

		return $servicesFactory->newResultCache();
	},

	'SMW.InvalidateResultCacheEventListener' => static function ( MediaWikiServices $services ): InvalidateResultCacheEventListener {
		$servicesFactory = ServicesFactory::getInstance();

		return new InvalidateResultCacheEventListener(
			$servicesFactory->getResultCache()
		);
	},

	'SMW.InvalidateEntityCacheEventListener' => static function ( MediaWikiServices $services ): InvalidateEntityCacheEventListener {
		$servicesFactory = ServicesFactory::getInstance();

		return new InvalidateEntityCacheEventListener(
			$servicesFactory->getEntityCache()
		);
	},

	'SMW.InvalidatePropertySpecificationLookupCacheEventListener' => static function ( MediaWikiServices $services ): InvalidatePropertySpecificationLookupCacheEventListener {
		$servicesFactory = ServicesFactory::getInstance();

		return new InvalidatePropertySpecificationLookupCacheEventListener(
			$servicesFactory->getPropertySpecificationLookup()
		);
	},

	'SMW.SerializerFactory' => static function ( MediaWikiServices $services ): SerializerFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new SerializerFactory( $servicesFactory->getStore() );
	},

	'SMW.ParserFunctionFactory' => static function ( MediaWikiServices $services ): ParserFunctionFactory {
		return new ParserFunctionFactory();
	},

	'SMW.MaintenanceFactory' => static function ( MediaWikiServices $services ): MaintenanceFactory {
		return new MaintenanceFactory();
	},

	'SMW.CacheFactory' => static function ( MediaWikiServices $services ): CacheFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new CacheFactory(
			$servicesFactory->getSettings()->get( 'smwgMainCacheType' )
		);
	},

	'SMW.PageCreator' => static function ( MediaWikiServices $services ): PageCreator {
		return new PageCreator();
	},

	'SMW.MwCollaboratorFactory' => static function ( MediaWikiServices $services ): MwCollaboratorFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new MwCollaboratorFactory( $servicesFactory );
	},

	'SMW.IndicatorRegistryFactory' => static function ( MediaWikiServices $services ): IndicatorRegistryFactory {
		return new IndicatorRegistryFactory(
			new EntityExaminerIndicatorsFactory()
		);
	},

	'SMW.PostProcHandlerFactory' => static function ( MediaWikiServices $services ): PostProcHandlerFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new PostProcHandlerFactory(
			$servicesFactory->getObjectCache(),
			$servicesFactory->getSettings()
		);
	},

	'SMW.InTextAnnotationParserFactory' => static function ( MediaWikiServices $services ): InTextAnnotationParserFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new InTextAnnotationParserFactory(
			$services->getService( 'SMW.MwCollaboratorFactory' ),
			$servicesFactory->getSettings(),
			$services->getHookContainer()
		);
	},

	'SMW.NamespaceExaminer' => static function ( MediaWikiServices $services ): NamespaceExaminer {
		$servicesFactory = ServicesFactory::getInstance();

		$settings = $servicesFactory->getSettings();

		$namespaceExaminer = new NamespaceExaminer(
			$settings->get( 'smwgNamespacesWithSemanticLinks' )
		);

		$namespaceExaminer->setValidNamespaces(
			$services->getNamespaceInfo()->getValidNamespaces()
		);

		return $namespaceExaminer;
	},

	'SMW.DataValueServiceFactory' => static function ( MediaWikiServices $services ): DataValueServiceFactory {
		$servicesFactory = ServicesFactory::getInstance();

		$servicesContainer = DataValueServiceFactory::newServicesContainer(
			$servicesFactory->getSettings()->get( 'smwgServicesFileDir' )
		);

		return new DataValueServiceFactory( $servicesContainer );
	},

	'SMW.ImporterServiceFactory' => static function ( MediaWikiServices $services ): ImporterServiceFactory {
		$servicesFactory = ServicesFactory::getInstance();

		$servicesContainer = ImporterServiceFactory::newServicesContainer(
			$servicesFactory->getSettings()->get( 'smwgServicesFileDir' )
		);

		return new ImporterServiceFactory( $servicesContainer );
	},

	'SMW.DisplayTitleFinder' => static function ( MediaWikiServices $services ): DisplayTitleFinder {
		$servicesFactory = ServicesFactory::getInstance();

		$settings = $servicesFactory->getSettings();

		$displayTitleFinder = new DisplayTitleFinder(
			$servicesFactory->getStore(),
			$servicesFactory->getEntityCache()
		);

		$displayTitleFinder->setCanUse(
			$settings->isFlagSet( 'smwgDVFeatures', SMW_DV_WPV_DTITLE )
		);

		return $displayTitleFinder;
	},

	'SMW.HierarchyLookup' => static function ( MediaWikiServices $services ): HierarchyLookup {
		$servicesFactory = ServicesFactory::getInstance();

		$settings = $servicesFactory->getSettings();

		$hierarchyLookup = new HierarchyLookup(
			$servicesFactory->getStore(),
			$servicesFactory->getObjectCache()
		);

		$hierarchyLookup->setLogger(
			LoggerFactory::getInstance( 'smw' )
		);

		$hierarchyLookup->setSubcategoryDepth(
			$settings->get( 'smwgQSubcategoryDepth' )
		);

		$hierarchyLookup->setSubpropertyDepth(
			$settings->get( 'smwgQSubpropertyDepth' )
		);

		return $hierarchyLookup;
	},

	'SMW.SavedRevisions' => static function ( MediaWikiServices $services ): SavedRevisions {
		return new SavedRevisions();
	},

	'SMW.PurgedPages' => static function ( MediaWikiServices $services ): PurgedPages {
		return new PurgedPages( $services->getJsonCodec() );
	},

	'SMW.CachedRenderings' => static function ( MediaWikiServices $services ): CachedRenderings {
		return new CachedRenderings();
	},

	'SMW.EventDispatcher' => static function ( MediaWikiServices $services ): EventDispatcher {
		return ServicesFactory::getInstance()->getEventDispatcher();
	},

	'SMW.DependencyValidatorFactory' => static function ( MediaWikiServices $services ): DependencyValidatorFactory {
		$servicesFactory = ServicesFactory::getInstance();

		return new DependencyValidatorFactory(
			$servicesFactory->getNamespaceExaminer(),
			$servicesFactory->getQueryDependencyLinksStoreFactory(),
			$servicesFactory->getObjectCache(),
			$servicesFactory->getEventDispatcher()
		);
	},

	'SMW.PersonalUrls' => static function ( MediaWikiServices $services ): PersonalUrls {
		$servicesFactory = ServicesFactory::getInstance();
		return new PersonalUrls(
			$servicesFactory->getJobQueue(),
			$services->getUserOptionsLookup(),
			$servicesFactory->getSettings(),
			$servicesFactory->getPermissionManager()
		);
	},

	'SMW.ApplicationFactory' => static function ( MediaWikiServices $services ): ServicesFactory {
		// ApplicationFactory is the legacy alias for ServicesFactory. A handful of
		// hook handlers still take it as a constructor dependency while their
		// internals are being unwound (LinksUpdateComplete, ParserAfterTidy).
		return ServicesFactory::getInstance();
	},

	'SMW.UserChange' => static function ( MediaWikiServices $services ): UserChange {
		$servicesFactory = ServicesFactory::getInstance();
		return new UserChange(
			$servicesFactory->getNamespaceExaminer(),
			$servicesFactory->newJobFactory()
		);
	},

	'SMW.ArticleDelete' => static function ( MediaWikiServices $services ): ArticleDelete {
		$servicesFactory = ServicesFactory::getInstance();
		return new ArticleDelete(
			$servicesFactory->getStore(),
			$servicesFactory->newJobFactory(),
			$servicesFactory->getEventDispatcher(),
			$servicesFactory->getSerializerFactory(),
			$servicesFactory->getRevisionGuard()
		);
	},

	'SMW.FulltextSearchTableFactory' => static function ( MediaWikiServices $services ): FulltextSearchTableFactory {
		return new FulltextSearchTableFactory();
	},

];
