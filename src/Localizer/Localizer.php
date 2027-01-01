<?php

namespace SMW\Localizer;

use Exception;
use MapCacheLRU;
use MediaWiki\Context\IContextSource;
use MediaWiki\Context\RequestContext;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageCode;
use MediaWiki\MediaWikiServices;
use MediaWiki\StubObject\StubUserLang;
use MediaWiki\Title\NamespaceInfo;
use MediaWiki\Title\Title;
use MediaWiki\User\Options\UserOptionsLookup;
use MediaWiki\User\User;
use SMW\DataItems\WikiPage;
use SMW\DataValues\Time\DateVocabulary;
use SMW\DataValues\Time\DateWords;
use SMW\DataValues\Time\EraNames;
use SMW\DataValues\Time\GregorianEraNames;
use SMW\DataValues\Time\IcuDateFormat;
use SMW\DataValues\Time\MonthNames;
use SMW\Localizer\LocalLanguage\LocalLanguage;
use SMW\MediaWiki\ExtendedDateTime;
use SMW\MediaWiki\LocalTime;
use SMW\NamespaceManager;
use SMW\Site;

/**
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author mwjames
 */
class Localizer {

	/**
	 * Upper bound on memoized page content languages. Within a single request
	 * the number of distinct pages is small; the bound only matters for
	 * long-running maintenance/job processes.
	 */
	private const CONTENT_LANGUAGE_CACHE_SIZE = 1000;

	private static ?Localizer $instance = null;

	private readonly MapCacheLRU $contentLanguageCache;

	/**
	 * @var MonthNames[] by language code
	 */
	private array $monthNames = [];

	/**
	 * @var GregorianEraNames[] by language code
	 */
	private array $gregorianEraNames = [];

	/**
	 * @var IcuDateFormat[] by language code
	 */
	private array $icuDateFormats = [];

	/**
	 * @var EraNames[] by language code
	 */
	private array $eraNames = [];

	/**
	 * @var DateWords[] by language code
	 */
	private array $dateWords = [];

	/**
	 * @var DateVocabulary[] by the codes of the page and the wiki language
	 */
	private array $dateVocabularies = [];

	/**
	 * @since 2.1
	 */
	public function __construct(
		private readonly Language $contentLanguage,
		private readonly NamespaceInfo $namespaceInfo,
		private readonly UserOptionsLookup $userOptionsLookup,
		private readonly IContextSource $context,
	) {
		$this->contentLanguageCache = new MapCacheLRU( self::CONTENT_LANGUAGE_CACHE_SIZE );
	}

	/**
	 * @since 2.1
	 */
	public static function getInstance(): Localizer {
		if ( self::$instance !== null ) {
			return self::$instance;
		}

		$mwServices = MediaWikiServices::getInstance();

		self::$instance = new self(
			$mwServices->getContentLanguage(),
			$mwServices->getNamespaceInfo(),
			$mwServices->getUserOptionsLookup(),
			RequestContext::getMain()
		);

		return self::$instance;
	}

	/**
	 * @since 2.1
	 */
	public static function clear(): void {
		self::$instance = null;
	}

	/**
	 * @since 2.1
	 */
	public function getContentLanguage(): Language {
		return $this->contentLanguage;
	}

	/**
	 * @since 2.4
	 */
	public function getUserLanguage(): Language|StubUserLang {
		return $GLOBALS['wgLang'];
	}

	/**
	 * @since 3.0
	 */
	public function hasLocalTimeOffsetPreference( ?User $user = null ): ?bool {
		if ( !$user instanceof User ) {
			$user = $this->context->getUser();
		}

		return $this->userOptionsLookup->getOption( $user, 'smw-prefs-general-options-time-correction' );
	}

	/**
	 * @since 3.0
	 */
	public function getLocalTime( ExtendedDateTime $dateTime, ?User $user = null ): ExtendedDateTime {
		if ( !$user instanceof User ) {
			$user = $this->context->getUser();
		}

		LocalTime::setLocalTimeOffset(
			$GLOBALS['wgLocalTZoffset']
		);

		$timeCorrection = $this->userOptionsLookup->getOption( $user, 'timecorrection' );
		return LocalTime::getLocalizedTime( $dateTime, $timeCorrection );
	}

	/**
	 * Wiki-local time (the System offset, $wgLocalTZoffset), independent of any
	 * viewing user's `timecorrection` preference. Used as the user-agnostic
	 * baseline for client-deferred local time (#6820), mirroring MediaWiki
	 * core's wiki-local {{LOCALTIME}} semantics.
	 *
	 * @since 7.0.0
	 */
	public function getWikiLocalTime( ExtendedDateTime $dateTime ): ExtendedDateTime {
		LocalTime::setLocalTimeOffset(
			$GLOBALS['wgLocalTZoffset'] ?? 0
		);

		return LocalTime::getLocalizedTime( $dateTime, 'System' );
	}

	/**
	 * @note
	 *
	 * 1. If the page content language is available use it as preferred language
	 * (as it is clear that the page content was intended to be in a specific
	 * language)
	 * 2. If no page content language was assigned use the global content
	 * language
	 *
	 * General rules:
	 * - Special pages are in the user language
	 * - Display of values (DV) should use the user language if available otherwise
	 * use the content language as fallback
	 * - Storage of values (DI) should always use the content language
	 *
	 * Notes:
	 * - The page content language is the language in which the content of a page is
	 * written in wikitext
	 *
	 * @since 2.4
	 */
	public function getPreferredContentLanguage(
		// phpcs:ignore MediaWiki.Usage.NullableType.ExplicitNullableTypes -- false positive
		WikiPage|Title|null $title = null
	): Language {
		$key = $this->contentLanguageCacheKey( $title );

		$cached = $this->contentLanguageCache->get( $key );
		if ( $cached instanceof Language ) {
			return $cached;
		}

		$language = $this->resolvePreferredContentLanguage( $title );
		$this->contentLanguageCache->set( $key, $language );

		return $language;
	}

	/**
	 * Cheap, stable cache key identifying the page whose content language is
	 * requested. The subobject name is deliberately excluded: a subobject
	 * shares the content language of its base page.
	 */
	private function contentLanguageCacheKey( WikiPage|Title|null $title ): string {
		// The 'w:' / 't:' / 'n:' prefixes keep the three input kinds in
		// separate key spaces. A WikiPage and a Title for the same page
		// therefore produce different keys: harmless duplication, never a
		// collision. Do not merge the branches into a shared key.
		if ( $title instanceof WikiPage ) {
			return 'w:' . $title->getNamespace() . '#' . $title->getDBkey() . '#' . $title->getInterwiki();
		}

		if ( $title instanceof Title ) {
			return 't:' . $title->getPrefixedDBkey();
		}

		return 'n:';
	}

	private function resolvePreferredContentLanguage( WikiPage|Title|null $title ): Language {
		$language = '';

		if ( $title instanceof WikiPage ) {
			$title = $title->getTitle();
		}

		// If the page language is different from the global content language
		// then we assume that an explicit language object was given otherwise
		// the Title is using the content language as fallback
		if ( $title instanceof Title ) {

			// Avoid "MWUnknownContentModelException ... " when content model
			// is not registered
			try {
				$language = $title->getPageLanguage();
			} catch ( Exception ) {
			}
		}

		return $language instanceof Language ? $language : $this->getContentLanguage();
	}

	/**
	 * @since 2.4
	 */
	public function getLanguage( mixed $languageCode = '' ): Language {
		if ( $languageCode === '' || !$languageCode ) {
			return $this->getContentLanguage();
		}

		$languageFactory = MediaWikiServices::getInstance()->getLanguageFactory();
		return $languageFactory->getLanguage( $languageCode );
	}

	/**
	 * @since 2.4
	 */
	public function getLang( mixed $language = '' ): LocalLanguage {
		$languageCode = $language;

		if ( $language instanceof Language ) {
			$languageCode = $language->getCode();
		}

		if ( $languageCode === '' || !$languageCode ) {
			$languageCode = $this->getContentLanguage()->getCode();
		}

		return LocalLanguage::getInstance()->fetch( $languageCode );
	}

	/**
	 * @since 7.5.0
	 */
	public function getMonthNames( string $languageCode ): MonthNames {
		$language = $this->getLanguage( $languageCode );

		if ( !isset( $this->monthNames[$language->getCode()] ) ) {
			$localLanguage = LocalLanguage::getInstance()->fetch( $language->getCode() );

			$this->monthNames[$language->getCode()] = new MonthNames(
				$language,
				$localLanguage->getMonthLabels(),
				$localLanguage->getCanonicalMonthLabels()
			);
		}

		return $this->monthNames[$language->getCode()];
	}

	/**
	 * @since 7.5.0
	 */
	public function getGregorianEraNames( string $languageCode ): GregorianEraNames {
		$language = $this->getLanguage( $languageCode );

		$this->gregorianEraNames[$language->getCode()] ??= new GregorianEraNames( $language );

		return $this->gregorianEraNames[$language->getCode()];
	}

	/**
	 * @since 7.5.3
	 */
	public function getIcuDateFormat( string $languageCode ): IcuDateFormat {
		$language = $this->getLanguage( $languageCode );

		$this->icuDateFormats[$language->getCode()] ??= new IcuDateFormat(
			$language,
			$this->getGregorianEraNames( $language->getCode() )->getEraCaption()
		);

		return $this->icuDateFormats[$language->getCode()];
	}

	/**
	 * The names and words the date parser reads on a page in $pageLanguageCode
	 *
	 * @since 7.5.0
	 */
	public function getDateVocabulary( string $pageLanguageCode ): DateVocabulary {
		$codes = array_values( array_unique( [ $this->getLanguage( $pageLanguageCode )->getCode(), $this->contentLanguage->getCode() ] ) );
		$key = implode( '|', $codes );

		$this->dateVocabularies[$key] ??= new DateVocabulary(
			array_map( $this->getMonthNames( ... ), $codes ),
			array_map( $this->getGregorianEraNames( ... ), $codes ),
			$this->getEraNames( $codes[0] ),
			array_map( $this->getDateWords( ... ), $codes )
		);

		return $this->dateVocabularies[$key];
	}

	private function getEraNames( string $languageCode ): EraNames {
		$language = $this->getLanguage( $languageCode );

		$this->eraNames[$language->getCode()] ??= new EraNames( $language );

		return $this->eraNames[$language->getCode()];
	}

	private function getDateWords( string $languageCode ): DateWords {
		$language = $this->getLanguage( $languageCode );

		$this->dateWords[$language->getCode()] ??= DateWords::newFromLanguage( $language );

		return $this->dateWords[$language->getCode()];
	}

	/**
	 * @since 2.1
	 */
	public function getNsText( int $index ): string {
		return str_replace( '_', ' ', $this->contentLanguage->getNsText( $index ) );
	}

	/**
	 * @since 2.5
	 */
	public function getCanonicalNamespaceTextById( int $index ): string {
		$canonicalNames = NamespaceManager::getCanonicalNames();

		if ( isset( $canonicalNames[$index] ) ) {
			return $canonicalNames[$index];
		}

		return $this->namespaceInfo->getCanonicalName( $index );
	}

	/**
	 * @since 2.1
	 */
	public function getNsIndex( string $namespaceName ): int|false {
		return $this->contentLanguage->getNsIndex( str_replace( ' ', '_', $namespaceName ) );
	}

	/**
	 * Convert a namespace index to a string in the preferred variant
	 *
	 * @since 3.2
	 *
	 * @deprecated since 1.35 use LanguageConverter::convertNamespace instead
	 */
	public function convertNamespace( int $ns, ?string $variant = null ): string {
		$services = MediaWikiServices::getInstance();
		$langConverter = $services->getLanguageConverterFactory()->getLanguageConverter( $this->contentLanguage );
		return $langConverter->convertNamespace( $ns, $variant );
	}

	/**
	 * @since 2.4
	 *
	 * @param string $languageCode
	 *
	 * @return bool
	 */
	public static function isKnownLanguageTag( string $languageCode ): bool {
		$languageCode = mb_strtolower( $languageCode );
		$languageNameUtils = MediaWikiServices::getInstance()->getLanguageNameUtils();

		return $languageNameUtils->isKnownLanguageTag( $languageCode );
	}

	/**
	 * @see IETF language tag / BCP 47 standards
	 *
	 * @since 2.4
	 */
	public static function asBCP47FormattedLanguageCode( string $languageCode ): string {
		return LanguageCode::bcp47( $languageCode );
	}

	/**
	 * @since 2.5
	 */
	public function createTextWithNamespacePrefix( int $index, string $text ): string {
		return $this->getNsText( $index ) . ':' . $text;
	}

	/**
	 * @since 2.5
	 */
	public function getCanonicalizedUrlByNamespace( int $index, string $url ): string {
		$namespace = $this->getNsText( $index );

		if ( strpos( $url, 'title=' ) !== false ) {
			return str_replace(
				[
					'title=' . wfUrlencode( $namespace ) . ':',
					'title=' . $namespace . ':'
				],
				'title=' . $this->getCanonicalNamespaceTextById( $index ) . ':',
				$url
			);
		}

		return str_replace(
			[
				wfUrlencode( '/' . $namespace . ':' ),
				'/' . $namespace . ':'
			],
			'/' . $this->getCanonicalNamespaceTextById( $index ) . ':',
			$url
		);
	}

	/**
	 * @since 2.4
	 */
	public static function getAnnotatedLanguageCodeFrom( string &$value ): false|string {
		if ( strpos( $value, '@' ) === false ) {
			return false;
		}

		$langCode = mb_substr( strrchr( $value, "@" ), 1 );
		if ( $langCode !== '' ) {
			$value = str_replace( '_', ' ', substr_replace( $value, '', ( mb_strlen( $langCode ) + 1 ) * -1 ) );
		}

		// Do we want to check here whether isKnownLanguageTag or not?
		if ( $langCode !== '' && ctype_alpha( str_replace( [ '-' ], '', $langCode ) ) ) {
			return $langCode;
		}

		return false;
	}

	/**
	 * Takes a text and turns it into a normalised version. This function
	 * reimplements the title normalization as done in Title.php in order to
	 * achieve conversion with less overhead. The official code could be called
	 * here if more advanced normalization is needed.
	 *
	 * @since 3.2
	 */
	public function normalizeTitleText( string $text ): string {
		$text = trim( $text );

		if ( Site::isCapitalLinks() ) {
			$text = $this->contentLanguage->ucfirst( $text );
		}

		return self::normalizeTitleSpaces( $text );
	}

	/**
	 * @since 7.5.0
	 */
	public static function normalizeTitleSpaces( string $text ): string {
		// https://www.mediawiki.org/wiki/Manual:Page_title
		// Titles beginning or ending with a space (underscore), or containing two
		// or more consecutive spaces (underscores). A leading underscore is kept
		// as a space, so that a record's field list can name a predefined
		// property by its key, such as `_MDAT`.
		return rtrim( preg_replace( '/[ _]+/', ' ', $text ) );
	}

	/**
	 * @see Language::convertDoubleWidth
	 *
	 * Convert double-width roman characters to single-width.
	 * range: ff00-ff5f ~= 0020-007f
	 */
	public static function convertDoubleWidth( string $string ): string {
		static $full = null;
		static $half = null;

		if ( $full === null ) {
			$fullWidth = "０１２３４５６７８９ＡＢＣＤＥＦＧＨＩＪＫＬＭＮＯＰＱＲＳＴＵＶＷＸＹＺａｂｃｄｅｆｇｈｉｊｋｌｍｎｏｐｑｒｓｔｕｖｗｘｙｚ";
			$halfWidth = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz";

			// http://php.net/manual/en/function.str-split.php, mb_str_split
			$length = mb_strlen( $fullWidth, "UTF-8" );
			$full = [];

			for ( $i = 0; $i < $length; $i += 1 ) {
				$full[] = mb_substr( $fullWidth, $i, 1, "UTF-8" );
			}

			$half = str_split( $halfWidth );
		}

		return str_replace( $full, $half, trim( $string ) );
	}

}
