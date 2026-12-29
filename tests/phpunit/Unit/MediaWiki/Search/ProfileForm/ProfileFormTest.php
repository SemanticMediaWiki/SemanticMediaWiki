<?php

namespace SMW\Tests\Unit\MediaWiki\Search\ProfileForm;

use MediaWiki\Context\RequestContext;
use MediaWiki\Output\OutputPage;
use MediaWiki\Request\WebRequest;
use MediaWiki\Specials\SpecialSearch;
use MediaWiki\User\User;
use PHPUnit\Framework\TestCase;
use SMW\Formatters\Infolink;
use SMW\MediaWiki\Search\ExtendedSearchEngine;
use SMW\MediaWiki\Search\ProfileForm\ProfileForm;
use SMW\Store;
use SMW\Tests\TestEnvironment;

/**
 * @covers \SMW\MediaWiki\Search\ProfileForm\ProfileForm
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class ProfileFormTest extends TestCase {

	private $store;
	private $specialSearch;
	private $requestContext;
	private $outputPage;
	private $webRequest;
	private $user;
	private $stringValidator;

	protected function setUp(): void {
		$this->stringValidator = TestEnvironment::newValidatorFactory()->newStringValidator();

		$this->store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();

		$this->specialSearch = $this->getMockBuilder( SpecialSearch::class )
			->disableOriginalConstructor()
			->getMock();

		$this->outputPage = $this->getMockBuilder( OutputPage::class )
			->disableOriginalConstructor()
			->getMock();

		$this->webRequest = $this->getMockBuilder( WebRequest::class )
			->disableOriginalConstructor()
			->getMock();

		$this->user = $this->getMockBuilder( User::class )
			->disableOriginalConstructor()
			->getMock();

		$this->requestContext = $this->getMockBuilder( RequestContext::class )
			->disableOriginalConstructor()
			->getMock();

		$this->requestContext->expects( $this->any() )
			->method( 'getOutput' )
			->willReturn( $this->outputPage );

		$this->requestContext->expects( $this->any() )
			->method( 'getRequest' )
			->willReturn( $this->webRequest );

		$this->requestContext->expects( $this->any() )
			->method( 'getUser' )
			->willReturn( $this->user );
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			ProfileForm::class,
			new ProfileForm( $this->store, $this->specialSearch )
		);
	}

	public function testIsValidProfile() {
		$this->assertFalse(
			ProfileForm::isValidProfile( 'foo' )
		);
	}

	public function testAddProfile() {
		$profile = [];
		$options = [
			'default_namespaces' => []
		];

		ProfileForm::addProfile( SMW_SPECIAL_SEARCHTYPE, $profile, $options );

		$this->assertArrayHasKey(
			'smw',
			$profile
		);
	}

	public function testAddProfileForExtendedSearchEngineClassName() {
		$profile = [];
		$options = [
			'default_namespaces' => []
		];

		ProfileForm::addProfile( ExtendedSearchEngine::class, $profile, $options );

		$this->assertArrayHasKey(
			'smw',
			$profile
		);
	}

	public function testAddProfileIsSkippedForNonSmwSearchType() {
		$profile = [];
		$options = [
			'default_namespaces' => []
		];

		ProfileForm::addProfile( 'SearchMySQL', $profile, $options );

		$this->assertArrayNotHasKey(
			'smw',
			$profile
		);
	}

	public function testBuildForm() {
		$form = '';
		$opts = [];

		$this->store->expects( $this->any() )
			->method( 'getPropertySubjects' )
			->willReturn( [] );

		$searchEngine = $this->getMockBuilder( ExtendedSearchEngine::class )
			->disableOriginalConstructor()
			->getMock();

		$searchEngine->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( [] );

		$this->specialSearch->expects( $this->any() )
			->method( 'getSearchEngine' )
			->willReturn( $searchEngine );

		$this->specialSearch->expects( $this->any() )
			->method( 'getNamespaces' )
			->willReturn( [] );

		$this->specialSearch->expects( $this->any() )
			->method( 'getUser' )
			->willReturn( $this->user );

		$this->specialSearch->expects( $this->any() )
			->method( 'getContext' )
			->willReturn( $this->requestContext );

		$instance = new ProfileForm(
			$this->store,
			$this->specialSearch
		);

		$instance->buildForm( $form, $opts );

		$expected = [
			'<fieldset id="smw-searchoptions">',
			'<input type="hidden" name="ns-list">',
			'<div class="smw-search-options">',
			'<div class="smw-search-sort"><button type="button" id="smw-search-sort" class="smw-selectmenu-button is-disabled" name="sort"',
		];

		// MW 1.39-1.40 produces self-closing tag, which is invalid HTML
		$actual = str_replace( '/>', '>', $form );

		$this->stringValidator->assertThatStringContains(
			$expected,
			$actual
		);
	}

	public function testGetPrefixMap() {
		$data = [
			'term_parser' => [
				'prefix' => [
					'Foo' => []
				]
			]
		];

		$map = ProfileForm::getPrefixMap( $data );

		$this->assertArrayHasKey(
			'Foo',
			$map
		);
	}

	public function testScriptBearingQueryStringIsEscapedInExtendedProfileSheet() {
		$form = $this->buildExtendedProfileFormForQueryString( '[[~~*Has text <script>alert(1)</script>*]]' );

		$this->assertStringNotContainsString(
			'<script',
			$form
		);

		$this->assertStringContainsString(
			'&lt;script',
			$form
		);
	}

	public function testBenignQueryStringIsPreservedInExtendedProfileSheet() {
		$form = $this->buildExtendedProfileFormForQueryString( '[[~~*Has text foo*]]' );

		$this->assertStringContainsString(
			'<pre>[[~~*Has text foo*]]</pre>',
			$form
		);
	}

	public function testAvailableFormsLinkSearchesForTheStoredSchemaType() {
		$form = $this->buildExtendedProfileFormForQueryString( '[[~~*Has text foo*]]' );

		$this->assertStringContainsString(
			'property=Schema+type&amp;value=SEARCH_FORM_SCHEMA',
			$form
		);
	}

	private function buildExtendedProfileFormForQueryString( string $queryString ): string {
		$this->store->expects( $this->any() )
			->method( 'getPropertySubjects' )
			->willReturn( [] );

		$queryLink = $this->getMockBuilder( Infolink::class )
			->disableOriginalConstructor()
			->getMock();

		$queryLink->expects( $this->any() )
			->method( 'getHTML' )
			->willReturn( '<a href="#">query</a>' );

		$searchEngine = $this->getMockBuilder( ExtendedSearchEngine::class )
			->disableOriginalConstructor()
			->getMock();

		$searchEngine->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( [] );

		$searchEngine->expects( $this->any() )
			->method( 'getQueryString' )
			->willReturn( $queryString );

		$searchEngine->expects( $this->any() )
			->method( 'getQueryLink' )
			->willReturn( $queryLink );

		$this->specialSearch->expects( $this->any() )
			->method( 'getSearchEngine' )
			->willReturn( $searchEngine );

		$this->specialSearch->expects( $this->any() )
			->method( 'getNamespaces' )
			->willReturn( [] );

		$this->specialSearch->expects( $this->any() )
			->method( 'getUser' )
			->willReturn( $this->user );

		$this->specialSearch->expects( $this->any() )
			->method( 'getContext' )
			->willReturn( $this->requestContext );

		$form = '';

		( new ProfileForm( $this->store, $this->specialSearch ) )->buildForm( $form );

		return $form;
	}

}
