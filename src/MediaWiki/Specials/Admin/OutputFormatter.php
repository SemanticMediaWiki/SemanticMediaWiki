<?php

namespace SMW\MediaWiki\Specials\Admin;

use MediaWiki\Html\Html;
use MediaWiki\Json\FormatJson;
use MediaWiki\Output\OutputPage;
use MediaWiki\Skin\SkinComponentUtils;
use MediaWiki\SpecialPage\SpecialPage;
use SMW\Localizer\Message;

/**
 * @license GPL-2.0-or-later
 * @since   2.5
 *
 * @author mwjames
 */
class OutputFormatter {

	/**
	 * @since 2.5
	 */
	public function __construct( private readonly OutputPage $outputPage ) {
	}

	/**
	 * @since 2.5
	 *
	 * @param array $query
	 */
	public function addParentLink( $query = [], $title = 'smw-admin-tab-supplement' ): void {
		$this->outputPage->prependHTML( $this->createParentLink( $query, $title ) );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $url
	 */
	public function addHelpLink( $url ): void {
		$this->outputPage->addHelpLink( $url, true );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $title
	 */
	public function setPageTitle( $title ): void {
		$this->outputPage->setArticleRelated( false );
		$this->outputPage->setPageTitle( $title );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $html
	 */
	public function addAsPreformattedText( string $html ): void {
		$this->outputPage->addHTML( '<pre>' . $html . '</pre>' );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $css
	 */
	public function addInlineStyle( $css ): void {
		$this->outputPage->addInlineStyle( $css );
	}

	/**
	 * @since 3.1
	 *
	 * @param string|array $modules
	 */
	public function addModules( $modules ): void {
		$this->outputPage->addModules( $modules );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $html
	 */
	public function addHTML( $html ): void {
		$this->outputPage->addHTML( $html );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $text
	 */
	public function addWikiText( $text ): void {
		$this->outputPage->addWikiTextAsInterface( $text );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $fragment
	 */
	public function redirectToRootPage( string $fragment = '', $query = [] ): void {
		$title = SpecialPage::getTitleFor( 'SMWAdmin' );
		$title->setFragment( ' ' . $fragment );

		$this->outputPage->redirect( $title->getFullURL( $query ) );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $caption
	 * @param array $query
	 */
	public function getSpecialPageLinkWith( $caption = '', $query = [] ) {
		return $this->createSpecialPageLink( $caption, $query );
	}

	/**
	 * @since 2.5
	 *
	 * @param string $caption
	 * @param array $query
	 */
	public function createSpecialPageLink( $caption = '', $query = [] ) {
		return Html::rawElement(
			'a',
			[ 'href' => SkinComponentUtils::makeSpecialUrl( 'SMWAdmin', $query ) ],
			$caption
		);
	}

	/**
	 * @note JSON_PRETTY_PRINT, JSON_UNESCAPED_SLASHES, and
	 * JSON_UNESCAPED_UNICOD were only added with 5.4
	 *
	 * @since 2.5
	 *
	 * @param array $input
	 *
	 * @return string
	 */
	public function encodeAsJson( array $input ) {
		if ( defined( 'JSON_PRETTY_PRINT' ) ) {
			return json_encode( $input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		}

		return FormatJson::encode( $input, true );
	}

	private function createParentLink( $query = [], $title = 'smwadmin' ) {
		return Html::rawElement(
			'div',
			[ 'class' => 'smw-breadcrumb-link' ],
			Html::rawElement(
				'span',
				[ 'class' => 'smw-breadcrumb-arrow-right' ],
				''
			) .
			$this->createSpecialPageLink(
				Message::get( $title, Message::TEXT, Message::USER_LANGUAGE ),
				$query
			)
		);
	}

}
