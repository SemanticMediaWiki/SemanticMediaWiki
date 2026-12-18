<?php

namespace SMW\Tests\Unit;

use ParamProcessor\ParamDefinition;
use PHPUnit\Framework\TestCase;
use SMW\ParameterListDocBuilder;
use SMW\Tests\Utils\UtilityFactory;
use SMW\Tests\Utils\Validators\StringValidator;

/**
 * @covers SMW\ParameterListDocBuilder
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @author Jeroen De Dauw < jeroendedauw@gmail.com >
 */
class ParameterListDocBuilderTest extends TestCase {

	/**
	 * @var ParameterListDocBuilder
	 */
	private $builder;

	/**
	 * @var StringValidator
	 */
	private $stringValidator;

	protected function setUp(): void {
		parent::setUp();

		$this->stringValidator = UtilityFactory::getInstance()->newValidatorFactory()->newStringValidator();

		$this->builder = new ParameterListDocBuilder( static function ( $key ) {
			return "($key)";
		} );
	}

	public function testGivenNoParameters_noTableIsReturned() {
		$wikiText = $this->builder->getParameterTable( [] );

		$this->assertSame(
			'',
			$wikiText
		);
	}

	public function testGivenMinimalParameter_defaultIsRequired() {
		$wikiText = $this->builder->getParameterTable( [
			new ParamDefinition( 'number', 'length' )
		] );

		$expected = [
			'{| class="smwtable-clean doctable sortable"',
			'!(smw-validator-describe-header-parameter)',
			'!(smw-validator-describe-header-type)',
			'!(smw-validator-describe-header-default)',
			'!(smw-validator-describe-header-description)',
			'|-',
			'|length',
			'|(smw-validator-type-number)',
			"|''(smw-validator-describe-required)''",
			'|',
			'|}'
		];

		$this->stringValidator->assertThatStringContains(
			$expected,
			$wikiText
		);
	}

	public function testGivenParameterWithDefault_defaultIsListed() {
		$wikiText = $this->builder->getParameterTable( [
			new ParamDefinition( 'number', 'length', 42 )
		] );

		$expected = [
			'{| class="smwtable-clean doctable sortable"',
			'!(smw-validator-describe-header-parameter)',
			'!(smw-validator-describe-header-type)',
			'!(smw-validator-describe-header-default)',
			'!(smw-validator-describe-header-description)',
			'|-',
			'|length',
			'|(smw-validator-type-number)',
			"|42",
			'|',
			'|}'
		];

		$this->stringValidator->assertThatStringContains(
			$expected,
			$wikiText
		);
	}

	public function testGivenParameterWithAliases_aliasesAreListed() {
		$paramWithAliases = new ParamDefinition( 'number', 'param-with-alias' );
		$paramWithAliases->addAliases( 'first-alias', 'second-alias' );

		$paramWithoutAliases = new ParamDefinition( 'string', 'no-aliases' );

		$wikiText = $this->builder->getParameterTable( [ $paramWithAliases, $paramWithoutAliases ] );

		$expected = [
			'{| class="smwtable-clean doctable sortable"',
			'!(smw-validator-describe-header-parameter)',
			'!(smw-validator-describe-header-aliases)',
			'!(smw-validator-describe-header-type)',
			'!(smw-validator-describe-header-default)',
			'!(smw-validator-describe-header-description)',
			'|-',
			'|param-with-alias',
			'|first-alias, second-alias',
			'|(smw-validator-type-number)',
			"|''(smw-validator-describe-required)''",
			'|',
			'|-',
			'|no-aliases',
			'| -',
			'|(smw-validator-type-string)',
			"|''(smw-validator-describe-required)''",
			'|',
			'|}'
		];

		$this->stringValidator->assertThatStringContains(
			$expected,
			$wikiText
		);
	}

	public function testGivenBooleanParameter_defaultIsListedAsString() {
		$wikiText = $this->builder->getParameterTable( [
			new ParamDefinition( 'boolean', 'awesome', true )
		] );

		$expected = [
			'{| class="smwtable-clean doctable sortable"',
			'!(smw-validator-describe-header-parameter)',
			'!(smw-validator-describe-header-type)',
			'!(smw-validator-describe-header-default)',
			'!(smw-validator-describe-header-description)',
			'|-',
			'|awesome',
			'|(smw-validator-type-boolean)',
			"|yes",
			'|',
			'|}'
		];

		$this->stringValidator->assertThatStringContains(
			$expected,
			$wikiText
		);
	}

	public function testGivenParameterWithoutDescription_noDescriptionMessageIsListed() {
		$wikiText = $this->builder->getParameterTable( [
			new ParamDefinition( 'string', 'undescribed' )
		] );

		$this->assertStringContainsString( '(smw-validator-message-nodesc)', $wikiText );
	}

	public function testGivenParameterWithDescription_itsMessageIsListed() {
		$wikiText = $this->builder->getParameterTable( [
			new ParamDefinition( 'string', 'described', null, 'smw-paramdesc-described' )
		] );

		$this->assertStringContainsString( '(smw-paramdesc-described)', $wikiText );
	}

}
