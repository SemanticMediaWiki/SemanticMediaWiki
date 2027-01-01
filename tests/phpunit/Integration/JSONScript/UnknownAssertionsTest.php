<?php

namespace SMW\Tests\Integration\JSONScript;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SMW\Tests\JSONScriptServicesTestCaseRunner;
use SMW\Tests\Utils\File\JsonFileReader;
use SMW\Tests\Utils\JSONScript\JsonTestCaseFileHandler;

/**
 * @covers \SMW\Tests\JSONScriptServicesTestCaseRunner
 * @covers \SMW\Tests\Utils\JSONScript\UnknownAssertionFinder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class UnknownAssertionsTest extends TestCase {

	/**
	 * @dataProvider unknownAssertionProvider
	 */
	public function testUnknownAssertionFails( array $case, string $unknownAssertion ): void {
		$knownCase = [ 'type' => 'parser', 'assert-output' => [ 'to-contain' => 'Foo' ] ];

		$this->expectException( AssertionFailedError::class );
		$this->expectExceptionMessage(
			"Unknown assertions in p-0000.json:\ncase 1 (#1 Foo), type `{$case['type']}`: `$unknownAssertion`"
		);

		$this->runCases( $this->newSmwRunner(), [ $knownCase, $case + [ 'about' => '#1 Foo' ], $knownCase ] );
	}

	public static function unknownAssertionProvider(): iterable {
		yield 'assertion method' => [
			[ 'type' => 'parser', 'assert-ouput' => [ 'to-contain' => 'Foo' ] ],
			'assert-ouput'
		];

		yield 'key next to a known one' => [
			[ 'type' => 'parser', 'assert-output' => [ 'to-contain' => [ 'Foo' ], 'no-contain' => [ 'Bar' ] ] ],
			'assert-output > no-contain'
		];

		yield 'nested key' => [
			[ 'type' => 'parser', 'assert-store' => [ 'semantic-data' => [ 'propertyKey' => [ '_SKEY' ] ] ] ],
			'assert-store > semantic-data > propertyKey'
		];

		yield 'key of another case type' => [
			[ 'type' => 'parser', 'assert-output' => [ 'to-be-valid-html' => true ] ],
			'assert-output > to-be-valid-html'
		];

		foreach ( [ 'parser-html', 'special', 'rdf', 'query', 'concept', 'format', 'api' ] as $type ) {
			yield $type => [ [ 'type' => $type, 'assert-foo' => [] ], 'assert-foo' ];
		}
	}

	/**
	 * @dataProvider knownAssertionProvider
	 */
	public function testKnownAssertionsPass( array $case ): void {
		$this->expectToGetPastTheAssertionCheck();

		$this->runCases( $this->newSmwRunner(), [ $case ] );
	}

	public static function knownAssertionProvider(): iterable {
		yield 'parser' => [ [
			'type' => 'parser',
			'assert-store' => [
				'semantic-data' => [
					'strictPropertyValueMatch' => false,
					'propertyCount' => 1,
					'propertyKeys' => [ 'Has_page' ],
					'propertyValues' => [ 'Foo' ],
					'incoming' => [ 'propertyKeys' => [ 'Has_page' ], 'propertyValues' => [ 'Foo#0##' ] ],
				],
			],
			'assert-output' => [
				'onPageView' => [ 'parameters' => [ 'action' => 'view' ] ],
				'include-head-items' => true,
				'in-sequence' => true,
				'to-contain' => [ 'Foo' ],
				'not-contain' => [ 'Bar' ],
			],
			'assert-msgoutput' => [ 'to-contain' => [ 'Foo' ], 'not-contain' => [ 'Bar' ] ],
		] ];

		yield 'parser-html' => [ [
			'type' => 'parser-html',
			'assert-output' => [
				'onPageView' => true,
				'to-be-valid-html' => true,
				'to-contain' => [ [ 'p > a', 4 ] ],
				'not-contain' => [ 'table' ],
			],
		] ];

		foreach ( [ 'special', 'api' ] as $type ) {
			yield $type => [ [
				'type' => $type,
				'assert-output' => [
					'to-contain' => [ 'contents-file' => '/../Fixtures/foo.json' ],
					'not-contain' => [ 'Bar' ],
				],
			] ];
		}

		yield 'rdf' => [ [
			'type' => 'rdf',
			'assert-output' => [ 'to-contain' => [ 'Foo' ], 'not-contain' => [ 'Bar' ] ],
		] ];

		yield 'query' => [ [
			'type' => 'query',
			'assert-queryresult' => [
				'count' => 1,
				'error' => 0,
				'isFromCache' => false,
				'check-sorting' => true,
				'results' => [ 'Foo#0##' ],
				'dataitems' => [ [ 'type' => '_num', 'value' => 1 ] ],
				'datavalues' => [ [ 'property' => 'Has number', 'value' => '1' ] ],
			],
		] ];

		yield 'concept' => [ [
			'type' => 'concept',
			'assert-queryresult' => [ 'count' => 1, 'error' => 0, 'results' => [ 'Foo#0##' ] ],
		] ];

		yield 'format' => [ [
			'type' => 'format',
			'assert-output' => [ 'in-sequence' => true, 'to-contain' => [ 'Foo' ], 'not-contain' => [ 'Bar' ] ],
		] ];
	}

	public function testExtensionThatTurnsTheCheckOnCanUseItsOwnTypesAndAssertions(): void {
		$runner = new class() extends JSONScriptServicesTestCaseRunner {

			protected function getTestCaseLocation(): string {
				return '';
			}

			protected function failsOnUnknownAssertions(): bool {
				return true;
			}

			protected function getAssertionKeys(): array {
				return array_merge_recursive( parent::getAssertionKeys(), [ 'parser' => [ 'assert-foo' => [] ] ] );
			}

		};

		$this->expectToGetPastTheAssertionCheck();

		$this->runCases( $runner, [
			[ 'type' => 'parser', 'assert-foo' => [] ],
			[ 'type' => 'myType', 'assert-myType' => [ 'bar' => 1 ] ],
		] );
	}

	public function testUnknownAssertionOfAnExtensionIsIgnored(): void {
		$runner = new class() extends JSONScriptServicesTestCaseRunner {

			protected function getTestCaseLocation(): string {
				return '';
			}

		};

		$this->expectToGetPastTheAssertionCheck();

		$this->runCases( $runner, [ [ 'type' => 'parser', 'assert-ouput' => [] ] ] );
	}

	public function testUnknownAssertionOfAnExtensionThatExtendsTheSmwTestIsIgnored(): void {
		$runner = new class() extends JSONScriptTestCaseRunnerTest {
		};

		$this->expectToGetPastTheAssertionCheck();

		$this->runCases( $runner, [ [ 'type' => 'parser', 'assert-ouput' => [] ] ] );
	}

	/**
	 * runCases() marks its file as incomplete, which the runner acts on right after the check.
	 */
	private function expectToGetPastTheAssertionCheck(): void {
		$this->expectException( IncompleteTestError::class );
	}

	private function newSmwRunner(): JSONScriptServicesTestCaseRunner {
		return new JSONScriptTestCaseRunnerTest( 'testCaseFile', [], 'p-0000.json' );
	}

	private function runCases( JSONScriptServicesTestCaseRunner $runner, array $cases ): void {
		$fileReader = $this->createStub( JsonFileReader::class );
		$fileReader->method( 'read' )->willReturn( [
			'description' => 'Foo',
			'tests' => $cases,
			'meta' => [ 'is-incomplete' => true ],
		] );

		$runTestCaseFile = new ReflectionMethod( $runner, 'runTestCaseFile' );
		$runTestCaseFile->invoke( $runner, new JsonTestCaseFileHandler( $fileReader ) );
	}

}
