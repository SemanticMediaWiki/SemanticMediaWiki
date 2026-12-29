<?php

namespace SMW\Query;

use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MediaWikiServices;
use ParamProcessor\Definition\StringParam;
use ParamProcessor\IParam;
use ParamProcessor\IParamDefinition;

/**
 * Definition for the format parameter.
 *
 * @license GPL-2.0-or-later
 * @since 1.6.2
 *
 * @author Jeroen De Dauw < jeroendedauw@gmail.com >
 */
class ResultFormat extends StringParam {

	/**
	 * List of the queries print requests, used to determine the format
	 * when it's not provided. Set with setPrintRequests before passing
	 * to Validator.
	 *
	 * @since 1.6.2
	 *
	 * @var PrintRequest[]
	 */
	protected $printRequests = [];

	protected $showMode = false;

	/**
	 * Takes a format name, which can be an alias and returns a format name
	 * which will be valid for sure. Aliases are resolved. If the given
	 * format name is invalid, the predefined default format will be returned.
	 *
	 * @since 1.6.2
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	protected function getValidFormatName( $value ): string {
		global $smwgResultFormats;

		$value = strtolower( trim( $value ) );

		if ( !array_key_exists( $value, $smwgResultFormats ) ) {
			$isAlias = self::resolveFormatAliases( $value );

			if ( !$isAlias ) {
				$value = $this->getDefaultFormat();
				self::resolveFormatAliases( $value );
			}
		}

		return $value;
	}

	/**
	 * Turns format aliases into main formats.
	 *
	 * @since 1.6.2
	 *
	 * @param string &$format
	 *
	 * @return bool Indicates if the passed format was an alias, and thus was changed.
	 */
	public static function resolveFormatAliases( &$format ): bool {
		global $smwgResultAliases;

		$isAlias = false;

		foreach ( $smwgResultAliases as $mainFormat => $aliases ) {
			if ( in_array( $format, $aliases ) ) {
				$format = $mainFormat;
				$isAlias = true;
				break;
			}
		}

		return $isAlias;
	}

	/**
	 * Determines and returns the default format, based on the queries print
	 * requests, if provided.
	 *
	 * @since 1.6.2
	 *
	 * @return string Array key in $smwgResultFormats
	 */
	protected function getDefaultFormat(): string|bool {
		if ( $this->printRequests === [] ) {
			return 'table';
		}

		$format = false;

		$hookContainer = MediaWikiServices::getInstance()->getHookContainer();
		// Deprecated since 3.1, use `SMW::ResultFormat::OverrideDefaultFormat`
		$hookContainer->run( 'SMWResultFormat', [ &$format, $this->printRequests, [] ] );

		/**
		 * This hook allows extensions to override SMWs implementation of default result
		 * format handling.
		 *
		 * @since 3.1
		 */
		$hookContainer->run( 'SMW::ResultFormat::OverrideDefaultFormat', [ &$format, $this->printRequests, [] ] );

		// @phan-suppress-next-line PhanImpossibleValueComparison False positive about $format always being false
		if ( $format !== false ) {
			return $format;
		}

		// If no default was set by an extension, use a table, plainlist or list, depending on showMode and column count.
		if ( count( $this->printRequests ) > 1 ) {
			return 'table';
		}

		return 'plainlist';
	}

	/**
	 * Sets the print requests of the query, used for determining
	 * the default format if none is provided.
	 *
	 * @since 1.6.2
	 *
	 * @param PrintRequest[] $printRequests
	 */
	public function setPrintRequests( array $printRequests ): void {
		$this->printRequests = $printRequests;
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $showMode
	 */
	public function setShowMode( $showMode ): void {
		$this->showMode = $showMode;
	}

	/**
	 * Formats the parameter value to it's final result.
	 *
	 * @since 1.8
	 *
	 * @param mixed $value
	 * @param IParam $param
	 * @param IParamDefinition[] &$definitions
	 * @param IParam[] $params
	 *
	 * @return mixed
	 */
	protected function formatValue( $value, IParam $param, array &$definitions, array $params ): mixed {
		$value = parent::formatValue( $value, $param, $definitions, $params );

		// Make sure the format value is valid.
		$value = self::getValidFormatName( $value );

		// A format can add parameters without a key, so key them all by name.
		$formatDefinitions = self::getCleanDefinitions(
			QueryProcessor::getResultPrinter( $value )->getParamDefinitions( $definitions )
		);

		$this->warnAboutReplacedParameters( $value, $definitions, $formatDefinitions );

		$definitions = $formatDefinitions;

		return $value;
	}

	private function warnAboutReplacedParameters( string $format, array $inherited, array $formatDefinitions ): void {
		$replaced = [];

		foreach ( $formatDefinitions as $name => $definition ) {
			// Formats replace limit to change its default.
			if ( $name !== 'limit' && isset( $inherited[$name] ) && $inherited[$name] !== $definition ) {
				$replaced[] = $name;
			}
		}

		if ( $replaced !== [] ) {
			LoggerFactory::getInstance( 'smw' )->warning(
				'Result format "{format}" replaced inherited query parameter definitions: {parameters}',
				[
					'format' => $format,
					'parameters' => implode( ', ', $replaced ),
				]
			);
		}
	}

}
