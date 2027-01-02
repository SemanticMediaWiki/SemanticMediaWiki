<?php

namespace SMW\Tests\Integration\JSONScript;

use PHPUnit\Framework\TestCase;

/**
 * @covers \SMW\Tests\JSONScriptTestCaseRunner
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class JsonFileProviderTest extends TestCase {

	public function testListsTheTestCaseFilesWithoutATestCaseInstance(): void {
		$this->assertArrayHasKey( 'parser-in-text-annotation-restricted-properties.json', JSONScriptTestCaseRunnerTest::jsonFileProvider() );
	}

}
