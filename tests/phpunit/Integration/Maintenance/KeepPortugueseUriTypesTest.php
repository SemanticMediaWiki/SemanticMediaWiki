<?php

namespace SMW\Tests\Integration\Maintenance;

use MediaWiki\Title\Title;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DataTypeRegistry;
use SMW\DataValueFactory;
use SMW\DataValues\TypesValue;
use SMW\Localizer\Localizer;
use SMW\Maintenance\keepPortugueseUriTypes;
use SMW\PropertyRegistry;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Runs the script against the database of a Portuguese wiki, because it compares the stored type of each property
 * with the type its page parses to.
 *
 * @covers \SMW\Maintenance\keepPortugueseUriTypes
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 7.4.2
 */
class KeepPortugueseUriTypesTest extends SMWIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->setService( 'ContentLanguage', $this->getServiceContainer()->getLanguageFactory()->getLanguage( 'pt' ) );
		$this->clearLanguageDependentLookups();
	}

	protected function tearDown(): void {
		$this->clearLanguageDependentLookups();

		parent::tearDown();
	}

	/**
	 * @dataProvider declarationProvider
	 */
	public function testApplyRewritesTypeNameToNameWithItsFormerMeaning(
		string $declaration,
		string $storedTypeId,
		string $expectedDeclaration
	): void {
		$title = $this->createPropertyWithStoredType( $this->dataName(), $declaration, $storedTypeId );

		$this->runScript( [ 'apply' => true ] );

		$this->assertSame( $expectedDeclaration, $this->fetchText( $title ) );
	}

	public static function declarationProvider(): iterable {
		yield 'URI, which meant Annotation URI' => [
			'[[Possui tipo::URI]]',
			'_anu',
			'[[Possui tipo::Anotação de URI]]'
		];

		yield 'Anotação de URI, which meant URL' => [
			'[[Possui tipo::Anotação de URI]]',
			'_uri',
			'[[Possui tipo::URL]]'
		];

		yield 'English property name and lowercase type name' => [
			'[[Has type::uri]]',
			'_anu',
			'[[Has type::Anotação de URI]]'
		];

		yield 'Other property with the same value' => [
			'[[Possui tipo::URI]], [[Descrição::URI]]',
			'_anu',
			'[[Possui tipo::Anotação de URI]], [[Descrição::URI]]'
		];

		yield 'Underscores and a caption' => [
			'Tipo: [[possui_tipo::Anotação_de_URI|URL]].',
			'_uri',
			'Tipo: [[possui_tipo::URL|URL]].'
		];

		yield 'Set parser function' => [
			'{{#set: Possui tipo = URI }}',
			'_anu',
			'{{#set: Possui tipo = Anotação de URI }}'
		];
	}

	/**
	 * @dataProvider reportProvider
	 */
	public function testReportsPropertyThatCanBeRewritten( array $options, string $expectedOutcome ): void {
		$title = $this->createPropertyWithStoredType( $this->dataName(), '[[Possui tipo::URI]]', '_anu' );

		$output = $this->runScript( $options );

		$this->assertStringContainsString(
			$title->getPrefixedText() . ': Anotação de URI now, URL after re-parsing. ' . $expectedOutcome,
			$output
		);
	}

	public static function reportProvider(): iterable {
		yield 'Dry run' => [ [], 'Can be rewritten.' ];
		yield 'Apply' => [ [ 'apply' => true ], 'Rewritten.' ];
	}

	public function testDryRunLeavesPageUnchanged(): void {
		$title = $this->createPropertyWithStoredType( 'Unchanged', '[[Possui tipo::URI]]', '_anu' );

		$this->runScript( [] );

		$this->assertSame( '[[Possui tipo::URI]]', $this->fetchText( $title ) );
	}

	public function testReportsTemplatedDeclarationForManualEditing(): void {
		$title = $this->createPropertyWithStoredType( 'Templated and reported', $this->useTypeTemplate( 'URI' ), '_anu' );

		$output = $this->runScript( [ 'apply' => true ] );

		$this->assertStringContainsString(
			$title->getPrefixedText() . ': Anotação de URI now, URL after re-parsing. Edit manually.',
			$output
		);
	}

	public function testApplyLeavesTemplatedDeclarationUnchanged(): void {
		$title = $this->createPropertyWithStoredType( 'Templated and unchanged', $this->useTypeTemplate( 'URI' ), '_anu' );

		$this->runScript( [ 'apply' => true ] );

		$this->assertSame( '{{Tipo|URI}}', $this->fetchText( $title ) );
	}

	public function testApplyLeavesPageUnchangedWhenRewriteWouldNotKeepType(): void {
		$text = '<!-- [[Possui tipo::URI]] -->' . $this->useTypeTemplate( 'URI' );
		$title = $this->createPropertyWithStoredType( 'Commented out', $text, '_anu' );

		$this->runScript( [ 'apply' => true ] );

		$this->assertSame( $text, $this->fetchText( $title ) );
	}

	public function testDoesNotReportPropertyThatKeepsItsType(): void {
		$title = $this->createPropertyWithStoredType( 'Unaffected', '[[Possui tipo::Annotation URI]]', '_anu' );

		$output = $this->runScript( [] );

		$this->assertStringNotContainsString( $title->getPrefixedText(), $output );
	}

	private function clearLanguageDependentLookups(): void {
		Localizer::clear();
		DataTypeRegistry::clear();
		PropertyRegistry::clear();
		DataValueFactory::getInstance()->clear();
	}

	/**
	 * Saves the page, then stores the type that the declaration had before the Portuguese names changed meaning
	 */
	private function createPropertyWithStoredType( string $name, string $text, string $storedTypeId ): Title {
		$title = Title::makeTitle( SMW_NS_PROPERTY, $name );
		$this->createPage( $title, $text );

		$semanticData = new SemanticData( WikiPage::newFromTitle( $title ) );
		$semanticData->addPropertyObjectValue(
			new Property( '_TYPE' ),
			TypesValue::getTypeUriFromTypeId( $storedTypeId )
		);

		$this->getStore()->updateData( $semanticData );

		return $title;
	}

	/**
	 * @return string Text that declares the type through a template
	 */
	private function useTypeTemplate( string $typeName ): string {
		$this->createPage( Title::makeTitle( NS_TEMPLATE, 'Tipo' ), '[[Possui tipo::{{{1}}}]]' );

		return '{{Tipo|' . $typeName . '}}';
	}

	private function createPage( Title $title, string $text ): void {
		$this->testEnvironment->getUtilityFactory()->newPageCreator()->createPage( $title, $text );
	}

	private function fetchText( Title $title ): string {
		return $this->getServiceContainer()->getWikiPageFactory()->newFromTitle( $title )->getContent()->serialize();
	}

	private function runScript( array $options ): string {
		$maintenanceRunner = $this->testEnvironment->getUtilityFactory()->newRunnerFactory()->newMaintenanceRunner(
			keepPortugueseUriTypes::class
		);

		$maintenanceRunner->setOptions( $options );
		$maintenanceRunner->run();

		return $maintenanceRunner->getOutput();
	}

}
