<?php

namespace SMW\Tests\Structure;

use MediaWiki\Shell\Shell;
use PHPUnit\Framework\TestCase;

/**
 * Composer loads these files twice when Semantic MediaWiki is installed through
 * Composer and composer.local.json also merges the extension's composer.json.
 *
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class ComposerAutoloadFilesTest extends TestCase {

	private const EXTENSION_DIR = __DIR__ . '/../../..';

	public function testAutoloadFilesCanBeLoadedTwice(): void {
		$files = $this->getAutoloadFiles();

		// A fatal error cannot be caught, so it has to happen in another process
		$result = Shell::command( PHP_BINARY, '-r', $this->getCodeLoading( ...$files, ...$files ) )->execute();

		$this->assertSame( 0, $result->getExitCode(), $result->getStdout() . $result->getStderr() );
	}

	private function getAutoloadFiles(): array {
		$composer = json_decode( file_get_contents( self::EXTENSION_DIR . '/composer.json' ), true );

		return $composer['autoload']['files'];
	}

	private function getCodeLoading( string ...$files ): string {
		$code = '';

		foreach ( $files as $file ) {
			$code .= 'require ' . var_export( self::EXTENSION_DIR . '/' . $file, true ) . ';';
		}

		return $code;
	}
}
