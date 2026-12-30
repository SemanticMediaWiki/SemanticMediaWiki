<?php

namespace SMW\Indicator\EntityExaminerIndicators;

use SMW\DataItems\WikiPage;
use SMW\Indicator\IndicatorProvider;
use SMW\Indicator\IndicatorProviders\CompositeIndicatorProvider;
use SMW\MediaWiki\Permission\PermissionAware;
use SMW\MediaWiki\Permission\PermissionExaminer;
use SMW\MediaWiki\Permission\PermissionExaminerAware;

/**
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class EntityExaminerCompositeIndicatorProvider implements CompositeIndicatorProvider, PermissionExaminerAware {

	private ?PermissionExaminer $permissionExaminer = null;

	private array $indicators = [];

	protected array $modules = [ 'smw.entityexaminer' ];

	/**
	 * @since 3.2
	 *
	 * @param CompositeIndicatorHtmlBuilder $compositeIndicatorHtmlBuilder
	 * @param IndicatorProvider[] $indicatorProviders
	 */
	public function __construct(
		private readonly CompositeIndicatorHtmlBuilder $compositeIndicatorHtmlBuilder,
		private readonly array $indicatorProviders,
	) {
	}

	/**
	 * @see PermissionExaminerAware::setPermissionExaminer
	 * @since 3.2
	 */
	public function setPermissionExaminer( PermissionExaminer $permissionExaminer ): void {
		$this->permissionExaminer = $permissionExaminer;
	}

	/**
	 * @since 3.2
	 */
	public function getIndicators(): array {
		return $this->indicators;
	}

	/**
	 * @since 3.2
	 */
	public function getModules(): array {
		return $this->modules;
	}

	/**
	 * @since 3.2
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'smw-entity-examiner';
	}

	/**
	 * @since 3.2
	 *
	 * @return string
	 */
	public function getInlineStyle(): string {
		return '';
	}

	/**
	 * @since 3.2
	 *
	 * @param WikiPage $subject
	 * @param array $options
	 *
	 * @return bool
	 */
	public function hasIndicator( WikiPage $subject, array $options ): bool {
		if ( isset( $options['action'] ) && ( $options['action'] === 'edit' || $options['action'] === 'history' ) ) {
			return false;
		}

		if ( isset( $options['diff'] ) && $options['diff'] !== null ) {
			return false;
		}

		return $this->checkIndicators( $subject, $options );
	}

	private function checkIndicators( WikiPage $subject, array $options ): bool {
		$indicatorProviders = [];
		$options['dir'] = isset( $options['isRTL'] ) && $options['isRTL'] ? 'rtl' : 'ltr';
		$options['options_raw'] = json_encode( $options );

		foreach ( $this->indicatorProviders as $indicatorProvider ) {

			if ( $indicatorProvider instanceof PermissionExaminerAware ) {
				$indicatorProvider->setPermissionExaminer( $this->permissionExaminer );
			}

			if (
				$indicatorProvider instanceof PermissionAware &&
				!$indicatorProvider->hasPermission( $this->permissionExaminer ) ) {
				continue;
			}

			if ( !$indicatorProvider->hasIndicator( $subject, $options ) ) {
				continue;
			}

			$this->modules = array_merge( $this->modules, $indicatorProvider->getModules() );
			$indicatorProviders[] = $indicatorProvider;
		}

		if ( $indicatorProviders === [] ) {
			return false;
		}

		$options['highlighter_title'] = 'smw-entity-examiner-indicator';
		$options['subject'] = $subject->getHash();

		$content = $this->compositeIndicatorHtmlBuilder->buildHTML(
			$indicatorProviders,
			$options
		);

		if ( $content !== '' ) {
			$this->indicators[$this->getName()] = $content;
		}

		return $this->indicators !== [];
	}

}
