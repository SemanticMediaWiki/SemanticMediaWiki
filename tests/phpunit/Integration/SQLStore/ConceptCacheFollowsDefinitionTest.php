<?php

namespace SMW\Tests\Integration\SQLStore;

use Closure;
use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Query;
use SMW\SQLStore\ConceptMaterializer;
use SMW\SQLStore\QueryEngine\ConceptQuerySegmentBuilder;
use SMW\SQLStore\QueryEngine\QuerySegment;
use SMW\SQLStore\QueryEngineFactory;
use SMW\Store;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;

/**
 * Saves pages and builds concept caches in the store, so it needs the database.
 *
 * @covers \SMW\MediaWiki\Hooks\RevisionFromEditComplete
 * @covers \SMW\SQLStore\PropertyTableRowMapper
 * @covers \SMW\SQLStore\ConceptMaterializer
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ConceptCacheFollowsDefinitionTest extends SMWIntegrationTestCase {

	public function testSavingAConceptWithAnUnchangedDefinitionKeepsItsCache(): void {
		$concept = $this->newConceptWithCachedMembers( $this->conceptText( 'Old' ) );

		$this->save( $concept, $this->conceptText( 'Old', 'Now described' ) );

		$this->assertSame( 'full', $this->cacheStatusOf( $concept ) );
	}

	public function testQueryAfterChangingTheTemplateThatHoldsTheDefinitionIgnoresTheOldCache(): void {
		$template = Title::newFromText( $this->getName( false ), NS_TEMPLATE );
		$this->save( $template, $this->conceptText( 'Old' ) );
		$concept = $this->newConceptWithCachedMembers( "{{{$template->getText()}}}" );
		$newMember = $this->newCategoryMember( 'New' );

		$this->save( $template, $this->conceptText( 'New' ) );
		$this->runJobs( [ 'minJobs' => 0 ] );

		$this->assertSame( [ $newMember->getPrefixedText() ], $this->queryMembersOf( $concept ) );
	}

	public function testQueryAfterARebuildDuringTheSaveIgnoresMembersOfTheOldDefinition(): void {
		$concept = $this->newConceptWithCachedMembers( $this->conceptText( 'Old' ) );
		$newMember = $this->newCategoryMember( 'New' );
		$this->rebuildCacheBeforeStoringTheNewDefinition( $concept );

		$this->save( $concept, $this->conceptText( 'New' ) );

		$this->assertSame( [ $newMember->getPrefixedText() ], $this->queryMembersOf( $concept ) );
	}

	public function testQueryAfterARebuildThatCompiledTheOldDefinitionIgnoresItsMembers(): void {
		$concept = $this->newConceptWithCachedMembers( $this->conceptText( 'Old' ) );
		$newMember = $this->newCategoryMember( 'New' );

		$this->newRebuildThatSavesWhileCompiling( function () use ( $concept ): void {
			$this->save( $concept, $this->conceptText( 'New' ) );
		} )->refreshConceptCache( $concept );

		$this->assertSame( [ $newMember->getPrefixedText() ], $this->queryMembersOf( $concept ) );
	}

	public function testRefreshingAConceptWithoutADefinitionReportsAnError(): void {
		$concept = Title::newFromText( $this->getName( false ), SMW_NS_CONCEPT );
		$this->save( $concept, 'No definition' );

		$this->assertSame(
			[ 'No concept description found.' ],
			$this->getStore()->refreshConceptCache( $concept )
		);
	}

	private function newConceptWithCachedMembers( string $text ): Title {
		$this->newCategoryMember( 'Old' );

		$concept = Title::newFromText( $this->getName( false ), SMW_NS_CONCEPT );
		$this->save( $concept, $text );

		$this->getStore()->refreshConceptCache( $concept );

		return $concept;
	}

	private function newCategoryMember( string $category ): Title {
		$member = Title::newFromText( $this->getName( false ) . " $category member" );

		$this->save( $member, "[[Category:{$this->getName( false )} $category]]" );

		return $member;
	}

	private function conceptText( string $category, string $description = '' ): string {
		return "{{#concept: [[Category:{$this->getName( false )} $category]] | $description }}";
	}

	private function save( Title $page, string $text ): void {
		$this->editPage( $page, $text );
		TestEnvironment::executePendingDeferredUpdates();
	}

	/**
	 * Stands in for a rebuildConceptCache.php run in another process that reads the stored
	 * definition while the edit's new one is not stored yet.
	 */
	private function rebuildCacheBeforeStoringTheNewDefinition( Title $concept ): void {
		$this->setTemporaryHook(
			'SMW::Store::BeforeDataUpdateComplete',
			static function ( Store $store, SemanticData $semanticData ) use ( $concept ): void {
				if ( $semanticData->getSubject()->equals( WikiPage::newFromTitle( $concept ) ) ) {
					$store->refreshConceptCache( $concept );
				}
			},
			false
		);
	}

	/**
	 * Stands in for a rebuildConceptCache.php run in another process that has read the old definition
	 * when the save stores the new one. ConceptMaterializer offers no other point between reading the
	 * definition and marking the cache.
	 */
	private function newRebuildThatSavesWhileCompiling( Closure $save ): ConceptMaterializer {
		$builder = ( new QueryEngineFactory( $this->getStore() ) )->newConceptQuerySegmentBuilder();

		return new ConceptMaterializer(
			$this->getStore(),
			new class( $builder, $save ) extends ConceptQuerySegmentBuilder {

				public function __construct(
					private readonly ConceptQuerySegmentBuilder $builder,
					private readonly Closure $save,
				) {
				}

				public function getQuerySegmentFrom( $conceptDescriptionText ): ?QuerySegment {
					( $this->save )();

					return $this->builder->getQuerySegmentFrom( $conceptDescriptionText );
				}

				public function getErrors(): array {
					return $this->builder->getErrors();
				}

				public function cleanUp(): void {
					$this->builder->cleanUp();
				}

			}
		);
	}

	private function cacheStatusOf( Title $concept ): string {
		return $this->getStore()->getConceptCacheStatus( $concept )->getCacheStatus();
	}

	/**
	 * @return string[]
	 */
	private function queryMembersOf( Title $concept ): array {
		$query = new Query( new ConceptDescription( WikiPage::newFromTitle( $concept ) ) );

		return array_map(
			static fn ( WikiPage $member ): string => $member->getTitle()->getPrefixedText(),
			$this->getStore()->getQueryResult( $query )->getResults()
		);
	}

}
