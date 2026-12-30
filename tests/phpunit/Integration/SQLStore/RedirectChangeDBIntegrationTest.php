<?php

namespace SMW\Tests\Integration\SQLStore;

use MediaWiki\MediaWikiServices;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * @covers \SMW\SQLStore\RedirectUpdater
 * @covers \SMW\SQLStore\RedirectStore
 * @covers \SMW\SPARQLStore\SPARQLStore
 * @group semantic-mediawiki-integration
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class RedirectChangeDBIntegrationTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->testEnvironment->addConfiguration( 'smwgEnableUpdateJobs', true );
		$this->getStore()->setOption( 'smwgEnableUpdateJobs', true );
		MediaWikiServices::getInstance()->getJobQueueGroup()->get( 'smw.update' )->delete();
	}

	/**
	 * @dataProvider redirectChangeProvider
	 */
	public function testValueOfAPageThatPointsToARedirectFollowsTheChangedRedirect(
		string $page,
		string $newText,
		string $expected
	): void {
		$this->editPage( $page, 'Text' );
		$this->editPage( "$page/User", "[[Changed redirect value::$page]]" );
		$this->editPage( "$page/Known", 'Text' );
		$this->editPage( $page, "#REDIRECT [[$page/Old]]" );
		$this->runUpdateJobs();

		$this->editPage( $page, $newText );
		$this->runUpdateJobs();

		$this->assertSame( $expected, $this->storedValueOf( "$page/User" ) );
	}

	public static function redirectChangeProvider(): iterable {
		yield 'to a page without stored data' => [ 'Redirect1', '#REDIRECT [[Redirect1/New]]', 'Redirect1/New' ];
		yield 'to a page with stored data' => [ 'Redirect2', '#REDIRECT [[Redirect2/Known]]', 'Redirect2/Known' ];
		yield 'no redirect any more' => [ 'Redirect3', 'Text again', 'Redirect3' ];
	}

	public function testDoubleRedirectKeepsItsTargetWhenThatTargetIsRedirectedToAPageWithoutStoredData(): void {
		$this->editPage( 'Redirect4', '#REDIRECT [[Redirect4/Old]]' );
		$this->editPage( 'Redirect4/Double', '#REDIRECT [[Redirect4]]' );
		$this->editPage( 'Redirect4/User', '[[Changed redirect value::Redirect4/Double]]' );
		$this->runUpdateJobs();

		$this->editPage( 'Redirect4', '#REDIRECT [[Redirect4/New]]' );
		$this->runUpdateJobs();
		$this->editPage( 'Redirect4', 'Text again' );
		$this->runUpdateJobs();

		$this->assertSame( 'Redirect4', $this->storedValueOf( 'Redirect4/User' ) );
	}

	public function testPageThatPointsToARedirectLoopFollowsTheRedirectThatEndsTheLoop(): void {
		$this->editPage( 'Redirect5', 'Text' );
		$this->editPage( 'Redirect5/Back', 'Text' );
		$this->editPage( 'Redirect5/User', '[[Changed redirect value::Redirect5]]' );
		$this->editPage( 'Redirect5', '#REDIRECT [[Redirect5/Back]]' );
		$this->editPage( 'Redirect5/Back', '#REDIRECT [[Redirect5]]' );
		$this->runUpdateJobs();

		$this->editPage( 'Redirect5', '#REDIRECT [[Redirect5/New]]' );
		$this->runUpdateJobs();

		$this->assertSame( 'Redirect5/New', $this->storedValueOf( 'Redirect5/User' ) );
	}

	private function runUpdateJobs(): void {
		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.update', 'maxJobs' => 20 ] );
	}

	private function storedValueOf( string $page ): ?string {
		$this->getStore()->clear();
		$values = $this->getStore()->getPropertyValues(
			new WikiPage( $page, NS_MAIN ),
			new Property( 'Changed_redirect_value' )
		);

		return $values === [] ? null : $values[0]->getDBkey();
	}

}
