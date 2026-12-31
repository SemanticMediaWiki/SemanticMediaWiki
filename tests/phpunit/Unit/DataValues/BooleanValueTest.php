<?php

namespace SMW\Tests\Unit\DataValues;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\WikiPage;
use SMW\DataValues\BooleanValue;
use SMW\Localizer\Localizer;

/**
 * @covers \SMW\DataValues\BooleanValue
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class BooleanValueTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			BooleanValue::class,
			new BooleanValue()
		);
	}

	public function testGetBoolean() {
		$instance = new BooleanValue();

		$this->assertFalse(
			$instance->getBoolean()
		);

		$instance->setUserValue( 'true' );

		$this->assertTrue(
			$instance->getBoolean()
		);
	}

	public function testUnknownFormatDropsTheLabelsOfThePreviousFormat() {
		$instance = new BooleanValue();
		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'on,off' );

		$instance->setOutputFormat( 'unknown' );

		$this->assertNotSame( 'on', $instance->getLongWikiText() );
	}

	public function testFormatCanHaveAnEmptyLabel() {
		$instance = new BooleanValue();
		$instance->setUserValue( 'true' );

		$instance->setOutputFormat( ',no' );

		$this->assertSame( '', $instance->getLongWikiText() );
	}

	public function testParseUserValueOnSpecificPageContentLanguage() {
		$language = Localizer::getInstance()->getLanguage( 'qqx' );

		$title = $this->getMockBuilder( Title::class )
			->disableOriginalConstructor()
			->getMock();

		$title->expects( $this->once() )
			->method( 'getPageLanguage' )
			->willReturn( $language );

		$subject = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$subject->expects( $this->once() )
			->method( 'getTitle' )
			->willReturn( $title );

		$instance = new BooleanValue();

		$instance->setContextPage( $subject );
		$instance->setUserValue( '(smw_true_words)' );

		$this->assertTrue(
			$instance->getBoolean()
		);

		$this->assertIsString(

			$instance->getWikiValue()
		);
	}

	public function testGetShortWikiTextForLocalizedOutputFormat() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'LOCL@qqx' );

		$this->assertEquals(
			'(smw_true_words)',
			$instance->getShortWikiText()
		);
	}

	public function testGetShortHTMLTextForLocalizedOutputFormat() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'LOCL@qqx' );

		$this->assertEquals(
			'(smw_true_words)',
			$instance->getShortHTMLText()
		);
	}

	public function testGetLongWikiTextForLocalizedOutputFormat() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'LOCL@qqx' );

		$this->assertEquals(
			'(smw_true_words)',
			$instance->getLongWikiText()
		);
	}

	public function testGetLongWikiText_PlainFormatter() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( '-' );

		$this->assertEquals(
			'true',
			$instance->getLongWikiText()
		);
	}

	public function testGetLongWikiText_NumFormatter() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'num' );

		$this->assertSame(
			1,
			$instance->getLongWikiText()
		);

		$instance->setUserValue( 'false' );
		$instance->setOutputFormat( 'num' );

		$this->assertSame(
			0,
			$instance->getLongWikiText()
		);
	}

	public function testGetLongWikiText_TickFormatter() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'tick' );

		$this->assertEquals(
			'✓',
			$instance->getLongWikiText()
		);

		$instance->setUserValue( 'false' );
		$instance->setOutputFormat( 'tick' );

		$this->assertEquals(
			'✕',
			$instance->getLongWikiText()
		);
	}

	public function testGetLongWikiText_xFormatter() {
		$instance = new BooleanValue();

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'x' );

		$this->assertEquals(
			'<span style="font-family: sans-serif; ">X</span>',
			$instance->getLongWikiText()
		);

		$instance->setUserValue( 'false' );
		$instance->setOutputFormat( 'x' );

		$this->assertEquals(
			'&nbsp;',
			$instance->getLongWikiText()
		);
	}

	public function testRecognizeCanonicalForm() {
		$instance = new BooleanValue();
		$instance->setOption( BooleanValue::OPT_CONTENT_LANGUAGE, 'el' );

		$instance->setUserValue( 'true' );

		$this->assertEquals(
			'true',
			$instance->getShortWikiText()
		);
	}

	public function testUserLanguageOutputDefaultsToFalse() {
		$instance = new BooleanValue();
		$instance->setUserValue( 'true' );

		$this->assertFalse(
			$instance->hasUserLanguageOutput()
		);
	}

	public function testBareLocalizedOutputFormatRecordsUserLanguageOutput() {
		$instance = new BooleanValue();
		$instance->setOption( BooleanValue::OPT_USER_LANGUAGE, 'fr' );

		$instance->setUserValue( 'true' );

		// A bare LOCL format renders the caption in the viewer's interface
		// language, so the output is not cache-stable across languages.
		$instance->setOutputFormat( 'LOCL' );

		$this->assertTrue(
			$instance->hasUserLanguageOutput()
		);
	}

	public function testAnnotatedLocalizedOutputFormatDoesNotRecordUserLanguageOutput() {
		$instance = new BooleanValue();
		$instance->setOption( BooleanValue::OPT_USER_LANGUAGE, 'en' );

		$instance->setUserValue( 'true' );

		// An annotated LOCL format (`LOCL@fr`) renders a fixed language, so the
		// output is cache-stable across languages.
		$instance->setOutputFormat( 'LOCL@fr' );

		$this->assertFalse(
			$instance->hasUserLanguageOutput()
		);
	}

	public function testPlainOutputFormatDoesNotRecordUserLanguageOutput() {
		$instance = new BooleanValue();
		$instance->setOption( BooleanValue::OPT_USER_LANGUAGE, 'fr' );

		$instance->setUserValue( 'true' );
		$instance->setOutputFormat( 'tick' );

		$this->assertFalse(
			$instance->hasUserLanguageOutput()
		);
	}

}
