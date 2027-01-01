<?php

namespace SMW\Tests\Utils\JSONScript;

use Article;
use MediaWiki\Context\RequestContext;
use MediaWiki\Parser\ParserOptions;
use MediaWikiIntegrationTestCase;
use SMW\DataItems\WikiPage;
use SMW\Tests\Utils\UtilityFactory;
use SMW\Tests\Utils\Validators\HtmlValidator;

/**
 * @group semantic-mediawiki
 * @group Database
 * @group medium
 *
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author Stephan Gambke
 */
class ParserHtmlTestCaseProcessor extends MediaWikiIntegrationTestCase {

	public const ASSERTION_KEYS = [
		'assert-output' => [
			'to-be-valid-html' => [],
			'to-contain' => [],
			'not-contain' => [],
			'onPageView' => [],
		],
	];

	/**
	 * @var PageReader
	 */
	private $pageReader;

	public function __construct( private readonly HtmlValidator $htmlValidator ) {
		parent::__construct();
		$this->pageReader = UtilityFactory::getInstance()->newPageReader();
	}

	/**
	 * @return bool
	 */
	public function canUse() {
		return $this->htmlValidator->canUse();
	}

	/**
	 * @param array $case
	 */
	public function process( array $case ) {
		if ( !isset( $case[ 'subject' ] ) ) {
			return;
		}

		if ( isset( $case[ 'about' ] ) ) {
			$this->setName( $case[ 'about' ] );
		}

		$this->assertParserHtmlOutputForCase( $case );
	}

	/**
	 * @param array $case
	 */
	private function assertParserHtmlOutputForCase( array $case ) {
		if ( !isset( $case[ 'assert-output' ] ) ) {
			return;
		}

		$outputText = $this->getOutputText( $case );

		if ( $this->isSetAndTrueish( $case[ 'assert-output' ], 'to-be-valid-html' ) ) {
			$this->htmlValidator->assertThatHtmlIsValid(
				$outputText,
				$case[ 'about' ]
			);
		}

		if ( $this->isSetAndTrueish( $case[ 'assert-output' ], 'to-contain' ) ) {
			$this->htmlValidator->assertThatHtmlContains(
				$case[ 'assert-output' ][ 'to-contain' ],
				$outputText,
				$case[ 'about' ]
			);
		}

		if ( $this->isSetAndTrueish( $case[ 'assert-output' ], 'not-contain' ) ) {
			$this->htmlValidator->assertThatHtmlNotContains(
				$case[ 'assert-output' ][ 'not-contain' ],
				$outputText,
				$case[ 'about' ]
			);
		}
	}

	/**
	 * @param array $case
	 * @return string
	 */
	private function getOutputText( array $case ) {
		$subject = WikiPage::newFromText(
			$case[ 'subject' ],
			isset( $case[ 'namespace' ] ) ? constant( $case[ 'namespace' ] ) : NS_MAIN
		);

		$parserOutput = $this->pageReader->getParserOutputFromEdit(
			$subject->getTitle()
		);

		if ( !$this->isSetAndTrueish( $case[ 'assert-output' ], 'onPageView' ) ) {
			return $parserOutput->runOutputPipeline( ParserOptions::newFromAnon() )->getContentHolderText();
		}

		$context = new RequestContext();
		$context->setTitle( $subject->getTitle() );

		Article::newFromTitle( $subject->getTitle(), $context )->view();

		return $context->getOutput()->getHTML();
	}

	/**
	 * @return bool True if $key is defined in $array and true-ish
	 */
	private function isSetAndTrueish( array $array, string $key ): bool {
		return !empty( $array[$key] );
	}

}
