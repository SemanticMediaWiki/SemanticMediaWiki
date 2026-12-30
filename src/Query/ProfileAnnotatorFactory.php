<?php

namespace SMW\Query;

use SMW\DataItems\Container;
use SMW\DataItems\WikiPage;
use SMW\DataModel\ContainerSemanticData;
use SMW\Query\ProfileAnnotators\DescriptionProfileAnnotator;
use SMW\Query\ProfileAnnotators\DurationProfileAnnotator;
use SMW\Query\ProfileAnnotators\FormatProfileAnnotator;
use SMW\Query\ProfileAnnotators\NullProfileAnnotator;
use SMW\Query\ProfileAnnotators\ParametersProfileAnnotator;
use SMW\Query\ProfileAnnotators\ProfileAnnotatorDecorator;
use SMW\Query\ProfileAnnotators\SchemaLinkProfileAnnotator;
use SMW\Query\ProfileAnnotators\SourceProfileAnnotator;
use SMW\Query\ProfileAnnotators\StatusCodeProfileAnnotator;

/**
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class ProfileAnnotatorFactory {

	/**
	 * @since 2.1
	 *
	 * @param Query $query
	 * @param string $format
	 *
	 * @return ProfileAnnotatorDecorator
	 */
	public function newProfileAnnotator( Query $query, $format ): ProfileAnnotator {
		$profileAnnotator = $this->newDescriptionProfileAnnotator(
			$query
		);

		$profileAnnotator = $this->newFormatProfileAnnotator(
			$profileAnnotator,
			$format
		);

		$profileAnnotator = $this->newParametersProfileAnnotator(
			$profileAnnotator,
			$query
		);

		$profileAnnotator = $this->newDurationProfileAnnotator(
			$profileAnnotator,
			$query->getOption( Query::PROC_QUERY_TIME )
		);

		$profileAnnotator = $this->newSourceProfileAnnotator(
			$profileAnnotator,
			$query->getQuerySource()
		);

		$profileAnnotator = $this->newStatusCodeProfileAnnotator(
			$profileAnnotator,
			$query->getOption( Query::PROC_STATUS_CODE )
		);

		$profileAnnotator = $this->newSchemaLinkProfileAnnotator(
			$profileAnnotator,
			$query->getOption( 'schema_link' )
		);

		return $profileAnnotator;
	}

	/**
	 * @since 2.5
	 *
	 * @param Query $query
	 *
	 * @return DescriptionProfileAnnotator
	 */
	public function newDescriptionProfileAnnotator( Query $query ): DescriptionProfileAnnotator {
		$profileAnnotator = new NullProfileAnnotator(
			$this->newDIContainer( $query )
		);

		$profileAnnotator = new DescriptionProfileAnnotator(
			$profileAnnotator,
			$query->getDescription()
		);

		return $profileAnnotator;
	}

	private function newFormatProfileAnnotator( DescriptionProfileAnnotator $profileAnnotator, $format ): FormatProfileAnnotator {
		return new FormatProfileAnnotator( $profileAnnotator, $format );
	}

	private function newParametersProfileAnnotator( ProfileAnnotatorDecorator $profileAnnotator, Query $query ): ProfileAnnotatorDecorator {
		if ( $query->getOption( Query::OPT_PARAMETERS ) === false ) {
			return $profileAnnotator;
		}

		return new ParametersProfileAnnotator( $profileAnnotator, $query );
	}

	private function newDurationProfileAnnotator( ProfileAnnotatorDecorator $profileAnnotator, $duration ): ProfileAnnotatorDecorator {
		if ( $duration == 0 ) {
			return $profileAnnotator;
		}

		return new DurationProfileAnnotator( $profileAnnotator, $duration );
	}

	private function newSourceProfileAnnotator( ProfileAnnotatorDecorator $profileAnnotator, $querySource ): ProfileAnnotatorDecorator {
		if ( $querySource === '' || $querySource === null ) {
			return $profileAnnotator;
		}

		return new SourceProfileAnnotator( $profileAnnotator, $querySource );
	}

	private function newStatusCodeProfileAnnotator( ProfileAnnotatorDecorator $profileAnnotator, $statusCodes ): ProfileAnnotatorDecorator {
		if ( $statusCodes === false || $statusCodes === null || $statusCodes === [] ) {
			return $profileAnnotator;
		}

		return new StatusCodeProfileAnnotator( $profileAnnotator, $statusCodes );
	}

	private function newSchemaLinkProfileAnnotator( ProfileAnnotatorDecorator $profileAnnotator, $schemaLink ): ProfileAnnotatorDecorator {
		if ( $schemaLink === false || $schemaLink === null ) {
			return $profileAnnotator;
		}

		return new SchemaLinkProfileAnnotator( $profileAnnotator, $schemaLink );
	}

	/**
	 * #1416 create container manually to avoid any issues that may arise from
	 * a failed Title::makeTitleSafe.
	 */
	private function newDIContainer( Query $query ): Container {
		$subject = $query->getContextPage();

		if ( $subject === null ) {
			$containerSemanticData = ContainerSemanticData::makeAnonymousContainer();
		} else {
			$subject = new WikiPage(
				$subject->getDBkey(),
				$subject->getNamespace(),
				$subject->getInterwiki(),
				$query->getQueryId()
			);

			$containerSemanticData = new ContainerSemanticData( $subject );
		}

		return new Container(
			$containerSemanticData
		);
	}

}
