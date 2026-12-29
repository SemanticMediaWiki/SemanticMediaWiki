<?php

namespace SMW\Tests\Unit\DataValues\ValueFormatters;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SMW\DataValues\NumberValue;
use SMW\DataValues\TemperatureValue;
use SMW\DataValues\ValueFormatters\NumberValueFormatter;

/**
 * @covers \SMW\DataValues\ValueFormatters\NumberValueFormatter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 2.4
 *
 * @author mwjames
 */
class NumberValueFormatterTest extends TestCase {

	public function testCanConstruct() {
		$this->assertInstanceOf(
			NumberValueFormatter::class,
			new NumberValueFormatter()
		);
	}

	public function testIsFormatterForValidation() {
		$numberValue = $this->getMockBuilder( NumberValue::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new NumberValueFormatter();

		$this->assertTrue(
			$instance->isFormatterFor( $numberValue )
		);
	}

	/**
	 * @dataProvider numberValueProvider
	 */
	public function testNumberFormat( $numberUserValue, $type, $linker, $expected ) {
		$numberValue = new NumberValue( '_num' );
		$numberValue->setUserValue( $numberUserValue );

		$numberValue->setOption( 'user.language', 'en' );
		$numberValue->setOption( 'content.language', 'en' );

		$instance = new NumberValueFormatter( $numberValue );

		$this->assertEquals(
			$expected,
			$instance->format( $type, $linker )
		);
	}

	/**
	 * @dataProvider temperaturValueProvider
	 */
	public function testTemperaturFormat( $numberUserValue, $type, $linker, $expected ) {
		$temperatureValue = new TemperatureValue( '_num' );
		$temperatureValue->setUserValue( $numberUserValue );

		$temperatureValue->setOption( 'user.language', 'en' );
		$temperatureValue->setOption( 'content.language', 'en' );

		$instance = new NumberValueFormatter( $temperatureValue );

		$this->assertEquals(
			$expected,
			$instance->format( $type, $linker )
		);
	}

	public function testUserLanguageOutputDefaultsToFalse() {
		$numberValue = new NumberValue( '_num' );

		$this->assertFalse(
			$numberValue->hasUserLanguageOutput()
		);
	}

	public function testShortFormatWithConversionTooltipRecordsUserLanguageOutput() {
		$temperatureValue = new TemperatureValue( '_num' );
		$temperatureValue->setUserValue( '100 K' );
		$temperatureValue->setOption( 'user.language', 'en' );
		$temperatureValue->setOption( 'content.language', 'en' );

		$instance = new NumberValueFormatter( $temperatureValue );

		// The short format with a linker renders a localized unit-conversion
		// tooltip, which depends on the viewer's interface language.
		$instance->format( NumberValueFormatter::WIKI_SHORT, 'notNull' );

		$this->assertTrue(
			$temperatureValue->hasUserLanguageOutput()
		);
	}

	public function testShortFormatWithoutLinkerDoesNotRecordUserLanguageOutput() {
		$temperatureValue = new TemperatureValue( '_num' );
		$temperatureValue->setUserValue( '100 K' );
		$temperatureValue->setOption( 'user.language', 'en' );
		$temperatureValue->setOption( 'content.language', 'en' );

		$instance = new NumberValueFormatter( $temperatureValue );

		// Without a linker no tooltip is produced; the content-language
		// caption is returned, so no user-language output is recorded.
		$instance->format( NumberValueFormatter::WIKI_SHORT, null );

		$this->assertFalse(
			$temperatureValue->hasUserLanguageOutput()
		);
	}

	public function testPlainNumberShortFormatDoesNotRecordUserLanguageOutput() {
		$numberValue = new NumberValue( '_num' );
		$numberValue->setUserValue( '100' );
		$numberValue->setOption( 'user.language', 'en' );
		$numberValue->setOption( 'content.language', 'en' );

		$instance = new NumberValueFormatter( $numberValue );

		// A plain number without unit conversions has no tooltip, so the
		// rendered output is content-language and cache-stable.
		$instance->format( NumberValueFormatter::WIKI_SHORT, 'notNull' );

		$this->assertFalse(
			$numberValue->hasUserLanguageOutput()
		);
	}

	public function testTryToFormatOnMissingDataValueThrowsException() {
		$instance = new NumberValueFormatter();

		$this->expectException( RuntimeException::class );
		$instance->format( NumberValueFormatter::VALUE );
	}

	public function testTryToFormatWithUnknownType() {
		$numberValue = $this->getMockBuilder( NumberValue::class )
			->disableOriginalConstructor()
			->getMock();

		$instance = new NumberValueFormatter( $numberValue );

		$this->assertEquals(
			'UNKNOWN',
			$instance->format( 'Foo' )
		);
	}

	public function numberValueProvider() {
		$provider['v.1'] = [
			'foo',
			NumberValueFormatter::VALUE,
			null,
			'error'
		];

		$provider['v.2'] = [
			100,
			NumberValueFormatter::VALUE,
			null,
			100
		];

		$provider['v.3'] = [
			0.222,
			NumberValueFormatter::VALUE,
			null,
			0.222
		];

		$provider['ws.1'] = [
			100,
			NumberValueFormatter::WIKI_SHORT,
			null,
			100
		];

		$provider['ws.2'] = [
			100,
			NumberValueFormatter::WIKI_SHORT,
			'notNull',
			100
		];

		$provider['hs.1'] = [
			100,
			NumberValueFormatter::HTML_SHORT,
			null,
			100
		];

		$provider['wl.1'] = [
			100,
			NumberValueFormatter::WIKI_LONG,
			null,
			100
		];

		$provider['wl.2'] = [
			100,
			NumberValueFormatter::WIKI_LONG,
			'notNull',
			100
		];

		$provider['hl.1'] = [
			100,
			NumberValueFormatter::HTML_LONG,
			null,
			100
		];

		return $provider;
	}

	public function temperaturValueProvider() {
		$provider['v.1'] = [
			'100 K',
			NumberValueFormatter::VALUE,
			null,
			'100 K'
		];

		$provider['ws.1'] = [
			'100 K',
			NumberValueFormatter::WIKI_SHORT,
			null,
			'100 K'
		];

		$provider['ws.2'] = [
			'100 K',
			NumberValueFormatter::WIKI_SHORT,
			'notNull',
			'<span class="smw-highlighter" data-type="3" data-state="inline" data-title="Unit conversion" title="-173.15 °C -279.67 °F 180 °R ">' .
			'<span class="smwtext">100 K</span>' .
			'<span class="smwttcontent">-173.15&#160;°C &lt;br /&gt;-279.67&#160;°F &lt;br /&gt;180&#160;°R &lt;br /&gt;</span></span>'
		];

		$provider['wl.1'] = [
			'100 K',
			NumberValueFormatter::WIKI_LONG,
			null,
			'100&#160;K (-173.15&#160;°C, -279.67&#160;°F, 180&#160;°R)'
		];

		$provider['wl.2'] = [
			'100 K',
			NumberValueFormatter::WIKI_LONG,
			'notNull',
			'100&#160;K (-173.15&#160;°C, -279.67&#160;°F, 180&#160;°R)'
		];

		return $provider;
	}

}
