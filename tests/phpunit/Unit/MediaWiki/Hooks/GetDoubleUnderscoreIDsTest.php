<?php

namespace SMW\Tests\Unit\MediaWiki\Hooks;

use MediaWiki\HookContainer\HookContainer;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Hooks\GetDoubleUnderscoreIDs;

/**
 * @covers \SMW\MediaWiki\Hooks\GetDoubleUnderscoreIDs
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class GetDoubleUnderscoreIDsTest extends TestCase {

	public function testAddsSmwsBehaviourSwitchesAndThoseExtensionsAddThroughSmw() {
		$hookContainer = $this->createStub( HookContainer::class );
		$hookContainer->method( 'run' )->willReturnCallback( static function ( string $hook, array $args ) {
			$args[0][] = 'EXTENSION_SWITCH';
			return true;
		} );
		$doubleUnderscoreIDs = [ 'notoc' ];

		( new GetDoubleUnderscoreIDs( $hookContainer ) )->onGetDoubleUnderscoreIDs( $doubleUnderscoreIDs );

		$this->assertEqualsCanonicalizing( [ 'notoc', 'SMW_NOFACTBOX', 'SMW_SHOWFACTBOX', 'EXTENSION_SWITCH' ], $doubleUnderscoreIDs );
	}

}
