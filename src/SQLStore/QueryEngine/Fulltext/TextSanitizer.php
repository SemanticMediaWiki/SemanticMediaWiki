<?php

namespace SMW\SQLStore\QueryEngine\Fulltext;

use Cdb\Reader;
use Exception;
use IntlRuleBasedBreakIterator;
use SMW\Utils\Normalizer;
use TextCat;
use Transliterator;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class TextSanitizer {

	private array $languageDetection = [];

	/**
	 * @var int
	 */
	private $minTokenSize = 3;

	/**
	 * @var Transliterator|null
	 */
	private $transliterator;

	/**
	 * @var array<string, Reader|null>
	 */
	private array $stopwordReaders = [];

	/**
	 * @since 7.0.0
	 */
	public function __construct() {
	}

	/**
	 * @since 2.5
	 *
	 * @return array
	 */
	public function getVersions(): array {
		$languageDetector = '(Disabled)';

		if ( isset( $this->languageDetection['TextCatLanguageDetector'] ) ) {
			$languageDetector = 'TextCatLanguageDetector (' . implode( ', ', $this->languageDetection['TextCatLanguageDetector'] ) . ')';
		}

		return [
			'ICU (Intl) PHP-extension' => ( extension_loaded( 'intl' ) ? INTL_ICU_VERSION : '(Disabled)' ),
			'LanguageDetector' => $languageDetector
		];
	}

	/**
	 * @since 2.5
	 *
	 * @param array $languageDetection
	 */
	public function setLanguageDetection( array $languageDetection ): void {
		$this->languageDetection = $languageDetection;
	}

	/**
	 * @since 2.5
	 *
	 * @param int $minTokenSize
	 */
	public function setMinTokenSize( $minTokenSize ): void {
		$this->minTokenSize = $minTokenSize;
	}

	/**
	 * @since 2.5
	 *
	 * @param string $text
	 * @param bool $isSearchTerm
	 *
	 * @return string
	 */
	public function sanitize( $text, $isSearchTerm = false ): string {
		$text = rawurldecode( trim( $text ) );

		// Language detection must run on the original text before
		// transliteration, which would romanize non-Latin scripts
		// and confuse TextCat
		$language = $this->predictLanguage( $text );

		$exemptionList = '';

		// Those have special meaning when running a match search against
		// the fulltext index (wildcard, phrase matching markers, etc.).
		// Excludes '@', which InnoDB reserves for @distance queries
		// and which holds no special meaning in MyISAM.
		if ( $isSearchTerm ) {
			$exemptionList = [ '*', '"', '+', '-', '&', '~' ];
		}

		$text = mb_strtolower( $text );

		$text = $this->transliterate( $text );

		$text = mb_convert_kana( $text, 'a' );

		$text = str_replace(
			[ 'http://', 'https://', 'mailto:', '%2A', '_', '&#x005B;', '&#91;', "\n", "\t" ],
			[ '', '', '', '*', ' ', '[', '[', '', '' ],
			$text
		);

		if ( $isSearchTerm ) {
			$text = $this->trimUnsupportedOperators( $text );
		}

		$tokens = $this->tokenize( $text, $language, $exemptionList );

		$filtered = $this->filterTokens( $tokens, $language, $exemptionList, $isSearchTerm );

		// Remove possible spaces added by the tokenizer
		// or originating from the input.
		// Reunites tokens with leading operators ('+', '-', etc.),
		// trailing operators ('*') and operators expected in
		// both positions ('"')
		$filteredText = str_replace(
			[ ' *', ' "', '" ', '+ ', '- ', '~ ', '*+', '*-', '*~' ],
			[ '*', '"', '"', '+', '-', '~', '* +', '* -', '* ~' ],
			implode( ' ', $filtered )
		);

		return $isSearchTerm
			? $this->sanitizeFilteredText( $filteredText )
			: $filteredText;
	}

	/**
	 * Removes an asterisk that no term precedes and a trailing +/-/~ sign,
	 * which MySQL rejects in those positions, while their position in the
	 * input is still known.
	 *
	 * A leading operator is retained: "+*foo" is a required "foo", not an
	 * unbound wildcard. Free-standing operators are exempt because they may
	 * be joined to a neighbouring token further down.
	 *
	 * @link https://dev.mysql.com/doc/refman/9.7/en/fulltext-boolean.html
	 */
	private function trimUnsupportedOperators( string $text ): string {
		$trimmed = [];

		foreach ( explode( " ", $text ) as $t ) {
			if ( in_array( $t, [ "*", "-", "+", "~" ], true ) ) {
				$trimmed[] = $t;
				continue;
			}

			// An asterisk that a term precedes truncates it; one that a
			// term only follows is a leading wildcard, which is not
			// supported. One with a term on neither side is left alone:
			// the delimiter between them is about to be removed, as in
			// "apple.*".
			$stripped = preg_replace( '/(?<![\p{L}\p{N}])\*+(?=[\p{L}\p{N}])/u', '', $t ) ?? $t;

			$trimmed[] = rtrim( $stripped, "-+~" );
		}

		return implode( " ", $trimmed );
	}

	/**
	 * @param string $text
	 *
	 * @return string
	 */
	private function transliterate( $text ) {
		if ( $this->transliterator === null ) {
			$this->transliterator = Transliterator::create( 'Any-Latin; Latin-ASCII' );
		}

		if ( $this->transliterator === null ) {
			return $text;
		}

		$result = $this->transliterator->transliterate( $text );

		return $result !== false ? $result : $text;
	}

	/**
	 * @param string $text
	 * @param string|null $language
	 * @param string|array $exemptionList
	 *
	 * @return array
	 */
	private function tokenize( string $text, int|string|null $language, array|string $exemptionList ): array {
		$hasIcu = class_exists( IntlRuleBasedBreakIterator::class );
		if ( $hasIcu ) {
			$tokens = $this->tokenizeWithIcu( $text, $language );
			$joined = implode( ' ', $tokens );

			return $this->tokenizeWithGenericRegex( $joined, $exemptionList );
		}

		$hasCjk = (bool)preg_match( '/[\x{4e00}-\x{9fa5}]/u', $text );
		if ( $hasCjk ) {
			$hasJapanese = (bool)preg_match( '/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}]/u', $text );

			if ( $hasJapanese ) {
				$segmenter = new JaTinySegmenterTokenizer();
				$tokens = $segmenter->tokenize( $text );
			} else {
				$tokens = $this->tokenizeWithNgram( $text );
			}

			$joined = implode( ' ', $tokens );
			$tokens = $this->tokenizeWithCjkRegex( $joined, $exemptionList );
			$joined = implode( ' ', $tokens );

			return $this->tokenizeWithGenericRegex( $joined, $exemptionList );
		}

		return $this->tokenizeWithGenericRegex( $text, $exemptionList );
	}

	/**
	 * Port of IcuWordBoundaryTokenizer::createTokens()
	 *
	 * @param string $text
	 * @param string|null $language
	 *
	 * @return array
	 */
	private function tokenizeWithIcu( string|array $text, int|string|null $language ): array {
		$tokens = [];

		$tokenizer = IntlRuleBasedBreakIterator::createWordInstance( $language ?? 'en' );

		if ( $tokenizer === null ) {
			return [ $text ];
		}

		$tokenizer->setText( $text );
		$prev = 0;

		foreach ( $tokenizer as $token ) {
			if ( $token == 0 ) {
				continue;
			}

			$res = substr( $text, $prev, $token - $prev );

			if ( $res !== '' && $res !== ' ' ) {
				$tokens[] = $res;
			}

			$prev = $token;
		}

		return $tokens;
	}

	/**
	 * Port of GenericRegExTokenizer::tokenize()
	 *
	 * @param string $text
	 * @param string|array $exemptionList
	 *
	 * @return array
	 */
	private function tokenizeWithGenericRegex( string|array $text, string|array $exemptionList ): array {
		// @phan-suppress-next-line PhanParamSuspiciousOrder The pattern is the text to change
		$pattern = str_replace(
			$exemptionList,
			'',
			'([\s\-_,:;?!%@\'\|\/\(\)\[\]{}<>\r\n"]|(?<!\d)\.(?!\d)|(?<=\p{L})(?=\p{N}))'
		);

		$result = preg_split( '/' . $pattern . '/u', $text, -1, PREG_SPLIT_NO_EMPTY );

		if ( $result === false ) {
			$result = [];
		}

		return $result;
	}

	/**
	 * Port of CJKSimpleCharacterRegExTokenizer::tokenize()
	 *
	 * @param string $text
	 * @param string|array $exemptionList
	 *
	 * @return array
	 */
	private function tokenizeWithCjkRegex( string $text, string|array $exemptionList ): array {
		// @phan-suppress-next-line PhanParamSuspiciousOrder The pattern is the text to change
		$pattern = str_replace(
			$exemptionList,
			'',
			'([\s\、，,。／？《》〈〉；：""＂〃＇｀［］｛｝＼｜～！－＝＿＋）（()＊…—─％￥…◆★◇□■【】＃·啊吧把并被才从的得当对但到地而该过个给还和叫将就可来了啦里没你您哪那呢去却让使是时省随他我为现县向像象要由矣已以也又与于在之这则最乃\/\(\)\[\]{}<>\r\n"]|(?<!\d)\.(?!\d))'
		);

		$result = preg_split( '/' . $pattern . '/u', $text, -1, PREG_SPLIT_NO_EMPTY );

		if ( $result !== false ) {
			return $result;
		}

		return [];
	}

	/**
	 * Port of NGramTokenizer::createNGrams() without marker support
	 *
	 * @param string $text
	 * @param int $ngramSize
	 *
	 * @return array
	 */
	private function tokenizeWithNgram( string|array $text, $ngramSize = 2 ): array {
		$ngramList = [];

		// Text is already lowercased by sanitize() before reaching here
		$textLength = mb_strlen( $text, 'UTF-8' );

		for ( $i = 0; $i < $textLength; ++$i ) {
			if ( $i + $ngramSize > $textLength ) {
				continue;
			}

			$ngramList[] = mb_substr( $text, $i, $ngramSize, 'UTF-8' );
		}

		return $ngramList;
	}

	/**
	 * Filters out stopwords, tokens below the required
	 * minimum length (1 for CJK), and adjacent duplicates,
	 * unless exceptions apply.
	 *
	 * @param string[] $tokens
	 *
	 * @return string[]
	 */
	private function filterTokens( $tokens, int|string|null $language, array|string $exemptionList, bool $isSearchTerm ): array {
		if ( !$tokens || !is_array( $tokens ) ) {
			return [];
		}

		$whiteList = [];
		if ( is_array( $exemptionList ) && $exemptionList !== [] ) {
			$whiteList = array_fill_keys( $exemptionList, true );
		}

		// Determine if we should use word-based min length or character-based
		$hasCjk = false;
		foreach ( $tokens as $token ) {
			if ( preg_match( '/[\x{4e00}-\x{9fa5}]/u', $token ) ) {
				$hasCjk = true;
				break;
			}
		}

		$minLength = $hasCjk ? 1 : $this->minTokenSize;

		$stopwordReader = $this->openStopwordReader( $language );

		$index = [];
		$pos = 0;

		foreach ( $tokens as $k => $word ) {
			// Check if the next 'word' is a truncation operator.
			// If so, it shouldn't be "stripped from a boolean query,
			// even if it is too short or a stopword" (MySQL docs).
			// Only a search term has boolean operators; when indexing,
			// an asterisk is just punctuation.
			$hasTruncator = $isSearchTerm
				&& isset( $tokens[$k + 1] )
				&& $tokens[$k + 1] === "*";

			// Remove token if it is not an exemption, shorter than
			// the required minimum length or identified as stop word,
			// and has no truncation operator
			if ( !isset( $whiteList[$word] ) && (
				mb_strlen( $word ) < $minLength ||
				( $stopwordReader !== null && $this->isStopWord( $stopwordReader, $word ) )
			) && !$hasTruncator ) {
				continue;
			}

			// Simple proximity, check for same words or operators
			// appearing next to each other
			if ( isset( $index[$pos - 1] ) && $index[$pos - 1] === $word ) {
				continue;
			}

			$index[] = trim( $word );
			$pos++;
		}

		return $index;
	}

	/**
	 * @param string|null $language
	 *
	 * @return Reader|null
	 */
	private function openStopwordReader( string|int|null $language ): ?Reader {
		if ( $language === null ) {
			return null;
		}

		$key = strtolower( $language );

		if ( array_key_exists( $key, $this->stopwordReaders ) ) {
			return $this->stopwordReaders[$key];
		}

		$file = __DIR__ . '/data/stopwords/' . $key . '.cdb';

		try {
			$this->stopwordReaders[$key] = Reader::open( $file );
		} catch ( Exception ) {
			$this->stopwordReaders[$key] = null;
		}

		return $this->stopwordReaders[$key];
	}

	/**
	 * @param Reader $reader
	 * @param string $word
	 *
	 * @return bool
	 */
	private function isStopWord( Reader $reader, $word ): bool {
		return $reader->get( $word ) !== false;
	}

	/**
	 * @param string $text
	 *
	 * @return string|null
	 */
	private function predictLanguage( string $text ): null|int|string {
		if ( $this->languageDetection === [] ) {
			return null;
		}

		if ( !isset( $this->languageDetection['TextCatLanguageDetector'] ) ) {
			return null;
		}

		$textCat = new TextCat();
		$candidates = $this->languageDetection['TextCatLanguageDetector'];

		$result = $textCat->classify(
			Normalizer::reduceLengthTo( $text, 200 ),
			$candidates
		);

		if ( is_array( $result ) && $result !== [] ) {
			return key( $result );
		}

		return null;
	}

	/**
	 * Removes illegal sequences and isolated operators that may
	 * have been left behind after tokenizer() and filterTokens()
	 * and lead to malformed syntax that can cause database query
	 * errors (compared to MyISAM, InnoDB is less forgiving).
	 *
	 * @link https://dev.mysql.com/doc/refman/9.7/en/fulltext-boolean.html
	 */
	private function sanitizeFilteredText( string $text ): string {
		// Trim multiples like "++", "--", "~~" and runs of asterisks, and
		// fully remove sequences the parser rejects in any position.
		// Sequences such as "+*" are absent here because they are valid
		// when bound to a term ("+*foo"); trimUnsupportedOperators() has
		// already removed the unbound ones.
		//
		// Removing a sequence can bring its neighbours together into
		// another illegal one ("-+~-" leaves "--"), so repeat until the
		// text stops changing. Each pass can only shorten it.
		$cleaned = $text;

		do {
			$previous = $cleaned;

			$cleaned = preg_replace( '/([+~-])\1+/', '$1', $cleaned ) ?? $cleaned;
			$cleaned = preg_replace( '/\*{2,}/', '*', $cleaned ) ?? $cleaned;
			// A stray quote is harmless on its own, but not next to an
			// operator, where it leaves the operator without a term.
			// Only an unpaired quote can be stray, so a balanced phrase
			// keeps the operator that introduces it.
			if ( substr_count( $cleaned, '"' ) % 2 === 1 ) {
				$cleaned = preg_replace( '/(?<=[*+~-])"+|"+(?=[*+~-])/', '', $cleaned ) ?? $cleaned;
			}

			$cleaned = str_replace(
				[ "*+", "*-", "*~", "+-", "+~", "-+", "-~", "~+", "~-" ], "", $cleaned
			);
		} while ( $cleaned !== $previous );

		// Remove operators that carry no term.
		// May occur eg when trailing operators become detached or
		// a stopword or other token is filtered out.
		$tokens = [];
		foreach ( explode( " ", $cleaned ) as $token ) {
			if ( $token === '' || preg_match( '/^[*+~-]+$/', $token ) === 1 ) {
				continue;
			}
			$tokens[] = $token;
		}

		// A trailing operator has nothing left to qualify.
		return rtrim( implode( " ", $tokens ), "+-~" );
	}

}
