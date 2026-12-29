<?php

declare( strict_types = 1 );

use Phan\CodeBase;
use Phan\Issue;
use Phan\Language\Context;
use Phan\PluginV3;
use Phan\PluginV3\SuppressionCapability;
use Phan\Suggestion;

/**
 * Leaves out the undeclared methods that are no mistake, so that Phan can report
 * all others, such as those that a MediaWiki version removed.
 */
class UndeclaredMethodPlugin extends PluginV3 implements SuppressionCapability {

	/**
	 * Types on which SMW calls methods that only a subclass or an implementation has.
	 */
	private const BASE_TYPES = [
		'\ParamProcessor\ParamDefinition',
		'\SMW\Connection\ConnectionProvider',
		'\SMW\DataItems\DataItem',
		'\SMW\DataItems\WikiPage',
		'\SMW\DataValues\DataValue',
		'\SMW\DataValues\ValueFormatters\ValueFormatter',
		'\SMW\DataValues\ValueParsers\ValueParser',
		'\SMW\EventDispatcher\EventDispatcher',
		'\SMW\EventDispatcher\EventListenerCollection',
		'\SMW\Exporter\Element',
		'\SMW\Exporter\Element\ExpElement',
		'\SMW\MediaWiki\Connection\Database',
		'\SMW\MediaWiki\Permission\PermissionAware',
		'\SMW\MediaWiki\Specials\Admin\ActionableTask',
		'\SMW\MediaWiki\Specials\Admin\TaskHandler',
		'\SMW\Property\SpecificationLookup',
		'\SMW\Query\DescriptionBuilders\DescriptionBuilder',
		'\SMW\Query\Language\Description',
		'\SMW\Query\Language\ValueDescription',
		'\SMW\Query\ProfileAnnotator',
		'\SMW\Query\ResultPrinter',
		'\SMW\SPARQLStore\RepositoryConnection',
		'\SMW\SQLStore\EntityStore\DataItemHandler',
		'\SMW\Schema\Filters\FilterTrait',
		'\SMW\Schema\Schema',
		'\SMW\Schema\SchemaFilter',
		'\SMW\Store',
	];

	/**
	 * Methods that SMW calls only on the MediaWiki versions that have them.
	 */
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

		$method = (string)$parameters[0];

		return in_array( strstr( $method, '::', true ), self::BASE_TYPES, true ) ||
			$this->isMissingInThisVersion( $method );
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
