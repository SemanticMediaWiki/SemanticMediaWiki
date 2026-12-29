<?php

namespace SMW\MediaWiki\Parsoid;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\Sanitizer;
use MediaWiki\Parser\StripState;
use MediaWiki\Title\Title;
use SMW\Parser\LinksProcessor;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Site;
use SplObjectStorage;
use Wikimedia\Parsoid\Core\DomSourceRange;
use Wikimedia\Parsoid\DOM\Comment;
use Wikimedia\Parsoid\DOM\DocumentFragment;
use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\DOM\Node;
use Wikimedia\Parsoid\DOM\Text;
use Wikimedia\Parsoid\Ext\DOMDataUtils;
use Wikimedia\Parsoid\Ext\DOMProcessor;
use Wikimedia\Parsoid\Ext\DOMUtils;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Ext\WTUtils;
use Wikimedia\Parsoid\Parsoid;
use Wikimedia\Parsoid\Utils\DOMCompat;

/**
 * Stores and renders in-text annotations of a page that Parsoid parses.
 *
 * Annotations in the page's own wikitext are read from the source, with the
 * pattern InTextAnnotationParser uses, and located in the DOM through Parsoid's
 * source ranges. Annotations that templates or extensions produce are read
 * from their DOM.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class InTextAnnotationProcessor extends DOMProcessor {

	/**
	 * Extension data key for the link targets that Parsoid recorded for
	 * annotations, such as "Has page::Foo", which ParsoidAnnotationLinks
	 * removes from pagelinks.
	 */
	public const ANNOTATION_LINKS = 'smw-parsoid-annotation-links';

	private const TEXT_PATTERN = '/\[\[[^\[\]]*?(?:::|:=)[^\[\]]*?\]\]/s';

	/**
	 * An annotation that starts in a text node and ends in a later one, as
	 * Parsoid splits a value that holds HTML tags or entities
	 */
	private const OPEN_PATTERN = '/\[\[[^\[\]]*?(?:::|:=)[^\[\]]*$/s';

	private const CLOSE_PATTERN = '/^[^\[\]]*\]\]/';

	private const NESTED_PATTERN = '/\[{2}(?:[^\[\]]++|(?R))*\]{2}/s';

	private const MASK = "\x7f";

	private const MASKED_TYPEOF = '#mw:(Transclusion|Param|Extension/|Nowiki|DOMFragment)#';

	private const CALL_PATTERN = '/\{\{(?:[^{}]++|(?R))*\}\}/';

	private const ENCAPSULATION_TYPEOF = '#^mw:(?:Transclusion|Param|LanguageVariant|Extension/(\S+))$#';

	/**
	 * Parsoid's bookkeeping attribute on elements while it processes them
	 */
	private const DATA_OBJECT_ATTRIBUTE = 'data-object-id';

	/**
	 * Attributes Parsoid keeps for its own use, which it prefixes with data-x-
	 * where wikitext holds them (TokenizerUtils::protectAttrs())
	 */
	private const PARSOID_ATTRIBUTES = '/^(about|data-mw.*|data-parsoid.*|data-x.*|' . self::DATA_OBJECT_ATTRIBUTE . '|property|rel|typeof)$/i';

	private const SKIP_ELEMENTS = [ 'script', 'style', 'textarea' ];

	private const VOID_ELEMENTS = [ 'br', 'hr', 'wbr' ];

	/**
	 * Annotations rendered per wikitextToDOM() call: one call for all of a
	 * large page's annotations takes more memory than the page's own parse
	 */
	private const RENDER_PART_SIZE = 200;

	/**
	 * Marks the elements this processor adds to wikitext it renders, so that
	 * a value holding the same attributes cannot pass for them
	 */
	private string $token = '';

	private ?SplObjectStorage $rangeCache = null;

	private ?SplObjectStorage $sourceTexts = null;

	private ?SplObjectStorage $runStarts = null;

	/**
	 * The elements the last annotation in the page's source descended into,
	 * with their source ranges
	 */
	private array $path = [];

	private bool $linksInValues = false;

	/**
	 * Expands templates in annotations as the legacy parser does; one for all,
	 * so that its strip markers are unique
	 */
	private ?Parser $expander = null;

	public function wtPostprocess( ParsoidExtensionAPI $extApi, Node $root, array $options ): void {
		if ( !$this->canRun() || !( $root instanceof Element || $root instanceof DocumentFragment ) ) {
			return;
		}

		$parserOutput = $extApi->getMetadata();

		if ( !$parserOutput instanceof ParserOutput ) {
			return;
		}

		$pageConfig = $extApi->getPageConfig();
		$source = $pageConfig->getRevisionContent()?->getContent( 'main' ) ?? '';
		$linkTarget = $pageConfig->getLinkTarget();
		$title = Title::newFromLinkTarget( $linkTarget );

		$applicationFactory = ApplicationFactory::getInstance();
		$this->linksInValues = $applicationFactory->getSettings()->isFlagSet( 'smwgParserFeatures', SMW_PARSER_LINV );

		$this->token = bin2hex( random_bytes( 8 ) );
		$this->rangeCache = new SplObjectStorage();
		$this->sourceTexts = new SplObjectStorage();
		$this->runStarts = new SplObjectStorage();
		$this->path = [];
		$this->expander = null;

		$items = array_merge(
			$this->sourceItems( $extApi, $root, $source ),
			$this->embeddedItems( $extApi, $root )
		);

		if ( $items === [] ) {
			return;
		}

		// Document order matters for [[SMW::off]] and [[SMW::on]]; items of one
		// transclusion share a position and keep their order
		usort( $items, static fn ( $a, $b ) => $a['pos'] <=> $b['pos'] );

		$parserData = $applicationFactory->newParserData( $title, $parserOutput );
		$inTextAnnotationParser = $applicationFactory->newInTextAnnotationParser( $parserData );

		// One InTextAnnotationParser::parse() over all annotations, in order, as
		// InternalParseBeforeLinks does over the whole page, after the same
		// expansion and sanitizing
		$texts = [];

		foreach ( $items as $item ) {
			$texts[] = Sanitizer::internalRemoveHtmlTags( $this->expand( $item['wikitext'], $title, $pageConfig ) );
		}

		$stripState = $this->expanderStripState();
		$inTextAnnotationParser->setStripMarkerDecoder(
			$applicationFactory->newMwCollaboratorFactory()->newStripMarkerDecoder( $stripState )
		);

		$separator = "\x7fSMW-ANNOTATION-" . $this->token . "\x7f";
		$text = implode( $separator, $texts );
		$inTextAnnotationParser->parse( $text );
		$parsed = explode( $separator, $text );

		if ( $this->expander !== null ) {
			$this->copyModules( $this->expander->getOutput(), $parserOutput );
		}

		// Strip markers left in the rendering go back to wikitext Parsoid reads
		$text = $stripState->replaceNoWikis( $text, static fn ( $value ) => '<nowiki>' . $value . '</nowiki>' );
		$renderings = explode( $separator, $stripState->unstripGeneral( $text ) );

		// A caption that holds "[[" can join two annotations; then all keep
		// Parsoid's rendering
		if ( count( $renderings ) !== count( $items ) ) {
			return;
		}

		foreach ( $renderings as $i => $rendering ) {
			// Text the annotation parser left as it was, such as a thumbnail whose
			// caption holds "::", keeps Parsoid's rendering
			if ( $parsed[$i] === $texts[$i] ) {
				unset( $items[$i] );
				continue;
			}

			$items[$i]['rendered'] = $rendering;
		}

		$this->render( $extApi, $items );

		// Last first, so that offsets into a text node stay valid
		$replacedLinks = [];
		$paragraphs = new SplObjectStorage();

		foreach ( array_reverse( $items ) as $item ) {
			if ( isset( $item['wrapper'] ) ) {
				$replacedLinks[] = $this->replace( $item );

				if ( $item['wrapper']->parentNode instanceof Element ) {
					$paragraphs[$item['wrapper']->parentNode] = true;
				}
			}
		}

		foreach ( $paragraphs as $paragraph ) {
			$this->markEmptyParagraph( $paragraph );
		}

		$replacedLinks = array_merge( ...$replacedLinks );

		if ( $replacedLinks === [] ) {
			return;
		}

		// appendExtensionData() keeps each once
		foreach ( array_diff( $replacedLinks, $this->linkTargets( $root ) ) as $link ) {
			$parserOutput->appendExtensionData( self::ANNOTATION_LINKS, $link );
		}
	}

	private function canRun(): bool {
		// Before Parsoid 0.24 (MediaWiki 1.47), MediaWiki stores no data from
		// Parsoid output, and its renderings keep the annotations as Parsoid links
		if ( version_compare( Parsoid::version(), '0.24', '<' ) || !Site::isReady() ) {
			return false;
		}

		// The Parsoid counterpart of SMW's InternalParseBeforeLinks handler:
		// switched off wherever that hook is cleared, as tests do
		return MediaWikiServices::getInstance()->getHookContainer()->isRegistered( 'InternalParseBeforeLinks' );
	}

	private function sourceItems( ParsoidExtensionAPI $extApi, Element|DocumentFragment $root, string $source ): array {
		if ( !$this->looksLikeAnnotation( $source ) ) {
			return [];
		}

		$masked = $this->mask( $extApi, $root, $source );

		if ( $this->linksInValues ) {
			$masked = $this->encodeSingleBrackets( $masked );
			$pattern = self::NESTED_PATTERN;
		} else {
			$pattern = LinksProcessor::getRegexpPattern( false );
		}

		if ( !preg_match_all( $pattern, $masked, $matches, PREG_OFFSET_CAPTURE ) ) {
			return [];
		}

		$items = [];

		foreach ( $matches[0] as [ $match, $start ] ) {
			if ( !$this->looksLikeAnnotation( $match ) ) {
				continue;
			}

			$end = $start + strlen( $match );
			$target = $this->locateFrom( $root, $start, $end, $source );
			$end = $target['end'] ?? $end;

			$items[] = [
				'kind' => 'source',
				'pos' => $start,
				'wikitext' => substr( $source, $start, $end - $start ),
				'target' => $target,
			];
		}

		return $items;
	}

	private function looksLikeAnnotation( string $text ): bool {
		return str_contains( $text, '::' ) || str_contains( $text, ':=' );
	}

	/**
	 * LinksEncoder::findAndEncodeLinks() for matching only: single brackets
	 * (external links) become other characters, one for one, so offsets hold.
	 */
	private function encodeSingleBrackets( string $text ): string {
		$text = strtr( $text, [ '[' => "\x01", ']' => "\x02" ] );

		return str_replace(
			[ "\x01\x01", "\x02\x02\x02\x02", "\x02\x02\x02", "\x02\x02" ],
			[ '[[', ']]]]', "\x02]]", ']]' ],
			$text
		);
	}

	/**
	 * Source with everything this processor must not read annotations from
	 * (templates, extension tags, nowiki, comments, HTML tags) overwritten,
	 * offsets kept. In steps, each reading what the ones before left, so that a
	 * comment opener inside nowiki opens no comment.
	 */
	private function mask( ParsoidExtensionAPI $extApi, Element|DocumentFragment $root, string $source ): string {
		$masked = $this->maskRanges( $source, $this->domRanges( $root, $source ) );

		$masked = $this->maskRanges( $masked, $this->patternRanges( $masked, [
			'/<!--.*?(?:-->|$)/s',
			'/<includeonly(?:\s[^>]*?)?>.*?(?:<\/includeonly\s*>|$)/si',
		] ) );

		$quote = static fn ( array $names ) => implode( '|', array_map( static fn ( $name ) => preg_quote( $name, '/' ), $names ) );
		$extensionTags = $quote( array_keys( $extApi->getSiteConfig()->getExtensionTagNameMap() ) );
		$htmlTags = $quote( array_keys( Sanitizer::getRecognizedTagData()['htmlelements'] ) );

		return $this->maskRanges( $masked, [
			...$this->extensionTagRanges( $masked, $extensionTags ),
			// Legacy sanitizes attributes before InternalParseBeforeLinks, so
			// [[P::v]] inside an attribute is never an annotation
			...$this->patternRanges( $masked, [ '/<\/?(?:' . $htmlTags . ')(?:\s[^<>]*)?>/i' ] ),
		] );
	}

	/**
	 * Source ranges of the transclusions, extension output and nowiki in the
	 * DOM, and of the calls in templated attributes
	 *
	 * @return int[][]
	 */
	private function domRanges( Element|DocumentFragment $root, string $source ): array {
		$ranges = [];

		foreach ( DOMCompat::querySelectorAll( $root, '[typeof]' ) as $element ) {
			$opaque = (bool)preg_match( self::MASKED_TYPEOF, DOMCompat::getAttribute( $element, 'typeof' ) ?? '' );

			if ( !$opaque && !DOMUtils::hasTypeOf( $element, 'mw:ExpandedAttrs' ) ) {
				continue;
			}

			if ( $element->parentNode instanceof Element && WTUtils::fromEncapsulatedContent( $element->parentNode ) ) {
				continue;
			}

			$dsr = DOMDataUtils::getDataParsoid( $element )->dsr ?? null;

			if ( $dsr === null || $dsr->start === null || $dsr->end === null ) {
				continue;
			}

			if ( $opaque ) {
				$ranges[] = [ $dsr->start, $dsr->end ];
				continue;
			}

			// Calls in an attribute, such as [[P::{{#ask:[[Q::v]]|format=count}}]],
			// whose brackets the legacy parser has expanded away; an element
			// other than a link holds its attributes in its opening tag
			$end = DOMUtils::nodeName( $element ) === 'a' || $dsr->openWidth === null ? $dsr->end : $dsr->start + $dsr->openWidth;
			preg_match_all( self::CALL_PATTERN, substr( $source, $dsr->start, $end - $dsr->start ), $calls, PREG_OFFSET_CAPTURE );

			foreach ( $calls[0] as [ $call, $offset ] ) {
				$ranges[] = [ $dsr->start + $offset, $dsr->start + $offset + strlen( $call ) ];
			}
		}

		return $ranges;
	}

	/**
	 * @return int[][]
	 */
	private function patternRanges( string $text, array $patterns ): array {
		$ranges = [];

		foreach ( $patterns as $pattern ) {
			if ( preg_match_all( $pattern, $text, $matches, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches[0] as [ $match, $start ] ) {
					$ranges[] = [ $start, $start + strlen( $match ) ];
				}
			}
		}

		return $ranges;
	}

	private function maskRanges( string $text, array $ranges ): string {
		usort( $ranges, static fn ( $a, $b ) => $a[0] <=> $b[0] );

		$masked = '';
		$offset = 0;

		foreach ( $ranges as [ $start, $end ] ) {
			if ( $end <= $offset ) {
				continue;
			}

			$start = max( $start, $offset );
			$masked .= substr( $text, $offset, $start - $offset ) . str_repeat( self::MASK, $end - $start );
			$offset = $end;
		}

		return $masked . substr( $text, $offset );
	}

	/**
	 * Extension tags with their content, such as tags in attributes that the
	 * DOM keeps no range for. Linear: an opening tag without a closing one does
	 * not search again, as in the legacy preprocessor.
	 *
	 * @return int[][]
	 */
	private function extensionTagRanges( string $source, string $names ): array {
		$ranges = [];
		$noMoreClosingTag = [];
		$nextGreaterThan = -1;
		$offset = 0;

		while ( preg_match( '/<(' . $names . ')(?=[\s\/>])/i', $source, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start = $match[0][1];
			$nameEnd = $start + strlen( $match[0][0] );
			$offset = $start + 1;

			if ( $source[$nameEnd] === '/' ) {
				if ( ( $source[$nameEnd + 1] ?? '' ) === '>' ) {
					$offset = $nameEnd + 2;
					$ranges[] = [ $start, $offset ];
				}

				continue;
			}

			if ( $source[$nameEnd] === '>' ) {
				$openEnd = $nameEnd + 1;
			} else {
				// One search per ">", for many tags before the same one
				if ( $nextGreaterThan < $nameEnd ) {
					$nextGreaterThan = strpos( $source, '>', $nameEnd );

					if ( $nextGreaterThan === false ) {
						break;
					}
				}

				$openEnd = $nextGreaterThan + 1;

				if ( $source[$nextGreaterThan - 1] === '/' ) {
					$offset = $openEnd;
					$ranges[] = [ $start, $offset ];
					continue;
				}
			}

			$name = strtolower( $match[1][0] );

			if ( isset( $noMoreClosingTag[$name] ) ) {
				continue;
			}

			if ( preg_match( '/<\/' . preg_quote( $name, '/' ) . '\s*>/i', $source, $close, PREG_OFFSET_CAPTURE, $openEnd ) ) {
				$offset = $close[0][1] + strlen( $close[0][0] );
				$ranges[] = [ $start, $offset ];
			} else {
				$noMoreClosingTag[$name] = true;
			}
		}

		return $ranges;
	}

	/**
	 * Annotations come in source order: each resumes below the deepest element
	 * the one before descended into that still holds it
	 */
	private function locateFrom( Element|DocumentFragment $root, int $start, int $end, string $source ): ?array {
		while ( $this->path !== [] ) {
			[ $node, $nodeStart, $nodeEnd ] = $this->path[count( $this->path ) - 1];

			if ( $nodeStart <= $start && $nodeEnd >= $end ) {
				return $this->locate( $node, $start, $end, $source );
			}

			array_pop( $this->path );
		}

		return $this->locate( $root, $start, $end, $source );
	}

	/**
	 * Finds the DOM nodes that represent source[start, end), splitting text
	 * nodes at the boundaries. Returns null where the range does not map onto
	 * whole nodes; such an annotation is stored but keeps Parsoid's rendering.
	 * Annotations are located in source order, so each node's children are
	 * searched from where the previous annotation ended.
	 */
	private function locate( Element|DocumentFragment $node, int $start, int $end, string $source, ?array $inner = null ): ?array {
		if ( !$this->rangeCache->offsetExists( $node ) ) {
			$children = DOMUtils::childNodes( $node );
			$this->rangeCache[$node] = [ $children, $this->childRanges( $children, $inner ?? [ 0, strlen( $source ) ] ), 0 ];
		}

		[ $children, $ranges, $cursor ] = $this->rangeCache[$node];
		$count = count( $children );

		while ( $cursor < $count && $ranges[$cursor] !== null && $ranges[$cursor][1] <= $start ) {
			$cursor++;
		}

		$first = $last = null;

		for ( $i = $cursor; $i < $count; $i++ ) {
			if ( $ranges[$i] === null ) {
				continue;
			}

			[ $childStart, $childEnd ] = $ranges[$i];

			if ( $childStart >= $end ) {
				break;
			}

			$child = $children[$i];

			if ( $child instanceof Element && $childStart <= $start && $childEnd >= $end ) {
				$this->rangeCache[$node] = [ $children, $ranges, $cursor ];
				return $this->locateIn( $child, $childStart, $childEnd, $start, $end, $source );
			}

			if ( $first === null && $childEnd > $start ) {
				$first = $i;
			}

			$last = $i;
		}

		$this->rangeCache[$node] = [ $children, $ranges, $cursor ];

		if ( $first === null || $last === null ) {
			return null;
		}

		for ( $i = $first; $i <= $last; $i++ ) {
			if ( $ranges[$i] === null ) {
				return null;
			}
		}

		$splitsEnd = $ranges[$last][1] > $end;
		$splitsStart = $ranges[$first][0] < $start;

		if (
			( $splitsEnd && !$this->isSourceText( $children[$last], $ranges[$last], $source ) ) ||
			( $splitsStart && !$this->isSourceText( $children[$first], $ranges[$first], $source ) )
		) {
			return null;
		}

		if ( $splitsEnd ) {
			$this->split( $children, $ranges, $last, $end, $source );
		}

		if ( $splitsStart ) {
			$this->split( $children, $ranges, $first, $start, $source );
			$first++;
			$last++;
		}

		$this->rangeCache[$node] = [ $children, $ranges, $last + 1 ];

		return [ 'nodes' => array_slice( $children, $first, $last - $first + 1 ), 'end' => $end ];
	}

	private function locateIn( Element $child, int $childStart, int $childEnd, int $start, int $end, string $source ): ?array {
		if ( DOMUtils::nodeName( $child ) === 'a' && $childStart === $start && ( $childEnd === $end || $this->hasTail( $child, $childEnd - $end ) ) ) {
			return [ 'nodes' => [ $child ], 'end' => $childEnd ];
		}

		// The descent starts outside transclusions and extension output
		if ( $this->isEncapsulationWrapper( $child ) ) {
			return null;
		}

		$this->path[] = [ $child, $childStart, $childEnd ];
		$dsr = DOMDataUtils::getDataParsoid( $child )->dsr;

		return $this->locate( $child, $start, $end, $source, [ $childStart + ( $dsr->openWidth ?? 0 ), $childEnd - ( $dsr->closeWidth ?? 0 ) ] );
	}

	private function hasTail( Element $link, int $tailLength ): bool {
		$tail = DOMDataUtils::getDataParsoid( $link )->tail ?? '';

		return $tail !== '' && strlen( $tail ) === $tailLength;
	}

	private function isSourceText( Node $node, array $range, string $source ): bool {
		if ( !$node instanceof Text ) {
			return false;
		}

		if ( !$this->sourceTexts->offsetExists( $node ) ) {
			if ( substr( $source, $range[0], $range[1] - $range[0] ) !== $node->nodeValue ) {
				return false;
			}

			$this->sourceTexts[$node] = true;
		}

		return true;
	}

	/**
	 * Splits the text node at $children[$i], whose text is the source in its
	 * range, at a source offset.
	 */
	private function split( array &$children, array &$ranges, int $i, int $offset, string $source ): void {
		[ $start, $end ] = $ranges[$i];

		// DOM offsets count characters, source offsets bytes
		$tail = $children[$i]->splitText( mb_strlen( substr( $source, $start, $offset - $start ), 'UTF-8' ) );
		$this->sourceTexts[$tail] = true;

		$ranges[$i] = [ $start, $offset ];
		array_splice( $children, $i + 1, 0, [ $tail ] );
		array_splice( $ranges, $i + 1, 0, [ [ $offset, $end ] ] );
	}

	/**
	 * Source ranges of a node's children, null where unknown: elements from
	 * their own dsr, text and comments from their neighbours.
	 */
	private function childRanges( array $children, array $inner ): array {
		$count = count( $children );
		$ranges = array_fill( 0, $count, null );

		foreach ( $children as $i => $child ) {
			if ( $child instanceof Element ) {
				$dsr = DOMDataUtils::getDataParsoid( $child )->dsr ?? null;

				if ( $dsr !== null && $dsr->start !== null && $dsr->end !== null ) {
					$ranges[$i] = [ $dsr->start, $dsr->end ];
				}
			}
		}

		// Runs of text and comment nodes fill the gap between their element
		// neighbours; a run of several is laid out by length
		for ( $i = 0; $i < $count; $i++ ) {
			if ( $children[$i] instanceof Element ) {
				continue;
			}

			$j = $i;

			while ( $j + 1 < $count && !$children[$j + 1] instanceof Element ) {
				$j++;
			}

			$start = $i === 0 ? $inner[0] : ( $ranges[$i - 1][1] ?? null );
			$end = $j === $count - 1 ? $inner[1] : ( $ranges[$j + 1][0] ?? null );

			if ( $start !== null && $end !== null && $end >= $start ) {
				$offset = $start;

				for ( $k = $i; $k <= $j; $k++ ) {
					$ranges[$k] = [ $offset, $k === $j ? $end : $offset + $this->sourceLength( $children[$k] ) ];
					$offset = $ranges[$k][1];
				}
			}

			$i = $j;
		}

		return $ranges;
	}

	private function sourceLength( Node $node ): int {
		if ( $node instanceof Comment ) {
			return WTUtils::decodedCommentLength( $node );
		}

		return $node instanceof Text ? strlen( $node->nodeValue ?? '' ) : 0;
	}

	/**
	 * Annotations that templates and extensions produced, in document order.
	 */
	private function embeddedItems( ParsoidExtensionAPI $extApi, Element|DocumentFragment $root ): array {
		$items = [];
		$this->collect( $extApi, $root, null, $items );

		return $items;
	}

	/**
	 * $fragmentPos is where the sealed fragment being read is, null outside one.
	 */
	private function collect( ParsoidExtensionAPI $extApi, Element|DocumentFragment $parent, ?int $fragmentPos, array &$items ): void {
		for ( $child = $parent->firstChild; $child !== null; $child = $child->nextSibling ) {
			if ( $child instanceof Element ) {
				$this->collectFrom( $extApi, $child, $fragmentPos, $items );
			} elseif (
				$child instanceof Text &&
				str_contains( $child->nodeValue ?? '', '[[' )
			) {
				$place = $this->itemPlace( $extApi, $child, $fragmentPos );

				if ( $place !== null ) {
					$this->collectTexts( $child, $place[0], $place[1], $items );
				}
			}
		}
	}

	private function collectFrom( ParsoidExtensionAPI $extApi, Element $element, ?int $fragmentPos, array &$items ): void {
		// Content Cite and similar extensions keep in sealed fragments until
		// their own post-processor runs
		if ( DOMUtils::matchTypeOf( $element, '#^mw:DOMFragment/sealed/#' ) !== null ) {
			$fragmentPos ??= $this->encapsulationStart( $element )
				?? DOMDataUtils::getDataParsoid( $element )->dsr->start ?? PHP_INT_MAX;

			$this->collect( $extApi, WTUtils::getDOMFragmentContents( $element ), $fragmentPos, $items );
			return;
		}

		if ( $this->isOpaque( $element ) ) {
			return;
		}

		if ( $this->isAnnotationLink( $element ) ) {
			$place = $this->itemPlace( $extApi, $element, $fragmentPos );

			if ( $place !== null ) {
				$items[] = $this->linkItem( $element, $place[0], $place[1] );
			}

			return;
		}

		$this->collect( $extApi, $element, $fragmentPos, $items );
	}

	/**
	 * Where an annotation in $node goes in document order, and whether it
	 * needs its source; null where annotations are not read. They are read in
	 * templates and parser functions, and in extensions whose content is
	 * wikitext that Parsoid parses. Legacy-rendered tags ran SMW's own hooks,
	 * and display-only tags hold no annotations. Extensions such as Cite and
	 * gallery serialize their content from the DOM, so an annotation there
	 * needs its source; template output is serialized from the template call.
	 *
	 * @return ?array [ position, needs its source ]
	 */
	private function itemPlace( ParsoidExtensionAPI $extApi, Node $node, ?int $fragmentPos ): ?array {
		if ( $fragmentPos !== null ) {
			return [ $fragmentPos, true ];
		}

		$wrapper = $this->encapsulationWrapper( $node );

		if ( $wrapper === null ) {
			return null;
		}

		$extension = DOMUtils::matchTypeOf( $wrapper, '#^mw:Extension/#' );

		if ( $extension !== null ) {
			$siteConfig = $extApi->getSiteConfig();
			$name = substr( $extension, strlen( 'mw:Extension/' ) );

			if ( $siteConfig->getExtTagImpl( $name ) === null || !( $siteConfig->getExtTagConfig( $name )['options']['hasWikitextInput'] ?? true ) ) {
				return null;
			}
		}

		return [ DOMDataUtils::getDataParsoid( $wrapper )->dsr->start ?? PHP_INT_MAX, $extension !== null ];
	}

	/**
	 * Reads the annotations in a text node, and one that starts there and ends
	 * in a later one.
	 */
	private function collectTexts( Text $text, int $pos, bool $placeholder, array &$items ): void {
		$value = $text->nodeValue ?? '';
		$offset = 0;

		preg_match_all( self::TEXT_PATTERN, $value, $matches, PREG_OFFSET_CAPTURE );

		foreach ( $matches[0] as [ $match, $start ] ) {
			$offset = $start + strlen( $match );
			$items[] = $this->textItem( [ $text ], $start, $offset, $this->escapeText( $match ), $pos, $placeholder );
		}

		if ( !preg_match( self::OPEN_PATTERN, $value, $open, PREG_OFFSET_CAPTURE, $offset ) ) {
			return;
		}

		$run = $this->closingRun( $text, $this->escapeText( $open[0][0] ) );

		if ( $run !== null ) {
			[ $nodes, $end, $wikitext ] = $run;
			$items[] = $this->textItem( [ $text, ...$nodes ], $open[0][1], $end, $wikitext, $pos, $placeholder );
		}
	}

	/**
	 * Follows an annotation that starts in $text through the inline content
	 * after it.
	 *
	 * @return ?array [ the nodes it continues into, the last one the text node
	 *  it ends in; the byte offset of its end there; its wikitext ]
	 */
	private function closingRun( Text $text, string $wikitext ): ?array {
		$nodes = [];
		$node = $this->nextInline( $text );

		while ( $node !== null ) {
			if ( $node instanceof Element && $this->isWrapperSpan( $node ) ) {
				$node = $node->firstChild ?? $this->nextInline( $node );
				continue;
			}

			if ( $node instanceof Text && preg_match( self::CLOSE_PATTERN, $node->nodeValue ?? '', $close ) ) {
				$nodes[] = $node;
				return [ $nodes, strlen( $close[0] ), $wikitext . $this->escapeText( $close[0] ) ];
			}

			$part = $this->inlineWikitext( $node, false );

			if ( $part === null ) {
				return null;
			}

			'@phan-var Element|Text|Comment $node';
			$wikitext .= $part;
			$nodes[] = $node;
			$node = $this->nextInline( $node );
		}

		return null;
	}

	/**
	 * The node after $node on the same line of inline content, where Parsoid
	 * wraps the text of a transclusion in spans of its own
	 */
	private function nextInline( Element|Text|Comment $node ): ?Node {
		while ( $node->nextSibling === null ) {
			$parent = $node->parentNode;

			if ( !$parent instanceof Element || !$this->isWrapperSpan( $parent ) ) {
				return null;
			}

			$node = $parent;
		}

		$next = $node->nextSibling;
		'@phan-var ?Node $next';

		return $next;
	}

	private function isWrapperSpan( Element $element ): bool {
		return DOMUtils::nodeName( $element ) === 'span' &&
			$element->hasAttribute( 'about' ) &&
			!WTUtils::isLiteralHTMLNode( $element ) &&
			!DOMUtils::hasTypeOf( $element, 'mw:Entity' );
	}

	/**
	 * Wikitext of content Parsoid split an annotation's value into: text,
	 * entities, HTML tags, italic and bold, and with links in values on,
	 * links. Null for anything else, such as transclusions and extension
	 * output, which the legacy parser would not read as part of a value
	 * either. In a caption, the text of anything else.
	 */
	private function inlineWikitext( Node $node, bool $caption ): ?string {
		if ( $node instanceof Comment ) {
			return '';
		}

		if ( $node instanceof Text ) {
			$text = $node->nodeValue ?? '';

			return $caption || strpbrk( $text, '[]' ) === false ? $this->escapeText( $text ) : null;
		}

		$wikitext = $node instanceof Element ? $this->elementWikitext( $node, $caption ) : null;

		return $wikitext ?? ( $caption ? wfEscapeWikiText( $node->textContent ) : null );
	}

	private function elementWikitext( Element $element, bool $caption ): ?string {
		$dataParsoid = DOMDataUtils::getDataParsoid( $element );

		if ( DOMUtils::hasTypeOf( $element, 'mw:Entity' ) ) {
			return $dataParsoid->src ?? null;
		}

		$name = DOMUtils::nodeName( $element );

		if ( $name === 'a' && !$caption && $this->linksInValues && DOMUtils::matchRel( $element, '#^mw:WikiLink$#' ) !== null ) {
			$linkCaption = $this->childrenWikitext( $element, false );

			// An annotation in the value is an item of its own
			return $linkCaption === null || $this->isAnnotationLink( $element ) ? null : $this->linkWikitext( $element, $linkCaption );
		}

		if ( $element->hasAttribute( 'typeof' ) ) {
			return null;
		}

		// '' and ''' give i and b
		if ( in_array( $name, [ 'i', 'b' ], true ) && !WTUtils::isLiteralHTMLNode( $element ) ) {
			$quotes = $name === 'i' ? "''" : "'''";
			$content = $this->childrenWikitext( $element, $caption );

			return $content === null ? null : $quotes . $content . $quotes;
		}

		if ( !WTUtils::isLiteralHTMLNode( $element ) ) {
			return null;
		}

		$wikitext = '<' . $name;

		foreach ( $element->attributes as $attribute ) {
			if ( !in_array( $attribute->name, [ 'about', self::DATA_OBJECT_ATTRIBUTE ], true ) ) {
				$wikitext .= ' ' . $attribute->name . '="' . htmlspecialchars( $attribute->value ) . '"';
			}
		}

		if ( in_array( $name, self::VOID_ELEMENTS, true ) ) {
			return $wikitext . ( ( $dataParsoid->selfClose ?? false ) ? ' />' : '>' );
		}

		$content = $this->childrenWikitext( $element, $caption );

		return $content === null ? null : $wikitext . '>' . $content . '</' . $name . '>';
	}

	private function childrenWikitext( Element $element, bool $caption ): ?string {
		$wikitext = '';

		foreach ( DOMUtils::childNodes( $element ) as $child ) {
			$part = $this->inlineWikitext( $child, $caption );

			if ( $part === null ) {
				return null;
			}

			$wikitext .= $part;
		}

		return $wikitext;
	}

	/**
	 * DOM text holds "<" and ">" that the wikitext had as entities, or that
	 * the legacy parser escapes before it reads annotations
	 */
	private function escapeText( string $text ): string {
		return strtr( $text, [ '<' => '&lt;', '>' => '&gt;' ] );
	}

	private function textItem( array $nodes, int $start, int $end, string $wikitext, int $pos, bool $placeholder ): array {
		return [
			'kind' => 'text',
			'pos' => $pos,
			'wikitext' => $wikitext,
			'nodes' => $nodes,
			'start' => $start,
			'end' => $end,
			'placeholder' => $placeholder,
		];
	}

	private function isAnnotationLink( Element $element ): bool {
		if ( DOMUtils::nodeName( $element ) !== 'a' || DOMUtils::matchRel( $element, '#^mw:WikiLink(/Interwiki)?$#' ) === null ) {
			return false;
		}

		$target = DOMDataUtils::getDataParsoid( $element )->sa['href'] ?? null;

		// LinksProcessor's pattern needs a property name that does not start with ":"
		if ( !is_string( $target ) || str_starts_with( ltrim( $target ), ':' ) || !$this->looksLikeAnnotation( $target ) ) {
			return false;
		}

		// Links to special pages, such as a query's "further results" link to
		// Special:Ask/[[P::v]], are no annotations
		$title = Title::newFromText( DOMCompat::getAttribute( $element, 'title' ) ?? '' );

		return $title === null || !$title->isSpecialPage();
	}

	private function linkItem( Element $link, int $pos, bool $placeholder ): array {
		return [
			'kind' => 'link',
			'pos' => $pos,
			'wikitext' => $this->linkWikitext( $link, $this->captionWikitext( $link ) ),
			'node' => $link,
			'placeholder' => $placeholder,
		];
	}

	private function linkWikitext( Element $link, string $caption ): string {
		$dataParsoid = DOMDataUtils::getDataParsoid( $link );
		$target = $dataParsoid->sa['href'] ?? '';
		$tail = $dataParsoid->tail ?? '';

		if ( ( $dataParsoid->stx ?? null ) !== 'piped' ) {
			return '[[' . $target . ']]' . $tail;
		}

		// The link's text ends with its trail
		if ( $tail !== '' && str_ends_with( $caption, $tail ) ) {
			$caption = substr( $caption, 0, -strlen( $tail ) );
		}

		return '[[' . $target . '|' . $caption . ']]' . $tail;
	}

	private function captionWikitext( Element $link ): string {
		return $this->childrenWikitext( $link, true ) ?? '';
	}

	/**
	 * The first node of the transclusion or extension output $node is in. Its
	 * nodes share an about ID, which other nodes such as a link with a templated
	 * target (mw:ExpandedAttrs) also carry.
	 */
	private function encapsulationWrapper( Node $node ): ?Element {
		for ( $current = $node; $current !== null; $current = $current->parentNode ) {
			if ( $current instanceof Element && $this->isEncapsulationWrapper( $current ) ) {
				return $this->runStart( $current );
			}
		}

		return null;
	}

	private function isEncapsulationWrapper( Element $element ): bool {
		return $element->hasAttribute( 'about' ) &&
			DOMUtils::matchTypeOf( $this->runStart( $element ), self::ENCAPSULATION_TYPEOF ) !== null;
	}

	/**
	 * The first of the siblings before $element with its about ID; a long
	 * inline transclusion has many
	 */
	private function runStart( Element $element ): Element {
		$about = $element->getAttribute( 'about' );
		$run = [];
		$first = $element;

		while ( !$this->runStarts->offsetExists( $first ) ) {
			$run[] = $first;
			$previous = $first->previousSibling;

			if ( !$previous instanceof Element || $previous->getAttribute( 'about' ) !== $about ) {
				break;
			}

			$first = $previous;
		}

		$start = $this->runStarts->offsetExists( $first ) ? $this->runStarts[$first] : $first;

		foreach ( $run as $node ) {
			$this->runStarts[$node] = $start;
		}

		return $start;
	}

	private function encapsulationStart( Node $node ): ?int {
		$wrapper = $this->encapsulationWrapper( $node );

		return $wrapper === null ? null : DOMDataUtils::getDataParsoid( $wrapper )->dsr->start ?? PHP_INT_MAX;
	}

	private function isOpaque( Element $element ): bool {
		$name = DOMUtils::nodeName( $element );

		// A <pre> tag holds text; an indented line, wikitext
		if ( in_array( $name, self::SKIP_ELEMENTS, true ) || ( $name === 'pre' && WTUtils::isLiteralHTMLNode( $element ) ) ) {
			return true;
		}

		return DOMUtils::matchTypeOf( $element, '#^mw:Nowiki#' ) !== null;
	}

	/**
	 * Templates and tags inside an annotation (`[[P::{{FULLPAGENAME}}]]`)
	 * are expanded first, as they are before InternalParseBeforeLinks:
	 * templates expanded, extension tags and nowiki as strip markers.
	 */
	private function expand( string $wikitext, Title $title, $pageConfig ): string {
		if ( !str_contains( $wikitext, '{{' ) && !str_contains( $wikitext, '<' ) ) {
			return $wikitext;
		}

		if ( $this->expander === null ) {
			$this->expander = MediaWikiServices::getInstance()->getParserFactory()->create();
			'@phan-var \MediaWiki\Parser\Parsoid\Config\PageConfig $pageConfig';
			$this->expander->startExternalParse( $title, $pageConfig->getParserOptions(), Parser::OT_HTML, true, $pageConfig->getRevisionId() );
		}

		return $this->expander->replaceVariables( $wikitext );
	}

	private function expanderStripState(): StripState {
		return $this->expander === null ? new StripState() : $this->expander->getStripState();
	}

	/**
	 * Parser functions inside annotations (such as #info) add their modules to
	 * the parser that expanded them
	 */
	private function copyModules( ParserOutput $from, ParserOutput $to ): void {
		$to->addModules( $from->getModules() );
		$to->addModuleStyles( $from->getModuleStyles() );
		foreach ( $from->getJsConfigVars() as $key => $value ) {
			$to->setJsConfigVar( $key, $value );
		}
	}

	/**
	 * Renders the annotations in a few wikitextToDOM() calls.
	 */
	private function render( ParsoidExtensionAPI $extApi, array &$items ): void {
		$batch = [];
		$html = [];

		foreach ( $items as $i => $item ) {
			if ( $item['kind'] === 'source' && $item['target'] === null ) {
				continue;
			}

			if ( !preg_match( '/[\[\]{}<>&\'_~*#;:=|\\\\\n-]/', $item['rendered'] ) && trim( $item['rendered'] ) === $item['rendered'] ) {
				$wrapper = $this->newSpan( $extApi );
				$wrapper->appendChild( $extApi->getTopLevelDoc()->createTextNode( $item['rendered'] ) );
				$items[$i]['wrapper'] = $wrapper;
				continue;
			}

			$wikitext = $this->protectHtml( $item['rendered'], $html );

			if ( str_contains( $wikitext, "\n" ) ) {
				$items[$i]['wrapper'] = $this->toWrapper( $extApi, $wikitext, $html );
				continue;
			}

			$batch[] = '<span data-smw-annotation="' . $this->token . '-' . $i . '">' . $wikitext . '</span>';
		}

		if ( $batch === [] ) {
			return;
		}

		foreach ( array_chunk( $batch, self::RENDER_PART_SIZE ) as $part ) {
			$fragment = $this->parseInline( $extApi, implode( "\n", $part ) );

			foreach ( DOMCompat::querySelectorAll( $fragment, 'span[data-smw-annotation]' ) as $span ) {
				$i = $this->keyOf( $span, 'data-smw-annotation' );

				if ( $i === null || isset( $items[$i]['wrapper'] ) ) {
					continue;
				}

				// A fresh element: the batch span's data-parsoid (stx=html) would
				// make html2wt serialize it as an HTML tag
				$wrapper = $this->newSpan( $extApi );
				DOMUtils::migrateChildren( $span, $wrapper );
				$this->restoreHtml( $wrapper, $html );
				$items[$i]['wrapper'] = $wrapper;
			}
		}
	}

	private function keyOf( Element $element, string $attribute ): ?int {
		$value = DOMCompat::getAttribute( $element, $attribute ) ?? '';
		$prefix = $this->token . '-';

		return str_starts_with( $value, $prefix ) ? (int)substr( $value, strlen( $prefix ) ) : null;
	}

	private function newSpan( ParsoidExtensionAPI $extApi ): Element {
		$span = $extApi->getTopLevelDoc()->createElement( 'span' );
		'@phan-var Element $span';

		return $span;
	}

	private function toWrapper( ParsoidExtensionAPI $extApi, string $wikitext, array $html ): Element {
		$wrapper = $this->newSpan( $extApi );
		$wrapper->appendChild( $this->parseInline( $extApi, $wikitext ) );
		$this->restoreHtml( $wrapper, $html );

		return $wrapper;
	}

	private function parseInline( ParsoidExtensionAPI $extApi, string $wikitext ): DocumentFragment {
		return $extApi->wikitextToDOM(
			$wikitext,
			[ 'parseOpts' => [ 'extTag' => null, 'context' => 'inline' ], 'clearDSROffsets' => true ],
			false
		);
	}

	/**
	 * Highlighters (error and tooltip markup) carry HTML in their attributes
	 * that parsing them as wikitext would rewrite; their opening tags are kept
	 * aside and put back after rendering, while their content is rendered.
	 */
	private function protectHtml( string $wikitext, array &$html ): string {
		$token = $this->token;

		return preg_replace_callback(
			'/<span class="smw-highlighter"[^>]*>/',
			static function ( $m ) use ( &$html, $token ) {
				$key = count( $html );
				$html[$key] = $m[0];
				return '<span data-smw-highlighter="' . $token . '-' . $key . '">';
			},
			$wikitext
		);
	}

	private function restoreHtml( Element $wrapper, array $html ): void {
		if ( $html === [] ) {
			return;
		}

		foreach ( DOMCompat::querySelectorAll( $wrapper, 'span[data-smw-highlighter]' ) as $span ) {
			$key = $this->keyOf( $span, 'data-smw-highlighter' );

			if ( $key === null ) {
				continue;
			}

			$span->removeAttribute( 'data-smw-highlighter' );

			// -{R|…}- is LanguageConverter markup for raw text
			$attributes = preg_replace( '/-\{R\|(.*?)\}-/s', '$1', Sanitizer::decodeTagAttributes( substr( $html[$key], strlen( '<span' ), -1 ) ) );

			// A value can hold a span of the same class: it gets what the legacy
			// parser allows a span, as Parsoid escapes it in wikitext
			foreach ( Sanitizer::validateTagAttributes( $attributes, 'span' ) as $name => $value ) {
				$span->setAttribute( preg_replace( self::PARSOID_ATTRIBUTES, 'data-x-$1', $name ), $value );
			}
		}
	}

	/**
	 * @return string[] link targets of the nodes the annotation replaced
	 */
	private function replace( array $item ): array {
		$wrapper = $item['wrapper'];

		if ( $item['kind'] === 'source' ) {
			$nodes = $item['target']['nodes'];

			if ( $nodes[0]->parentNode === null ) {
				return [];
			}

			$this->markPlaceholder( $wrapper, $item['wikitext'], [ $item['pos'], $item['pos'] + strlen( $item['wikitext'] ) ] );
			$nodes[0]->parentNode->insertBefore( $wrapper, $nodes[0] );

			foreach ( $nodes as $node ) {
				$node->parentNode->removeChild( $node );
			}

			return $this->linkTargets( ...$nodes );
		}

		if ( $item['kind'] === 'text' ) {
			$this->replaceText( $item, $wrapper );
			return [];
		}

		$node = $item['node'];

		if ( $node->parentNode === null ) {
			return [];
		}

		foreach ( [ 'about', 'typeof' ] as $attribute ) {
			if ( $node->hasAttribute( $attribute ) ) {
				$wrapper->setAttribute( $attribute, $node->getAttribute( $attribute ) );
			}
		}

		$dataMw = DOMDataUtils::getDataMwIfExists( $node );

		if ( $dataMw !== null ) {
			DOMDataUtils::setDataMw( $wrapper, $dataMw );
		}

		if ( $node->hasAttribute( 'about' ) ) {
			DOMDataUtils::setDataParsoid( $wrapper, DOMDataUtils::getDataParsoid( $node ) );
		} elseif ( $item['placeholder'] ) {
			$this->markPlaceholder( $wrapper, $item['wikitext'], null );
		} elseif ( !$wrapper->hasAttribute( 'typeof' ) ) {
			// Inside template output nothing serializes the wrapper: insert its content
			DOMUtils::migrateChildren( $wrapper, $node->parentNode, $node );
			$node->parentNode->removeChild( $node );
			return $this->linkTargets( $node );
		}

		$node->parentNode->replaceChild( $wrapper, $node );

		return $this->linkTargets( $node );
	}

	/**
	 * Replaces the annotation's part of its text nodes, and the nodes between.
	 */
	private function replaceText( array $item, Element $wrapper ): void {
		$nodes = $item['nodes'];
		$first = $nodes[0];
		$last = $nodes[count( $nodes ) - 1];

		if ( $first->parentNode === null || $last->parentNode === null ) {
			return;
		}

		// DOM offsets count characters, item offsets bytes
		$lastText = $last->nodeValue ?? '';

		if ( $item['end'] < strlen( $lastText ) ) {
			$last->splitText( mb_strlen( substr( $lastText, 0, $item['end'] ), 'UTF-8' ) );
		}

		$annotation = $item['start'] > 0
			? $first->splitText( mb_strlen( substr( $first->nodeValue ?? '', 0, $item['start'] ), 'UTF-8' ) )
			: $first;

		if ( $item['placeholder'] ) {
			$this->markPlaceholder( $wrapper, $item['wikitext'], null );
			$annotation->parentNode->insertBefore( $wrapper, $annotation );
		} else {
			DOMUtils::migrateChildren( $wrapper, $annotation->parentNode, $annotation );
		}

		foreach ( [ $annotation, ...array_slice( $nodes, 1 ) ] as $node ) {
			$node->parentNode->removeChild( $node );
		}
	}

	/**
	 * Parsoid records the link of `[[P::v]]` (to the page "P::v") before
	 * extension processors run, and ParserOutput offers no way to remove it.
	 *
	 * @return string[] "namespace:dbkey" of each link that looks like an annotation
	 */
	private function linkTargets( Node ...$nodes ): array {
		$targets = [];

		foreach ( $nodes as $node ) {
			if ( !$node instanceof Element && !$node instanceof DocumentFragment ) {
				continue;
			}

			$links = DOMCompat::querySelectorAll( $node, 'a[rel~="mw:WikiLink"]' );

			if ( $node instanceof Element && DOMUtils::nodeName( $node ) === 'a' ) {
				$links = [ $node, ...$links ];
			}

			foreach ( $links as $link ) {
				$text = DOMCompat::getAttribute( $link, 'title' ) ?? '';

				if ( !$this->looksLikeAnnotation( $text ) ) {
					continue;
				}

				$title = Title::newFromText( $text );

				if ( $title !== null ) {
					$targets[] = $title->getNamespace() . ':' . $title->getDBkey();
				}
			}
		}

		return $targets;
	}

	/**
	 * A paragraph that holds nothing but annotations rendering nothing (such
	 * as `[[P::v| ]]`) gets the class MediaWiki hides empty elements with;
	 * the legacy parser emits no paragraph there.
	 */
	private function markEmptyParagraph( Element $paragraph ): void {
		if ( DOMUtils::nodeName( $paragraph ) !== 'p' || trim( $paragraph->textContent ) !== '' ) {
			return;
		}

		for ( $child = $paragraph->firstChild; $child !== null; $child = $child->nextSibling ) {
			if ( $child instanceof Element && (
				!DOMUtils::hasTypeOf( $child, 'mw:Placeholder' ) ||
				trim( $child->textContent ) !== '' ||
				DOMCompat::querySelector( $child, '*' ) !== null
			) ) {
				return;
			}
		}

		DOMCompat::getClassList( $paragraph )->add( 'mw-empty-elt' );
	}

	private function markPlaceholder( Element $wrapper, string $source, ?array $dsr ): void {
		DOMUtils::addTypeOf( $wrapper, 'mw:Placeholder' );
		$dataParsoid = DOMDataUtils::getDataParsoid( $wrapper );
		$dataParsoid->src = $source;

		if ( $dsr !== null ) {
			$dataParsoid->dsr = new DomSourceRange( $dsr[0], $dsr[1], null, null );
		}
	}

}
