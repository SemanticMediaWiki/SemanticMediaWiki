<?php

namespace SMW\Tests\Integration\Query;

use MediaWikiIntegrationTestCase;
use Psr\Log\LogLevel;
use SMW\Query\QueryProcessor;
use SMW\Query\ResultPrinters\TableResultPrinter;
use SMW\Tests\Utils\SpyLogger;

/**
 * Needs MediaWiki's test case to replace the logger and to register a format.
 *
 * @covers \SMW\Query\ResultFormat
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class ResultFormatOverriddenParametersTest extends MediaWikiIntegrationTestCase {

	public function testWarnsAboutFormatThatReplacesQueryParameter() {
		$printer = new class( 'chart' ) extends TableResultPrinter {
			public function getParamDefinitions( array $definitions ): array {
				$definitions = parent::getParamDefinitions( $definitions );
				$definitions['cursor'] = [ 'message' => 'smw-paramdesc-cursor', 'default' => 'none' ];

				return $definitions;
			}
		};

		$this->assertSame( [ 'Result format "chart" replaced inherited query parameter definitions: cursor' ], $this->getWarnings( $printer ) );
	}

	public function testWarnsAboutFormatThatReplacesQueryParameterWithoutUsingItsKey() {
		$printer = new class( 'chart' ) extends TableResultPrinter {
			public function getParamDefinitions( array $definitions ): array {
				$definitions = parent::getParamDefinitions( $definitions );
				$definitions[] = [ 'name' => 'cursor', 'message' => 'smw-paramdesc-cursor', 'default' => 'none' ];

				return $definitions;
			}
		};

		$this->assertSame( [ 'Result format "chart" replaced inherited query parameter definitions: cursor' ], $this->getWarnings( $printer ) );
	}

	public function testDoesNotWarnAboutFormatThatReplacesLimitToChangeItsDefault() {
		$printer = new class( 'chart' ) extends TableResultPrinter {
			public function getParamDefinitions( array $definitions ): array {
				$definitions = parent::getParamDefinitions( $definitions );
				$definitions['limit'] = [ 'type' => 'integer', 'message' => 'smw-paramdesc-limit', 'default' => 1000 ];

				return $definitions;
			}
		};

		$this->assertSame( [], $this->getWarnings( $printer ) );
	}

	public function testDoesNotWarnAboutFormatThatAdjustsQueryParameter() {
		$printer = new class( 'chart' ) extends TableResultPrinter {
			public function getParamDefinitions( array $definitions ): array {
				$definitions['searchlabel']->setDefault( 'More' );

				return parent::getParamDefinitions( $definitions );
			}
		};

		$this->assertSame( [], $this->getWarnings( $printer ) );
	}

	/**
	 * @return string[] Warnings as they read in the log
	 */
	private function getWarnings( TableResultPrinter $printer ): array {
		$logger = new SpyLogger();
		$this->setLogger( 'smw', $logger );
		$this->setMwGlobals( 'smwgResultFormats', [ 'chart' => get_class( $printer ) ] );

		QueryProcessor::getProcessedParams( [ 'format' => 'chart' ] );

		$warnings = [];

		foreach ( $logger->getLogs() as [ $level, $message, $context ] ) {
			if ( $level === LogLevel::WARNING ) {
				$warnings[] = strtr( $message, [ '{format}' => $context['format'], '{parameters}' => $context['parameters'] ] );
			}
		}

		return $warnings;
	}

}
