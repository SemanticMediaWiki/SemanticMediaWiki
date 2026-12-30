<?php

namespace SMW\Listener\EventListener;

use Closure;
use LogicException;
use SMW\EventDispatcher\DispatchContext;
use SMW\EventDispatcher\EventDispatcher;
use SMW\EventDispatcher\EventDispatcherFactory;
use SMW\EventDispatcher\Subscriber;

/**
 * @license GPL-2.0-or-later
 * @since 2.2
 *
 * @author mwjames
 */
class EventHandler {

	private static ?EventHandler $instance = null;

	/**
	 * @since 2.2
	 */
	public function __construct( private readonly EventDispatcher $eventDispatcher ) {
	}

	/**
	 * @since 2.2
	 */
	public static function getInstance(): EventHandler {
		if ( self::$instance === null ) {
			self::$instance = new self( self::newEventDispatcher() );
		}

		return self::$instance;
	}

	/**
	 * @since 2.2
	 */
	public static function clear(): void {
		self::$instance = null;
	}

	/**
	 * @since 2.2
	 */
	public function getEventDispatcher(): EventDispatcher {
		return $this->eventDispatcher;
	}

	/**
	 * @since 2.2
	 */
	public function newDispatchContext(): DispatchContext {
		return EventDispatcherFactory::getInstance()->newDispatchContext();
	}

	/**
	 * @since 2.3
	 */
	public function addCallbackListener( string $event, Closure $callback ): void {
		$eventDispatcher = $this->getEventDispatcher();

		if ( !$eventDispatcher instanceof Subscriber ) {
			throw new LogicException( 'Expected an event dispatcher that accepts listeners' );
		}

		$listener = EventDispatcherFactory::getInstance()->newGenericCallbackEventListener();
		$listener->registerCallback( $callback );

		$eventDispatcher->addListener(
			$event,
			$listener
		);
	}

	private static function newEventDispatcher() {
		$eventListenerRegistry = new EventListenerRegistry(
			EventDispatcherFactory::getInstance()->newGenericEventListenerCollection()
		);

		$eventDispatcher = EventDispatcherFactory::getInstance()->newGenericEventDispatcher();
		$eventDispatcher->addListenerCollection( $eventListenerRegistry );

		return $eventDispatcher;
	}

}
