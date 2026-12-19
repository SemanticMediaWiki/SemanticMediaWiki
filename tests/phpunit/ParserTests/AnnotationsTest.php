<?php

namespace SMW\Tests\ParserTests;

use ParserTestFileTrait;
use PHPUnit\Framework\TestCase;

// MediaWiki provides ParserTestFileTrait from 1.47 on; PHPUnit loads this file
// for every run without --testsuite
if ( !trait_exists( ParserTestFileTrait::class ) ) {
	return;
}

/**
 * Runs tests/parser/annotations.txt with the legacy parser and with Parsoid.
 *
 * @covers \SMW\MediaWiki\Parsoid\InTextAnnotationProcessor
 * @covers \SMW\Parser\InTextAnnotationParser
 * @group semantic-mediawiki
 * @group Database
 * @group ParserTests
 *
 * @license GPL-2.0-or-later
 */
class AnnotationsTest extends TestCase {

	use ParserTestFileTrait {
		setUpBeforeClass as private setUpParserTests;
		tearDownAfterClass as private tearDownParserTests;
	}

	protected static string $filename = __DIR__ . '/../../parser/annotations.txt';

	protected static bool $isCore = false;

	private static bool $fulltextSearch = false;

	public static function setUpBeforeClass(): void {
		// The runner copies the wiki's tables, which include SMW's full-text
		// table only where the wiki enabled full-text search, and rebuilds the
		// services that read this setting
		self::$fulltextSearch = $GLOBALS['smwgEnabledFulltextSearch'];
		$GLOBALS['smwgEnabledFulltextSearch'] = false;

		self::setUpParserTests();
	}

	public static function tearDownAfterClass(): void {
		self::tearDownParserTests();

		$GLOBALS['smwgEnabledFulltextSearch'] = self::$fulltextSearch;
	}

}
