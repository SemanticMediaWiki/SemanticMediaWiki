<?php

namespace SMW\ParserFunctions;

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use SMW\MediaWiki\ParsoidUse;
use SMW\ParserData;
use SMW\Query\Query;
use WeakMap;

/**
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ExpensiveFuncExecutionWatcher {

	/**
	 * Idenitifer
	 */
	const EXPENSIVE_COUNTER = 'smw-expensiveparsercount';

	/**
	 * @var int
	 */
	private $expensiveThreshold = 10;

	/**
	 * @var int|bool
	 */
	private $expensiveExecutionLimit = false;

	/**
	 * @since 3.0
	 */
	public function __construct( private readonly ParserData $parserData ) {
	}

	/**
	 * @since 3.0
	 *
	 * @param int $expensiveThreshold
	 */
	public function setExpensiveThreshold( $expensiveThreshold ): void {
		$this->expensiveThreshold = $expensiveThreshold;
	}

	/**
	 * @since 3.0
	 *
	 * @param int|bool $expensiveExecutionLimit
	 */
	public function setExpensiveExecutionLimit( $expensiveExecutionLimit ): void {
		$this->expensiveExecutionLimit = $expensiveExecutionLimit;
	}

	/**
	 * @since 3.0
	 *
	 * @param Query $query
	 *
	 * @return bool
	 */
	public function hasReachedExpensiveLimit( Query $query ): bool {
		if ( $this->expensiveExecutionLimit === false ) {
			return false;
		}

		if ( $query->getLimit() == 0 ) {
			return false;
		}

		if ( $this->count() < $this->expensiveExecutionLimit ) {
			return false;
		}

		return true;
	}

	/**
	 * @since 3.0
	 */
	public function incrementExpensiveCount( Query $query ): void {
		if ( $this->expensiveExecutionLimit === false || $query->getLimit() == 0 || $query->getOption( Query::PROC_QUERY_TIME ) < $this->expensiveThreshold ) {
			return;
		}

		$this->setCount( $this->count() + 1 );
	}

	/**
	 * Parsoid gives each top-level call its own ParserOutput, so a Parsoid
	 * parse counts on the ParserOptions that all of its calls share.
	 */
	private static ?WeakMap $counts = null;

	/**
	 * Parsoid's parser starts each page parse here; MediaWiki may parse a page
	 * again with the same ParserOptions, as for a revision-sensitive page.
	 *
	 * @since 7.5.0
	 */
	public static function onParseStart( Parser $parser ): void {
		if ( ParsoidUse::isFragmentParser( $parser ) ) {
			self::$counts?->offsetUnset( $parser->getOptions() );
		}
	}

	private function countKey(): object {
		$parserOptions = $this->parserData->getParserOptions();

		// Only from MediaWiki 1.47 on, where onParseStart() starts each Parsoid
		// parse from zero
		if ( $parserOptions !== null && $parserOptions->getUseParsoid() && method_exists( Parser::class, 'useParsoidFragments' ) ) {
			return $parserOptions;
		}

		return $this->parserData->getOutput();
	}

	private function count(): int {
		$key = $this->countKey();

		if ( $key instanceof ParserOutput ) {
			$count = $key->getExtensionData( self::EXPENSIVE_COUNTER );
			return is_int( $count ) ? $count : 0;
		}

		return self::$counts[$key] ?? 0;
	}

	private function setCount( int $count ): void {
		$key = $this->countKey();

		if ( $key instanceof ParserOutput ) {
			$key->setExtensionData( self::EXPENSIVE_COUNTER, $count );
			return;
		}

		self::$counts ??= new WeakMap();
		self::$counts[$key] = $count;
	}

}
