<?php

namespace SMW\Tests\Unit\Exporter\Controller;

use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\Exporter\Controller\Queue;

/**
 * @covers \SMW\Exporter\Controller\Queue
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class QueueTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			Queue::class,
			new Queue()
		);
	}

	public function testGetMembers() {
		$dataItem = WikiPage::newFromText( 'Foo' );
		$instance = new Queue();

		$instance->add( $dataItem, 1 );

		$this->assertEquals(
			[ sha1( json_encode( [ 'Foo', 0, '', '' ] ), true ) => $dataItem ],
			$instance->getMembers()
		);
	}

	public function testReset() {
		$dataItem = WikiPage::newFromText( 'Foo' );
		$instance = new Queue();

		$this->assertFalse(
			$instance->reset()
		);

		$instance->add( $dataItem, 1 );

		$this->assertEquals(
			$dataItem,
			$instance->reset()
		);
	}

	public function testDone() {
		$dataItem = WikiPage::newFromText( 'Foo' );
		$instance = new Queue();

		$this->assertFalse(
			$instance->isDone( $dataItem, 1 )
		);

		$instance->done( $dataItem, 1 );

		$this->assertTrue(
			$instance->isDone( $dataItem, 1 )
		);
	}

	public function testAddAndCount() {
		$dataItem = WikiPage::newFromText( 'Foo' );

		$instance = new Queue();
		$instance->add( $dataItem, 2 );

		$this->assertSame(
			1,
			$instance->count()
		);

		$instance->done( $dataItem, 1 );

		$this->assertSame(
			0,
			$instance->count()
		);

		$this->assertSame(
			0,
			$instance->count()
		);
	}

	/**
	 * @dataProvider provideRecursionDepths
	 */
	public function testPageIsDoneAtSufficientRecursionDepth( int $doneDepth, int $requiredDepth, bool $isDone ): void {
		$instance = new Queue();
		$instance->done( new WikiPage( 'Foo', NS_MAIN ), $doneDepth );

		$this->assertSame(
			$isDone,
			$instance->isDone( new WikiPage( 'Foo', NS_MAIN ), $requiredDepth )
		);
	}

	public static function provideRecursionDepths(): iterable {
		yield 'declaration is enough for declaration' => [ 0, 0, true ];
		yield 'declaration is not enough for full export' => [ 0, 1, false ];
		yield 'full export is enough for declaration' => [ 1, 0, true ];
		yield 'full export is not enough for recursive export' => [ 1, -1, false ];
		yield 'recursive export is enough for full export' => [ -1, 1, true ];
		yield 'recursive export is enough for recursive export' => [ -1, -1, true ];
	}

	public function testPageStaysDoneAfterManyOtherPages(): void {
		$instance = new Queue();
		$instance->done( new WikiPage( 'First', NS_MAIN ), -1 );

		for ( $i = 0; $i < 10000; $i++ ) {
			$instance->done( new WikiPage( "Page_$i", NS_MAIN ), -1 );
		}

		$this->assertTrue(
			$instance->isDone( new WikiPage( 'First', NS_MAIN ), -1 )
		);
	}

	public function testPageThatIsDoneIsNotQueuedAgain(): void {
		$instance = new Queue();
		$instance->done( new WikiPage( 'Foo', NS_MAIN ), -1 );
		$instance->add( new WikiPage( 'Foo', NS_MAIN ), -1 );

		$this->assertSame( 0, $instance->count() );
	}

	/**
	 * @dataProvider provideGreaterRecursionDepths
	 */
	public function testQueuedPageKeepsTheGreaterRecursionDepth( int $greaterDepth ): void {
		$instance = new Queue();
		$instance->add( new WikiPage( 'Foo', NS_MAIN ), $greaterDepth );
		$instance->add( new WikiPage( 'Foo', NS_MAIN ), 0 );

		$this->assertSame( $greaterDepth, $instance->reset()->recdepth );
	}

	public static function provideGreaterRecursionDepths(): iterable {
		yield 'full export' => [ 1 ];
		yield 'recursive export' => [ -1 ];
	}

	public function testRecursionDepthOfQueuedPageCanBeRaised(): void {
		$instance = new Queue();
		$instance->add( new WikiPage( 'Foo', NS_MAIN ), 0 );
		$instance->add( new WikiPage( 'Foo', NS_MAIN ), -1 );

		$this->assertSame( -1, $instance->reset()->recdepth );
	}

}
