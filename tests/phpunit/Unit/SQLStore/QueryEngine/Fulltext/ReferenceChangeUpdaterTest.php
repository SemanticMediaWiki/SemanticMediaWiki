<?php

namespace SMW\Tests\Unit\SQLStore\QueryEngine\Fulltext;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Connection\Database;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\FulltextSearchTableUpdateJob;
use SMW\SQLStore\EntityStore\EntityIdManager;
use SMW\SQLStore\QueryEngine\Fulltext\ReferenceChangeUpdater;
use SMW\SQLStore\QueryEngine\Fulltext\SearchTableRebuilder;

/**
 * @covers \SMW\SQLStore\QueryEngine\Fulltext\ReferenceChangeUpdater
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class ReferenceChangeUpdaterTest extends TestCase {

	/**
	 * @var array[]
	 */
	private array $queuedSubjects = [];

	public function testManySubjectsAreSplitIntoJobsThatEachUpdateSubjectsOnce(): void {
		$this->newUpdater( true )->pushUpdates( [ 1, ...range( 1, 250 ) ] );

		$this->assertSame( [ range( 1, 100 ), range( 101, 200 ), range( 201, 250 ) ], $this->queuedSubjects );
	}

	public function testNothingIsQueuedWhenFulltextSearchIsDisabled(): void {
		$this->newUpdater( false )->pushUpdates( [ 1 ] );

		$this->assertSame( [], $this->queuedSubjects );
	}

	private function newUpdater( bool $fulltextSearchIsEnabled ): ReferenceChangeUpdater {
		$searchTableRebuilder = $this->createMock( SearchTableRebuilder::class );
		$searchTableRebuilder->method( 'canRebuild' )->willReturn( $fulltextSearchIsEnabled );

		$jobFactory = $this->createMock( JobFactory::class );
		$jobFactory->method( 'newFulltextSearchTableUpdateJob' )->willReturnCallback(
			function ( Title $title, array $parameters ): FulltextSearchTableUpdateJob {
				$this->queuedSubjects[] = $parameters['subjects'];
				return $this->createMock( FulltextSearchTableUpdateJob::class );
			}
		);

		return new ReferenceChangeUpdater(
			$this->createMock( Database::class ),
			$searchTableRebuilder,
			$jobFactory,
			$this->createStub( EntityIdManager::class )
		);
	}

}
