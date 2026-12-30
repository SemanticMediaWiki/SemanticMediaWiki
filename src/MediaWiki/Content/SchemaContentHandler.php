<?php

namespace SMW\MediaWiki\Content;

use MediaWiki\Content\Content;
use MediaWiki\Content\JsonContentHandler;
use MediaWiki\Content\Renderer\ContentParseParams;
use MediaWiki\Content\Transform\PreSaveTransformParams;
use MediaWiki\Content\ValidationParams;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Message\Message as MwMessage;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use SMW\Localizer\Message;
use SMW\ParserData;
use SMW\Schema\Exception\SchemaTypeNotFoundException;
use SMW\Schema\Schema;
use SMW\Schema\SchemaFactory;
use SMW\Store;
use WikiPage;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class SchemaContentHandler extends JsonContentHandler {

	/**
	 * Accepts the model id as the first positional argument so that MediaWiki
	 * core's `ContentHandlerFactory` (which passes `$modelID` via
	 * `extraArgs`) can construct this handler.
	 *
	 * @since 7.0.0
	 */
	public function __construct(
		string $modelId,
		private readonly Store $store
	) {
		parent::__construct( $modelId );
	}

	private function setContentServices( Content $content ): void {
		'@phan-var SchemaContent $content';
		// Only wire services when the content has not been pre-configured (e.g. by tests).
		if ( $content->getSchemaFactory() !== null && $content->getContentFormatter() !== null ) {
			return;
		}

		$content->setServices(
			$content->getSchemaFactory() ?? new SchemaFactory(),
			$content->getContentFormatter() ?? new SchemaContentFormatter( $this->store )
		);
	}

	/**
	 * Returns true, because wikitext supports caching using the
	 * ParserCache mechanism.
	 *
	 * @since 1.21
	 *
	 * @see ContentHandler::isParserCacheSupported
	 */
	public function isParserCacheSupported(): bool {
		return true;
	}

	/**
	 * @since 3.0
	 *
	 * {@inheritDoc}
	 */
	protected function getContentClass(): string {
		return SchemaContent::class;
	}

	/**
	 * @since 3.0
	 *
	 * {@inheritDoc}
	 */
	public function supportsSections(): bool {
		return false;
	}

	/**
	 * @since 3.0
	 *
	 * {@inheritDoc}
	 */
	public function supportsCategories(): bool {
		return false;
	}

	/**
	 * @since 3.0
	 *
	 * {@inheritDoc}
	 */
	public function supportsRedirects(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function preSaveTransform( Content $content, PreSaveTransformParams $pstParams ): Content {
		'@phan-var SchemaContent $content';
		return $content->preSaveTransform(
			$pstParams->getPage(),
			$pstParams->getUser(),
			$pstParams->getParserOptions()
		);
	}

	/**
	 * @see ContentHandler::validateSave
	 * @since 5.0
	 *
	 * {@inheritDoc}
	 */
	public function validateSave( Content $content, ValidationParams $validationParams ) {
		'@phan-var SchemaContent $content';
		$this->setContentServices( $content );
		$content->initServices();

		$page = $validationParams->getPageIdentity();

		if ( !( $page instanceof WikiPage ) ) {
			$services = MediaWikiServices::getInstance();
			$wikiPageFactory = $services->getWikiPageFactory();
			$title = Title::newFromPageIdentity( $page );
			$page = $wikiPageFactory->newFromTitle( $title );
		}

		$title = $page->getTitle();

		$content->setTitlePrefix( $title );

		$errors = [];
		$schema = null;

		try {
			$schema = $content->getSchemaFactory()->newSchema(
				$title->getDBKey(),
				$content->toJson()
			);
		} catch ( SchemaTypeNotFoundException $e ) {
			if ( !$content->isValid() && $content->getErrorMsg() !== '' ) {
				$errors[] = [ $content->getErrorMsgKey(), $content->getErrorMsg() ];
			} elseif ( $e->getType() === '' ) {
				$errors[] = [ 'smw-schema-error-type-missing' ];
			} else {
				$errors[] = [ 'smw-schema-error-type-unknown', $e->getType() ];
			}
		}

		$schema_link = '';
		if ( $schema !== null ) {
			$errors = $content->getSchemaFactory()->newSchemaValidator()->validate(
				$schema
			);

			$schema_link = pathinfo(
				$schema->info( Schema::SCHEMA_VALIDATION_FILE ) ?? '',
				PATHINFO_FILENAME
			);
		}

		$status = Status::newGood();

		if ( $errors !== [] && $schema === null ) {
			array_unshift( $errors, [ 'smw-schema-error-input' ] );
		} elseif ( $errors !== [] ) {
			array_unshift( $errors, [ 'smw-schema-error-input-schema', $schema_link ] );
		}

		foreach ( $errors as $error ) {

			if ( isset( $error['property'] ) && $error['property'] === 'title_prefix' ) {

				if ( isset( $error['enum'] ) ) {
					$group = end( $error['enum'] );
				} elseif ( isset( $error['const'] ) ) {
					$group = $error['const'];
				} else {
					continue;
				}

				$error = [ 'smw-schema-error-title-prefix', "$group:" ];
			}

			if ( isset( $error['message'] ) ) {
				$status->fatal( 'smw-schema-error-violation', $error['property'], $error['message'] );
			} elseif ( is_string( $error ) ) {
				$status->fatal( $error );
			} else {
				// @phan-suppress-next-line PhanParamTooFewUnpack An error starts with its message key
				$status->fatal( ...$error );
			}
		}

		return $status;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fillParserOutput(
		Content $content,
		ContentParseParams $cpoParams,
		ParserOutput &$output
	): void {
		'@phan-var SchemaContent $content';
		$title = Title::newFromPageReference( $cpoParams->getPage() );

		if ( !$cpoParams->getGenerateHtml() ) {
			return;
		}

		if ( !$content->isValid() ) {
			$output->addModuleStyles( [ 'mediawiki.codex.messagebox.styles' ] );
			$output->setContentHolderText( Html::errorBox( $this->getInvalidContentMessage( $content )->parse() ) );
			return;
		}

		$this->setContentServices( $content );
		$content->initServices();
		$contentFormatter = $content->getContentFormatter();
		$schemaFactory = $content->getSchemaFactory();

		$output->addModuleStyles(
			$contentFormatter->getModuleStyles()
		);

		$output->addModules(
			$contentFormatter->getModules()
		);

		$parserData = new ParserData( $title, $output );
		$schema = null;

		$contentFormatter->isYaml(
			$content->isYaml()
		);

		$content->setTitlePrefix( $title );

		try {
			$schema = $schemaFactory->newSchema(
				$title->getDBKey(),
				$content->toJson()
			);
		} catch ( SchemaTypeNotFoundException $e ) {

			$contentFormatter->setUnknownType(
				$e->getType()
			);

			$output->setContentHolderText(
				$contentFormatter->getText( $content->getText() )
			);

			$parserData->addError(
				[ [ 'smw-schema-error-type-unknown', $e->getType() ] ]
			);

			$parserData->copyToParserOutput();
		}

		if ( $schema === null ) {
			return;
		}

		$output->setIndicator(
			'mw-helplink',
			$contentFormatter->getHelpLink( $schema )
		);

		$errors = $schemaFactory->newSchemaValidator()->validate(
			$schema
		);

		foreach ( $errors as $error ) {
			if ( isset( $error['property'] ) && isset( $error['message'] ) ) {

				if ( $error['property'] === 'title_prefix' ) {
					if ( isset( $error['enum'] ) ) {
						$group = end( $error['enum'] );
					} elseif ( isset( $error['const'] ) ) {
						$group = $error['const'];
					} else {
						continue;
					}

					$error['message'] = Message::get( [ 'smw-schema-error-title-prefix', $group ] );
				}

				$parserData->addError(
					[ [ 'smw-schema-error-violation', $error['property'], $error['message'] ] ]
				);
			} else {
				$parserData->addError( (array)$error );
			}
		}

		$schemaType = $schema->get( 'type' );
		$contentFormatter->setType(
			is_string( $schemaType ) ? $schemaFactory->getType( $schemaType ) : []
		);

		$output->setContentHolderText(
			$contentFormatter->getText( $content->getText(), $schema, $errors )
		);

		$parserData->copyToParserOutput();
	}

	private function getInvalidContentMessage( SchemaContent $content ): MwMessage {
		if ( $content->getErrorMsg() === '' ) {
			return wfMessage( 'smw-schema-error-type-missing' );
		}

		return wfMessage( $content->getErrorMsgKey() )->plaintextParams( $content->getErrorMsg() );
	}
}
