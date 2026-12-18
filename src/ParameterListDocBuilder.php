<?php

namespace SMW;

use ParamProcessor\ParamDefinition;

/**
 * @since 2.4
 *
 * @license GPL-2.0-or-later
 * @author Jeroen De Dauw < jeroendedauw@gmail.com >
 */
class ParameterListDocBuilder {

	/**
	 * @var callable
	 */
	private $msg;

	public function __construct( callable $messageFunction ) {
		$this->msg = $messageFunction;
	}

	/**
	 * Returns the wikitext for a table listing the provided parameters.
	 *
	 * @param ParamDefinition[] $paramDefinitions
	 *
	 * @return string
	 */
	public function getParameterTable( array $paramDefinitions ): string {
		$tableRows = [];
		$hasAliases = $this->containsAliases( $paramDefinitions );

		foreach ( $paramDefinitions as $parameter ) {
			if ( $parameter->getName() !== 'format' ) {
				$tableRows[] = $this->getDescriptionRow( $parameter, $hasAliases );
			}
		}

		if ( $tableRows === [] ) {
			return '';
		}

		$tableRows = array_merge( [
			'!' . $this->msg( 'smw-validator-describe-header-parameter' ) . "\n" .
			( $hasAliases ? '!' . $this->msg( 'smw-validator-describe-header-aliases' ) . "\n" : '' ) .
			'!' . $this->msg( 'smw-validator-describe-header-type' ) . "\n" .
			'!' . $this->msg( 'smw-validator-describe-header-default' ) . "\n" .
			'!' . $this->msg( 'smw-validator-describe-header-description' )
		], $tableRows );

		return '{| class="smwtable-clean doctable sortable"' . "\n" .
			implode( "\n|-\n", $tableRows ) .
			"\n|}";
	}

	/**
	 * @param ParamDefinition[] $paramDefinitions
	 *
	 * @return bool
	 */
	private function containsAliases( array $paramDefinitions ): bool {
		foreach ( $paramDefinitions as $parameter ) {
			if ( $parameter->getAliases() !== [] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the wikitext for a table row describing a single parameter.
	 */
	private function getDescriptionRow( ParamDefinition $parameter, bool $hasAliases ): string {
		$aliases = '';
		if ( $hasAliases ) {
			$aliases = $parameter->getAliases();
			$aliases = count( $aliases ) > 0 ? implode( ', ', $aliases ) : ' -';
		}

		$description = $this->msg( $this->smwMessageKey( $parameter->getMessage() ) );

		$type = $this->msg( $this->smwMessageKey( $parameter->getTypeMessage() ) );

		$default = $parameter->isRequired() ? "''" . $this->msg( 'smw-validator-describe-required' ) . "''" : $parameter->getDefault();
		if ( is_array( $default ) ) {
			$default = implode( ', ', $default );
		} elseif ( is_bool( $default ) ) {
			$default = $default ? 'yes' : 'no';
		}

		if ( $default === '' ) {
			$default = "''" . $this->msg( 'smw-validator-describe-empty' ) . "''";
		}

		return "|{$parameter->getName()}\n"
		. ( $hasAliases ? '|' . $aliases . "\n" : '' ) .
		<<<EOT
|{$type}
|{$default}
|{$description}
EOT;
	}

	/**
	 * ParamProcessor still names its type and fallback description messages after the Validator extension,
	 * which no longer ships them.
	 *
	 * Give grep a chance to find the msg usages:
	 *
	 * smw-validator-type-string, smw-validator-type-integer, smw-validator-type-float,
	 * smw-validator-type-boolean, smw-validator-type-dimension, smw-validator-type-string-list,
	 * smw-validator-type-integer-list, smw-validator-type-float-list, smw-validator-type-boolean-list,
	 * smw-validator-message-nodesc
	 */
	private function smwMessageKey( string $key ): string {
		return str_starts_with( $key, 'validator-' ) ? 'smw-' . $key : $key;
	}

	private function msg(): mixed {
		return call_user_func_array( $this->msg, func_get_args() );
	}

}
