<?php

namespace SMW;

use MediaWiki\HookContainer\HookContainer;
use MediaWiki\MediaWikiServices;
use SMW\Localizer\Localizer;
use SMW\Localizer\Message;
use SMW\Query\ResultFormat;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Utils\Logo;

/**
 * Extension setup and registration
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
final class Setup {

	private ?HookContainer $hookContainer = null;

	/**
	 * @since 7.0.0
	 */
	public function setHookContainer( HookContainer $hookContainer ): void {
		$this->hookContainer = $hookContainer;
	}

	/**
	 * Describes the minimum requirements for the database version that Semantic
	 * MediaWiki expects and may differ from what is defined in:
	 *
	 * - `MysqlInstaller`
	 * - `PostgresInstaller`
	 * - `SqliteInstaller`
	 *
	 * Any change to a version will modify the key computed by `SetupFile::makeKey`.
	 *
	 * @var array
	 */
	const MINIMUM_DB_VERSION = [
		'postgres' => '9.5',
		'sqlite' => '3.3.7',
		'mysql' => '5.5.8'
	];

	/**
	 * @deprecated since 7.6.0, use Maintenance::requireExtension() in a maintenance script
	 * and ExtensionRegistry::isLoaded( 'SemanticMediaWiki' ) elsewhere
	 * @since 3.0
	 *
	 * @return bool
	 */
	public static function isEnabled(): bool {
		return defined( 'SMW_VERSION' ) && defined( 'SMW_EXTENSION_LOADED' );
	}

	/**
	 * @since 3.0
	 *
	 * @param bool $isCli
	 *
	 * @return bool
	 */
	public static function isValid( bool $isCli = false ): bool {
		return SetupFile::isGoodSchema( $isCli );
	}

	/**
	 * @since 1.9
	 *
	 * @param array $vars
	 * @param string $rootDir
	 *
	 * @return array
	 */
	public function init( array $vars, string $rootDir ): array {
		$setupFile = new SetupFile();
		$vars = $setupFile->loadSchema( $vars );
		Globals::replace( $vars );

		if ( !$vars['smwgIgnoreUpgradeKeyCheck'] ) {
			$this->runUpgradeKeyCheck( $setupFile, $vars );
		}

		$this->initConnectionProviders();
		$this->initMessageCallbackHandler();
		$this->addDefaultConfigurations( $vars, $rootDir );

		$this->registerPermissions( $vars );

		$this->registerParamDefinitions( $vars );
		$this->registerFooterIcon( $vars );

		$this->hookContainer->run( 'SMW::Setup::AfterInitializationComplete', [ &$vars ] );

		return $vars;
	}

	/**
	 * @param SetupFile $setupFile
	 * @param array $vars
	 *
	 * @return void
	 */
	private function runUpgradeKeyCheck( SetupFile $setupFile, array $vars ): void {
		$setupCheck = new SetupCheck(
			[
				'SMW_VERSION' => SMW_VERSION,
				'MW_VERSION'  => MW_VERSION,
				'wgLanguageCode' => $vars['wgLanguageCode'],
				'smwgUpgradeKey' => $vars['smwgUpgradeKey']
			],
			$setupFile
		);

		if ( $setupCheck->hasError() ) {
			$setupCheck->showErrorAndAbort( $setupCheck->isCli() );
		}
	}

	/**
	 * @param array &$vars
	 * @param string $rootDir
	 *
	 * @return void
	 */
	private function addDefaultConfigurations( array &$vars, string $rootDir ): void {
		// Convenience function for extensions depending on a SMW specific
		// test infrastructure
		if ( !defined( 'SMW_PHPUNIT_AUTOLOADER_FILE' ) ) {
			$smwDir = dirname( $rootDir );
			define( 'SMW_PHPUNIT_AUTOLOADER_FILE', "$smwDir/tests/autoloader.php" );
		}

		if ( !defined( 'SMW_PHPUNIT_DIR' ) ) {
			define( 'SMW_PHPUNIT_DIR', __DIR__ . '/../tests/phpunit' );
		}

		$vars['smwgMasterStore'] = null;
		$vars['smwgIQRunningNumber'] = 0;
	}

	/**
	 * @return void
	 */
	private function initConnectionProviders(): void {
		$applicationFactory = ApplicationFactory::getInstance();

		$mwCollaboratorFactory = $applicationFactory->newMwCollaboratorFactory();
		$connectionManager = $applicationFactory->getConnectionManager();

		$connectionManager->registerConnectionProvider(
			DB_PRIMARY,
			$mwCollaboratorFactory->newLoadBalancerConnectionProvider( DB_PRIMARY )
		);

		$connectionManager->registerConnectionProvider(
			DB_REPLICA,
			$mwCollaboratorFactory->newLoadBalancerConnectionProvider( DB_REPLICA )
		);

		$connectionManager->registerConnectionProvider(
			'mw.db',
			$mwCollaboratorFactory->newConnectionProvider( 'mw.db' )
		);

		// Connection can be used to redirect queries to another DB cluster
		$connectionManager->registerConnectionProvider(
			'mw.db.queryengine',
			$mwCollaboratorFactory->newConnectionProvider( 'mw.db.queryengine' )
		);

		$connectionManager->registerConnectionProvider(
			'elastic',
			$applicationFactory->singleton( 'ElasticFactory' )->newConnectionProvider()
		);
	}

	private function initMessageCallbackHandler(): void {
		Message::registerCallbackHandler( Message::TEXT, static function ( $arguments, $language ) {
			if ( $language === Message::CONTENT_LANGUAGE ) {
				$language = Localizer::getInstance()->getContentLanguage();
			}

			if ( $language === Message::USER_LANGUAGE ) {
				$language = Localizer::getInstance()->getUserLanguage();
			}

			return call_user_func_array( 'wfMessage', $arguments )->inLanguage( $language )->text();
		} );

		Message::registerCallbackHandler( Message::ESCAPED, static function ( $arguments, $language ) {
			if ( $language === Message::CONTENT_LANGUAGE ) {
				$language = Localizer::getInstance()->getContentLanguage();
			}

			if ( $language === Message::USER_LANGUAGE ) {
				$language = Localizer::getInstance()->getUserLanguage();
			}

			return call_user_func_array( 'wfMessage', $arguments )->inLanguage( $language )->escaped();
		} );

		Message::registerCallbackHandler( Message::PARSE, static function ( $arguments, $language ) {
			if ( $language === Message::CONTENT_LANGUAGE ) {
				$language = Localizer::getInstance()->getContentLanguage();
			}

			if ( $language === Message::USER_LANGUAGE ) {
				$language = Localizer::getInstance()->getUserLanguage();
			}

			$message = call_user_func_array( 'wfMessage', $arguments )->inLanguage( $language );

			// 1.27+
			// [GlobalTitleFail] MessageCache::parse called by ...
			// Message::parseText/MessageCache::parse with no title set.
			//
			// Message::setInterfaceMessageFlag "... used to restore the flag
			// after setting a language"
			$title = $GLOBALS['wgTitle'] ?? MediaWikiServices::getInstance()->getTitleFactory()->newFromText( 'Blank', NS_SPECIAL );

			return $message->setInterfaceMessageFlag( true )->title( $title )->parse();
		} );
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:$wgRestrictionLevels
	 */
	private function registerPermissions( array &$vars ): void {
		if ( !defined( 'SMW_EXTENSION_LOADED' ) ) {
			return;
		}

		$settings = ApplicationFactory::getInstance()->getSettings();

		// Add an additional protection level restricting edit/move/etc
		$editProtectionRight = $settings->get( 'smwgEditProtectionRight' );
		if ( $editProtectionRight !== false ) {
			$vars['wgRestrictionLevels'][] = $editProtectionRight;
		}
	}

	/**
	 * @param array &$vars
	 *
	 * @return void
	 */
	private function registerParamDefinitions( array &$vars ): void {
		$vars['wgParamDefinitions']['smwformat'] = [
			'definition' => ResultFormat::class,
		];
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:$wgFooterIcons
	 *
	 * @param array &$vars
	 *
	 * @return void
	 */
	private function registerFooterIcon( array &$vars ): void {
		if ( !defined( 'SMW_EXTENSION_LOADED' ) ) {
			return;
		}

		if ( isset( $vars['wgFooterIcons']['poweredbysmw']['semanticmediawiki'] ) ) {
			return;
		}

		$vars['wgFooterIcons']['poweredbysmw']['semanticmediawiki'] = [
			'src' => Logo::get( 'footer' ),
			'url' => 'https://www.semantic-mediawiki.org/wiki/Semantic_MediaWiki',
			'alt' => 'Powered by Semantic MediaWiki',
			'class' => 'smw-footer'
		];
	}

}
