<?php

declare( strict_types = 1 );

use Phan\CodeBase;
use Phan\Issue;
use Phan\Language\Context;
use Phan\PluginV3;
use Phan\PluginV3\SuppressionCapability;
use Phan\Suggestion;

/**
 * Leaves out the methods that SMW calls only on the MediaWiki versions that have them,
 * so that Phan can report all other undeclared methods.
 */
class UndeclaredMethodPlugin extends PluginV3 implements SuppressionCapability {

	private const SINCE_VERSION = [
		'\MediaWiki\Feed\ChannelFeed::outputFooter' => '1.46',
		'\MediaWiki\Feed\ChannelFeed::outputHeader' => '1.46',
		'\MediaWiki\Feed\ChannelFeed::outputItem' => '1.46',
		'\MediaWiki\Parser\Parser::useParsoidFragments' => '1.47',
		'\MediaWiki\Parser\StripState::split' => '1.44',
		'\Wikimedia\Parsoid\Ext\DOMDataUtils::getDataMwIfExists' => '1.47',
		'\Wikimedia\Parsoid\Ext\DOMUtils::childNodes' => '1.47',
		'\Wikimedia\Parsoid\Ext\DOMUtils::nodeName' => '1.47',
		'\Wikimedia\Parsoid\Ext\WTUtils::decodedCommentLength' => '1.47',
		'\Wikimedia\Parsoid\Ext\WTUtils::getDOMFragmentContents' => '1.47',
		'\Wikimedia\Parsoid\Ext\WTUtils::isLiteralHTMLNode' => '1.47',
	];

	private const REMOVED_IN_VERSION = [
		'\MediaWiki\Feed\ChannelFeed::outFooter' => '1.47',
		'\MediaWiki\Feed\ChannelFeed::outHeader' => '1.47',
		'\MediaWiki\Feed\ChannelFeed::outItem' => '1.47',
	];

	public function __construct( private readonly string $mediaWikiVersion ) {
	}

	public function shouldSuppressIssue(
		CodeBase $code_base,
		Context $context,
		string $issue_type,
		int $lineno,
		array $parameters,
		?Suggestion $suggestion
	): bool {
		if ( $issue_type !== Issue::UndeclaredMethod && $issue_type !== Issue::UndeclaredStaticMethod ) {
			return false;
		}

		return $this->isMissingInThisVersion( (string)$parameters[0] );
	}

	private function isMissingInThisVersion( string $method ): bool {
		$since = self::SINCE_VERSION[$method] ?? null;
		$removedIn = self::REMOVED_IN_VERSION[$method] ?? null;

		return ( $since !== null && version_compare( $this->mediaWikiVersion, $since, '<' ) ) ||
			( $removedIn !== null && version_compare( $this->mediaWikiVersion, $removedIn, '>=' ) );
	}

	public function getIssueSuppressionList( CodeBase $code_base, string $file_path ): array {
		return [];
	}

}

$mediaWikiPath = getenv( 'MW_INSTALL_PATH' ) ?: __DIR__ . '/../../../..';
preg_match( "/'MW_VERSION', '([^']+)'/", file_get_contents( $mediaWikiPath . '/includes/Defines.php' ), $matches );

return new UndeclaredMethodPlugin( $matches[1] );
