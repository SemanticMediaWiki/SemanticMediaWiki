<?php

namespace SMW\Tests\Unit\Listener\ChangeListener;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SMW\Listener\ChangeListener\CallableChangeListenerTrait;
use SMW\Listener\ChangeListener\ChangeRecord;

/**
 * @covers \SMW\Listener\ChangeListener\CallableChangeListenerTrait
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class CallableChangeListenerTraitTest extends TestCase {

	private $changeKey;
	private $changeRecord;

	public function testCanTrigger() {
		$instance = $this->newCallableChangeListenerClass(
			[ 'foo' => [ [ $this, 'runChange' ] ] ]
		);

		$this->assertTrue(
			$instance->canTrigger( 'foo' )
		);
	}

	public function testTrigger() {
		$logger = $this->getMockBuilder( LoggerInterface::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = $this->newCallableChangeListenerClass(
			[ 'foo' => [ [ $this, 'runChange' ] ] ]
		);

		$instance->setLogger(
			$logger
		);

		$instance->trigger( 'foo' );

		$this->assertEquals(
			'foo',
			$this->changeKey
		);

		$this->assertInstanceof(
			ChangeRecord::class,
			$this->changeRecord
		);
	}

	public function runChange( $key, $record ) {
		$this->changeKey = $key;
		$this->changeRecord = $record;
	}

	private function newCallableChangeListenerClass( array $changeListeners = [] ) {
		return new class( $changeListeners ) {

			use CallableChangeListenerTrait;

			public function __construct( array $changeListeners ) {
				$this->changeListeners = $changeListeners;
			}

			public function registerChangeListener( $key, $changeListener ) {
				$this->changeListeners[$key][] = $changeListener;
			}

		};
	}

}
