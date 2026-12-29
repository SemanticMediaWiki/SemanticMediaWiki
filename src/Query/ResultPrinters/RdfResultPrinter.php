<?php

namespace SMW\Query\ResultPrinters;

use SMW\DataItems\Property;
use SMW\DataTypeRegistry;
use SMW\Export\ExpData;
use SMW\Export\Exporter;
use SMW\Exporter\ExporterFactory;
use SMW\Query\PrintRequest;
use SMW\Query\QueryResult;

/**
 * Printer class for generating RDF output
 *
 * @license GPL-2.0-or-later
 * @since 1.6
 *
 * @author Markus Krötzsch
 */
class RdfResultPrinter extends FileExportPrinter {

	/**
	 * @see ResultPrinter::getName
	 *
	 * {@inheritDoc}
	 */
	public function getName() {
		return wfMessage( 'smw_printername_rdf' )->text();
	}

	/**
	 * @see ResultPrinter::dependsOnUserLanguage
	 *
	 * {@inheritDoc}
	 */
	public function dependsOnUserLanguage(): bool {
		return false;
	}

	/**
	 * @see FileExportPrinter::getMimeType
	 *
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getMimeType( QueryResult $queryResult ): string {
		if ( ( $this->params['syntax'] ?? '' ) === 'turtle' ) {
			return 'application/x-turtle';
		}

		return 'application/xml';
	}

	/**
	 * @see FileExportPrinter::getFileName
	 *
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getFileName( QueryResult $queryResult ): string {
		return $this->params['syntax'] === 'turtle' ? 'result.ttl' : 'result.rdf';
	}

	/**
	 * @see ResultPrinter::getParamDefinitions
	 *
	 * @since 1.8
	 *
	 * {@inheritDoc}
	 */
	public function getParamDefinitions( array $definitions ): array {
		$definitions = parent::getParamDefinitions( $definitions );

		$definitions['limit']->setDefault( 100 );

		$definitions['searchlabel']->setDefault( wfMessage( 'smw_rdf_link' )->inContentLanguage()->text() );

		$definitions[] = [
			'name' => 'syntax',
			'message' => 'smw-paramdesc-rdfsyntax',
			'values' => [ 'rdfxml', 'turtle' ],
			'default' => 'rdfxml',
		];

		return $definitions;
	}

	/**
	 * @see ResultPrinter::getResultText
	 *
	 * {@inheritDoc}
	 */
	protected function getResultText( QueryResult $res, $outputMode ) {
		if ( $outputMode !== SMW_OUTPUT_FILE ) {
			return $this->getRdfLink( $res, $outputMode );
		}

		return $this->makeExport( $res );
	}

	private function getRdfLink( QueryResult $res, $outputMode ) {
		// Can be viewed as HTML if requested, no more parsing needed
		$this->isHTML = $outputMode == SMW_OUTPUT_HTML;

		$link = $this->getLink(
			$res,
			$outputMode
		);

		return $link->getText( $outputMode, $this->mLinker );
	}

	private function makeExport( QueryResult $res ): string {
		$exporterFactory = new ExporterFactory();
		$exporter = $exporterFactory->getExporter();

		$expDataFactory = $exporterFactory->newExpDataFactory(
			$exporter
		);

		$serializer = $exporterFactory->newSerializerByType(
			$this->params['syntax']
		);

		$serializer->startSerialization();

		$serializer->serializeExpData(
			$expDataFactory->newOntologyExpData( '' )
		);

		$row = $res->getNext();
		while ( $row ) {
			if ( !Exporter::isOutdatedProperty( reset( $row )->getResultSubject() ) ) {
				$serializer->serializeExpData( $this->makeExportData( $exporter, $row ) );

				foreach ( $this->makeInverseExportData( $exporter, $row ) as $expData ) {
					$serializer->serializeExpData( $expData );
				}
			}

			$row = $res->getNext();
		}

		$serializer->finishSerialization();

		return $serializer->flushContent();
	}

	private function makeExportData( Exporter $exporter, array $row ): ExpData {
		$subject = reset( $row )->getResultSubject();
		$expData = $exporter->makeExportDataForSubject( $subject );

		foreach ( $row as $resultarray ) {
			$printRequest = $resultarray->getPrintRequest();
			$property = null;

			switch ( $printRequest->getMode() ) {
				case PrintRequest::PRINT_PROP:
					$property = $printRequest->getData()->getDataItem();
					break;
				case PrintRequest::PRINT_CATS:
					$property = new Property( '_INST' );
					break;
				case PrintRequest::PRINT_CCAT:
					// not serialised right now
					break;
				case PrintRequest::PRINT_THIS:
					// ignored here (object is always included in export)
					break;
			}

			if ( $property !== null && !$property->isInverse() ) {
				$exporter->addPropertyValues( $property, $resultarray->getContent(), $expData );
			}
		}

		return $expData;
	}

	/**
	 * Yields one page at a time, because a row can print more pages than fit in memory
	 *
	 * @return iterable<ExpData>
	 */
	private function makeInverseExportData( Exporter $exporter, array $row ): iterable {
		$subject = reset( $row )->getResultSubject();

		foreach ( $row as $resultarray ) {
			$printRequest = $resultarray->getPrintRequest();

			if ( $printRequest->getMode() !== PrintRequest::PRINT_PROP ) {
				continue;
			}

			$property = $printRequest->getData()->getDataItem();

			if ( !$property->isInverse() || $this->printsRecordField( $printRequest ) ) {
				continue;
			}

			foreach ( $resultarray->getContent() as $page ) {
				if ( Exporter::isOutdatedProperty( $page ) ) {
					continue;
				}

				$expData = $exporter->makeExportDataForSubject( $page );
				$exporter->addPropertyValues( $property, [ $subject ], $expData );

				yield $expData;
			}
		}
	}

	/**
	 * Such a printout has the values of a field instead of the pages that use the property
	 */
	private function printsRecordField( PrintRequest $printRequest ): bool {
		return DataTypeRegistry::getInstance()->isRecordType( $printRequest->getTypeID() ) &&
			( $printRequest->getParameter( 'index' ) !== false || $printRequest->getParameter( 'lang' ) !== false );
	}

}
