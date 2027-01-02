<?php

declare( strict_types = 1 );

namespace SMW\Tests\Integration\Query;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use SMW\DataModel\SequenceMap;
use SMW\DataValueFactory;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\EntityCacheFactory;
use Wikimedia\ObjectCache\HashBagOStuff;
use Wikimedia\TestingAccessWrapper;

/**
 * Needs the database because what is cached about a property is read from its page.
 *
 * @covers \SMW\Query\QueryProcessor
 * @covers \SMW\Property\SpecificationLookup
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.5.3
 */
class PrintoutPropertyCacheDBIntegrationTest extends SMWIntegrationTestCase {

	public function addDBDataOnce(): void {
		parent::addDBDataOnce();

		$this->editPage( 'Property:Cached height', '[[Has type::Number]] [[Display precision of::1]]' );
		$this->editPage( 'Property:Cached width', '[[Has type::Number]] [[Has property description::How wide it is@en]]' );
		$this->editPage( 'Property:Cached depth', '[[Has type::Number]] [[Has preferred property label::Deepness@en]]' );
		$this->editPage( 'Property:Cached length', '[[Has type::Number]]' );
		$this->editPage( 'Property:Cached note', '[[Has type::Text]]' );
		$this->editPage( 'Property:Cached part', '[[Has type::Page]]' );
		$this->editPage(
			'Cached box',
			'[[Cached height::1]] [[Cached width::2]] [[Cached depth::3]] [[Cached length::4]] [[Cached part::Cached box]] '
				. '[[Cached note::Sturdy]]'
		);

		TestEnvironment::executePendingDeferredUpdates();
	}

	public function testPrintingMorePropertiesNeedsNoMoreCacheRequests(): void {
		$this->setUserLang( 'de' );

		$this->assertLessThanOrEqual(
			$this->countCacheRequests( $this->newTable( '?Cached height' ) ),
			$this->countCacheRequests( $this->newTable(
				'?Cached height|?cached_width#-|?Cached depth=Deep|?Cached length|?Cached part.Cached height'
			) )
		);
	}

	private function newTable( string $printouts ): string {
		return '{{#ask:[[Cached box]]|' . $printouts . '|format=table}}';
	}

	public function testRepeatingAQueryNeedsNoMoreCacheRequests(): void {
		$query = '{{#show:Cached box|?Cached note}}';

		$this->assertLessThanOrEqual(
			$this->countCacheRequests( $query ),
			$this->countCacheRequests( str_repeat( $query, 5 ) )
		);
	}

	public function testAPrintoutWithoutAValidPropertyDoesNotBreakTheQuery(): void {
		$output = $this->parse( '{{#ask:[[Cached box]]|?-|?-_foo|?|?Cached height|format=table}}' );

		$this->assertStringContainsString( 'Cached box', $output->getContentHolderText() );
	}

	private function countCacheRequests( string $wikitext ): int {
		$backend = new class extends HashBagOStuff {
			public int $requests = 0;

			public function get( $key, $flags = 0 ) {
				$this->requests++;

				return parent::get( $key, $flags );
			}

			public function getMulti( array $keys, $flags = 0 ) {
				$this->requests++;

				return parent::getMulti( $keys, $flags );
			}
		};

		$this->parseInNewProcess( $wikitext, $backend );
		$backend->requests = 0;
		$this->parseInNewProcess( $wikitext, $backend );

		return $backend->requests;
	}

	private function parseInNewProcess( string $wikitext, HashBagOStuff $backend ): void {
		$this->setService( 'SMW.EntityCache', EntityCacheFactory::newEntityCache( $backend ) );
		TestingAccessWrapper::newFromClass( SequenceMap::class )->canMap = [];
		DataValueFactory::getInstance()->clear();

		$this->parse( $wikitext );
	}

	private function parse( string $wikitext ): ParserOutput {
		return MediaWikiServices::getInstance()->getParser()->parse(
			$wikitext,
			Title::newFromText( 'Cached list' ),
			ParserOptions::newFromAnon()
		);
	}

}
