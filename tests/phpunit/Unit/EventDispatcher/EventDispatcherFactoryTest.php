<?php

namespace SMW\Tests\Unit\EventDispatcher;

use PHPUnit\Framework\TestCase;
use SMW\EventDispatcher\DispatchContext;
use SMW\EventDispatcher\Dispatcher\GenericEventDispatcher;
use SMW\EventDispatcher\EventDispatcherFactory;
use SMW\EventDispatcher\Listener\GenericCallbackEventListener;
use SMW\EventDispatcher\Listener\GenericEventListenerCollection;
use SMW\EventDispatcher\Listener\NullEventListener;

/**
 * @covers \SMW\EventDispatcher\EventDispatcherFactory
 *
 * @group onoi-event-dispatcher
 *
 * @license GPL-2.0-or-later
 * @since 1.0
 *
 * @author mwjames
 */
class EventDispatcherFactoryTest extends TestCase {

	public function testCanConstruct() {
		$instance = new EventDispatcherFactory();

		$this->assertInstanceOf(
			EventDispatcherFactory::class,
			$instance
		);

		$this->assertInstanceOf(
			EventDispatcherFactory::class,
			EventDispatcherFactory::getInstance()
		);

		EventDispatcherFactory::clear();
	}

	public function testCanConstructDispatchContext() {
		$instance = new EventDispatcherFactory();

		$this->assertInstanceOf(
			DispatchContext::class,
			$instance->newDispatchContext()
		);
	}

	public function testCanConstructGenericEventDispatcher() {
		$instance = new EventDispatcherFactory();

		$this->assertInstanceOf(
			GenericEventDispatcher::class,
			$instance->newGenericEventDispatcher()
		);
	}

	public function testCanConstructNullEventListener() {
		$instance = new EventDispatcherFactory();

		$this->assertInstanceOf(
			NullEventListener::class,
			$instance->newNullEventListener()
		);
	}

	public function testCanConstructGenericCallbackEventListener() {
		$instance = new EventDispatcherFactory();

		$this->assertInstanceOf(
			GenericCallbackEventListener::class,
			$instance->newGenericCallbackEventListener()
		);
	}

	public function testCanConstructGenericEventListenerCollection() {
		$instance = new EventDispatcherFactory();

		$this->assertInstanceOf(
			GenericEventListenerCollection::class,
			$instance->newGenericEventListenerCollection()
		);
	}

}
