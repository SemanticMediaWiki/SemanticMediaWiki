<?php

namespace SMW\Property\Annotators;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\MediaWiki\RedirectTargetFinder;
use SMW\Property\Annotator;

/**
 * Handling redirect annotation
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class RedirectPropertyAnnotator extends PropertyAnnotatorDecorator {

	/**
	 * @since 1.9
	 */
	public function __construct(
		Annotator $propertyAnnotator,
		private readonly RedirectTargetFinder $redirectTargetFinder,
	) {
		parent::__construct( $propertyAnnotator );
	}

	/**
	 * @see PropertyAnnotatorDecorator::addPropertyValues
	 */
	protected function addPropertyValues(): void {
		if ( !$this->redirectTargetFinder->hasRedirectTarget() ) {
			return;
		}

		$redirectTarget = $this->redirectTargetFinder->getRedirectTarget();

		// The store resolves a redirect by title and namespace only, so an interwiki
		// target would be taken for the local page with the same name
		if ( $redirectTarget->isExternal() ) {
			return;
		}

		$this->getSemanticData()->addPropertyObjectValue(
			new Property( '_REDI' ),
			WikiPage::newFromTitle( $redirectTarget )
		);
	}

}
