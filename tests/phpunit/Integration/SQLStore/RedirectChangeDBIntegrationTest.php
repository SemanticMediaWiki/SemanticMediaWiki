<?php

namespace SMW\Tests\Integration\SQLStore;

use JobQueue;
use MediaWiki\MediaWikiServices;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Services\ServicesFactory;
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
		$this->updateJobQueue()->delete();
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

	/**
	 * @dataProvider newTargetOfADoubleRedirectProvider
	 */
	public function testDoubleRedirectKeepsItsTargetWhenThatTargetIsRedirectedElsewhere( string $page, string $newTarget ): void {
		$this->editPage( "$page/Known", 'Text' );
		$this->editPage( $page, "#REDIRECT [[$page/Old]]" );
		$this->editPage( "$page/Double", "#REDIRECT [[$page]]" );
		$this->editPage( "$page/User", "[[Changed redirect value::$page/Double]]" );
		$this->runUpdateJobs();

		$this->editPage( $page, "#REDIRECT [[$newTarget]]" );
		$this->runUpdateJobs();
		$this->editPage( $page, 'Text again' );
		$this->runUpdateJobs();

		$this->assertSame( $page, $this->storedValueOf( "$page/User" ) );
	}

	public static function newTargetOfADoubleRedirectProvider(): iterable {
		yield 'page without stored data' => [ 'Redirect4', 'Redirect4/New' ];
		yield 'page with stored data' => [ 'Redirect6', 'Redirect6/Known' ];
	}

	public function testSavingARedirectWithTheSameTargetQueuesNoUpdateOfThePagesThatPointToIt(): void {
		$this->editPage( 'Redirect7/Known', 'Text' );
		$this->editPage( 'Redirect7', '#REDIRECT [[Redirect7/Known]]' );
		$this->editPage( 'Redirect7/User', '[[Changed redirect value::Redirect7]]' );
		$this->runUpdateJobs();

		$this->editPage( 'Redirect7', '#REDIRECT [[Redirect7/Known]] Edited' );

		$this->assertSame( 0, $this->updateJobQueue()->getSize() );
	}

	public function testSavingARedirectStoredWithoutEqualitySupportResolvesItOnceTheSupportIsOn(): void {
		$this->testEnvironment->addConfiguration( 'smwgQEqualitySupport', SMW_EQ_NONE );
		$this->editPage( 'Redirect9/Known', 'Text' );
		$this->editPage( 'Redirect9', 'Text' );
		$this->editPage( 'Redirect9/User', '[[Changed redirect value::Redirect9]]' );
		$this->editPage( 'Redirect9', '#REDIRECT [[Redirect9/Known]]' );
		$this->runUpdateJobs();

		ServicesFactory::getInstance()->getSettings()->set( 'smwgQEqualitySupport', SMW_EQ_SOME );
		$this->editPage( 'Redirect9', '#REDIRECT [[Redirect9/Known]] Edited' );
		$this->runUpdateJobs();

		$this->assertSame( 'Redirect9/Known', $this->storedValueOf( 'Redirect9/User' ) );
	}

	public function testPageKeepsItsValueWhenThePageItPointsToBecomesARedirectWithoutEqualitySupport(): void {
		$this->testEnvironment->addConfiguration( 'smwgQEqualitySupport', SMW_EQ_NONE );
		$this->editPage( 'Redirect13', 'Text' );
		$this->editPage( 'Redirect13/User', '[[Changed redirect value::Redirect13]]' );

		$this->editPage( 'Redirect13', '#REDIRECT [[Redirect13/New]]' );
		$this->runUpdateJobs();

		$this->assertSame( 'Redirect13', $this->storedValueOf( 'Redirect13/User' ) );
	}

	/**
	 * A web edit that changes the redirect of a property or category stores the previous target first
	 *
	 * @dataProvider propertyAndCategoryRedirectProvider
	 */
	public function testStoringTheSameTargetOfAPropertyOrCategoryRedirectQueuesAnUpdateOfItsPages(
		string $redirect, string $target, string $user, string $userText
	): void {
		$this->editPage( $target, 'Text' );
		$this->editPage( $redirect, "#REDIRECT [[:$target]]" );
		$this->editPage( $user, $userText );
		$this->runUpdateJobs();

		$this->editPage( $redirect, "#REDIRECT [[:$target]] Edited" );

		$job = $this->updateJobQueue()->pop();
		$this->assertSame( $user, $job ? $job->getTitle()->getPrefixedDBkey() : null );
	}

	public static function propertyAndCategoryRedirectProvider(): iterable {
		yield 'property' => [ 'Property:Redirect8', 'Property:Redirect8 new', 'Redirect8/User', '[[Redirect8::Value]]' ];
		yield 'category' => [ 'Category:Redirect14', 'Category:Redirect14 new', 'Redirect14/User', '[[Category:Redirect14]]' ];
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

	private function updateJobQueue(): JobQueue {
		return MediaWikiServices::getInstance()->getJobQueueGroup()->get( 'smw.update' );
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
