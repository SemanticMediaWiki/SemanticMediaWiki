<?php

namespace SMW\Tests\Unit\MediaWiki;

use MediaWiki\Content\WikitextContent;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Permissions\RestrictionStore;
use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\MediaWiki\PageCompleter;
use SMW\NamespaceExaminer;
use SMW\Services\ServicesFactory;
use SMW\Settings;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \SMW\MediaWiki\PageCompleter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 */
class PageCompleterTest extends TestCase {

	public function testParsoidBehaviourSwitchGoesToTheFactboxInsteadOfThePageProperties() {
		$parserOutput = new ParserOutput();
		$parserOutput->setUnsortedPageProperty( 'SMW_NOFACTBOX' );

		$this->completeParsoidOutput( $parserOutput, $this->createStub( HookContainer::class ) );

		$this->assertSame( [ 'SMW_NOFACTBOX' ], $parserOutput->getExtensionData( 'smwmagicwords' ) );
		$this->assertNull( $parserOutput->getPageProperty( 'SMW_NOFACTBOX' ) );
	}

	public function testParsoidBehaviourSwitchThatAnExtensionAddsGoesToTheFactbox() {
		$hookContainer = $this->createStub( HookContainer::class );
		$hookContainer->method( 'run' )->willReturnCallback( static function ( string $hook, array $args ) {
			$args[0][] = 'EXTENSION_SWITCH';
			return true;
		} );
		$parserOutput = new ParserOutput();
		$parserOutput->setUnsortedPageProperty( 'EXTENSION_SWITCH' );

		$this->completeParsoidOutput( $parserOutput, $hookContainer );

		$this->assertSame( [ 'EXTENSION_SWITCH' ], $parserOutput->getExtensionData( 'smwmagicwords' ) );
	}

	private function completeParsoidOutput( ParserOutput $parserOutput, HookContainer $hookContainer ): void {
		$pageCompleter = new PageCompleter(
			$this->createStub( NamespaceExaminer::class ),
			new HashBagOStuff(),
			$this->createStub( ServicesFactory::class ),
			$hookContainer,
			$this->createStub( Settings::class ),
			$this->createStub( RestrictionStore::class )
		);

		$pageCompleter->completeParsoidOutput(
			Title::makeTitle( NS_MAIN, 'PageCompleterTest' ),
			new WikitextContent( '' ),
			$parserOutput,
			false
		);
	}

}
