<?php

namespace SMW\Tests\Utils;

use DOMDocument;
use DOMElement;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\Utils\Pager;

/**
 * @covers \SMW\Utils\Pager
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class PagerTest extends TestCase {

	public function testFirstPageLinksOnlyToTheNextPage() {
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 0, 21 ) );

		$this->assertArrayNotHasKey( 'previous 20', $links );
		$this->assertSame( '20', $links['next 20']['offset'] );
	}

	public function testMiddlePageLinksToBothNeighbours() {
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 40, 21 ) );

		$this->assertSame( '20', $links['previous 20']['offset'] );
		$this->assertSame( '60', $links['next 20']['offset'] );
		$this->assertSame( '20', $links['next 20']['limit'] );
	}

	public function testLastPageLinksOnlyToThePreviousPage() {
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 40, 19 ) );

		$this->assertSame( '20', $links['previous 20']['offset'] );
		$this->assertArrayNotHasKey( 'next 20', $links );
	}

	public function testPageWithExactlyAsManyResultsAsTheLimitLinksToTheNextPage() {
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 0, 20 ) );

		$this->assertArrayHasKey( 'next 20', $links );
	}

	public function testPreviousLinkDoesNotGoBelowTheFirstResult() {
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 5, 21 ) );

		$this->assertSame( '0', $links['previous 20']['offset'] );
	}

	public function testLimitLinksKeepTheOffset() {
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 40, 21 ) );

		foreach ( [ '50', '100', '250', '500' ] as $limit ) {
			$this->assertSame( $limit, $links[$limit]['limit'] );
			$this->assertSame( '40', $links[$limit]['offset'] );
		}
	}

	public function testLinksKeepTheOtherUrlParameters() {
		$query = [ 'q' => '[[Foo::"<b>#1&2]]', 'limit' => '7', 'offset' => '3' ];
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 40, 21, $query ) );

		foreach ( [ 'previous 20', '50', 'next 20' ] as $text ) {
			$this->assertSame( '[[Foo::"<b>#1&2]]', $links[$text]['q'] );
		}

		$this->assertSame( '20', $links['next 20']['limit'] );
		$this->assertSame( '60', $links['next 20']['offset'] );
	}

	public function testTargetBecomesTheFragmentOfEveryLink() {
		$query = [ 'q' => '#1', '_target' => '#list' ];
		$links = $this->getLinks( Pager::pagination( $this->newTitle(), 20, 40, 21, $query ) );

		foreach ( [ 'previous 20', '50', 'next 20' ] as $text ) {
			$this->assertSame( 'list', $links[$text]['#'] );
			$this->assertSame( '#1', $links[$text]['q'] );
			$this->assertArrayNotHasKey( '_target', $links[$text] );
		}
	}

	public function testFilter() {
		$title = $this->createMock( Title::class );
		$title->expects( $this->any() )
			->method( 'getPrefixedText' )
			->willReturn( 'Test' );

		$this->assertIsString(

			Pager::filter( $title )
		);
	}

	public function testFilterPreservesTitleWithSlash() {
		$title = $this->createMock( Title::class );
		$title->method( 'getPrefixedText' )
			->willReturn( 'Property:Task/Desc' );

		$html = Pager::filter( $title );

		// The hidden 'title' field must carry the full prefixed title so the
		// filter form reloads the correct page, not a title truncated at the
		// first slash (#6142).
		$this->assertStringContainsString( 'value="Property:Task/Desc"', $html );
		$this->assertStringNotContainsString( 'value="Property:Task"', $html );
	}

	private function newTitle(): Title {
		return Title::makeTitle( NS_MAIN, 'Paged' );
	}

	/**
	 * @return array<string,array<string,string>> URL parameters by link text, with the fragment under '#'
	 */
	private function getLinks( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR );

		$links = [];

		/** @var DOMElement $link */
		foreach ( $document->getElementsByTagName( 'a' ) as $link ) {
			if ( $link->hasAttribute( 'href' ) ) {
				$url = parse_url( $link->getAttribute( 'href' ) );
				parse_str( $url['query'], $parameters );
				$links[$link->textContent] = $parameters + [ '#' => $url['fragment'] ?? '' ];
			}
		}

		return $links;
	}

}
