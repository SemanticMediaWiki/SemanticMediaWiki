<?php

namespace SMW\Tests\Integration\MediaWiki\Specials\Browse;

use MediaWiki\MainConfigNames;
use SMW\DataValueFactory;
use SMW\MediaWiki\Specials\Browse\ValueFormatter;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Needs MediaWiki's integration base class to replace a translation through a
 * config and a hook override.
 *
 * @covers \SMW\MediaWiki\Specials\Browse\ValueFormatter
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class ValueFormatterInverseLabelTest extends SMWIntegrationTestCase {

	public function testInverseLabelThatIsNotAPropertyLabelFallsBackToTheDefaultLabel() {
		// A trailing period reads as a property chain, as in the Hebrew translation of #7293
		$this->overrideConfigValue( MainConfigNames::UseDatabaseMessages, true );
		$this->setTemporaryHook( 'MessagesPreLoad', static function ( $title, &$message ) {
			if ( $title === 'Smw_inverse_label_property' ) {
				$message = 'Inverse property label.';
			}
		} );

		$this->assertSame(
			'Inverse property label.',
			wfMessage( 'smw_inverse_label_property' )->text()
		);

		$propertyValue = DataValueFactory::getInstance()->newPropertyValueByLabel( 'Has child' );
		$valueFormatter = new ValueFormatter( $this->getStore() );

		$this->assertStringContainsString(
			'>' . wfMessage( 'smw_inverse_label_default', 'Has child' )->text() . '</a>',
			str_replace( '&#160;', ' ', $valueFormatter->getPropertyLabel( $propertyValue, true, true ) )
		);
	}

}
