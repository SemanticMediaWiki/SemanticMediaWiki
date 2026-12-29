<?php

namespace SMW\Tests\Unit\Iterators;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\Iterators\ResultIterator;
use Wikimedia\Rdbms\ResultWrapper;

/**
 * @covers \SMW\Iterators\ResultIterator
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class ResultIteratorTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ResultIterator::class,
			new ResultIterator( [] )
		);
	}

	public function testInvalidConstructorArgumentThrowsException() {
		$this->expectException( RuntimeException::class );
		$instance = new ResultIterator( 2 );
	}

	public function testdoIterateOnArray() {
		$result = [
			1, 42
		];

		$instance = new ResultIterator( $result );

		$this->assertCount(
			2,
			$instance
		);

		foreach ( $instance as $key => $value ) {
			$this->assertEquals(
				$result[$key],
				$value
			);
		}

		$this->assertEquals(
			2,
			$instance->key()
		);
	}

	public function testdoSeekOnArray() {
		$result = [
			1, 42, 1001
		];

		$instance = new ResultIterator( $result );
		$instance->seek( 1 );

		$this->assertEquals(
			42,
			$instance->current()
		);
	}

	public function testdoIterateOnResultWrapper() {
		$resultWrapper = $this->getMockBuilder( ResultWrapper::class )
			->disableOriginalConstructor()
			->getMock();

		$resultWrapper->expects( $this->exactly( 3 ) )
			->method( 'numRows' )
			->willReturn( 1 );

		$resultWrapper->expects( $this->atLeastOnce() )
			->method( 'current' )
			->willReturn( 42 );

		$instance = new ResultIterator( $resultWrapper );

		$this->assertCount(
			1,
			$instance
		);

		foreach ( $instance as $key => $value ) {
			$this->assertEquals(
				42,
				$value
			);
		}
	}

}
