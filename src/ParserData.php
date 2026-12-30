<?php

namespace SMW;

use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use Psr\Log\LoggerAwareTrait;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataValues\DataValue;
use SMW\Services\ServicesFactory as ApplicationFactory;
use WeakMap;

/**
 * Handling semantic data exchange with a ParserOutput object
 *
 * Provides access to a semantic data container that is generated
 * either from the ParserOutput or is a newly created container
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 * @author Markus Krötzsch
 */
class ParserData {

	use LoggerAwareTrait;

	/**
	 * Identifies the extension data
	 */
	const DATA_ID = 'smwdata';

	/**
	 * Lists the data that each ParserOutput of a Parsoid parse recorded
	 *
	 * @since 7.5.0
	 */
	const PARTS_ID = self::DATA_ID . '-parts';

	private const MERGED_ID = self::DATA_ID . '-merged';

	/**
	 * Identifies the cache namespace for update markers
	 */
	const CACHE_NAMESPACE = 'smw:update';

	/**
	 * Option that allows to force an update even in cases where an update
	 * marker exists
	 */
	const OPT_FORCED_UPDATE = 'smw:opt.forced.update';

	/**
	 * Option whether creation of iteratibe update jobs are allowed
	 */
	const OPT_CREATE_UPDATE_JOB = 'smw:opt.create.update.job';

	/**
	 * Indicates that an update was caused by a change propagation request
	 */
	const OPT_CHANGE_PROP_UPDATE = 'smw:opt.change.prop.update';

	/**
	 * Indicates that no #ask dependency tracking should occur
	 */
	const NO_QUERY_DEPENDENCY_TRACE = 'no.query.dependency.trace';

	/**
	 * Indicates that no #ask dependency tracking should occur
	 */
	const ANNOTATION_BLOCK = 'smw-blockannotation';

	private Title $title;

	private ParserOutput $parserOutput;

	private ?ParserOptions $parserOptions = null;

	/**
	 * @var SemanticData
	 */
	private $semanticData;

	private array $errors = [];

	private bool $canCreateUpdateJob = true;

	/**
	 * Identifies the origin of a request.
	 *
	 * @var string|array
	 */
	private $origin = '';

	private ?Options $options = null;

	private bool $variesByUserLanguage = false;

	private static ?WeakMap $partIds = null;

	/**
	 * @since 1.9
	 *
	 * @param Title $title
	 * @param ParserOutput $parserOutput
	 */
	public function __construct( Title $title, ParserOutput $parserOutput ) {
		$this->title = $title;
		$this->parserOutput = $parserOutput;
		$this->initSemanticData();
	}

	/**
	 * @since 2.5
	 *
	 * @param string $key
	 * @param mixed $default
	 *
	 * @return mixed
	 */
	public function getOption( $key, $default = null ) {
		if ( !$this->options instanceof Options ) {
			$this->options = new Options();
		}

		return $this->options->safeGet( $key, $default );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public function setOption( $key, $value ): void {
		if ( !$this->options instanceof Options ) {
			$this->options = new Options();
		}

		$this->options->set( $key, $value );
	}

	/**
	 * @since 2.5
	 *
	 * @param string|array $origin
	 */
	public function setOrigin( $origin ): void {
		$this->origin = $origin;
	}

	/**
	 * @since 1.9
	 *
	 * @return Title
	 */
	public function getTitle(): Title {
		return $this->title;
	}

	/**
	 * @since 1.9
	 *
	 * @return WikiPage
	 */
	public function getSubject(): WikiPage {
		return $this->getSemanticData()->getSubject();
	}

	/**
	 * @since 1.9
	 *
	 * @return ParserOutput
	 */
	public function getOutput(): ParserOutput {
		return $this->parserOutput;
	}

	/**
	 * @since 3.0
	 *
	 * @param ParserOptions $parserOptions
	 */
	public function setParserOptions( ParserOptions $parserOptions ): void {
		$this->parserOptions = $parserOptions;
	}

	/**
	 * @private
	 * @since 7.5.0
	 */
	public function getParserOptions(): ?ParserOptions {
		return $this->parserOptions;
	}

	/**
	 * Record that something rendered into this ParserOutput depends on the
	 * viewer's interface language (e.g. an in-text annotation error or a
	 * unit-conversion tooltip), so the `userlang` parser-cache key is needed.
	 *
	 * @since 7.0.0
	 */
	public function markVariesByUserLanguage(): void {
		$this->variesByUserLanguage = true;
	}

	/**
	 * @since 7.0.0
	 */
	public function variesByUserLanguage(): bool {
		return $this->variesByUserLanguage;
	}

	/**
	 * @since 3.0
	 */
	public function addExtraParserKey( string $key ): void {
		// `userlang` fragments the parser cache by the viewer's interface
		// language and is opt-in via $smwgSetParserCacheKeys. Every other key
		// (functional markers such as `smwq`, or keys added by other extensions)
		// is always applied.
		$configurableKeys = [ 'userlang' ];

		if ( in_array( $key, $configurableKeys, true ) ) {
			$keysToCache = ApplicationFactory::getInstance()->getSettings()->get( 'smwgSetParserCacheKeys' ) ?? [];

			if ( in_array( $key, $keysToCache, true ) ) {
				// recordOption() marks the option as cache-relevant so MediaWiki
				// hashes its actual value into the parser cache key.
				$this->parserOutput->recordOption( $key );
			}

			return;
		}

		if ( $this->parserOptions !== null ) {
			$this->parserOptions->addExtraKey( $key );
		}
	}

	/**
	 * @since 2.4
	 *
	 * @return bool
	 */
	public function isBlocked(): bool {
		return $this->hasAnnotationBlock();
	}

	/**
	 * @since 3.1
	 *
	 * @return bool
	 */
	public function hasAnnotationBlock(): bool {
		// ParserOutput::getExtensionData returns null if no value was set for this key
		if ( $this->parserOutput->getExtensionData( self::ANNOTATION_BLOCK ) !== null &&
			$this->parserOutput->getExtensionData( self::ANNOTATION_BLOCK ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @since 3.0
	 */
	public function canUse(): bool {
		return !$this->hasAnnotationBlock();
	}

	/**
	 * Returns collected errors occurred during processing
	 *
	 * @since 1.9
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * @since  1.9
	 */
	public function addError( $error ): void {
		$this->errors = array_merge( $this->errors, (array)$error );
	}

	/**
	 * @since 1.9
	 */
	public function setSemanticData( SemanticData $semanticData ): void {
		$this->semanticData = $semanticData;
	}

	/**
	 * @since 1.9
	 *
	 * @return SemanticData
	 */
	public function getSemanticData() {
		return $this->semanticData;
	}

	/**
	 * @since 2.1
	 */
	public function setEmptySemanticData(): void {
		$this->setSemanticData( new SemanticData( WikiPage::newFromTitle( $this->title ) ) );
	}

	/**
	 * @since 2.1
	 */
	public function importFromParserOutput( ?ParserOutput $parserOutput = null ): void {
		if ( $parserOutput === null ) {
			return;
		}

		$semanticData = $parserOutput->getExtensionData( self::DATA_ID );

		// Only import data that is known to be different
		if ( $semanticData !== null &&
			$this->getSubject()->equals( $semanticData->getSubject() ) &&
			$semanticData->getHash() !== $this->getSemanticData()->getHash() ) {

			$this->getSemanticData()->importDataFrom( $semanticData );
		}
	}

	/**
	 * @since 3.0
	 */
	public function copyToParserOutput(): void {
		// Ensure that errors are reported and recorded
		$processingErrorMsgHandler = new ProcessingErrorMsgHandler(
			$this->getSubject()
		);

		foreach ( $this->errors as $error ) {
			$processingErrorMsgHandler->addToSemanticData(
				$this->semanticData,
				$processingErrorMsgHandler->newErrorContainerFromMsg( $error )
			);
		}

		$this->markParserOutput();
		$this->parserOutput->setExtensionData( self::DATA_ID, $this->semanticData );

		// Parsoid gives each top-level {{…}} call its own ParserOutput and,
		// merging them, keeps the DATA_ID of one: until mergeParts() has run,
		// each output also records its data under a key of its own
		if ( !$this->parserOutput->getExtensionData( self::MERGED_ID ) ) {
			self::recordPart( $this->parserOutput, $this->semanticData );
		}
	}

	/**
	 * Merges the data that the ParserOutputs of a page's parse recorded, in
	 * the order of their calls, as the legacy parser adds it.
	 *
	 * @private
	 * @since 7.5.0
	 */
	public static function mergeParts( Title $title, ParserOutput $parserOutput ): void {
		// Kept with the output, which an edit may take from the edit stash
		$parserOutput->setExtensionData( self::MERGED_ID, true );

		$subject = WikiPage::newFromTitle( $title );
		$parts = [];

		foreach ( self::takeParts( $parserOutput ) as $part ) {
			if ( $part instanceof SemanticData && $part->getSubject()->equals( $subject ) ) {
				$parts[spl_object_id( $part )] ??= $part;
			}
		}

		$parts = array_values( $parts );

		// With one part, as with the legacy parser, the data is that part
		if ( $parts === [] || $parts === [ $parserOutput->getExtensionData( self::DATA_ID ) ] ) {
			return;
		}

		$semanticData = new SemanticData( $subject );

		foreach ( $parts as $part ) {
			$semanticData->importDataFrom( $part );
			$semanticData->addError( $part->getErrors() );
		}

		$parserData = new self( $title, $parserOutput );
		$parserData->setSemanticData( $semanticData );
		$parserData->copyToParserOutput();
	}

	private static function recordPart( ParserOutput $parserOutput, SemanticData $semanticData ): void {
		self::$partIds ??= new WeakMap();
		self::$partIds[$parserOutput] ??= self::DATA_ID . '-part-' . bin2hex( random_bytes( 8 ) );

		$parserOutput->appendExtensionData( self::PARTS_ID, self::$partIds[$parserOutput] );
		$parserOutput->setExtensionData( self::$partIds[$parserOutput], $semanticData );
	}

	/**
	 * @return array the data recorded, in the order of the calls
	 */
	private static function takeParts( ParserOutput $parserOutput ): array {
		$parts = [];

		foreach ( array_keys( $parserOutput->getExtensionData( self::PARTS_ID ) ?? [] ) as $partId ) {
			$parts[] = $parserOutput->getExtensionData( $partId );
			$parserOutput->setExtensionData( $partId, null );
		}

		$parserOutput->setExtensionData( self::PARTS_ID, null );

		return $parts;
	}

	/**
	 * @since 3.0
	 */
	public function markParserOutput(): void {
		if ( ApplicationFactory::getInstance()->getSettings()->get( 'smwgSetParserCacheTimestamp' ) ) {
			$this->parserOutput->setCacheTime( wfTimestampNow() );
		}

		$this->parserOutput->setExtensionData(
			'smw-semanticdata-status',
			$this->semanticData->getProperties() !== []
		);
	}

	/**
	 * @since 2.5
	 */
	public static function hasSemanticData( ParserOutput $parserOutput ): bool {
		return $parserOutput->getExtensionData( 'smw-semanticdata-status' ) ?? false;
	}

	/**
	 * @see SemanticData::addDataValue
	 *
	 * @since 1.9
	 */
	public function addDataValue( DataValue $dataValue ): void {
		$this->semanticData->addDataValue( $dataValue );
	}

	/**
	 * @private This method is not for public use
	 *
	 * @since 1.9
	 */
	public function updateStore( bool|array $opts = [] ): bool {
		$isDeferrableUpdate = false;

		// @legacy
		if ( is_bool( $opts ) && $opts ) {
			$isDeferrableUpdate = true;
		}

		if ( isset( $opts['defer'] ) && $opts['defer'] ) {
			$isDeferrableUpdate = true;
		}

		$applicationFactory = ApplicationFactory::getInstance();

		$this->semanticData->setOption(
			Enum::OPT_SUSPEND_PURGE,
			$this->getOption( Enum::OPT_SUSPEND_PURGE )
		);

		$dataUpdater = $applicationFactory->newDataUpdater(
			$this->semanticData
		);

		$latestRevID = null;

		if (
			$this->getOption( self::OPT_FORCED_UPDATE, false ) === false &&
			$dataUpdater->isSkippable( $this->title, $latestRevID ) ) {

			$this->logger->info(
				'Update Skipping update Found revision {revID}',
				[
					'role' => 'user',
					'revID' => $latestRevID
				]
			);

			return false;
		}

		$dataUpdater->canCreateUpdateJob(
			$this->getOption( self::OPT_CREATE_UPDATE_JOB, true )
		);

		$dataUpdater->isChangeProp(
			$this->getOption( self::OPT_CHANGE_PROP_UPDATE )
		);

		$dataUpdater->isDeferrableUpdate(
			$isDeferrableUpdate
		);

		$dataUpdater->setOrigin(
			$this->origin
		);

		$dataUpdater->doUpdate();

		return true;
	}

	/**
	 * @note ParserOutput::setLimitReportData
	 *
	 * @since 2.4
	 *
	 * @param string $key
	 * @param string|int|float $value
	 */
	public function addLimitReport( string $key, $value ): void {
		$this->parserOutput->setLimitReportData( 'smw-limitreport-' . $key, $value );
	}

	/**
	 * Setup the semantic data container either from the ParserOutput or
	 * if not available create an empty container
	 */
	private function initSemanticData(): void {
		$this->semanticData = $this->parserOutput->getExtensionData( self::DATA_ID );

		if ( !( $this->semanticData instanceof SemanticData ) ) {
			$this->setEmptySemanticData();
		}
	}

}
