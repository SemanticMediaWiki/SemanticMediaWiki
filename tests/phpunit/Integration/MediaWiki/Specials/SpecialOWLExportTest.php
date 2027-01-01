<?php

namespace SMW\Tests\Integration\MediaWiki\Specials;

use MediaWiki\Context\RequestContext;
use MediaWiki\Request\FauxRequest;
use MediaWiki\User\User;
use SimpleXMLElement;
use SMW\MediaWiki\Specials\SpecialOWLExport;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs the database, as the export reads the links that were stored when each page was saved.
 *
 * @covers \SMW\MediaWiki\Specials\SpecialOWLExport
 *
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class SpecialOWLExportTest extends SMWIntegrationTestCase {

	public function testAdministratorsGetRecursiveExportIfTheWikiAllowsIt(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', true );
		$this->editPage( 'Page with recursion', '[[Has target::Page linked with recursion]]' );

		$this->assertSame(
			[ 'Page with recursion', 'Page linked with recursion' ],
			$this->getExportedPages( 'Page with recursion', $this->newAdministrator(), [ 'recursive' => '1' ] )
		);
	}

	public function testExportIsNotRecursiveWithoutTheOption(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', true );
		$this->editPage( 'Page without option', '[[Has target::Page linked without option]]' );

		$this->assertSame(
			[ 'Page without option' ],
			$this->getExportedPages( 'Page without option', $this->newAdministrator(), [] )
		);
	}

	public function testOtherUsersGetNoRecursiveExportEvenIfTheWikiAllowsIt(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', true );
		$this->editPage( 'Page without right', '[[Has target::Page linked without right]]' );

		$this->assertSame(
			[ 'Page without right' ],
			$this->getExportedPages( 'Page without right', $this->newAnonymousUser(), [ 'recursive' => '1' ] )
		);
	}

	public function testAdministratorsGetNoRecursiveExportIfTheWikiDoesNotAllowIt(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', false );
		$this->editPage( 'Page without recursion', '[[Has target::Page linked without recursion]]' );

		$this->assertSame(
			[ 'Page without recursion' ],
			$this->getExportedPages( 'Page without recursion', $this->newAdministrator(), [ 'recursive' => '1' ] )
		);
	}

	/**
	 * @testWith [ -3600, "Asia/Tokyo", [ "Page with a date filter" ] ]
	 *           [ 3600, "America/New_York", [] ]
	 */
	public function testDateFilterIsReadWhateverTheTimezoneOfTheWiki( int $secondsFromNow, string $wikiTimezone, array $expectedPages ): void {
		$this->editPage( 'Page with a date filter', '[[Has target::Another page]]' );
		$date = gmdate( DATE_W3C, time() + $secondsFromNow );
		$timezone = date_default_timezone_get();
		date_default_timezone_set( $wikiTimezone );

		try {
			$pages = $this->getExportedPages( 'Page with a date filter', $this->newAnonymousUser(), [ 'date' => $date ] );
		} finally {
			date_default_timezone_set( $timezone );
		}

		$this->assertSame( $expectedPages, $pages );
	}

	/**
	 * @dataProvider provideContentTypes
	 */
	public function testExportIsSentWithTheContentTypeOfItsSyntax( array $options, string $contentType ): void {
		$specialPage = $this->executeSpecialPage( [ 'page' => 'Page to export' ] + $options, $this->newAnonymousUser() );
		ob_clean();

		$this->assertSame(
			$contentType,
			$specialPage->getRequest()->response()->getHeader( 'Content-Type' )
		);
	}

	public static function provideContentTypes(): iterable {
		yield 'default' => [ [], 'application/xml; charset=UTF-8' ];
		yield 'RDF/XML on request' => [ [ 'xmlmime' => 'rdf' ], 'application/rdf+xml; charset=UTF-8' ];
		yield 'Turtle' => [ [ 'syntax' => 'turtle' ], 'application/x-turtle; charset=UTF-8' ];
	}

	/**
	 * @dataProvider provideOffsets
	 */
	public function testPageListStartsAtTheOffset( string $offset, string $nextOffset ): void {
		$this->editPage( 'Page in list', '[[Has target::Another page in list]]' );
		$this->editPage( 'Second page in list', '[[Has target::Another page in list]]' );

		$this->assertStringContainsString( "offset=$nextOffset\"", $this->getPageList( $offset ) );
	}

	public static function provideOffsets(): iterable {
		yield 'number' => [ '1', '31' ];
		yield 'no number' => [ 'abc', '30' ];
		yield 'negative number' => [ '-5', '30' ];
	}

	private function getPageList( string $offset ): string {
		$this->executeSpecialPage( [ 'offset' => $offset ], $this->newAnonymousUser() );
		$rdf = ob_get_contents();
		ob_clean();

		return $rdf;
	}

	public function testFormOffersRecursiveExportToAdministratorsIfTheWikiAllowsIt(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', true );

		$this->assertStringContainsString(
			'name="recursive"',
			$this->getForm( $this->newAdministrator() )
		);
	}

	public function testFormDoesNotOfferRecursiveExportToOtherUsers(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', true );

		$this->assertStringNotContainsString(
			'name="recursive"',
			$this->getForm( $this->newAnonymousUser() )
		);
	}

	public function testFormDoesNotOfferRecursiveExportIfTheWikiDoesNotAllowIt(): void {
		$this->setMwGlobals( 'smwgAllowRecursiveExport', false );

		$this->assertStringNotContainsString(
			'name="recursive"',
			$this->getForm( $this->newAdministrator() )
		);
	}

	private function newAdministrator(): User {
		return $this->getTestSysop()->getUser();
	}

	private function newAnonymousUser(): User {
		return $this->getServiceContainer()->getUserFactory()->newAnonymous();
	}

	/**
	 * @return string[] Titles in the order of the export
	 */
	private function getExportedPages( string $title, User $user, array $options ): array {
		$this->executeSpecialPage( [ 'page' => $title, 'backlinks' => '0' ] + $options, $user );
		// The special page sends the export instead of returning it. The buffer it ends up in is not the test's to close.
		$rdf = new SimpleXMLElement( ob_get_contents() );
		ob_clean();

		return array_map( 'strval', $rdf->xpath( '//rdfs:label' ) );
	}

	private function getForm( User $user ): string {
		return $this->executeSpecialPage( [], $user )->getOutput()->getHTML();
	}

	private function executeSpecialPage( array $parameters, User $user ): SpecialOWLExport {
		$context = new RequestContext();
		$context->setRequest( new FauxRequest( $parameters ) );
		$context->setUser( $user );

		$specialPage = new SpecialOWLExport();
		$specialPage->setContext( $context );
		$specialPage->execute( null );

		return $specialPage;
	}

}
