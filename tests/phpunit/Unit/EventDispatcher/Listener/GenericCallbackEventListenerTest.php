<?php

namespace SMW\Tests\Unit\EventDispatcher\Listener;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\EventDispatcher\EventListener;
use SMW\EventDispatcher\Listener\GenericCallbackEventListener;
use stdClass;

/**
 * @covers \SMW\EventDispatcher\Listener\GenericCallbackEventListener
 *
 * @group onoi-event-dispatcher
 *
 * @license GPL-2.0-or-later
 * @since 1.0
 *
 * @author mwjames
 */
class GenericCallbackEventListenerTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			EventListener::class,
			new GenericCallbackEventListener()
		);

		$this->assertInstanceOf(
			GenericCallbackEventListener::class,
			new GenericCallbackEventListener()
		);
	}

	public function testTryRegisterNonCallbackThrowsException() {
		$instance = new GenericCallbackEventListener();

		$this->expectException( RuntimeException::class );
		$instance->registerCallback( 'foo' );
	}

	public function testRegisterClosure() {
		$instance = new GenericCallbackEventListener();

		$testClass = $this->getMockBuilder( stdClass::class )
			->disableOriginalConstructor()
			->setMethods( [ 'runTest' ] )
			->getMock();

		$testClass->expects( $this->once() )
			->method( 'runTest' );

		$callback = static function () use( $testClass ) {
			$testClass->runTest();
		};

		$instance->registerCallback( $callback );
		$instance->execute();
	}

	public function testRegisterClosureViaConstrutor() {
		$testClass = $this->getMockBuilder( stdClass::class )
			->disableOriginalConstructor()
			->setMethods( [ 'runTest' ] )
			->getMock();

		$testClass->expects( $this->once() )
			->method( 'runTest' );

		$callback = static function () use( $testClass ) {
			$testClass->runTest();
		};

		$instance = new GenericCallbackEventListener( $callback );
		$instance->execute();
	}

	public function testRegisterExecutableCallbackViaConstrutor() {
		$mockTester = $this->getMockBuilder( stdClass::class )
			->disableOriginalConstructor()
			->setMethods( [ 'runTest' ] )
			->getMock();

		$mockTester->expects( $this->once() )
			->method( 'runTest' );

		$instance = new GenericCallbackEventListener( [
			new FooMockTester( $mockTester ), 'invokedCallback' ]
		);

		$instance->execute();
	}

	public function testPropagationState() {
		$instance = new GenericCallbackEventListener();

		$this->assertFalse(
			$instance->isPropagationStopped()
		);

		$instance->setPropagationStopState( true );

		$this->assertTrue(
			$instance->isPropagationStopped()
		);
	}

}

class FooMockTester {

	private $mockTester;

	public function __construct( $mockTester ) {
		$this->mockTester = $mockTester;
	}

	public function invokedCallback() {
		$this->mockTester->runTest();
	}

}
