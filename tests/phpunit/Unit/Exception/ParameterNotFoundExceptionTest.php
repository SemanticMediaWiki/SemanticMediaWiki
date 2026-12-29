<?php

namespace SMW\Tests\Unit\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SMW\Exception\ParameterNotFoundException;

/**
 * @covers \SMW\Exception\ParameterNotFoundException
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ParameterNotFoundExceptionTest extends TestCase {

	public function testCanConstruct() {
		$instance = new ParameterNotFoundException( 'foo' );

		$this->assertInstanceof(
			ParameterNotFoundException::class,
			$instance
		);

		$this->assertInstanceof(
			InvalidArgumentException::class,
			$instance
		);
	}

	public function testGetName() {
		$instance = new ParameterNotFoundException( 'bar' );

		$this->assertEquals(
			'bar',
			$instance->getName()
		);
	}

}
