<?php

namespace SMW\Tests\Integration\MediaWiki\Jobs;

use SMW\DataItems\Number;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\Jobs\ChangePropagationDispatchJob;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as it edits pages and the jobs look up the pages that use a property or are in a category.
 *
 * @covers \SMW\MediaWiki\Jobs\ChangePropagationDispatchJob
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class ChangePropagationDispatchJobTest extends SMWIntegrationTestCase {

	public function testTypeChangeStoresTheValuesOfPagesThatUseThePropertyUnderTheNewType(): void {
		$this->changeTypeFromPageToNumber( 'Has retyped value', 'Page with retyped value' );

		$this->runChangePropagationJobs();

		$this->assertEquals(
			[ new Number( 42 ) ],
			$this->getStore()->getPropertyValues(
				WikiPage::newFromText( 'Page with retyped value' ),
				new Property( 'Has_retyped_value' )
			)
		);
	}

	public function testTypeChangeIsNoLongerPendingOnceItsJobsRan(): void {
		$this->changeTypeFromPageToNumber( 'Has propagated type', 'Page with propagated type' );

		$this->runChangePropagationJobs();

		$this->assertFalse(
			ChangePropagationDispatchJob::hasPendingJobs( WikiPage::newFromText( 'Has_propagated_type', SMW_NS_PROPERTY ) )
		);
	}

	private function changeTypeFromPageToNumber( string $property, string $page ): void {
		$this->editPage( "Property:$property", '[[Has type::Page]]' );
		$this->editPage( $page, "[[$property::42]]" );

		// Declaring the type is a type change too: let its jobs run, so that they can't do the work of the next one
		$this->runChangePropagationJobs();

		$this->editPage( "Property:$property", '[[Has type::Number]]' );
	}

	private function runChangePropagationJobs(): void {
		$this->runJobsOfType( 'smw.changePropagationDispatch' );
		$this->runJobsOfType( 'smw.changePropagationUpdate' );
	}

	/**
	 * Stops at a limit, so that a job that keeps queueing itself again fails the test instead of hanging it
	 */
	private function runJobsOfType( string $type ): void {
		$this->runJobs( [], [ 'type' => $type, 'maxJobs' => 100 ] );
	}

	/**
	 * A new parent category leaves the stored data of the pages in the category unchanged, so the queued updates are
	 * what there is to check.
	 */
	public function testParentCategoryChangeQueuesAnUpdateOfTheCategoryAndItsPages(): void {
		$this->editPage( 'Category:Category with new parent', 'A category' );
		$this->editPage( 'Page in category with new parent', '[[Category:Category with new parent]]' );
		$this->editPage( 'Page in another category', '[[Category:Another category]]' );
		$this->editPage( 'Category:Category with new parent', '[[Category:New parent]]' );

		$this->runJobsOfType( 'smw.changePropagationDispatch' );

		$this->assertEqualsCanonicalizing(
			[ 'Category:Category with new parent', 'Page in category with new parent' ],
			$this->queuedPages( 'smw.changePropagationClassUpdate' )
		);
	}

	/**
	 * @return string[]
	 */
	private function queuedPages( string $jobType ): array {
		$pages = [];

		foreach ( $this->getServiceContainer()->getJobQueueGroup()->get( $jobType )->getAllQueuedJobs() as $job ) {
			$pages[] = $job->getTitle()->getPrefixedText();
		}

		return $pages;
	}

}
