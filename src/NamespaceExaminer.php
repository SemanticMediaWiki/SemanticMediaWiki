<?php

namespace SMW;

use InvalidArgumentException;
use MediaWiki\Title\Title;
use SMW\DataItems\WikiPage;

/**
 * Examines if a specific namespace is enabled for the usage of the
 * Semantic MediaWiki extension
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class NamespaceExaminer {

	private array $registeredNamespaces;

	private array $validNamespaces = [];

	/**
	 * @since 1.9
	 *
	 * @param array $registeredNamespaces
	 */
	public function __construct( array $registeredNamespaces ) {
		$this->registeredNamespaces = $registeredNamespaces;
	}

	/**
	 * @since 3.1
	 *
	 * @param array $validNamespaces
	 */
	public function setValidNamespaces( array $validNamespaces ): void {
		$this->validNamespaces = $validNamespaces;
	}

	/**
	 * @since 3.1
	 *
	 * @param Title|WikiPage $object
	 *
	 * @return bool
	 */
	public function inNamespace( $object ): bool {
		if ( !$object instanceof Title && !$object instanceof WikiPage ) {
			throw new InvalidArgumentException( 'Expected a Title or a WikiPage, got ' . get_debug_type( $object ) );
		}

		return $this->isSemanticEnabled( $object->getNamespace() );
	}

	/**
	 * Returns if a namespace is enabled for semantic processing
	 *
	 * @since 1.9
	 *
	 * @param int $namespace
	 *
	 * @return bool
	 * @throws InvalidArgumentException
	 */
	public function isSemanticEnabled( $namespace ): bool {
		if ( !is_int( $namespace ) ) {
			throw new InvalidArgumentException( "{$namespace} is not a number" );
		}

		if ( !in_array( $namespace, $this->validNamespaces ) ) {
			// Bug 51435
			return false;
		}

		return $this->isEnabled( $namespace );
	}

	/**
	 * @since 7.5.3
	 *
	 * @return int[]
	 */
	public function getSemanticNamespaces(): array {
		return array_values( array_filter( $this->validNamespaces, $this->isEnabled( ... ) ) );
	}

	private function isEnabled( int $namespace ): bool {
		return !empty( $this->registeredNamespaces[$namespace] );
	}

}
