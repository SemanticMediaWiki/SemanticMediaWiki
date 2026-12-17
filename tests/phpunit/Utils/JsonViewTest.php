<?php

namespace SMW\Tests\Utils;

use PHPUnit\Framework\TestCase;
use SMW\Localizer\MessageLocalizer;
use SMW\Utils\JsonView;

/**
 * @covers \SMW\Utils\JsonView
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class JsonViewTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			JsonView::class,
			new JsonView()
		);
	}

	public function testCreate() {
		$instance = new JsonView();
		$instance->setMessageLocalizer( $this->newMessageLocalizer() );

		$this->assertIsString(
			$instance->create( 'foo', 'bar' )
		);
	}

	public function testCreateEscapesHtmlInTheJsonData() {
		$instance = new JsonView();
		$instance->setMessageLocalizer( $this->newMessageLocalizer() );

		$html = $instance->create( 'foo', '{ "v": "<img src=x onerror=alert(document.domain)>" }' );

		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringContainsString( '&lt;img src=x', $html );
	}

	public function testPlainJsonDataRoundTripsThroughTheClientTextRead() {
		$instance = new JsonView();
		$instance->setMessageLocalizer( $this->newMessageLocalizer() );

		// The jsonview client reads the element back with .text(), which decodes
		// entities, so escaping the data must not change what it reads back.
		$data = '{ "range": "1 < 2 & 3 > 0" }';
		$html = $instance->create( 'foo', $data );

		// Match the element by its (contractual) class only, not an exact tag or
		// attribute string; the round-trip through html_entity_decode is the point.
		$this->assertSame( 1, preg_match( '#class="[^"]*smw-json-data[^"]*"[^>]*>(.*?)</#s', $html, $matches ) );
		$this->assertSame( $data, html_entity_decode( $matches[1], ENT_QUOTES ) );
	}

	private function newMessageLocalizer(): MessageLocalizer {
		return $this->getMockBuilder( MessageLocalizer::class )
			->disableOriginalConstructor()
			->getMock();
	}

}
