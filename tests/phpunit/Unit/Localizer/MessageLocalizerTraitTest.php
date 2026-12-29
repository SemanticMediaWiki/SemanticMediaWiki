<?php

namespace SMW\Tests\Unit\Localizer;

use PHPUnit\Framework\TestCase;
use SMW\Localizer\MessageLocalizer;
use SMW\Localizer\MessageLocalizerTrait;

/**
 * @covers \SMW\Localizer\MessageLocalizerTrait
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class MessageLocalizerTraitTest extends TestCase {

	public function testMsg() {
		$messageLocalizer = $this->getMockBuilder( MessageLocalizer::class )
			->disableOriginalConstructor()
			->getMock();

		$messageLocalizer->expects( $this->once() )
			->method( 'msg' )
			->with(
				'foo',
				'bar',
				42 );

		$instance = $this->newMessageLocalizerClass();

		$instance->setMessageLocalizer(
			$messageLocalizer
		);

		$instance->msg( 'foo', 'bar', 42 );
	}

	private function newMessageLocalizerClass() {
		return new class() {

			use MessageLocalizerTrait;

		};
	}

}
