<?php

namespace SMW\Tests\Unit\Constraint\Constraints;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\Constraint\Constraints\MandatoryPropertiesConstraint;
use SMW\DataItemFactory;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataValues\DataValue;

/**
 * @covers \SMW\Constraint\Constraints\MandatoryPropertiesConstraint
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class MandatoryPropertiesConstraintTest extends TestCase {

	private $dataItemFactory;

	protected function setUp(): void {
		$this->dataItemFactory = new DataItemFactory();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			MandatoryPropertiesConstraint::class,
			new MandatoryPropertiesConstraint()
		);
	}

	public function testGetType() {
		$instance = new MandatoryPropertiesConstraint();

		$this->assertEquals(
			MandatoryPropertiesConstraint::TYPE_INSTANT,
			$instance->getType()
		);
	}

	public function testHasViolation() {
		$instance = new MandatoryPropertiesConstraint();

		$this->assertFalse(
			$instance->hasViolation()
		);
	}

	public function testCheckConstraint_mandatory_properties() {
		$constraint = [
			'mandatory_properties' => [ 'Foo' ]
		];

		$expectedErrMsg = 'smw-constraint-violation-class-mandatory-properties-constraint';

		$semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		$semanticData->expects( $this->atLeastOnce() )
			->method( 'getProperties' )
			->willReturn( [ $this->dataItemFactory->newDIProperty( 'Foobar' ) ] );

		$dataValue = $this->getMockBuilder( DataValue::class )
			->disableOriginalConstructor()
			->setMethods( [ 'addError', 'getCallable' ] )
			->getMockForAbstractClass();

		$dataValue->expects( $this->once() )
			->method( 'getCallable' )
			->willReturn( static function () use( $semanticData ) { return $semanticData;
			} );

		$dataValue->expects( $this->atLeastOnce() )
			->method( 'addError' )
			->with( $this->callback( function ( $error ) use ( $expectedErrMsg ) {
				return $this->checkConstraintError( $error, $expectedErrMsg );
			} ) );

		$instance = new MandatoryPropertiesConstraint();

		$instance->checkConstraint( $constraint, $dataValue );

		$this->assertTrue(
			$instance->hasViolation()
		);
	}

	public function testCheckConstraint_mandatory_properties_ThrowsException() {
		$constraint = [
			'mandatory_properties' => true
		];

		$instance = new MandatoryPropertiesConstraint();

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
