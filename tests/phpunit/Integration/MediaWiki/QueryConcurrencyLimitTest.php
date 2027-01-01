<?php

namespace SMW\Tests\Integration\MediaWiki;

use MediaWiki\Api\ApiMain;
use MediaWiki\Api\ApiUsageException;
use MediaWiki\Context\RequestContext;
use MediaWiki\MainConfigNames;
use MediaWiki\Request\FauxRequest;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\UserIdentity;
use MediaWiki\User\UserIdentityValue;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\QueryConcurrencyLimit;
use SMW\MediaWiki\Specials\SpecialFacetedSearch;
use SMW\Query\QueryResult;
use SMW\Schema\SchemaDefinition;
use SMW\Schema\SchemaFactory;
use SMW\Schema\SchemaFinder;
use SMW\Schema\SchemaList;
use SMW\StoreFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\Utils\Mock\RecordingPoolCounter;

/**
 * Needs the integration base class and the database to run the special pages
 * and API modules end to end.
 *
 * @covers \SMW\MediaWiki\QueryConcurrencyLimit
 * @covers \SMW\MediaWiki\Api\Ask
 * @covers \SMW\MediaWiki\Api\AskArgs
 * @covers \SMW\MediaWiki\Api\Query
 * @covers \SMW\MediaWiki\Specials\SpecialAsk
 * @covers \SMW\MediaWiki\Specials\SpecialFacetedSearch
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.6.0
 */
class QueryConcurrencyLimitTest extends SMWIntegrationTestCase {

	private const ERROR_MESSAGE = '(smw-query-concurrency-limit)';

	protected function setUp(): void {
		parent::setUp();
		RecordingPoolCounter::reset();
	}

	/**
	 * Formatting loads many of the values, so it can cost more than the query.
	 *
	 * @dataProvider queryRequestProvider
	 */
	public function testResultIsFormattedWithinTheLimit( string $entryPoint, array $params ): void {
		$this->configurePool( refuse: false );
		$lockStates = [];
		$this->returnResultThatReportsFormatting( static function () use ( &$lockStates ): void {
			$lockStates[] = RecordingPoolCounter::$isLocked;
		} );

		$this->sendRequest( $entryPoint, $params );

		$this->assertSame( [ true ], array_values( array_unique( $lockStates ) ) );
	}

	public static function queryRequestProvider(): iterable {
		yield 'Special:Ask' => [ 'Ask', [ 'q' => '[[Modification date::+]]' ] ];
		yield 'Special:Ask export' => [ 'Ask', [ 'q' => '[[Modification date::+]]', 'p' => [ 'format' => 'csv' ] ] ];
		yield 'Special:FacetedSearch' => [ 'FacetedSearch', [ 'q' => '[[Modification date::+]]' ] ];
		yield 'ask API' => [ 'api', [ 'action' => 'ask', 'query' => '[[Modification date::+]]' ] ];
		yield 'askargs API' => [ 'api', [ 'action' => 'askargs', 'conditions' => 'Modification date::+' ] ];
	}

	private function returnResultThatReportsFormatting( callable $onFormat ): void {
		$this->setTemporaryHook(
			'SMW::Store::BeforeQueryResultLookupComplete',
			static function ( $store, $query, &$result ) use ( $onFormat ): bool {
				$result = new class( $query->getDescription()->getPrintRequests(), $query, [ WikiPage::newFromText( 'Foo' ) ], $store ) extends QueryResult {
					/** @var callable */
					public $onFormat;

					public function getPrintRequests(): array {
						( $this->onFormat )();
						return parent::getPrintRequests();
					}
				};
				$result->onFormat = $onFormat;
				$result->setCountValue( 1 );

				return false;
			}
		);
	}

	private function sendRequest( string $entryPoint, array $params ): void {
		// An export prints its file
		ob_start();

		try {
			if ( $entryPoint === 'api' ) {
				$this->executeApiRequest( $params );
			} else {
				$this->executeSpecialPage( $entryPoint, $params );
			}
		} finally {
			ob_end_clean();
		}
	}

	public function testEachVisitorHasTheirOwnLimit(): void {
		$this->configurePool( refuse: false );

		$this->runQuery( UserIdentityValue::newAnonymous( '192.0.2.1' ) );
		$this->runQuery( UserIdentityValue::newAnonymous( '192.0.2.2' ) );
		$this->runQuery( new UserIdentityValue( 1, 'Alice' ) );
		$this->runQuery( new UserIdentityValue( 2, 'Bob' ) );

		$this->assertCount( 4, array_unique( RecordingPoolCounter::$requestedKeys ) );
	}

	public function testWikisSharingAPoolCounterHaveSeparateLimits(): void {
		$this->configurePool( refuse: false );
		$alice = new UserIdentityValue( 1, 'Alice' );

		$this->overrideConfigValue( MainConfigNames::DBname, 'wiki_a' );
		$this->runQuery( $alice );
		$this->overrideConfigValue( MainConfigNames::DBname, 'wiki_b' );
		$this->runQuery( $alice );

		$this->assertCount( 2, array_unique( RecordingPoolCounter::$requestedKeys ) );
	}

	private function runQuery( UserIdentity $user ): void {
		QueryConcurrencyLimit::run( $user, static fn () => null, static fn () => null );
	}

	/**
	 * @dataProvider specialPageProvider
	 */
	public function testRefusedSpecialPageShowsAnErrorInsteadOfTheResult( string $pageName ): void {
		$this->returnResultThatReportsFormatting( function (): void {
			$this->fail( 'The refused query should not have run' );
		} );
		$this->configurePool( refuse: true );

		$page = $this->executeSpecialPage( $pageName, [ 'q' => '[[Modification date::+]]' ] );

		$this->assertStringContainsString( self::ERROR_MESSAGE, $page->getOutput()->getHTML() );
		$this->assertSame( 429, $this->getStatusCode( $page ) );
	}

	public static function specialPageProvider(): iterable {
		yield 'Special:Ask' => [ 'Ask' ];
		yield 'Special:FacetedSearch' => [ 'FacetedSearch' ];
	}

	private function getStatusCode( SpecialPage $page ): ?int {
		$page->getOutput()->setArticleBodyOnly( true );
		$page->getOutput()->output( true );

		return $page->getRequest()->response()->getStatusCode();
	}

	/**
	 * @dataProvider queryFormStateProvider
	 */
	public function testRefusedSpecialAskShowsTheQueryInTheForm( array $formState ): void {
		$this->configurePool( refuse: true );

		$page = $this->executeSpecialPage( 'Ask', [ 'q' => '[[Modification date::+]]' ] + $formState );

		$this->assertStringContainsString( '[[Modification date::+]]</textarea>', $page->getOutput()->getHTML() );
	}

	public static function queryFormStateProvider(): iterable {
		yield 'submitted form' => [ [ 'eq' => 'yes' ] ];
		yield 'link that hides the form' => [ [ 'eq' => 'no' ] ];
		yield 'link without a form state' => [ [] ];
	}

	/**
	 * @dataProvider specialPageProvider
	 */
	public function testSearchFormIsNotLimited( string $pageName ): void {
		$this->configurePool( refuse: true );

		$page = $this->executeSpecialPage( $pageName, [] );

		$this->assertStringNotContainsString( self::ERROR_MESSAGE, $page->getOutput()->getHTML() );
		$this->assertStringContainsString( 'name="q"', $page->getOutput()->getHTML() );
	}

	public function testIncludedFacetedSearchIsNotLimited(): void {
		$this->configurePool( refuse: true );

		$page = $this->executeSpecialPage( 'FacetedSearch', [ 'q' => '[[Modification date::+]]' ], including: true );

		$this->assertStringContainsString( 'smw-factedsearch-result-output', $page->getOutput()->getHTML() );
	}

	/**
	 * @dataProvider apiRequestProvider
	 */
	public function testRefusedApiQueryReportsTheConcurrencyLimit( array $params ): void {
		$this->configurePool( refuse: true );

		try {
			$this->executeApiRequest( $params );
			$this->fail( 'The query should have been refused' );
		} catch ( ApiUsageException $exception ) {
			$this->assertStatusError( 'apierror-concurrency-limit', $exception->getStatusValue() );
		}
	}

	public static function apiRequestProvider(): iterable {
		yield 'ask' => [ [ 'action' => 'ask', 'query' => '[[Modification date::+]]' ] ];
		yield 'askargs' => [ [ 'action' => 'askargs', 'conditions' => 'Modification date::+' ] ];
	}

	private function configurePool( bool $refuse ): void {
		$this->overrideConfigValue(
			MainConfigNames::PoolCounterConf,
			[ 'SMWQuery' => [ 'class' => RecordingPoolCounter::class, 'refuse' => $refuse ] ]
		);
	}

	private function executeSpecialPage( string $name, array $params, bool $including = false ): SpecialPage {
		$page = $this->newSpecialPage( $name );
		$page->setContext( $this->newContext( $params, $page->getPageTitle() ) );
		$page->including( $including );
		$page->execute( null );

		return $page;
	}

	private function newSpecialPage( string $name ): SpecialPage {
		if ( $name === 'FacetedSearch' ) {
			return new SpecialFacetedSearch( StoreFactory::getStore(), $this->newSchemaFactoryWithDefaultProfile() );
		}

		return $this->getServiceContainer()->getSpecialPageFactory()->getPage( $name );
	}

	private function newSchemaFactoryWithDefaultProfile(): SchemaFactory {
		$profile = json_decode(
			file_get_contents( __DIR__ . '/../../../../data/import/search/facetedsearch.defaultprofile.json' ),
			true
		);

		$schemaFinder = $this->createStub( SchemaFinder::class );
		$schemaFinder->method( 'getSchemaListByType' )
			->willReturn( new SchemaList( [ new SchemaDefinition( 'default', $profile ) ] ) );

		$schemaFactory = $this->createStub( SchemaFactory::class );
		$schemaFactory->method( 'newSchemaFinder' )->willReturn( $schemaFinder );

		return $schemaFactory;
	}

	private function executeApiRequest( array $params ): void {
		( new ApiMain( $this->newContext( $params, Title::makeTitle( NS_SPECIAL, 'Api' ) ) ) )->execute();
	}

	private function newContext( array $params, Title $title ): RequestContext {
		$context = new RequestContext();
		$context->setRequest( new FauxRequest( $params ) );
		$context->setTitle( $title );
		$context->setLanguage( 'qqx' );

		return $context;
	}

}
