<?php

namespace SMW\SQLStore\QueryEngine;

use MediaWiki\Logger\LoggerFactory;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SQLStore\QueryEngine\Fulltext\MySQLValueMatchConditionBuilder;
use SMW\SQLStore\QueryEngine\Fulltext\ReferenceChangeUpdater;
use SMW\SQLStore\QueryEngine\Fulltext\SearchTable;
use SMW\SQLStore\QueryEngine\Fulltext\SearchTableRebuilder;
use SMW\SQLStore\QueryEngine\Fulltext\SearchTableUpdater;
use SMW\SQLStore\QueryEngine\Fulltext\SQLiteValueMatchConditionBuilder;
use SMW\SQLStore\QueryEngine\Fulltext\TextChangeUpdater;
use SMW\SQLStore\QueryEngine\Fulltext\TextSanitizer;
use SMW\SQLStore\QueryEngine\Fulltext\ValueMatchConditionBuilder;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class FulltextSearchTableFactory {

	/**
	 * @since 2.5
	 *
	 * @param Store $store
	 *
	 * @return ValueMatchConditionBuilder
	 */
	public function newValueMatchConditionBuilderByType( Store $store ): MySQLValueMatchConditionBuilder|SQLiteValueMatchConditionBuilder|ValueMatchConditionBuilder {
		$type = $store->getConnection( 'mw.db' )->getType();

		switch ( $type ) {
			case 'mysql':
				return new MySQLValueMatchConditionBuilder(
					$this->newTextSanitizer(),
					$this->newSearchTable( $store )
				);
			case 'sqlite':
				return new SQLiteValueMatchConditionBuilder(
					$this->newTextSanitizer(),
					$this->newSearchTable( $store )
				);
		}

		return new ValueMatchConditionBuilder( $this->newTextSanitizer(), $this->newSearchTable( $store ) );
	}

	/**
	 * @since 2.5
	 *
	 * @return TextSanitizer
	 */
	public function newTextSanitizer(): TextSanitizer {
		$settings = ApplicationFactory::getInstance()->getSettings();

		$textSanitizer = new TextSanitizer();

		$textSanitizer->setLanguageDetection(
			$settings->get( 'smwgFulltextLanguageDetection' )
		);

		$textSanitizer->setMinTokenSize(
			$settings->get( 'smwgFulltextSearchMinTokenSize' )
		);

		return $textSanitizer;
	}

	/**
	 * @since 2.5
	 *
	 * @param Store $store
	 *
	 * @return SearchTable
	 */
	public function newSearchTable( Store $store ): SearchTable {
		$settings = ApplicationFactory::getInstance()->getSettings();

		$searchTable = new SearchTable(
			$store
		);

		$searchTable->setEnabled(
			$settings->get( 'smwgEnabledFulltextSearch' )
		);

		$searchTable->setPropertyExemptionList(
			$settings->get( 'smwgFulltextSearchPropertyExemptionList' )
		);

		$searchTable->setMinTokenSize(
			$settings->get( 'smwgFulltextSearchMinTokenSize' )
		);

		$searchTable->setIndexableDataTypes(
			$settings->get( 'smwgFulltextSearchIndexableDataTypes' )
		);

		return $searchTable;
	}

	/**
	 * @since 2.5
	 *
	 * @param Store $store
	 *
	 * @return SearchTableUpdater
	 */
	public function newSearchTableUpdater( Store $store ): SearchTableUpdater {
		return new SearchTableUpdater(
			$store->getConnection( 'mw.db' ),
			$this->newSearchTable( $store ),
			$this->newTextSanitizer()
		);
	}

	/**
	 * @since 2.5
	 *
	 * @param Store $store
	 *
	 * @return TextChangeUpdater
	 */
	public function newTextChangeUpdater( Store $store ): TextChangeUpdater {
		$applicationFactory = ApplicationFactory::getInstance();
		$settings = $applicationFactory->getSettings();

		$connection = $store->getConnection( 'mw.db' );
		$searchTableUpdater = $this->newSearchTableUpdater( $store );

		$textChangeUpdater = new TextChangeUpdater(
			$connection,
			new SearchTableRebuilder( $connection, $searchTableUpdater ),
			$searchTableUpdater,
			$applicationFactory->newJobFactory()
		);

		$textChangeUpdater->setLogger(
			LoggerFactory::getInstance( 'smw' )
		);

		$textChangeUpdater->asDeferredUpdate(
			$settings->get( 'smwgFulltextDeferredUpdate' )
		);

		$textChangeUpdater->isCommandLineMode(
			MW_ENTRY_POINT === 'cli' || defined( 'MEDIAWIKI_JOB_RUNNER' )
		);

		return $textChangeUpdater;
	}

	/**
	 * @since 2.5
	 *
	 * @param Store $store
	 *
	 * @return SearchTableRebuilder
	 */
	public function newSearchTableRebuilder( Store $store ): SearchTableRebuilder {
		return new SearchTableRebuilder(
			$store->getConnection( 'mw.db' ),
			$this->newSearchTableUpdater( $store )
		);
	}

	/**
	 * @since 7.5.3
	 */
	public function newReferenceChangeUpdater( Store $store ): ReferenceChangeUpdater {
		return new ReferenceChangeUpdater(
			$store->getConnection( 'mw.db' ),
			$this->newSearchTableRebuilder( $store ),
			ApplicationFactory::getInstance()->newJobFactory(),
			$store->getObjectIds()
		);
	}

}
