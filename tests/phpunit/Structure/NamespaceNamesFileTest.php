<?php

namespace SMW\Tests\Structure;

use MediaWiki\Shell\Shell;
use PHPUnit\Framework\TestCase;

/**
 * Wiki farms build one localisation cache for all wikis, so MediaWiki also reads
 * the namespace names file where Semantic MediaWiki is not enabled.
 *
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class NamespaceNamesFileTest extends TestCase {

	private const EXTENSION_DIR = __DIR__ . '/../../..';

	public function testFileUsesRegisteredNamespaceIdsWhenExtensionIsNotEnabled(): void {
		$this->assertSame(
			$this->getRegisteredNamespaceIds(),
			$this->getConstantsAfterLoadingFileInNewProcess()
		);
	}

	private function getRegisteredNamespaceIds(): array {
		$extension = json_decode( file_get_contents( self::EXTENSION_DIR . '/extension.json' ), true );

		return array_column( $extension['namespaces'], 'id', 'constant' );
	}

	private function getConstantsAfterLoadingFileInNewProcess(): ?array {
		$file = self::EXTENSION_DIR . '/i18n/extra/SemanticMediaWiki.namespaces.php';
		$code = 'include ' . var_export( $file, true ) . ';'
			. 'echo json_encode( get_defined_constants( true )["user"] );';

		$result = Shell::command( PHP_BINARY, '-r', $code )->execute();

		return json_decode( $result->getStdout(), true );
	}
}
