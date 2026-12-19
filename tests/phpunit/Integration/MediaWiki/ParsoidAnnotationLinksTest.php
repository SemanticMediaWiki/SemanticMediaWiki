<?php

namespace SMW\Tests\Integration\MediaWiki;

use MediaWiki\Deferred\LinksUpdate\LinksUpdate;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use SMW\Tests\SMWIntegrationTestCase;
use Wikimedia\Parsoid\Parsoid;

/**
 * @covers \SMW\MediaWiki\ParsoidAnnotationLinks
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ParsoidAnnotationLinksTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		if ( version_compare( Parsoid::version(), '0.24', '<' ) ) {
			$this->markTestSkipped( 'SMW reads Parsoid output from Parsoid 0.24 (MediaWiki 1.47) on' );
		}
	}

	public function testParsoidParseLinksTheValueOfAnAnnotationButNotTheAnnotation() {
		$title = $this->getExistingTestPage( __METHOD__ )->getTitle();

		$this->updateLinks( $title, '[[Has page::Foo]] [[Bar]]' );

		$this->assertSame( [ 'Bar', 'Foo' ], $this->linkTargetsOf( $title ) );
	}

	public function testKeepsALinkThePageMakesToAPageNamedLikeAnAnnotation() {
		$title = $this->getExistingTestPage( __METHOD__ )->getTitle();

		$this->updateLinks( $title, '[[Has page::Foo]] [[:Has page::Foo]]' );

		$this->assertSame( [ 'Foo', 'Has_page::Foo' ], $this->linkTargetsOf( $title ) );
	}

	public function testKeepsAnotherPagesLinkToAPageNamedLikeAnAnnotation() {
		$other = $this->getExistingTestPage( __METHOD__ . '/other' )->getTitle();
		$this->updateLinks( $other, '[[:Has page::Foo]]' );

		$this->updateLinks( $this->getExistingTestPage( __METHOD__ )->getTitle(), '[[Has page::Foo]]' );

		$this->assertSame( [ 'Has_page::Foo' ], $this->linkTargetsOf( $other ) );
	}

	private function updateLinks( Title $title, string $wikitext ): void {
		$parserOutput = MediaWikiServices::getInstance()->getParsoidParserFactory()->create()->parse(
			$wikitext,
			$title,
			ParserOptions::newFromAnon()
		);

		( new LinksUpdate( $title, $parserOutput ) )->doUpdate();
	}

	private function linkTargetsOf( Title $title ): array {
		return $this->getDb()->newSelectQueryBuilder()
			->select( 'lt_title' )
			->from( 'pagelinks' )
			->join( 'linktarget', null, 'pl_target_id = lt_id' )
			->where( [ 'pl_from' => $title->getArticleID() ] )
			->orderBy( 'lt_title' )
			->caller( __METHOD__ )
			->fetchFieldValues();
	}

}
