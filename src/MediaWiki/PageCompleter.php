<?php

namespace SMW\MediaWiki;

use MediaWiki\Content\Content;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputLinkTypes;
use MediaWiki\Permissions\RestrictionStore;
use MediaWiki\Title\Title;
use SMW\DataModel\SemanticData;
use SMW\MediaWiki\Hooks\ArticlePurge;
use SMW\NamespaceExaminer;
use SMW\ParserData;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Settings;
use SMW\Site;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * Adds a parsed page's own data to its SemanticData (categories, sort key,
 * display title, protection, attachments, translation, and under Parsoid the
 * redirect and behaviour switches), and stores it when the page was purged.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class PageCompleter {

	/**
	 * Marks a page whose update was requested without a change to its text
	 */
	const CACHE_NAMESPACE = 'smw:parseraftertidy';

	public function __construct(
		private readonly NamespaceExaminer $namespaceExaminer,
		private readonly BagOStuff $cache,
		private readonly ApplicationFactory $servicesFactory,
		private readonly HookContainer $hookContainer,
		private readonly Settings $settings,
		private readonly RestrictionStore $restrictionStore,
	) {
	}

	/**
	 * Whether the parse gave the page data SMW stores, or an update of the page
	 * was requested elsewhere
	 */
	public function hasPageData( Title $title, ParserOutput $parserOutput ): bool {
		// T301915
		$displayTitle = $parserOutput->getPageProperty( 'displaytitle' ) ?? false;
		$parserDefaultSort = $parserOutput->getPageProperty( 'defaultsort' );

		$parserCategories = [];
		foreach ( $parserOutput->getCategoryNames() as $name ) {
			$parserCategories[$name] = $parserOutput->getCategorySortKey( $name );
		}

		if ( $displayTitle ||
			$parserOutput->getLinkList( ParserOutputLinkTypes::MEDIA ) !== [] ||
			$parserOutput->getExtensionData( 'translate-translation-page' ) ||
			$parserCategories ) {
			return true;
		}

		if ( ParserData::hasSemanticData( $parserOutput ) ||
			$this->restrictionStore->isProtected( $title, 'edit' ) ||
			$parserDefaultSort ) {
			return true;
		}

		$key = smwfCacheKey( self::CACHE_NAMESPACE, $title->getPrefixedDBKey() );

		// Allow to continue the processing even without a `[[...::...]]` text
		// so that a change (such as an approved file, page version) is run
		// through the annotation and update process as part of a programtic
		// purge request.
		// @see SemanticApprovedRevs#2
		if ( $this->cache->get( $key ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * After a legacy parse of a page with data (see hasPageData())
	 */
	public function complete( Title $title, ParserOutput $parserOutput ): void {
		$parserData = $this->servicesFactory->newParserData( $title, $parserOutput );

		$semanticData = $parserData->getSemanticData();

		$this->addPropertyAnnotations(
			$title,
			$parserOutput,
			$this->servicesFactory->singleton( 'PropertyAnnotatorFactory' ),
			$semanticData
		);

		$parserData->copyToParserOutput();
		$subject = $semanticData->getSubject();

		// Only carry out a purge where the InTextAnnotationParser have set
		// an appropriate context reference otherwise it is assumed that the hook
		// call is part of another non SMW related parse
		if ( $subject->getContextReference() !== null || $subject->getNamespace() === NS_FILE ) {
			$this->checkPurgeRequest( $title, $parserData );
		}
	}

	/**
	 * For a ParserOutput that Parsoid produced, what ParserAfterTidy has done
	 * after a legacy parse, behind the same conditions. A purge stores its data
	 * only where links updates parse with Parsoid too ($updatesLinks).
	 */
	public function completeParsoidOutput( Title $title, Content $content, ParserOutput $parserOutput, bool $updatesLinks ): void {
		$magicWords = $this->takeBehaviourSwitches( $parserOutput );
		( new MagicWordsFinder( $parserOutput ) )->pushMagicWordsToParserOutput( $magicWords );

		if ( !Site::isReady() || !$this->namespaceExaminer->isSemanticEnabled( $title->getNamespace() ) ) {
			return;
		}

		if ( $title->getNamespace() === SMW_NS_SCHEMA ) {
			return;
		}

		// As InternalParseBeforeLinks adds it for a page with text
		if ( $parserOutput->hasText() && trim( strip_tags( $parserOutput->getContentHolderText() ) ) !== '' ) {
			$parserOutput->addModules( [ 'ext.smw.styles' ] );
		}

		$redirectTarget = $content->getRedirectTarget();

		if ( $redirectTarget === null && $magicWords === [] && !$this->hasPageData( $title, $parserOutput ) ) {
			return;
		}

		$propertyAnnotatorFactory = $this->servicesFactory->singleton( 'PropertyAnnotatorFactory' );
		$parserData = $this->servicesFactory->newParserData( $title, $parserOutput );
		$semanticData = $parserData->getSemanticData();

		if ( $redirectTarget !== null ) {
			$redirectTargetFinder = new RedirectTargetFinder();
			$redirectTargetFinder->setRedirectTarget( Title::newFromLinkTarget( $redirectTarget ) );
			$propertyAnnotatorFactory->newRedirectPropertyAnnotator(
				$propertyAnnotatorFactory->newNullPropertyAnnotator( $semanticData ),
				$redirectTargetFinder
			)->addAnnotation();
		}

		$this->addPropertyAnnotations( $title, $parserOutput, $propertyAnnotatorFactory, $semanticData );
		$parserData->copyToParserOutput();

		if ( $updatesLinks ) {
			$this->checkPurgeRequest( $title, $parserData );
		}
	}

	/**
	 * Parsoid records behaviour switches as page properties; the legacy
	 * parser has SMW strip them from the text first.
	 *
	 * @return string[] the switches the page has
	 */
	private function takeBehaviourSwitches( ParserOutput $parserOutput ): array {
		$magicWords = [];

		foreach ( MagicWordsFinder::getBehaviourSwitchIds( $this->hookContainer ) as $magicWord ) {
			if ( $parserOutput->getPageProperty( $magicWord ) !== null ) {
				$magicWords[] = $magicWord;
			}

			$parserOutput->unsetPageProperty( $magicWord );
		}

		return $magicWords;
	}

	private function addPropertyAnnotations( Title $title, ParserOutput $parserOutput, $propertyAnnotatorFactory, $semanticData ): void {
		$propertyAnnotator = $propertyAnnotatorFactory->newNullPropertyAnnotator(
			$semanticData
		);

		$parserCategoryKeys = $parserOutput->getCategoryNames();

		$propertyAnnotator = $propertyAnnotatorFactory->newCategoryPropertyAnnotator(
			$propertyAnnotator,
			$parserCategoryKeys
		);

		$propertyAnnotator = $propertyAnnotatorFactory->newMandatoryTypePropertyAnnotator(
			$propertyAnnotator
		);

		$propertyAnnotator = $propertyAnnotatorFactory->newEditProtectedPropertyAnnotator(
			$propertyAnnotator,
			$title
		);

		// Special case! belongs to the EditProtectedPropertyAnnotator instance
		$propertyAnnotator->addTopIndicatorTo(
			$parserOutput
		);

		// T301915
		$displayTitle = $parserOutput->getPageProperty( 'displaytitle' ) ?? false;
		$parserDefaultSort = $parserOutput->getPageProperty( 'defaultsort' ) ?? '';

		$propertyAnnotator = $propertyAnnotatorFactory->newDisplayTitlePropertyAnnotator(
			$propertyAnnotator,
			$displayTitle,
			$parserDefaultSort
		);

		$propertyAnnotator = $propertyAnnotatorFactory->newSortKeyPropertyAnnotator(
			$propertyAnnotator,
			$parserDefaultSort
		);

		// #2300
		$propertyAnnotator = $propertyAnnotatorFactory->newTranslationPropertyAnnotator(
			$propertyAnnotator,
			$parserOutput->getExtensionData( 'translate-translation-page' )
		);

		// #3640
		$propertyAnnotator = $propertyAnnotatorFactory->newAttachmentLinkPropertyAnnotator(
			$propertyAnnotator,
			$parserOutput->getLinkList( ParserOutputLinkTypes::MEDIA )
		);

		$propertyAnnotator->addAnnotation();

		$this->hookContainer->run(
			'SMW::Parser::ParserAfterTidyPropertyAnnotationComplete',
			[ $propertyAnnotator, $parserOutput ]
		);
	}

	/**
	 * @note Article purge: In case an article was manually purged/moved
	 * the store is updated as well; for all other cases LinksUpdateComplete
	 * will handle the store update
	 *
	 * @note The purge action is isolated from any other request therefore using
	 * a static variable or any other messaging that is not persistent will not
	 * work hence the reliance on the cache as temporary persistence marker
	 */
	private function checkPurgeRequest( Title $title, $parserData ): ?bool {
		$start = microtime( true );

		$key = smwfCacheKey( ArticlePurge::CACHE_NAMESPACE, $title->getArticleID() );

		if ( $this->cache->get( $key ) ) {
			$this->cache->delete( $key );
			$this->cache->delete( smwfCacheKey( self::CACHE_NAMESPACE, $title->getPrefixedDBKey() ) );

			// Avoid a Parser::lock for when a PurgeRequest remains intact
			// during an update process while being executed from the cmdLine
			if ( Site::isCommandLineMode() ) {
				return true;
			}

			$semanticData = $parserData->getSemanticData();

			// Set an explicit timestamp to create a new hash for the property
			// table change row differ and force a data comparison (this doesn't
			// change the _MDAT annotation)
			$semanticData->setOption(
				SemanticData::OPT_LAST_MODIFIED,
				wfTimestamp( TS_UNIX )
			);

			// #3849
			if ( $this->settings->get( 'smwgCheckForRemnantEntities' ) === 'purge' ) {
				$semanticData->setOption( SemanticData::OPT_CHECK_REMNANT_ENTITIES, true );
			}

			$parserData->setOption(
				$parserData::OPT_FORCED_UPDATE,
				true
			);

			$parserData->setOrigin( 'ParserAfterTidy' );
			$parserData->updateStore( true );

			$parserData->addLimitReport(
				'pagepurge-storeupdatetime',
				number_format( ( microtime( true ) - $start ), 3 )
			);
		}

		return null;
	}

}
