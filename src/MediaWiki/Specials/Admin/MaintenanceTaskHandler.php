<?php

namespace SMW\MediaWiki\Specials\Admin;

use MediaWiki\Html\Html;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\Request\WebRequest;
use ReflectionClass;
use SMW\Localizer\Message;
use SMW\Utils\FileFetcher;
use SMW\Utils\HtmlTabs;

/**
 * @license GPL-2.0-or-later
 * @since   3.1
 *
 * @author mwjames
 */
class MaintenanceTaskHandler extends TaskHandler implements ActionableTask {

	/**
	 * @since 3.1
	 */
	public function __construct(
		private readonly OutputFormatter $outputFormatter,
		private readonly FileFetcher $fileFetcher,
		private readonly array $taskHandlers = [],
	) {
	}

	/**
	 * @since 3.1
	 *
	 * {@inheritDoc}
	 */
	public function getSection(): string {
		return self::SECTION_MAINTENANCE;
	}

	/**
	 * @since 3.2
	 *
	 * {@inheritDoc}
	 */
	public function getTask(): string {
		return '';
	}

	/**
	 * @since 7.3.1
	 *
	 * {@inheritDoc}
	 */
	public function changesState(): bool {
		return true;
	}

	/**
	 * @since 3.1
	 *
	 * {@inheritDoc}
	 */
	public function isTaskFor( string $action ): bool {
		foreach ( $this->taskHandlers as $taskHandler ) {
			if ( $taskHandler->isTaskFor( $action ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @since 3.1
	 *
	 * {@inheritDoc}
	 */
	public function getHtml(): string {
		$tasks = '';
		$html = '';

		foreach ( $this->taskHandlers as $key => $taskHandler ) {
			if ( $key == 0 ) {
				$html = $taskHandler->getHtml();
				$tasks .= $this->jobNote();
			} else {
				$tasks .= $taskHandler->getHtml();
			}
		}

		$htmlTabs = new HtmlTabs();
		$htmlTabs->setGroup( 'maintenance' );
		$htmlTabs->setActiveTab( 'tasks' );

		$htmlTabs->tab( 'tasks', $this->msg( 'smw-admin-maintenance-tab-tasks' ) );
		$htmlTabs->content( 'tasks', $tasks );

		if ( $this->hasFeature( SMW_ADM_MAINTENANCE_SCRIPT_DOCS ) ) {
			$htmlTabs->tab( 'scripts', $this->msg( 'smw-admin-maintenance-tab-scripts' ) );
			$htmlTabs->content( 'scripts', $this->buildHTML() );
		}

		$html .= $htmlTabs->buildHTML( [ 'class' => 'maintenance', 'style' => 'margin-top:20px;' ] );

		$this->outputFormatter->addInlineStyle(
			'.maintenance #tab-tasks:checked ~ #tab-content-tasks,' .
			'.maintenance #tab-scripts:checked ~ #tab-content-scripts {' .
			'display: block;}'
		);

		return $html;
	}

	/**
	 * @since 3.1
	 *
	 * {@inheritDoc}
	 */
	public function handleRequest( WebRequest $webRequest ): void {
		$action = $webRequest->getText( 'action' );

		foreach ( $this->taskHandlers as $taskHandler ) {

			if ( !$taskHandler instanceof ActionableTask || !$taskHandler->isTaskFor( $action ) ) {
				continue;
			}

			$store = $this->getStore();

			if ( $taskHandler instanceof TaskHandler && $store !== null ) {
				$taskHandler->setStore( $store );
			}

			$taskHandler->handleRequest( $webRequest );
			return;
		}
	}

	private function jobNote() {
		return Html::rawElement(
			'p',
			[
				'class' => 'plainlinks',
				'style' => 'margin-top:0.8em;'
			],
			$this->msg( 'smw-admin-job-scheduler-note', Message::PARSE )
		);
	}

	private function buildHTML(): string {
		$html = Html::rawElement(
			'p',
			[
				'class' => ''
			],
			$this->msg( 'smw-admin-maintenance-script-section-intro' )
		);

		$this->fileFetcher->sort( 'asc' );

		$files = $this->fileFetcher->findByExtension( 'php' );
		$scripts = [];

		foreach ( $files as $script ) {
			// Supress error "Constant MW_ENTRY_POINT already defined" due to
			// https://github.com/wikimedia/mediawiki/commit/b7ce7aacb0fb6803d9135f465e9cf6b48912883e
			@require_once $script[0];

			// Auto-discover the class name!
			$classes = get_declared_classes();
			$class = end( $classes );

			$reflectionClass = new ReflectionClass( $class );

			if ( !$reflectionClass->isSubclassOf( Maintenance::class ) ) {
				continue;
			}

			$name = basename( $script[0] );
			$section = '';

			$description = $this->msg(
				'smw-admin-maintenance-script-description-' . strtolower( str_replace( '.php', '', $name ) ),
				Message::PARSE
			);

			if ( strpos( $name, 'update' ) !== false ) {
				$section = 'update';
			} elseif ( strpos( $name, 'rebuild' ) !== false ) {
				$section = 'rebuild';
			}

			$scripts[$section][] = Html::rawElement(
				'a',
				[
					'href' => $this->msg( [ 'smw-helplink-maintenance', $name ] )
				],
				$name
			) . ":&nbsp;" . $description;
		}

		$list = '';

		foreach ( $scripts as $section => $scr ) {

			if ( $section !== '' ) {
				$list .= "<h4>" . $this->msg( "smw-admin-maintenance-script-section-$section" ) . "</h4>";
			}

			$list .= Html::rawElement(
				'ul',
				[
					'class' => 'plainlinks'
				],
				'<li>' . implode( '</li><li>', $scr ) . '</li>'
			);
		}

		$html .= Html::rawElement(
			'div',
			[
				'class' => ''
			],
			$list
		);

		return $html;
	}

}
