<?php

namespace SMW\Tests;

use Exception;
use InvalidArgumentException;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use SMW\DataValueFactory;
use SMW\Localizer\Localizer;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Tests\Utils\SpyLogger;
use SMW\Tests\Utils\UtilityFactory;
use SMW\Tests\Utils\Validators\ValidatorFactory;

/**
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class TestEnvironment {

	/**
	 * Static, so that the next teardown also restores what a test without one left replaced.
	 *
	 * @var string[]
	 */
	private static array $replacedServices = [];

	/** @var array<string, callable>|null */
	private static ?array $serviceWiring = null;

	private readonly ApplicationFactory $applicationFactory;

	private readonly DataValueFactory $dataValueFactory;

	private readonly TestConfig $testConfig;

	/**
	 * @since 2.4
	 */
	public function __construct( array $configuration = [] ) {
		$this->applicationFactory = ApplicationFactory::getInstance();
		$this->dataValueFactory = DataValueFactory::getInstance();
		$this->testConfig = new TestConfig();

		$this->withConfiguration( $configuration );
	}

	/**
	 * @since 2.4
	 */
	public static function executePendingDeferredUpdates(): void {
		DeferredUpdates::doUpdates();
	}

	/**
	 * @since 2.4
	 */
	public static function clearPendingDeferredUpdates(): void {
		DeferredUpdates::clearPendingUpdates();
	}

	/**
	 * Disable MediaWiki software change tags (mw-new-redirect, mw-blank,
	 * etc.) to avoid MariaDB 11.8+ error 1020 ("Record has changed since
	 * last read") caused by ChangeTagsStore::updateTags reading and then
	 * updating change_tag_def within the same transaction.
	 *
	 * @since 7.0.0
	 */
	public function disableSoftwareChangeTags(): void {
		$GLOBALS['wgSoftwareTags'] = [
			'mw-contentmodelchange' => false,
			'mw-new-redirect' => false,
			'mw-removed-redirect' => false,
			'mw-changed-redirect-target' => false,
			'mw-blank' => false,
			'mw-replace' => false,
			'mw-rollback' => false,
			'mw-undo' => false,
			'mw-manual-revert' => false,
			'mw-reverted' => false,
			'mw-server-side-upload' => false,
		];
	}

	/**
	 * @since 3.2
	 */
	public static function loadDefaultSettings( array $defaultSettingKeys = [] ): void {
		if ( $defaultSettingKeys === [] ) {
			// Historical empty-array form snapshot every entry of DefaultSettings.php
			// into TestConfig. After the migration to extension.json, defaults are
			// already in $GLOBALS by extension load time, and no caller currently
			// uses the empty-array form (verified by grep at PR-5 time). The
			// empty branch is therefore a no-op.
			return;
		}

		$settings = [];
		foreach ( $defaultSettingKeys as $key ) {
			if ( isset( $GLOBALS[$key] ) ) {
				$settings[$key] = $GLOBALS[$key];
			}
		}

		( new TestConfig() )->set( $settings );
	}

	/**
	 * @since 2.4
	 */
	public function addConfiguration( string $key, $value ): self {
		return $this->withConfiguration( [ $key => $value ] );
	}

	/**
	 * @since 2.4
	 */
	public function withConfiguration( array $configuration = [] ): self {
		$this->testConfig->set( $configuration );
		return $this;
	}

	/**
	 * @since 2.4
	 */
	public function resetMediaWikiService( string $name ): self {
		try {
			MediaWikiServices::getInstance()->resetServiceForTesting( $name );
		} catch ( Exception $e ) {
			// Do nothing just avoid a
			// MediaWiki\Services\NoSuchServiceException: No such service ...
		}

		return $this;
	}

	/**
	 * @since 3.0
	 */
	public function redefineMediaWikiService( string $name, callable $service ): void {
		$this->resetMediaWikiService( $name );

		try {
			MediaWikiServices::getInstance()->redefineService( $name, $service );
		} catch ( Exception $e ) {
			// Do nothing just avoid a
			// MediaWiki\Services\NoSuchServiceException: No such service ...
		}
	}

	/**
	 * @see https://github.com/wikimedia/mediawiki/commit/7b4eafda0d986180d20f37f2489b70e8eca00df4
	 * @since 3.2
	 */
	public static function overrideUserPermissions( $user, array $permissions = [] ): void {
		$permissionManager = MediaWikiServices::getInstance()->getPermissionManager();
		$permissionManager->overrideUserRightsForTesting( $user, $permissions );
	}

	/**
	 * @since 2.4
	 */
	public function resetPoolCacheById( string|array $poolCache ): self {
		if ( is_array( $poolCache ) ) {
			foreach ( $poolCache as $pc ) {
				$this->resetPoolCacheById( $pc );
			}

			return $this;
		}

		$this->applicationFactory->getInMemoryPoolCache()->resetPoolCacheById( $poolCache );

		return $this;
	}

	/**
	 * Replaces a service in MediaWiki's service container until tearDown(). SMW's services that were built before are
	 * built again when next asked for, so that they get the replacement too.
	 *
	 * @since 2.4
	 *
	 * @param string $id An SMW service without its `SMW.` prefix, such as `Store`, or a MediaWiki service
	 * @param mixed $object The replacement, or a callable that gets the ServicesFactory and returns it
	 *
	 * @throws InvalidArgumentException when there is no such service
	 */
	public function registerObject( string $id, $object ): self {
		$name = self::getServiceName( $id );
		$replacement = is_callable( $object ) ? $object( $this->applicationFactory ) : $object;

		self::redefineService( $name, static fn () => $replacement );
		self::$replacedServices[] = $name;

		ApplicationFactory::clear();

		return $this;
	}

	private static function getServiceName( string $id ): string {
		foreach ( [ "SMW.$id", $id ] as $name ) {
			if ( isset( self::getServiceWiring()[$name] ) ) {
				return $name;
			}
		}

		throw new InvalidArgumentException(
			"Cannot replace \"$id\": MediaWiki's service container has no service named \"SMW.$id\" or \"$id\"."
		);
	}

	/**
	 * @return array<string, callable>
	 */
	private static function getServiceWiring(): array {
		self::$serviceWiring ??= array_merge( ...array_map(
			static fn ( string $file ): array => require $file,
			MediaWikiServices::getInstance()->getBootstrapConfig()->get( MainConfigNames::ServiceWiringFiles )
		) );

		return self::$serviceWiring;
	}

	private static function redefineService( string $name, callable $instantiator ): void {
		$services = MediaWikiServices::getInstance();
		$services->resetServiceForTesting( $name );
		$services->redefineService( $name, $instantiator );
	}

	/**
	 * @since 2.4
	 */
	public function tearDown(): void {
		self::restoreServices();
		$this->testConfig->reset();
		$this->applicationFactory->clear();
		$this->dataValueFactory->clear();
	}

	private static function restoreServices(): void {
		foreach ( self::$replacedServices as $name ) {
			self::redefineService( $name, self::getServiceWiring()[$name] );
		}

		self::$replacedServices = [];
	}

	/**
	 * @since 2.5
	 */
	public function outputFromCallbackExec( callable $callback ): string {
		ob_start();
		call_user_func( $callback );
		$output = ob_get_contents();
		ob_end_clean();
		return $output;
	}

	/**
	 * @since 2.5
	 */
	public function flushPages( array $pages ): void {
		self::getUtilityFactory()->newPageDeleter()->doDeletePoolOfPages( $pages );
	}

	/**
	 * @since 2.4
	 */
	public static function getUtilityFactory(): UtilityFactory {
		return UtilityFactory::getInstance();
	}

	/**
	 * @since 3.0
	 */
	public static function newValidatorFactory(): ValidatorFactory {
		return UtilityFactory::getInstance()->newValidatorFactory();
	}

	/**
	 * @since 3.0
	 */
	public static function newSpyLogger(): SpyLogger {
		return self::getUtilityFactory()->newSpyLogger();
	}

	/**
	 * @since 2.5
	 */
	public function replaceNamespaceWithLocalizedText( int $index, string $text ): string {
		$namespace = Localizer::getInstance()->getNsText( $index );

		return str_replace(
			Localizer::getInstance()->getCanonicalNamespaceTextById( $index ) . ':',
			$namespace . ':',
			$text
		);
	}

}
