<?php

namespace SMW\Tests\Unit\MediaWiki\Specials\Ask;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\Specials\Ask\NavigationLinksWidget;
use SMW\Tests\TestEnvironment;
use SMW\Utils\UrlArgs;

/**
 * @covers \SMW\MediaWiki\Specials\Ask\NavigationLinksWidget
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class NavigationLinksWidgetTest extends TestCase {

	public function testNavigation() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$urlArgs = $this->getMockBuilder( UrlArgs::class )
			->disableOriginalConstructor()
			->getMock();

		$urlArgs->expects( $this->any() )
			->method( 'toArray' )
			->willReturn( [] );

		$this->assertIsString(

			NavigationLinksWidget::navigationLinks( $title, $urlArgs, 20, false )
		);
	}

	public function testSetMaxInlineLimit() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$urlArgs = $this->getMockBuilder( UrlArgs::class )
			->disableOriginalConstructor()
			->getMock();

		$urlArgs->expects( $this->any() )
			->method( 'toArray' )
			->willReturn( [] );

		NavigationLinksWidget::setMaxInlineLimit( 300 );

		$result = NavigationLinksWidget::navigationLinks( $title, $urlArgs, 20, false );

		$this->assertStringContainsString(
			'class="page-link">250</a>',
			$result
		);
	}

	public function testResultRangeEndsAtTheLastResultOfAShortPage() {
		$this->assertMatchesRegularExpression(
			'/\b41\b.*\b45\b/',
			strip_tags( $this->getNavigationLinksFromOffset40( 5 ) )
		);
	}

	public function testNextLinkKeepsTheQueryAndLeadsToTheSearchAnchor() {
		$this->assertMatchesRegularExpression(
			'/href="(?=[^"]*Foo)(?=[^"]*offset=60)[^"]*#search"/',
			$this->getNavigationLinksFromOffset40( 20 )
		);
	}

	public function testShortPageHasNoNextLink() {
		$this->assertStringNotContainsString(
			'offset=60',
			$this->getNavigationLinksFromOffset40( 5 )
		);
	}

	private function getNavigationLinksFromOffset40( int $count ): string {
		return NavigationLinksWidget::navigationLinks(
			Title::makeTitle( NS_SPECIAL, 'Ask' ),
			new UrlArgs( [ 'q' => '[[Foo::+]]', 'p' => '', 'limit' => 20, 'offset' => 40 ] ),
			$count
		);
	}

	public function testNavigationLinksOnZeroCountResult() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$urlArgs = $this->getMockBuilder( UrlArgs::class )
			->disableOriginalConstructor()
			->getMock();

		NavigationLinksWidget::setMaxInlineLimit( 300 );

		$result = NavigationLinksWidget::navigationLinks( $title, $urlArgs, 0, false );

		$this->assertEmpty(
			$result
		);
	}

	public function testOffsetLimit() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$urlArgs = $this->getMockBuilder( UrlArgs::class )
			->disableOriginalConstructor()
			->setMethods( [ 'get', 'set' ] )
			->getMock();

		$urlArgs->expects( $this->any() )
			->method( 'get' )
			->willReturnCallback( static function ( $key ) {
				$map = [
					'limit'  => 3,
					'offset' => 10,
				];
				return $map[$key] ?? null;
			} );

		NavigationLinksWidget::setMaxInlineLimit( 300 );

		$this->assertIsString(
			NavigationLinksWidget::navigationLinks( $title, $urlArgs, 20, true )
		);
	}

	public function testTopLinks() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertStringContainsString(
			'<div id="ask-toplinks" class="smw-ask-toplinks"><span class="float-left"><a href="#options">',
			NavigationLinksWidget::topLinks( $title, [ 'options' ] )
		);

		$this->assertStringContainsString(
			'<div id="ask-toplinks" class="smw-ask-toplinks"><span class="float-left"></span>&#160;<span class="float-right">',
			NavigationLinksWidget::topLinks( $title, [ 'empty' ] )
		);
	}

	public function testHiddenTopLinks() {
		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$this->assertEmpty(
			NavigationLinksWidget::topLinks( $title, [] )
		);
	}

	public function testBasicLinks() {
		$stringValidator = TestEnvironment::newValidatorFactory()->newStringValidator();

		$stringValidator->assertThatStringContains(
			[
				'<div class="smw-ask-actions-nav">foo</div>',
			],
			NavigationLinksWidget::basicLinks( 'foo' )
		);
	}

}
