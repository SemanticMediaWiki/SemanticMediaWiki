<?php

namespace SMW\Tests\Unit\Constraint\Constraints;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\Constraint\Constraints\MustExistsConstraint;
use SMW\DataItemFactory;
use SMW\DataItems\DataItem;
use SMW\DataItems\WikiPage;
use SMW\DataValues\DataValue;

/**
 * @covers \SMW\Constraint\Constraints\MustExistsConstraint
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class MustExistsConstraintTest extends TestCase {

	private $dataItemFactory;

	protected function setUp(): void {
		$this->dataItemFactory = new DataItemFactory();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			MustExistsConstraint::class,
			new MustExistsConstraint()
		);
	}

	public function testGetType() {
		$instance = new MustExistsConstraint();

		$this->assertEquals(
			MustExistsConstraint::TYPE_INSTANT,
			$instance->getType()
		);
	}

	public function testHasViolation() {
		$instance = new MustExistsConstraint();

		$this->assertFalse(
			$instance->hasViolation()
		);
	}

	public function testCheckConstraint_must_exists() {
		$constraint = [
			'must_exists' => true
		];

		$expectedErrMsg = 'smw-constraint-violation-must-exists';

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->atLeastOnce() )
			->method( 'exists' )
			->willReturn( false );

		$dataItem = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$dataItem->expects( $this->atLeastOnce() )
			->method( 'getDIType' )
			->willReturn( DataItem::TYPE_WIKIPAGE );

		$dataItem->expects( $this->atLeastOnce() )
			->method( 'getTitle' )
			->willReturn( $title );

		$dataValue = $this->getMockBuilder( DataValue::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getProperty', 'getDataItem', 'addError' ] )
			->getMockForAbstractClass();

		$dataValue->expects( $this->atLeastOnce() )
			->method( 'addError' )
			->with( $this->callback( function ( $error ) use ( $expectedErrMsg ) {
				return $this->checkConstraintError( $error, $expectedErrMsg );
			} ) );

		$dataValue->expects( $this->atLeastOnce() )
			->method( 'getProperty' )
			->willReturn( $this->dataItemFactory->newDIProperty( 'Bar' ) );

		$dataValue->expects( $this->atLeastOnce() )
			->method( 'getDataItem' )
			->willReturn( $dataItem );

		$instance = new MustExistsConstraint();

		$instance->checkConstraint( $constraint, $dataValue );

		$this->assertTrue(
			$instance->hasViolation()
		);
	}

	public function testCheckConstraint_must_exists_ThrowsException() {
		$constraint = [
			'must_exists' => true
		];

		$instance = new MustExistsConstraint();

		$this->expectException( RuntimeException::class );
		$instance->checkConstraint( $constraint, 'Foo' );
	}

	public function checkConstraintError( $error, $expectedErrMsg ) {
		if ( strpos( $error->__toString(), $expectedErrMsg ) !== false ) {
			return true;
		}

		return false;
	}

}
