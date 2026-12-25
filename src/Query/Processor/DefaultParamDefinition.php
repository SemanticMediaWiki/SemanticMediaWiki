<?php

namespace SMW\Query\Processor;

use ParamProcessor\ParamDefinition;
use SMW\Localizer\DeferredLocalizedMessage;
use SMW\Localizer\Message;
use SMW\Query\QueryContext;
use SMW\Query\ResultPrinter;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class DefaultParamDefinition {

	/**
	 * Produces a list of allowed parameters of a query using any specific format.
	 *
	 * @since 3.0
	 *
	 * @param int|null $context
	 * @param ResultPrinter|null $resultPrinter
	 * @param int|string $language Language code or Message constant for the searchlabel default outside inline queries
	 *
	 * @return ParamDefinition[]
	 */
	public static function getParamDefinitions(
		$context = null,
		?ResultPrinter $resultPrinter = null,
		int|string $language = Message::USER_LANGUAGE
	): array {
		return self::buildParamDefinitions( $GLOBALS, $context, $resultPrinter, $language );
	}

	/**
	 * @private
	 *
	 * Give grep a chance to find the msg usages:
	 *
	 * smw-paramdesc-format, smw-paramdesc-source, smw-paramdesc-limit,
	 * smw-paramdesc-offset, smw-paramdesc-link, smw-paramdesc-sort,
	 * smw-paramdesc-order, smw-paramdesc-headers, smw-paramdesc-mainlabel,
	 * smw-paramdesc-intro, smw-paramdesc-outro, smw-paramdesc-searchlabel,
	 * smw-paramdesc-default
	 *
	 * @since 3.0
	 *
	 * @param $vars
	 * @param int|null $context
	 * @param ResultPrinter|null $resultPrinter
	 *
	 * @return ParamDefinition[]
	 */
	public static function buildParamDefinitions(
		array $vars,
		$context = null,
		?ResultPrinter $resultPrinter = null,
		int|string $language = Message::USER_LANGUAGE
	): array {
		$params = [];

		$allowedFormats = $vars['smwgResultFormats'];

		foreach ( $vars['smwgResultAliases'] as $aliases ) {
			$allowedFormats += $aliases;
		}

		$allowedFormats[] = 'auto';

		$params['format'] = [
			// @see $wgParamDefinitions['smwformat']
			'type' => 'smwformat',
			'default' => 'auto',
		];

		// TODO $params['format']->setToLower( true );
		// TODO $allowedFormats

		$params['source'] = self::getSourceParam( $vars );

		$params['limit'] = [
			'type' => 'integer',
			'default' => $vars['smwgQDefaultLimit'],
			'lowerbound' => 0,
		];

		$params['offset'] = [
			'type' => 'integer',
			'default' => 0,
			'lowerbound' => 0,
			'upperbound' => $vars['smwgQUpperbound'],
		];

		// Opaque keyset cursor token (base64url-encoded JSON produced by
		// `CursorEncoder`). When present, the query engine switches to
		// keyset pagination and ignores `offset`. The constrained spike
		// supports only default-sort queries; `sort=` + `cursor=`
		// combinations are rejected during query construction.
		$params['cursor'] = [
			'default' => '',
		];

		$params['link'] = [
			'default' => 'all',
			'values' => [ 'all', 'subject', 'none' ],
		];

		// The empty string represents the page itself, which should be sorted by default.
		$params['sort'] = [
			'islist' => true,
			'default' => [ '' ]
		];

		$params['order'] = [
			'islist' => true,
			'default' => [],
			'values' => [ 'descending', 'desc', 'asc', 'ascending', 'rand', 'random', 'none' ],
		];

		$params['headers'] = [
			'default' => 'show',
			'values' => [ 'show', 'hide', 'plain' ],
		];

		$params['mainlabel'] = [
			'default' => false,
		];

		$params['intro'] = [
			'default' => '',
		];

		$params['outro'] = [
			'default' => '',
		];

		$params['searchlabel'] = [
			'default' => $context === QueryContext::INLINE_QUERY
				? DeferredLocalizedMessage::newMarker( 'further-results' )
				: Message::get( 'smw_iq_moreresults', Message::TEXT, $language )
		];

		$params['default'] = [
			'default' => '',
		];

		if ( $context === QueryContext::DEFERRED_QUERY ) {
			$params['@control'] = [
				'default' => '',
				'values' => [ 'slider' ],
			];
		}

		if ( !( $resultPrinter instanceof ResultPrinter ) || $resultPrinter->supportsRecursiveAnnotation() ) {
			$params['import-annotation'] = [
				'message' => 'smw-paramdesc-import-annotation',
				'type' => 'boolean',
				'default' => false
			];
		}

		foreach ( $params as $name => &$param ) {
			if ( is_array( $param ) ) {
				$param['message'] = 'smw-paramdesc-' . $name;
			}
		}

		return ParamDefinition::getCleanDefinitions( $params );
	}

	/**
	 * Find inherited query parameter definitions that a result printer replaced.
	 *
	 * Replacing a definition can silently change parameters consumed by the
	 * query processor, such as `cursor`, `offset`, `sort`, or `order`. Mutating
	 * an existing definition, for example to adjust a default, is intentional
	 * and is not reported here.
	 *
	 * @private
	 *
	 * @param array $baseDefinitions Definitions before adding format parameters
	 * @param array $formatDefinitions Definitions returned by a result printer
	 *
	 * @return string[]
	 */
	public static function findOverriddenQueryParameters( array $baseDefinitions, array $formatDefinitions ): array {
		$overridden = [];

		foreach ( $baseDefinitions as $name => $definition ) {
			if ( !is_string( $name ) || !array_key_exists( $name, $formatDefinitions ) ) {
				continue;
			}

			if ( $formatDefinitions[$name] !== $definition ) {
				$overridden[] = $name;
			}
		}

		sort( $overridden );

		return $overridden;
	}

	private static function getSourceParam( array $vars ): array {
		$sourceValues = is_array( $vars['smwgQuerySources'] ) ?
			array_keys( $vars['smwgQuerySources'] ) : [];

		return [
			'default' => in_array( 'default', $sourceValues, true ) ? 'default' : '',
			'values' => $sourceValues,
		];
	}

}
