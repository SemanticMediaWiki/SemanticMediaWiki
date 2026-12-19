<?php

namespace SMW\Tests\Unit\ParserFunctions;

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use PHPUnit\Framework\TestCase;
use SMW\ParserData;
use SMW\ParserFunctions\ExpensiveFuncExecutionWatcher;
use SMW\Query\Query;

/**
 * @covers \SMW\ParserFunctions\ExpensiveFuncExecutionWatcher
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since  3.0
 *
 * @author mwjames
 */
class ExpensiveFuncExecutionWatcherTest extends TestCase {

	private $parserData;

	protected function setUp(): void {
		parent::setUp();

		$this->parserData = $this->getMockBuilder( ParserData::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ExpensiveFuncExecutionWatcher::class,
			new ExpensiveFuncExecutionWatcher( $this->parserData )
		);
	}

	public function testHasReachedExpensiveLimit() {
		$parserOutput = $this->getMockBuilder( ParserOutput::class )
			->disableOriginalConstructor()
			->getMock();

		$parserOutput->expects( $this->once() )
			->method( 'getExtensionData' )
			->willReturn( 42 );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->once() )
			->method( 'getLimit' )
			->willReturn( 100 );

		$this->parserData->expects( $this->once() )
			->method( 'getOutput' )
			->willReturn( $parserOutput );

		$instance = new ExpensiveFuncExecutionWatcher(
			$this->parserData
		);

		$instance->setExpensiveExecutionLimit( 1 );

		$this->assertTrue(
			$instance->hasReachedExpensiveLimit( $query )
		);
	}

	public function testIncrementExpensiveCountOnExsitingCounter() {
		$parserOutput = $this->getMockBuilder( ParserOutput::class )
			->disableOriginalConstructor()
			->getMock();

		$parserOutput->expects( $this->once() )
			->method( 'getExtensionData' )
			->willReturn( 42 );

		$parserOutput->expects( $this->once() )
			->method( 'setExtensionData' )
			->with(
				ExpensiveFuncExecutionWatcher::EXPENSIVE_COUNTER,
				43 );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->once() )
			->method( 'getLimit' )
			->willReturn( 100 );

		$query->expects( $this->once() )
			->method( 'getOption' )
			->willReturn( 100 );

		$this->parserData->expects( $this->any() )
			->method( 'getOutput' )
			->willReturn( $parserOutput );

		$instance = new ExpensiveFuncExecutionWatcher(
			$this->parserData
		);

		$instance->setExpensiveThreshold( 1 );
		$instance->setExpensiveExecutionLimit( 1 );

		$instance->incrementExpensiveCount( $query );
	}

	public function testIncrementExpensiveCountOnNull() {
		$parserOutput = $this->getMockBuilder( ParserOutput::class )
			->disableOriginalConstructor()
			->getMock();

		$parserOutput->expects( $this->once() )
			->method( 'setExtensionData' )
			->with(
				ExpensiveFuncExecutionWatcher::EXPENSIVE_COUNTER,
				1 );

		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$query->expects( $this->once() )
			->method( 'getLimit' )
			->willReturn( 100 );

		$query->expects( $this->once() )
			->method( 'getOption' )
			->willReturn( 100 );

		$this->parserData->expects( $this->any() )
			->method( 'getOutput' )
			->willReturn( $parserOutput );

		$instance = new ExpensiveFuncExecutionWatcher(
			$this->parserData
		);

		$instance->setExpensiveThreshold( 1 );
		$instance->setExpensiveExecutionLimit( 1 );

		$instance->incrementExpensiveCount( $query );
	}

	public function testCallsOfAParsoidParseCountTogether() {
		$this->skipBeforeMediaWiki147();

		$parserOptions = $this->parsoidParserOptions();
		$this->watcherOf( $parserOptions )->incrementExpensiveCount( $this->expensiveQuery() );

		$this->assertTrue( $this->watcherOf( $parserOptions )->hasReachedExpensiveLimit( $this->expensiveQuery() ) );
	}

	public function testCallsOfAParsoidRenderCountOnTheirOwnBeforeMediaWiki147() {
		if ( method_exists( Parser::class, 'useParsoidFragments' ) ) {
			$this->markTestSkipped( 'MediaWiki 1.47 and later share the count' );
		}

		$parserOptions = $this->parsoidParserOptions();
		$this->watcherOf( $parserOptions )->incrementExpensiveCount( $this->expensiveQuery() );

		$this->assertFalse( $this->watcherOf( $parserOptions )->hasReachedExpensiveLimit( $this->expensiveQuery() ) );
	}

	public function testParsoidParseOfAPageCountsFromZero() {
		$this->skipBeforeMediaWiki147();

		$parserOptions = $this->parsoidParserOptions();
		$this->watcherOf( $parserOptions )->incrementExpensiveCount( $this->expensiveQuery() );

		ExpensiveFuncExecutionWatcher::onParseStart( $this->parsoidParserWith( $parserOptions ) );

		$this->assertFalse( $this->watcherOf( $parserOptions )->hasReachedExpensiveLimit( $this->expensiveQuery() ) );
	}

	private function skipBeforeMediaWiki147(): void {
		if ( !method_exists( Parser::class, 'useParsoidFragments' ) ) {
			$this->markTestSkipped( 'MediaWiki marks the parser of a Parsoid parse from 1.47 on' );
		}
	}

	private function parsoidParserOptions(): ParserOptions {
		$parserOptions = $this->createStub( ParserOptions::class );
		$parserOptions->method( 'getUseParsoid' )->willReturn( true );

		return $parserOptions;
	}

	private function watcherOf( ParserOptions $parserOptions ): ExpensiveFuncExecutionWatcher {
		$parserData = $this->createStub( ParserData::class );
		$parserData->method( 'getParserOptions' )->willReturn( $parserOptions );
		$parserData->method( 'getOutput' )->willReturn( new ParserOutput() );

		$watcher = new ExpensiveFuncExecutionWatcher( $parserData );
		$watcher->setExpensiveThreshold( 1 );
		$watcher->setExpensiveExecutionLimit( 1 );

		return $watcher;
	}

	private function expensiveQuery(): Query {
		$query = $this->createStub( Query::class );
		$query->method( 'getLimit' )->willReturn( 100 );
		$query->method( 'getOption' )->willReturn( 100 );

		return $query;
	}

	private function parsoidParserWith( ParserOptions $parserOptions ): Parser {
		$parser = $this->createStub( Parser::class );
		$parser->method( 'useParsoidFragments' )->willReturn( true );
		$parser->method( 'getOptions' )->willReturn( $parserOptions );

		return $parser;
	}

}
