<?php

namespace SMW\Formatters;

use MediaWiki\Html\Html;
use SMW\Localizer\Message;
use SMW\MediaWiki\Outputs;

/**
 * Highlighter utility function for Semantic MediaWiki
 *
 * @license GPL-2.0-or-later
 * @since   1.9
 *
 * @author mwjames
 */
class Highlighter {

	/**
	 * Highlighter ID for no types
	 */
	const TYPE_NOTYPE = 0;

	/**
	 * Highlighter ID for properties
	 */
	const TYPE_PROPERTY = 1;

	/**
	 * Highlighter ID for text
	 */
	const TYPE_TEXT = 2;

	/**
	 * Highlighter ID for quantities
	 */
	const TYPE_QUANTITY = 3;

	/**
	 * Highlighter ID for warnings
	 */
	const TYPE_WARNING = 4;

	/**
	 * Highlighter ID for error
	 */
	const TYPE_ERROR = 5;

	/**
	 * Highlighter ID for information
	 */
	const TYPE_INFO = 6;

	/**
	 * Highlighter ID for help
	 */
	const TYPE_HELP = 7;

	/**
	 * Highlighter ID for notes
	 */
	const TYPE_NOTE = 8;

	/**
	 * Highlighter ID for service links
	 */
	const TYPE_SERVICE = 9;

	/**
	 * Highlighter ID for reference links
	 */
	const TYPE_REFERENCE = 10;

	/**
	 * Upper bound for the `title` attribute. A browser truncates the native
	 * tooltip well before this, while an attribute that grows with the content
	 * makes MediaWiki's HTML tidy step exhaust `pcre.backtrack_limit` and abort
	 * the whole page (#7076).
	 */
	private const MAX_TITLE_LENGTH = 1024;

	/**
	 * Upper bound for the `data-content` attribute. The attribute is what keeps
	 * the surrounding page parse away from the rendered content (#5494), but it
	 * is also what makes MediaWiki's HTML tidy step exhaust
	 * `pcre.backtrack_limit` once it grows with that content (#7076). Past the
	 * bound the content goes back into the tooltip text node, which the tidy
	 * step does not tokenize: a pathologically long description then renders
	 * the way it did before #5494 rather than taking the whole page down.
	 */
	private const MAX_DATA_CONTENT_LENGTH = 65536;

	private ?array $options = null;

	/**
	 * @since 1.9
	 */
	public function __construct(
		private $type,
		private $language = null,
	) {
	}

	/**
	 * @since 1.9
	 */
	public static function factory( string|int|null $type, ?string $language = null ): Highlighter {
		if ( $type === '' || !is_int( $type ) ) {
			$type = self::getTypeId( $type );
		}

		return new Highlighter( $type, $language );
	}

	/**
	 * @since 3.0
	 */
	public static function hasHighlighterClass( string $text, ?string $type = null ): bool {
		if ( strpos( $text, 'smw-highlighter' ) === false ) {
			return false;
		}

		if ( $type !== null ) {
			return strpos( $text, 'data-type="' . self::getTypeId( $type ) . '"' ) !== false;
		}

		return true;
	}

	/**
	 * @since 3.0
	 */
	public static function decode( string $text ): string {
		// #2347, '[' is handled by the MediaWiki parser/sanitizer itself
		return str_replace(
			[ '&amp;', '&lt;', '&gt;', '&#160;', '<nowiki>', '</nowiki>' ],
			[ '&', '<', '>', ' ', '', '' ],
			$text
		);
	}

	/**
	 * Returns html output
	 *
	 * @since 1.9
	 */
	public function getHtml(): string {
		Outputs::requireStyle( 'ext.smw.styles' );
		Outputs::requireStyle( 'ext.smw.tooltip.styles' );
		Outputs::requireResource( 'ext.smw.tooltip' );
		return $this->getContainer();
	}

	/**
	 * Set content
	 *
	 * An external class that invokes content via setContent has to ensure
	 * that all data are appropriately escaped.
	 *
	 * @since 1.9
	 */
	public function setContent( array $content ): array {
		/**
		 * @var $content
		 * $content['caption'] = a text or null
		 * $content['context'] = a text or null
		 */
		$this->options = array_merge( $this->getTypeConfiguration( (string)$this->type ), $content );
		return $this->options;
	}

	/**
	 * Returns type id
	 *
	 * @since 1.9
	 */
	public static function getTypeId( ?string $type ): int {
		// TODO: why do we have a htmlspecialchars here?!
		switch ( strtolower( htmlspecialchars( $type ?? '' ) ) ) {
			case 'property':
				return self::TYPE_PROPERTY;
			case 'text':
				return self::TYPE_TEXT;
			case 'quantity':
				return self::TYPE_QUANTITY;
			case 'warning':
				return self::TYPE_WARNING;
			case 'error':
				return self::TYPE_ERROR;
			case 'info':
				return self::TYPE_INFO;
			case 'help':
				return self::TYPE_HELP;
			case 'note':
				return self::TYPE_NOTE;
			case 'service':
				return self::TYPE_SERVICE;
			case 'reference':
				return self::TYPE_REFERENCE;
			default:
				return self::TYPE_NOTYPE;
		}
	}

	/**
	 * Builds Html container
	 *
	 * Content that is being invoked has to be escaped
	 * @see Highlighter::setContent
	 *
	 * @since 1.9
	 */
	private function getContainer(): string {
		if ( $this->options === null ) {
			return '';
		}

		$captionclass = $this->options['captionclass'];

		// 2.4+ can display context for user-defined properties, here we ensure
		// to keep the style otherwise it displays italic which is by convention
		// reserved for predefined properties
		if ( $this->type === self::TYPE_PROPERTY && isset( $this->options['userDefined'] ) ) {
			$captionclass = $this->options['userDefined'] ? 'smwtext' : $captionclass;
		}

		$language = is_string( $this->language ) ? $this->language : Message::USER_LANGUAGE;
		$attribs = [];

		if ( isset( $this->options['style'] ) ) {
			$attribs['style'] = $this->options['style'];
		}

		if ( isset( $this->options['maxwidth'] ) && $this->options['maxwidth'] !== '' ) {
			$attribs['data-maxwidth'] = $this->options['maxwidth'];
		}

		if ( isset( $this->options['themeclass'] ) && $this->options['themeclass'] !== '' ) {
			$attribs['data-tooltipclass'] = $this->options['themeclass'];
		}

		// In case the text contains HTML, remove trailing line feeds to avoid breaking
		// the display
		if ( $this->options['content'] != strip_tags( $this->options['content'] ?? '' ) ) {
			$this->options['content'] = str_replace( [ "\n" ], [ '' ], $this->options['content'] );
		}

		$dataContent = $this->dataContent();

		// #1875
		// title attribute contains stripped content to allow for a display in
		// no-js environments, the tooltip will remove the element once it is
		// loaded
		$title = $this->title( $this->options['content'], $language );

		$html = Html::rawElement(
			'span',
			[
				'class'        => 'smw-highlighter',
				'data-type'    => $this->options['type'],
				'data-state'   => $this->options['state'],
				'data-title'   => Message::get( $this->options['title'], Message::TEXT, $language ),
				'title'        => $title,
				'data-content' => $dataContent
			] + $attribs,
			Html::rawElement(
				'span',
				[
					'class' => $captionclass
				],
				$this->options['caption']
			) . Html::rawElement(
				'span',
				[
					'class' => 'smwttcontent'
				],
				// When the content travels in the `data-content` attribute the
				// text node stays empty: an attribute is never re-processed by
				// the surrounding page parse, while text placed here is (#5494).
				// Otherwise embedded wiki content that has other elements like
				// (e.g. <ul>/<ol>) will make the parser go berserk (injecting
				// <p> elements etc.) hence encode the identifying </> and
				// decode it within the tooltip
				$dataContent !== null ? '' : str_replace( [ "\n", '<', '>' ], [ '</br>', '&lt;', '&gt;' ], htmlspecialchars_decode( $this->options['content'] ?? '' ) )
			)
		);

		return $html;
	}

	/**
	 * Returns initial configuration settings
	 *
	 * @note You could create a class per entity type but does this
	 * really make sense just to get some configuration parameters?
	 *
	 * @since 1.9
	 */
	private function getTypeConfiguration( string $type ): array {
		$settings = [];
		$settings['type'] = $type;
		$settings['caption'] = '';
		$settings['content'] = '';

		switch ( $type ) {
			case self::TYPE_PROPERTY:
				$settings['state'] = 'inline';
				$settings['title'] = 'smw-ui-tooltip-title-property';
				$settings['captionclass'] = 'smwbuiltin';
				break;
			case self::TYPE_TEXT:
				$settings['state'] = 'persistent';
				$settings['title'] = 'smw-ui-tooltip-title-info';
				$settings['captionclass'] = 'smwtext';
				break;
			case self::TYPE_QUANTITY:
				$settings['state'] = 'inline';
				$settings['title'] = 'smw-ui-tooltip-title-quantity';
				$settings['captionclass'] = 'smwtext';
				break;
			case self::TYPE_NOTE:
				$settings['state'] = 'inline';
				$settings['title'] = 'smw-ui-tooltip-title-note';
				$settings['captionclass'] = 'smwtticon note';
				break;
			case self::TYPE_WARNING:
				$settings['state'] = 'inline';
				$settings['title'] = 'smw-ui-tooltip-title-warning';
				$settings['captionclass'] = 'smwtticon warning';
				break;
			case self::TYPE_ERROR:
				$settings['state'] = 'inline';
				$settings['title'] = 'smw-ui-tooltip-title-error';
				$settings['captionclass'] = 'smwtticon error';
				break;
			case self::TYPE_SERVICE:
				$settings['state'] = 'persistent';
				$settings['title'] = 'smw-ui-tooltip-title-service';
				$settings['captionclass'] = 'smwtticon service';
				break;
			case self::TYPE_REFERENCE:
				$settings['state'] = 'persistent';
				$settings['title'] = 'smw-ui-tooltip-title-reference';
				$settings['captionclass'] = 'smwtext';
				break;
			case self::TYPE_HELP:
			case self::TYPE_INFO:
				$settings['state'] = 'persistent';
				$settings['title'] = 'smw-ui-tooltip-title-info';
				$settings['captionclass'] = 'smwtticon info';
				break;
			case self::TYPE_NOTYPE:
			default:
				$settings['state'] = 'persistent';
				$settings['title'] = 'smw-ui-tooltip-title-info';
				$settings['captionclass'] = 'smwbuiltin';
		}

		return $settings;
	}

	private function dataContent(): ?string {
		$dataContent = $this->options['data-content'] ?? null;

		if ( $dataContent === null || mb_strlen( $dataContent ) <= self::MAX_DATA_CONTENT_LENGTH ) {
			return $dataContent;
		}

		// Only give the attribute up when the text node can carry the content
		// instead; without a fallback an empty tooltip is the worse outcome
		return ( $this->options['content'] ?? '' ) !== '' ? null : $dataContent;
	}

	private function title( $content, string|int $language ): string {
		// Pre-process the content when used as title to avoid breaking elements
		// (URLs etc.)
		$content ??= '';
		if ( strpos( $content, '[' ) !== false || strpos( $content, '//' ) !== false ) {
			$content = Message::get( [ 'smw-parse', $content ], Message::PARSE, $language );
		}

		$title = strip_tags(
			htmlspecialchars_decode(
				str_replace( [ "[", '&#160;', "&#10;", "\n", "&#39;", "'" ], [ "&#91;", ' ', '', '', '' ], $content ),
			)
		);

		if ( mb_strlen( $title ) > self::MAX_TITLE_LENGTH ) {
			$title = mb_substr( $title, 0, self::MAX_TITLE_LENGTH - 2 ) . ' …';
		}

		return $title;
	}

}

/**
 * @deprecated since 7.0.0
 */
class_alias( Highlighter::class, 'SMW\Highlighter' );
