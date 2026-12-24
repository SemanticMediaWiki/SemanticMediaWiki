<?php

namespace SMW\Tests\Integration\SQLStore\QueryEngine\Fulltext;

use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Tests\SMWIntegrationTestCase;
use SMW\Tests\TestEnvironment;
use SMW\Tests\Utils\FulltextRebuildFixtureTrait;

/**
 * Needs the database and the job queue: the behaviour is what the index holds
 * for a page after another page, which it refers to, was edited or moved.
 *
 * @covers \SMW\SQLStore\QueryEngine\Fulltext\ReferenceChangeUpdater
 * @covers \SMW\SQLStore\EntityStore\EntityIdManager
 * @covers \SMW\SQLStore\EntityStore\IdChanger
 * @covers \SMW\MediaWiki\Jobs\FulltextSearchTableUpdateJob
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 */
class ReferenceChangeUpdaterTest extends SMWIntegrationTestCase {

	use FulltextRebuildFixtureTrait;

	protected function setUp(): void {
		parent::setUp();

		$this->enableFulltextSearch();
		$this->testEnvironment->addConfiguration(
			'smwgFulltextSearchIndexableDataTypes',
			[ 'blob', 'uri', 'wikipage' ]
		);

		$this->save( 'Property:Reference change page', '[[Has type::Page]]' );
	}

	public function testRedirectedValueIsIndexedAsItsTarget(): void {
		$this->save( 'Redirecttarget', 'Target' );
		$this->save( 'Redirectsource', 'Source' );
		$this->save( 'Redirect value user', '[[Reference change page::Redirectsource]] [[Reference change page::Unrelated]]' );
		$this->assertSame( 'redirectsource unrelated', $this->indexedText( 'Redirect value user' ) );

		$this->save( 'Redirectsource', '#REDIRECT [[Redirecttarget]]' );

		$this->assertSame( 'redirecttarget unrelated', $this->indexedText( 'Redirect value user' ) );
	}

	public function testRedirectedValueOfASubobjectIsIndexedAsItsTarget(): void {
		$this->save( 'Partredirectsource', 'Source' );
		$this->save( 'Redirect part user', '{{#subobject:Part|Reference change page=Partredirectsource}}' );

		$this->save( 'Partredirectsource', '#REDIRECT [[Partredirecttarget]]' );

		$this->assertSame( 'partredirecttarget', $this->indexedText( 'Redirect part user', 'Part' ) );
	}

	public function testValueOfARedirectedPropertyIsIndexedForItsTarget(): void {
		$this->save( 'Property:Reference change old text', '[[Has type::Text]]' );
		$this->save( 'Property:Reference change new text', '[[Has type::Text]]' );
		$this->save( 'Redirected property user', '[[Reference change old text::someword]]' );

		$this->save( 'Property:Reference change old text', '#REDIRECT [[Property:Reference change new text]]' );

		$this->assertSame(
			'someword',
			$this->indexedText( 'Redirected property user', '', 'Reference change new text' )
		);
	}

	/**
	 * @dataProvider moveTargetProvider
	 */
	public function testMovedValueIsIndexedWithItsNewTitle( string $from, string $to, string $otherText ): void {
		$this->save( $from, 'Moved' );
		$this->save( "$from user", "[[Reference change page::$from]]" );
		$this->save( "$from other", $otherText );

		$this->assertStatusGood(
			MediaWikiServices::getInstance()->getMovePageFactory()
				->newMovePage( Title::newFromText( $from ), Title::newFromText( $to ) )
				->move( $this->getTestSysop()->getUser() )
		);
		$this->runUpdatesAndJobs();

		$this->assertSame( strtolower( $to ), $this->indexedText( "$from user" ) );
	}

	public static function moveTargetProvider(): iterable {
		yield 'new title is unknown' => [ 'Movedfrom', 'Movedto', 'No value' ];
		yield 'new title is a value already' => [ 'Movedfromknown', 'Movedtoknown', '[[Reference change page::Movedtoknown]]' ];
	}

	public function testValueWithAChangedSortKeyIsIndexedWithIt(): void {
		$this->save( 'Sorted value', 'Default sort key' );
		$this->save( 'Sorted value user', '[[Reference change page::Sorted value]]' );

		$this->save( 'Sorted value', '{{DEFAULTSORT:Changedsortkey}}' );

		$this->assertSame( 'changedsortkey', $this->indexedText( 'Sorted value user' ) );
	}

	public function testEntryOfASubjectThatGetsANewIdMovesToIt(): void {
		$this->save( 'Renumbered', '[[Reference change page::Somevalue]]' );
		$subject = new WikiPage( 'Renumbered', NS_MAIN );
		$pid = $this->propertyId( 'Reference change page' );
		$oldId = $this->getStore()->getObjectIds()->getId( $subject );

		$this->getStore()->getObjectIds()->moveSMWPageID( $oldId );
		$this->runJobs( [ 'minJobs' => 0 ], [ 'type' => 'smw.fulltextSearchTableUpdate' ] );

		$this->assertSame(
			[ 'old id' => false, 'new id' => 'somevalue' ],
			[
				'old id' => $this->readIndexEntry( $oldId, $pid ),
				'new id' => $this->readIndexEntry( $this->getStore()->getObjectIds()->getId( $subject ), $pid )
			]
		);
	}

	private function save( string $page, string $text ): void {
		$this->editPage( $page, $text );
		$this->runUpdatesAndJobs();
	}

	private function runUpdatesAndJobs(): void {
		TestEnvironment::executePendingDeferredUpdates();
		$this->runJobs( [ 'minJobs' => 0 ] );
	}

	private function indexedText( string $page, string $subobject = '', string $property = 'Reference change page' ): string|false {
		$subject = new WikiPage( str_replace( ' ', '_', $page ), NS_MAIN, '', $subobject );

		return $this->readIndexEntry( $this->getStore()->getObjectIds()->getId( $subject ), $this->propertyId( $property ) );
	}

	private function propertyId( string $label ): int {
		return $this->getStore()->getObjectIds()->getSMWPropertyID( Property::newFromUserLabel( $label ) );
	}

}
