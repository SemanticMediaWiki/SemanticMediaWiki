<?php

namespace SMW\Tests\Unit\MediaWiki\Hooks;

use MediaWiki\Specials\SpecialSearch;
use PHPUnit\Framework\TestCase;
use SearchEngine;
use SearchEngineConfig;
use SMW\MediaWiki\Hooks\SpecialSearchProfileForm;
use SMW\MediaWiki\Search\ProfileForm\ProfileForm;
use SMW\Store;

/**
 * @covers \SMW\MediaWiki\Hooks\SpecialSearchProfileForm
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class SpecialSearchProfileFormTest extends TestCase {

	public function testNoFormIsAddedForAnotherSearchEngine(): void {
		$search = $this->createMock( SpecialSearch::class );
		$search->method( 'getSearchEngine' )->willReturn( $this->createMock( SearchEngine::class ) );

		$hook = new SpecialSearchProfileForm(
			$this->createMock( Store::class ),
			$this->createMock( SearchEngineConfig::class )
		);

		$form = '';
		$result = $hook->onSpecialSearchProfileForm( $search, $form, ProfileForm::PROFILE_NAME, 'Foo', [] );

		$this->assertTrue( $result );
		$this->assertSame( '', $form );
	}

}
