<?php

namespace SMW;

use SMW\Exception\SiteLanguageChangeException;

/**
 * Handles SMW's CanonicalNamespaces hook: canonical names and search
 * defaults. Static namespace registration (constants, canonical English
 * names, subpages, content flag, default content model) is owned by
 * extension.json's `namespaces` block; translated names and aliases by
 * i18n/extra/SemanticMediaWiki.namespaces.php.
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 * @author others
 */
class NamespaceManager {

	private static string $initLanguageCode = '';

	/**
	 * @since 3.2
	 */
	public static function clear(): void {
		self::$initLanguageCode = '';
	}

	/**
	 * @see Hooks:CanonicalNamespaces
	 *
	 * @since 2.5
	 */
	public static function initCanonicalNamespaces( array &$namespaces ): bool {
		$vars = $GLOBALS;
		self::assertLanguageCodeUnchanged( $vars['wgLanguageCode'] );
		$canonicalNames = self::getCanonicalNames();

		// T160665: drop any existing namespace that uses a name we own.
		$namespacesByName = array_flip( $namespaces );
		foreach ( $canonicalNames as $id => $name ) {
			if ( isset( $namespacesByName[$name] ) ) {
				unset( $namespaces[$namespacesByName[$name]] );
			}
		}

		// Left-wins ordering: canonical names beat any entry already at SMW's
		// IDs. SMW takes precedence at its own IDs; the previous behaviour
		// preserved third-party registrations at the same IDs, but
		// extension.json's `namespaces` block has already claimed them by the
		// time this hook fires.
		$namespaces = $canonicalNames + $namespaces;

		// $smwgNamespacesWithSemanticLinks defaults are seeded in
		// ConfigBootstrap::seedComputedDefaults() so Settings::loadFromGlobals()
		// (called inside wgExtensionFunctions) sees them before this hook fires.
		Globals::replace( [
			'wgNamespacesToBeSearchedDefault' => ( $vars['wgNamespacesToBeSearchedDefault'] ?? [] ) + [
				SMW_NS_PROPERTY => true,
				SMW_NS_CONCEPT  => true,
			],
		] );

		return true;
	}

	/**
	 * @since 1.9
	 */
	public static function getCanonicalNames(): array {
		return [
			SMW_NS_PROPERTY      => 'Property',
			SMW_NS_PROPERTY_TALK => 'Property_talk',
			SMW_NS_CONCEPT       => 'Concept',
			SMW_NS_CONCEPT_TALK  => 'Concept_talk',
			SMW_NS_SCHEMA        => 'smw/schema',
			SMW_NS_SCHEMA_TALK   => 'smw/schema_talk',
		];
	}

	private static function assertLanguageCodeUnchanged( string $languageCode ): void {
		if ( self::$initLanguageCode === '' ) {
			self::$initLanguageCode = $languageCode;
			return;
		}

		if ( self::$initLanguageCode === $languageCode ) {
			return;
		}

		// #4680: prevent users from changing wgLanguageCode after init.
		throw new SiteLanguageChangeException( self::$initLanguageCode, $languageCode );
	}
}
