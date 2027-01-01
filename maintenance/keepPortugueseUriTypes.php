<?php

namespace SMW\Maintenance;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use SMW\DataItems\Property;
use SMW\DataItems\Uri;
use SMW\DataTypeRegistry;
use SMW\DataValueFactory;
use SMW\DataValues\TypesValue;
use SMW\Services\ServicesFactory;

/**
 * Load the required class
 */
// @codeCoverageIgnoreStart
if ( getenv( 'MW_INSTALL_PATH' ) !== false ) {
	require_once getenv( 'MW_INSTALL_PATH' ) . '/maintenance/Maintenance.php';
} else {
	require_once __DIR__ . '/../../../maintenance/Maintenance.php';
}
// @codeCoverageIgnoreEnd

/**
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class KeepPortugueseUriTypes extends Maintenance {

	/**
	 * The Portuguese datatype names that changed meaning, in lowercase, with the type each one had before
	 */
	private const FORMER_TYPE_IDS = [
		'uri' => '_anu',
		'anotação de uri' => '_uri',
	];

	public function __construct() {
		parent::__construct();
		$this->requireExtension( 'SemanticMediaWiki' );

		$this->addDescription(
			'In Portuguese, the datatype name "URI" now means URL instead of Annotation URI, and "Anotação de URI" ' .
			'means Annotation URI instead of URL. Lists the properties whose type changes when their pages are ' .
			're-parsed, and with --apply rewrites their declarations so that they keep their type. Run it after ' .
			'upgrading and before rebuildData.php.'
		);

		$this->addOption( 'apply', 'Edit the property pages that can be rewritten' );
	}

	public function execute() {
		$maintenanceCheck = new MaintenanceCheck();

		if ( !$maintenanceCheck->canExecute() ) {
			exit( $maintenanceCheck->getMessage() );
		}

		$apply = $this->hasOption( 'apply' );
		$found = false;
		$rewritable = false;

		foreach ( $this->findTypeChanges() as [ $title, $revision, $text, $storedTypeId, $nextTypeId ] ) {
			$rewrittenText = $this->rewriteDeclarations( $text );
			$canRewrite = $rewrittenText !== $text && $this->parseTypeId( $title, $rewrittenText ) === $storedTypeId;

			if ( $canRewrite && $apply ) {
				$canRewrite = $this->save( $title, $revision, $rewrittenText );
			}

			$this->reportTypeChange( $title, $storedTypeId, $nextTypeId, $this->describeOutcome( $canRewrite, $apply ) );
			$found = true;
			$rewritable = $rewritable || $canRewrite;
		}

		if ( !$found ) {
			$this->output( "No property changes its type.\n" );
		} elseif ( $rewritable && !$apply ) {
			$this->output( "Run the script with --apply to rewrite the properties that can be rewritten.\n" );
		}
	}

	/**
	 * @return iterable<array{Title, RevisionRecord, string, string, string}> Each property page whose type changes
	 *  when it is re-parsed, with its latest revision and text, its stored type, and the type it gets
	 */
	private function findTypeChanges(): iterable {
		$store = ServicesFactory::getInstance()->getStore();
		$revisionLookup = MediaWikiServices::getInstance()->getRevisionLookup();

		foreach ( array_unique( self::FORMER_TYPE_IDS ) as $storedTypeId ) {
			$subjects = $store->getPropertySubjects(
				new Property( '_TYPE' ),
				TypesValue::getTypeUriFromTypeId( $storedTypeId )
			);

			foreach ( $subjects as $subject ) {
				if ( $subject->getNamespace() !== SMW_NS_PROPERTY || $subject->getSubobjectName() !== '' ) {
					continue;
				}

				$title = $subject->getTitle();

				if ( $title === null ) {
					continue;
				}

				$revision = $revisionLookup->getRevisionByTitle( $title );
				$content = $revision?->getContent( SlotRecord::MAIN );

				if ( !$content instanceof WikitextContent ) {
					continue;
				}

				$nextTypeId = $this->parseTypeId( $title, $content->getText() );

				if ( $nextTypeId !== $storedTypeId && in_array( $nextTypeId, self::FORMER_TYPE_IDS, true ) ) {
					yield [ $title, $revision, $content->getText(), $storedTypeId, $nextTypeId ];
				}
			}
		}
	}

	private function parseTypeId( Title $title, string $text ): ?string {
		$parserOutput = MediaWikiServices::getInstance()->getParserFactory()->create()->parse(
			$text,
			$title,
			ParserOptions::newFromAnon()
		);

		$typeUris = ServicesFactory::getInstance()->newParserData( $title, $parserOutput )
			->getSemanticData()
			->getPropertyValues( new Property( '_TYPE' ) );

		$typeUri = reset( $typeUris );

		return $typeUri instanceof Uri ? $typeUri->getFragment() : null;
	}

	/**
	 * Replaces each name that changed meaning with the name that now means what it meant before, in literal
	 * `[[Has type::…]]` annotations and `#set` parameters
	 */
	private function rewriteDeclarations( string $text ): string {
		$text = preg_replace_callback(
			'/\[\[([^:\[\]|][^\[\]|]*?)(::|:=)([^\[\]|]*)/u',
			fn ( array $annotation ): string => '[[' . $annotation[1] . $annotation[2] .
				$this->rewriteValue( $annotation[1], $annotation[3] ),
			$text
		);

		return preg_replace_callback(
			'/\{\{\s*#set\s*:[^{}]*\}\}/u',
			fn ( array $set ): string => preg_replace_callback(
				'/([:|])([^:|=]+)=([^|=}]*)/u',
				fn ( array $parameter ): string => $parameter[1] . $parameter[2] . '=' .
					$this->rewriteValue( $parameter[2], $parameter[3] ),
				$set[0]
			),
			$text
		);
	}

	private function rewriteValue( string $propertyName, string $value ): string {
		$typeName = trim( $value );
		$formerTypeId = self::FORMER_TYPE_IDS[mb_strtolower( str_replace( '_', ' ', $typeName ) )] ?? null;

		if ( $formerTypeId === null || !$this->isHasType( $propertyName ) ) {
			return $value;
		}

		return str_replace( $typeName, DataTypeRegistry::getInstance()->findTypeLabel( $formerTypeId ), $value );
	}

	private function isHasType( string $propertyName ): bool {
		$property = DataValueFactory::getInstance()->newPropertyValueByLabel( trim( $propertyName ) )->getDataItem();

		return $property instanceof Property && $property->getKey() === '_TYPE';
	}

	private function save( Title $title, RevisionRecord $revision, string $text ): bool {
		$user = User::newSystemUser( User::MAINTENANCE_SCRIPT_USER, [ 'steal' => true ] );
		$updater = MediaWikiServices::getInstance()->getWikiPageFactory()->newFromTitle( $title )->newPageUpdater( $user );

		// Leave a page that was edited after the script read it to the next run
		if ( $updater->grabParentRevision()?->getId() !== $revision->getId() ) {
			return false;
		}

		$updater->setContent( SlotRecord::MAIN, new WikitextContent( $text ) );
		$updater->saveRevision(
			CommentStoreComment::newUnsavedComment(
				wfMessage( 'smw-keepportugueseuritypes-edit-summary' )->inContentLanguage()->text()
			),
			EDIT_UPDATE
		);

		return $updater->wasSuccessful();
	}

	private function describeOutcome( bool $canRewrite, bool $apply ): string {
		if ( !$canRewrite ) {
			return 'Edit manually.';
		}

		return $apply ? 'Rewritten.' : 'Can be rewritten.';
	}

	private function reportTypeChange( Title $title, string $storedTypeId, string $nextTypeId, string $outcome ): void {
		$typeRegistry = DataTypeRegistry::getInstance();

		$this->output( sprintf(
			"%s: %s now, %s after re-parsing. %s\n",
			$title->getPrefixedText(),
			$typeRegistry->findTypeLabel( $storedTypeId ),
			$typeRegistry->findTypeLabel( $nextTypeId ),
			$outcome
		) );
	}

}

// @codeCoverageIgnoreStart
$maintClass = KeepPortugueseUriTypes::class;
require_once RUN_MAINTENANCE_IF_MAIN;
// @codeCoverageIgnoreEnd
