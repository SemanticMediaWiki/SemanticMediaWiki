<?php

namespace SMW\Tests\Unit\MediaWiki\Api;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Api\ApiQueryResultFormatter;
use SMW\Query\Query;
use SMW\Query\QueryResult;

/**
 * @covers \SMW\MediaWiki\Api\ApiQueryResultFormatter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class ApiQueryResultFormatterTest extends TestCase {

	public function testCanConstruct() {
		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertInstanceOf(
			ApiQueryResultFormatter::class,
			new ApiQueryResultFormatter( $queryResult )
		);
	}

	public function testInvalidSetIndexedTagNameThrowsException() {
		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new ApiQueryResultFormatter( $queryResult );
		$instance->setIsRawMode( true );

		// Used to work in PHP 5 but not with PHP 7, made the
		// method public to test the exception without reflection
		// $reflector = new ReflectionClass( 'SMW\MediaWiki\Api\ApiQueryResultFormatter' );
		// $method = $reflector->getMethod( 'setIndexedTagName' );
		// $method->invoke( $instance, $arr, null )

		$arr = [];

		$this->expectException( InvalidArgumentException::class );
		$instance->setIndexedTagName( $arr, null );
	}

	/**
	 * @dataProvider resultDataProvider
	 */
	public function testResultFormat( array $parameters, array $expected ) {
		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'toArray' )
			->willReturn( $parameters['result'] );

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'getErrors' )
			->willReturn( [] );

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'hasFurtherResults' )
			->willReturn( $parameters['furtherResults'] );

		$instance = new ApiQueryResultFormatter( $queryResult );

		$instance->setIsRawMode( $parameters['rawMode'] );
		$instance->doFormat();

		$this->assertEquals( 'query', $instance->getType() );

		$this->assertEquals(
			$expected['result'],
			$instance->getResult()
		);

		$this->assertEquals(
			$expected['continueOffset'],
			$instance->getContinueOffset()
		);
	}

	/**
	 * @dataProvider errorDataProvider
	 */
	public function testErrorFormat( array $parameters, array $expected ) {
		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'getErrors' )
			->willReturn( $parameters['errors'] );

		$instance = new ApiQueryResultFormatter( $queryResult );

		$instance->setIsRawMode( $parameters['rawMode'] );
		$instance->doFormat();

		$this->assertEquals( 'error', $instance->getType() );

		$this->assertEquals(
			$expected,
			$instance->getResult()
		);
	}

	public function testCountFormat() {
		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->atLeastOnce() )
			->method( 'getQueryMode' )
			->willReturn( Query::MODE_COUNT );

		$queryResult = $this->getMockBuilder( QueryResult::class )
			->disableOriginalConstructor()
			->getMock();

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'getErrors' )
			->willReturn( [] );

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'getQuery' )
			->willReturn( $query );

		$queryResult->expects( $this->atLeastOnce() )
			->method( 'getCountValue' )
			->willReturn( 42 );

		$instance = new ApiQueryResultFormatter( $queryResult );
		$instance->doFormat();

		$this->assertSame( 'query', $instance->getType() );
		$this->assertSame(
			[ 'count' => 42, 'meta' => [ 'type' => 'count' ] ],
			$instance->getResult()
		);
		$this->assertFalse( $instance->getContinueOffset() );
	}

	public function resultDataProvider() {
		$result = [
			'results' => [
				'Foo' => [
					'printouts' => [ 'lula' => [ 'lila' ] ]
				]
			],
			'printrequests' => [ 'Bar' ],
			'meta' => [ 'count' => 5, 'offset' => 5 ]
		];

		$xml = [
			'results' => [
				[
					'printouts' => [
						[ 'label' => 'lula', 'lila', '_element' => 'value' ],
						'_element' => 'property' ]
					],
					'_element' => 'subject'
				],
			'printrequests' => [
				'Bar',
				'_element' => 'printrequest'
			],
			'meta' => [ 'count' => 5, 'offset' => 5, '_element' => 'meta' ]
		];

		$provider = [];

		// #0 Without further results
		$provider[] = [
			[
				'result'  => $result,
				'rawMode' => false,
				'furtherResults' => false
			],
			[
				'result' => $result,
				'continueOffset' => false
			]
		];

		// #1 Without further results + XML
		$provider[] = [
			[
				'result'  => $result,
				'rawMode' => true,
				'furtherResults' => false
			],
			[
				'result' => $xml,
				'continueOffset' => false
			]
		];

		// #2 With further results
		$provider[] = [
			[
				'result' => $result,
				'rawMode' => false,
				'furtherResults' => true
			],
			[
				'result' => $result,
				'continueOffset' => 10
			]
		];

		// #3 With further results + XML
		$provider[] = [
			[
				'result' => $result,
				'rawMode' => true,
				'furtherResults' => true
			],
			[
				'result' => $xml,
				'continueOffset' => 10
			]
		];

		// #4 Extended subject data + XML
		$provider[] = [
			[
				'result' => [
					'results' => [
						'Foo' => [
							'printouts' => [
								'lula' => [ 'lila' ] ],
							'fulltext' => 'Foo' ]
						],
					'printrequests' => [ 'Bar' ],
					'meta' => [
						'count' => 5,
						'offset' => 5
					]
				],
				'rawMode' => true,
				'furtherResults' => true
			],
			[
				'result' => [
					'results' => [
						[
							'printouts' => [
								[
									'label' => 'lula',
									'lila', '_element' => 'value'
								], '_element' => 'property' ],
							'fulltext' => 'Foo'
							], '_element' => 'subject'
						],
					'printrequests' => [ 'Bar', '_element' => 'printrequest' ],
					'meta' => [
						'count' => 5,
						'offset' => 5,
						'_element' => 'meta'
					]
				],
				'continueOffset' => 10
			]
		];

		// #5 printouts without values + XML
		$provider[] = [
			[
				'result' => [
					'results' => [
						'Foo' => [
							'printouts' => [ 'lula' ],
							'fulltext' => 'Foo' ]
						],
					'printrequests' => [ 'Bar' ],
					'meta' => [
						'count' => 5,
						'offset' => 5
					]
				],
				'rawMode' => true,
				'furtherResults' => true
			],
			[
				'result' => [
					'results' => [
						[
							'printouts' => [ '_element' => 'property' ],
							'fulltext' => 'Foo'
							],
						'_element' => 'subject'
						],
					'printrequests' => [ 'Bar', '_element' => 'printrequest' ],
					'meta' => [
						'count' => 5,
						'offset' => 5,
						'_element' => 'meta'
					]
				],
				'continueOffset' => 10
			]
		];

		// #6 empty results + XML
		$provider[] = [
			[
				'result' => [
					'results' => [],
					'printrequests' => [ 'Bar' ],
					'meta' => [
						'count' => 0,
						'offset' => 0
					]
				],
				'rawMode' => true,
				'furtherResults' => false
			],
			[
				'result' => [
					'results' => [],
					'printrequests' => [ 'Bar', '_element' => 'printrequest' ],
					'meta' => [
						'count' => 0,
						'offset' => 0,
						'_element' => 'meta'
					]
				],
				'continueOffset' => 0
			]
		];

		return $provider;
	}

	public function errorDataProvider() {
		$errors = [ 'Foo', 'Bar' ];

		$provider = [];

		// #0
		$provider[] = [
			[
				'rawMode' => false,
				'errors' => $errors
			],
			[
				'query' => $errors
			]
		];

		// #1
		$provider[] = [
			[
				'rawMode' => true,
				'errors' => $errors
			],
			[
				'query' => array_merge( $errors, [ '_element' => 'info' ] )
			]
		];

		return $provider;
	}
}
