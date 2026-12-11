<?php

namespace SMW\Query\ResultPrinters;

use SMW\DataItems\Property as DIProperty;
use SMW\DataValues\DataValue;
use SMW\DataValues\WikiPageValue;
use SMW\MediaWiki\Pipetrick;
use SMW\Query\Language\NamespaceDescription;
use SMW\Query\PrintRequest;
use SMW\Query\Query;

class PrefixParameterProcessor {

	private bool $mixedResults;

	public function __construct(
		private readonly Query $query,
		private readonly string $prefix,
	) {
		if ( $this->prefix === 'auto' ) {
			$this->mixedResults = $this->getMixedResults();
		}
	}

	/**
	 * Under `auto`, render short when the pipe trick would change the title.
	 */
	private function shouldPreferShortForPipeTrick( int $printRequestMode, ?DataValue $dataValue ): bool {
		if ( $this->prefix !== 'auto' ) {
			return false;
		}

		if (
			$printRequestMode !== PrintRequest::PRINT_PROP &&
			$printRequestMode !== PrintRequest::PRINT_THIS
		) {
			return false;
		}

		return $dataValue instanceof WikiPageValue
			&& $this->isPipeTrickEligible( $dataValue );
	}

	/**
	 * Whether the value's canonical output includes a namespace prefix.
	 */
	private function isNamespaceBearingValue( ?DataValue $dataValue ): bool {
		if ( $dataValue === null ) {
			return false;
		}

		$property = $dataValue->getProperty();

		if ( $property === null ) {
			return false;
		}

		// `_INST`/`_CONC` values print prefixed (e.g. Category:Foo).
		// `?Category:Foo` (PRINT_CCAT) is handled earlier in useLongText().
		return in_array( $property->getKey(), [
			DIProperty::TYPE_CATEGORY,   // '_INST'
			DIProperty::TYPE_CONCEPT,    // '_CONC'
		], true );
	}

	/**
	 * Whether the pipe trick would change this title's display form.
	 */
	private function isPipeTrickEligible( WikiPageValue $dataValue ): bool {
		$text = $dataValue->getText();

		return Pipetrick::apply( $text ) !== $text;
	}

	/**
	 * Whether the query may yield mixed namespace prefixes.
	 */
	private function getMixedResults(): bool {
		// Namespace-restricted queries yield homogeneous prefixes; others may be mixed.
		return !( $this->query->getDescription() instanceof NamespaceDescription );
	}
	
	public function useLongText( ?PrintRequest $printRequest, ?DataValue $dataValue = null ): bool {
		$printRequestMode = $printRequest?->getMode() ?? PrintRequest::PRINT_PROP;
		$isSubject = $printRequestMode === PrintRequest::PRINT_THIS;

		if ( $this->prefix === 'all' ) {
			return true;
		}

		if ( $this->prefix === 'none' ) {
			return false;
		}

		// `?Category` always prints `Category:Foo`.
		if ( $printRequestMode === PrintRequest::PRINT_CATS ) {
			return true;
		}

		// `?Category:Foo` is a boolean check, prints short.
		if ( $printRequestMode === PrintRequest::PRINT_CCAT ) {
			return false;
		}

		if ( $this->shouldPreferShortForPipeTrick( $printRequestMode, $dataValue ) ) {
			return false;
		}

		if ( $this->isNamespaceBearingValue( $dataValue ) ) {
			return true;
		}

		if ( $this->prefix === 'subject' && $isSubject ) {
			return true;
		}

		return $this->mixedResults && $isSubject;
	}
}
