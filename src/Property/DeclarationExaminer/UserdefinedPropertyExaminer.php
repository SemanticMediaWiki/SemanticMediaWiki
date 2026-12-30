<?php

namespace SMW\Property\DeclarationExaminer;

use MediaWiki\Registration\ExtensionRegistry;
use SMW\DataItems\DataItem;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataTypeRegistry;
use SMW\DataValues\MonolingualTextValue;
use SMW\Localizer\Message;
use SMW\Property\Annotators\MandatoryTypePropertyAnnotator;
use SMW\Property\DeclarationExaminer as IDeclarationExaminer;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class UserdefinedPropertyExaminer extends DeclarationExaminer {

	/**
	 * @since 3.1
	 */
	public function __construct(
		IDeclarationExaminer $declarationExaminer,
		private readonly Store $store,
	) {
		$this->declarationExaminer = $declarationExaminer;
	}

	/**
	 * @see DeclarationExaminer::validate
	 *
	 * {@inheritDoc}
	 */
	protected function validate( Property $property ): void {
		if ( !$property->isUserDefined() ) {
			return;
		}

		$type = $property->findPropertyValueType();

		$this->checkMessages( $property );

		$this->checkRecordType( $type, $property );
		$this->checkExternalIdentifierType( $type, $property );
		$this->checkGeoType( $type, $property );
		$this->checkImportedVocabType( $property );
		$this->checkSubpropertyParentType( $type, $property );
	}

	private function checkMessages( Property $property ): void {
		$label = $property->getLabel();

		if ( $this->store->getPropertyTableInfoFetcher()->isFixedTableProperty( $property ) ) {
			$this->messages[] = [ 'info', 'smw-property-userdefined-fixedtable', $label ];
		}

		if ( Message::exists( 'smw-property-introductory-message-user' ) ) {
			$this->messages[] = [ 'info', 'smw-property-introductory-message-user', $label ];
		}
	}

	private function checkRecordType( string $type, Property $property ): void {
		if ( !DataTypeRegistry::getInstance()->isRecordType( $type ) ) {
			return;
		}

		$type = $property->findPropertyValueType();

		if ( $type === MonolingualTextValue::TYPE_ID ) {
			return;
		}

		$semanticData = $this->getSemanticData();
		$prop = new Property( $type );
		$pv = $semanticData->getPropertyValues( new Property( '_LIST' ) );

		// #3522
		// Multiple `Has fields`
		if ( count( $pv ) > 1 ) {
			$this->messages[] = [
				'error',
				'smw-property-req-violation-multiple-fields',
				$property->getLabel(),
				$prop->getCanonicalLabel()
			];
		}

		// No `Has fields`
		if ( count( $pv ) == 0 ) {
			$this->messages[] = [
				'error',
				'smw-property-req-violation-missing-fields',
				$property->getLabel(),
				$prop->getCanonicalLabel()
			];
		}
	}

	private function checkExternalIdentifierType( string $type, Property $property ): void {
		if ( $type !== '_eid' ) {
			return;
		}

		$semanticData = $this->getSemanticData();

		// A violation occurs when the External Identifier typed property does
		// not declare a `External formatter URI` declaration.
		if ( $semanticData->hasProperty( new Property( '_PEFU' ) ) ) {
			return;
		}

		$this->messages[] = [
			'error',
			'smw-property-req-violation-missing-formatter-uri',
			$property->getLabel()
		];
	}

	private function checkGeoType( string $type, Property $property ): void {
		if ( $type !== '_geo' ) {
			return;
		}

		if ( ExtensionRegistry::getInstance()->isLoaded( 'Maps' ) ) {
			return;
		}

		$this->messages[] = [
			'error',
			'smw-property-req-violation-missing-maps-extension',
			$property->getLabel()
		];
	}

	private function checkImportedVocabType( Property $property ): void {
		$semanticData = $this->getSemanticData();

		if ( !$semanticData->hasProperty( new Property( '_IMPO' ) ) ) {
			return;
		}

		if ( !$semanticData->getOption( MandatoryTypePropertyAnnotator::IMPO_REMOVED_TYPE ) ) {
			return;
		}

		$typeValues = $semanticData->getPropertyValues(
			new Property( '_TYPE' )
		);

		$dataItem = $semanticData->getOption(
			MandatoryTypePropertyAnnotator::IMPO_REMOVED_TYPE
		);

		// A violation occurs when the `Imported from` property detects an
		// incompatible `Has type` declaration.
		if ( $dataItem instanceof DataItem && end( $typeValues )->equals( $dataItem ) ) {
			return;
		}

		$this->messages[] = [
			'warning',
			'smw-property-req-violation-import-type',
			$property->getLabel()
		];
	}

	private function checkSubpropertyParentType( string $type, Property $property ): void {
		$semanticData = $this->getSemanticData();

		if ( !$semanticData->hasProperty( new Property( '_SUBP' ) ) ) {
			return;
		}

		$dataItem = $semanticData->getOption(
			MandatoryTypePropertyAnnotator::ENFORCED_PARENTTYPE_INHERITANCE
		);

		if ( $dataItem instanceof WikiPage ) {

			$parentProperty = new Property( $dataItem->getDBKey() );

			$this->messages[] = [
				'error',
				'smw-property-req-violation-forced-removal-annotated-type',
				$property->getLabel(),
				$parentProperty->getLabel()
			];
		}

		$pv = $semanticData->getPropertyValues(
			new Property( '_SUBP' )
		);

		$parent = end( $pv );

		if ( !$parent instanceof WikiPage ) {
			return;
		}

		$parentProperty = new Property( $parent->getDBKey() );

		if ( $type === $parentProperty->findPropertyValueType() ) {
			return;
		}

		$this->messages[] = [
			'warning',
			'smw-property-req-violation-parent-type',
			$property->getLabel(),
			$parentProperty->getLabel(),
		];
	}

}
