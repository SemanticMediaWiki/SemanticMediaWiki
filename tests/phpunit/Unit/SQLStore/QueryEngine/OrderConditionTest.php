<?php

namespace SMW\Tests\Unit\SQLStore\QueryEngine;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\SQLStore\QueryEngine\ConditionBuilder;
use SMW\SQLStore\QueryEngine\OrderCondition;
use SMW\SQLStore\QueryEngine\QuerySegment;

/**
 * @covers \SMW\SQLStore\QueryEngine\OrderCondition
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class OrderConditionTest extends TestCase {

	private $conditionBuilder;
	private $originalMaxDepth;

	protected function setUp(): void {
		$this->originalMaxDepth = $GLOBALS['smwgQMaxDepth'] ?? null;
		$GLOBALS['smwgQMaxDepth'] = 4;

		$this->conditionBuilder = $this->getMockBuilder( ConditionBuilder::class )
			->disableOriginalConstructor()
			->getMock();
	}

	protected function tearDown(): void {
		if ( $this->originalMaxDepth === null ) {
			unset( $GLOBALS['smwgQMaxDepth'] );
		} else {
			$GLOBALS['smwgQMaxDepth'] = $this->originalMaxDepth;
		}

		parent::tearDown();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			OrderCondition::class,
			new OrderCondition( $this->conditionBuilder )
		);
	}

	public function testApplyWithoutSortKey() {
		$this->conditionBuilder->expects( $this->once() )
			->method( 'getQuerySegmentList' );

		$instance = new OrderCondition();
		$instance->addConditions( $this->conditionBuilder, 42 );
	}

	public function testApplyWithInvalidSortKeyThrowsException() {
		$querySegment = new QuerySegment();

		$this->conditionBuilder->expects( $this->never() )
			->method( 'getQuerySegmentList' );

		$this->conditionBuilder->expects( $this->atLeastOnce() )
			->method( 'findQuerySegment' )
			->willReturn( $querySegment );

		$instance = new OrderCondition();

		$instance->setSortKeys( [
				42 => 'ASC'
			]
		);

		$this->expectException( RuntimeException::class );
		$instance->addConditions( $this->conditionBuilder, 42 );

		$querySegment->reset();
	}

	/**
	 * @dataProvider sortKeyProvider
	 */
	public function testApplyWithSortKey( $sortKeys ) {
		$querySegment = new QuerySegment();

		$this->conditionBuilder->expects( $this->once() )
			->method( 'getQuerySegmentList' );

		$this->conditionBuilder->expects( $this->atLeastOnce() )
			->method( 'findQuerySegment' )
			->willReturn( $querySegment );

		$instance = new OrderCondition();

		$instance->setSortKeys( $sortKeys );

		$instance->addConditions( $this->conditionBuilder, 42 );
		$querySegment->reset();
	}

	public function testChainedSortKeyDeeperThanMaxDepthIsRejected() {
		$querySegment = new QuerySegment();

		$this->conditionBuilder->method( 'findQuerySegment' )
			->willReturn( $querySegment );

		$this->conditionBuilder->expects( $this->once() )
			->method( 'addError' )
			->with( $this->callback( static function ( $error ) {
				return in_array( 'smw-query-sortkey-depth-exceeded', (array)$error, true );
			} ) );

		// A rejected chain adds no self-join.
		$this->conditionBuilder->expects( $this->never() )
			->method( 'buildFromDescription' );

		$instance = new OrderCondition();
		$instance->setSortKeys( [ 'A.B.C.D.E' => 'ASC' ] );
		$instance->addConditions( $this->conditionBuilder, 42 );

		$querySegment->reset();
	}

	public function testChainedSortKeyAtMaxDepthExtendsTheQuery() {
		$querySegment = new QuerySegment();

		$this->conditionBuilder->method( 'findQuerySegment' )
			->willReturn( $querySegment );

		$this->conditionBuilder->expects( $this->never() )
			->method( 'addError' );

		$this->conditionBuilder->expects( $this->atLeastOnce() )
			->method( 'buildFromDescription' );

		$instance = new OrderCondition();
		$instance->setSortKeys( [ 'A.B.C.D' => 'ASC' ] );
		$instance->addConditions( $this->conditionBuilder, 42 );

		$querySegment->reset();
	}

	public function sortKeyProvider() {
		$provider[] = [
			[
				'' => 'ASC'
			]
		];

		$provider[] = [
			[
				'#' => 'DESC'
			]
		];

		$provider[] = [
			[
				'Foo' => 'ASC'
			]
		];

		$provider[] = [
			[
				'Foo.bar' => 'ASC'
			]
		];

		return $provider;
	}

}
