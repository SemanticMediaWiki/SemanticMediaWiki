<?php

namespace SMW\MediaWiki\Jobs;

use MediaWiki\Deferred\AutoCommitUpdate;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\MediaWiki\Job;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\SQLStore;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class PropertyStatisticsRebuildJob extends Job {

	/**
	 * @since 2.5
	 */
	public function __construct(
		Title $title,
		array $params,
		Store $store
	) {
		parent::__construct( 'smw.propertyStatisticsRebuild', $title, $params );
		$this->setStore( $store );
		$this->removeDuplicates = true;
	}

	/**
	 * @see Job::run
	 *
	 * @since  2.5
	 */
	public function run(): bool {
		if ( $this->waitOnCommandLineMode() ) {
			return true;
		}

		// Run within the job, so that a failed rebuild fails the job and the queue retries it
		$update = new AutoCommitUpdate(
			MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase(),
			__METHOD__,
			[ $this, 'rebuild' ]
		);
		$update->doUpdate();

		return true;
	}

	public function rebuild(): void {
		$applicationFactory = ApplicationFactory::getInstance();

		// The default store may wrap the SQLStore rather than be one, as the SPARQLStore does
		$store = $this->store instanceof SQLStore
			? $this->store
			: $applicationFactory->getStore( SQLStore::class );

		$propertyStatisticsRebuilder = $applicationFactory->newMaintenanceFactory()->newPropertyStatisticsRebuilder(
			$store
		);

		$propertyStatisticsRebuilder->rebuild();
	}

}
