<?php

namespace SMW\MediaWiki\Specials;

use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use ParamProcessor\ProcessedParam;
use SMW\Formatters\Infolink;
use SMW\MediaWiki\Outputs;
use SMW\MediaWiki\QueryConcurrencyLimit;
use SMW\MediaWiki\Specials\Ask\ErrorWidget;
use SMW\MediaWiki\Specials\Ask\FormatListWidget;
use SMW\MediaWiki\Specials\Ask\HelpWidget;
use SMW\MediaWiki\Specials\Ask\HtmlForm;
use SMW\MediaWiki\Specials\Ask\LinksWidget;
use SMW\MediaWiki\Specials\Ask\NavigationLinksWidget;
use SMW\MediaWiki\Specials\Ask\ParametersProcessor;
use SMW\MediaWiki\Specials\Ask\ParametersWidget;
use SMW\MediaWiki\Specials\Ask\SortWidget;
use SMW\Parser\RecursiveTextProcessor;
use SMW\Query\ExportPrinter;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\Query\QueryProcessor;
use SMW\Query\QueryResult;
use SMW\Query\QuerySourceFactory;
use SMW\Query\RemoteRequest;
use SMW\Query\Result\StringResult;
use SMW\Query\ResultPrinterDependency;
use SMW\Settings;
use SMW\Utils\HtmlModal;
use SMW\Utils\UrlArgs;

/**
 * This special page for MediaWiki implements a customisable form for executing
 * queries outside of articles.
 *
 * @license GPL-2.0-or-later
 * @since   3.0
 *
 * @author mwjames
 * @author Markus Krötzsch
 * @author Yaron Koren
 * @author Sanyam Goyal
 * @author Jeroen De Dauw
 */
class SpecialAsk extends SpecialPage {

	private string $queryString = '';

	private array $parameters = [];

	private array $printouts = [];

	private bool $isEditMode = false;

	private bool $isBorrowedMode = false;

	/**
	 * @var ProcessedParam[]
	 */
	private array $params = [];

	/**
	 * @since 7.0.0
	 */
	public function __construct(
		private readonly QuerySourceFactory $querySourceFactory,
		private readonly Settings $settings
	) {
		parent::__construct( 'Ask' );
	}

	/**
	 * @see SpecialPage::doesWrites
	 *
	 * @return bool
	 */
	public function doesWrites(): bool {
		return true;
	}

	/**
	 * @see SpecialPage::execute
	 *
	 * @param string $p
	 */
	public function execute( $p ) {
		$this->setHeaders();
		$settings = $this->settings;

		$out = $this->getOutput();
		$request = $this->getRequest();
		$title = SpecialPage::getSafeTitleFor( 'Ask' );

		// A GET form submit cannot use a fragment (aka anchor) to repositioning
		// to a specific target after a request has completed, use a redirect
		// with the posted query values from the submit form to add an anchor
		// point
		if ( $settings->is( 'smwgSpecialAskFormSubmitMethod', SMW_SASK_SUBMIT_GET_REDIRECT ) && $request->getVal( '_action' ) === 'submit' ) {
			$vals = $request->getQueryValues();

			unset( $vals['_action'] );
			unset( $vals['title'] );

			return $out->redirect(
				$title->getLocalUrl( wfArrayToCGI( $vals ) . '#search' )
			);
		}

		$request->setVal( 'wpEditToken',
			$this->getUser()->getEditToken()
		);

		if ( !$GLOBALS['smwgQEnabled'] ) {
			return $out->addHtml( ErrorWidget::disabled() );
		}

		// Administrative block when used in combination with the `RemoteRequest`.
		// It is not to be mistaken with an auth block as you always can fetch
		// the content from a public wiki via cURL.
		if ( $request->getVal( 'request_type', '' ) !== '' && !$settings->isFlagSet( 'smwgRemoteReqFeatures', SMW_REMOTE_REQ_SEND_RESPONSE ) ) {
			$out->disable();
			return print RemoteRequest::SOURCE_DISABLED;
		}

		$this->init();

		if ( $request->getCheck( 'showformatoptions' ) ) {
			// handle Ajax action
			$params = $request->getArray( 'params' );
			$params['format'] = $request->getVal( 'showformatoptions' );
			$out->disable();
			echo ParametersWidget::parameterList( $params );
		} else {
			$this->extractQueryParameters( $p );

			if ( $this->isBorrowedMode ) {
				$visibleLinks = [];
			} elseif ( $request->getVal( 'eq', '' ) === 'no' || $p !== null || $request->getVal( 'x' ) || $request->getVal( 'cl' ) ) {
				$visibleLinks = [ 'search', 'empty' ];
			} else {
				$visibleLinks = [ 'options', 'search', 'help', 'empty' ];
			}

			$out->addHTML(
				NavigationLinksWidget::topLinks(
					$title,
					$visibleLinks,
					$this->isEditMode
				)
			);

			if ( $this->queryString === '' ) {
				$this->makeHTMLResult( runQuery: false );
			} else {
				QueryConcurrencyLimit::runForPage(
					$out,
					fn () => $this->makeHTMLResult( runQuery: true ),
					function (): void {
						$this->isEditMode = true;
						$this->makeHTMLResult( runQuery: false );
					}
				);
			}
		}

		$out->addHTML( HelpWidget::html() );

		if ( $request->getCheck( 'bHelp' ) ) {
			$helpLink = $this->msg( $request->getVal( 'bHelp' ) )->text();
		} else {
			$helpLink = $this->msg( 'smw_ask_doculink' )->text();
		}

		$this->addHelpLink( $helpLink, true );

		// make sure locally collected output data is pushed to the output!
		Outputs::commitToOutputPage( $out );
	}

	/**
	 * @see SpecialPage::getGroupName
	 */
	protected function getGroupName(): string {
		return 'smw_group/search';
	}

	private function init() {
		$out = $this->getOutput();
		$request = $this->getRequest();

		$out->addModuleStyles( [
			'ext.smw.styles',
			'ext.smw.ask.styles',
			'ext.smw.page.styles',
			'ext.smw.table.styles',
			'mediawiki.codex.messagebox.styles'
		] );

		$out->addModuleStyles(
			HtmlModal::getModuleStyles()
		);

		$out->addModules( 'ext.smw.ask' );
		$out->addModules( 'ext.smw.autocomplete.property' );

		$out->addModules(
			LinksWidget::getModules()
		);

		$out->addModules(
			HtmlModal::getModules()
		);

		$out->addHTML( ErrorWidget::noScript() );

		// #2590
		if ( !$this->getUser()->matchEditToken( $request->getVal( 'wpEditToken' ) ) ) {
			return $out->addHtml( ErrorWidget::sessionFailure() );
		}

		$settings = $this->settings;

		NavigationLinksWidget::setMaxInlineLimit(
			$GLOBALS['smwgQMaxInlineLimit']
		);

		FormatListWidget::setResultFormats(
			$GLOBALS['smwgResultFormats']
		);

		$userOptionsLookup = MediaWikiServices::getInstance()->getUserOptionsLookup();
		ParametersWidget::setTooltipDisplay(
			$userOptionsLookup->getOption( $this->getUser(), 'smw-prefs-ask-options-tooltip-display' )
		);

		ParametersWidget::setDefaultLimit(
			$GLOBALS['smwgQDefaultLimit']
		);

		SortWidget::setSortingSupport(
			$settings->isFlagSet( 'smwgQSortFeatures', SMW_QSORT )
		);

		// @see #835
		SortWidget::setRandSortingSupport(
			$settings->isFlagSet( 'smwgQSortFeatures', SMW_QSORT_RANDOM )
		);

		ParametersProcessor::setDefaultLimit(
			$GLOBALS['smwgQDefaultLimit']
		);

		ParametersProcessor::setMaxInlineLimit(
			$GLOBALS['smwgQMaxInlineLimit']
		);

		$this->isBorrowedMode = $request->getCheck( 'bTitle' ) || $request->getCheck( 'btitle' );
	}

	/**
	 * @param string $p
	 */
	protected function extractQueryParameters( $p ): void {
		$request = $this->getRequest();
		$this->isEditMode = false;

		if ( $request->getText( 'cl', '' ) !== '' ) {
			$p = Infolink::decodeCompactLink( 'cl:' . $request->getText( 'cl' ) );
		} else {
			$p = Infolink::decodeCompactLink( $p );
		}

		[ $this->queryString, $this->parameters, $this->printouts ] = ParametersProcessor::process(
			$request,
			$p
		);

		if ( isset( $this->parameters['btitle'] ) ) {
			$this->isBorrowedMode = true;
		}

		if ( ( $request->getVal( 'eq' ) == 'yes' ) || ( $this->queryString === '' ) ) {
			$this->isEditMode = true;
		}
	}

	protected function makeHTMLResult( bool $runQuery ): void {
		$result = '';
		$res = null;
		$settings = $this->settings;
		$queryobj = null;

		$navigation = '';
		$urlArgs = $this->newUrlArgs();

		$isFromCache = false;
		$duration = 0;

		$error = '';
		$printer = null;

		if ( $runQuery ) {
			$fetched = $this->fetchResults(
				$printer,
				$queryobj,
				$urlArgs
			);

			// A remote request (request_type) prints its output directly, disables
			// the OutputPage, and returns the print() status (an int) rather than
			// the [ result, res, duration ] triple. Destructuring that int is a
			// fatal on PHP 8.5 ("Cannot use int as array"), so only unpack an
			// actual result and leave the already emitted response untouched.
			if ( is_array( $fetched ) ) {
				[ $result, $res, $duration ] = $fetched;
			}
		}

		if ( $printer !== null && $printer->isExportFormat() ) {

			// Avoid a possible "Cannot modify header information - headers already sent by ..."
			if ( defined( 'MW_PHPUNIT_TEST' ) && method_exists( $printer, 'disableHttpHeader' ) ) {
				// @phan-suppress-next-line PhanUndeclaredMethod Only some printers have it, as checked above
				$printer->disableHttpHeader();
			}

			$this->getOutput()->disable();
			$request_type = $this->getRequest()->getVal( 'request_type' );

			if ( $request_type === 'embed' ) {
				// Just send a furthers link output for an embedded remote request
				echo $printer->getResult( $res, $this->params, SMW_OUTPUT_HTML ) . RemoteRequest::REQUEST_ID;
			} elseif ( $request_type === 'special_page' ) {
				// Generate raw content when being requested from a remote special_page
				$this->sendInertResponseContentType();
				echo $printer->getResult( $res, $this->params, SMW_OUTPUT_FILE ) . RemoteRequest::REQUEST_ID;
			} else {
				'@phan-var ExportPrinter $printer';
				$printer->outputAsFile( $res, $this->params );
				return;
			}
		}

		if ( $this->queryString ) {
			$this->getOutput()->setHTMLtitle( $this->queryString );
		} else {
			$this->getOutput()->setHTMLtitle( $this->msg( 'ask' )->text() );
		}

		$urlArgs->set( 'offset', $this->parameters['offset'] );
		$urlArgs->set( 'limit', $this->parameters['limit'] );
		$urlArgs->set( 'eq', $this->isEditMode ? 'yes' : 'no' );

		$result = Html::rawElement(
			'div',
			[
				'id' => 'result',
				'class' => 'smw-ask-result' . ( $this->isBorrowedMode ? ' is-disabled' : '' )
			],
			$result
		);

		if ( $res instanceof QueryResult ) {
			$isFromCache = $res->isFromCache();
			$error = ErrorWidget::queryError( $queryobj );
		} elseif ( is_string( $res ) ) {
			$error = $res;
		}

		$queryLog = $this->getQueryLog(
			$duration,
			$isFromCache
		);

		$htmlForm = new HtmlForm(
			SpecialPage::getSafeTitleFor( 'Ask' )
		);

		$htmlForm->setParameters( $this->parameters );
		$htmlForm->setQueryString( $this->queryString );
		$htmlForm->setQuery( $queryobj );

		$htmlForm->setCallbacks(
			[
				'code_handler' => function (): string {
					return $this->print_code();
				}
			]
		);

		$htmlForm->isPostSubmit(
			$settings->is( 'smwgSpecialAskFormSubmitMethod', SMW_SASK_SUBMIT_POST )
		);

		$htmlForm->isEditMode( $this->isEditMode );
		$htmlForm->isBorrowedMode( $this->isBorrowedMode );

		$preFrom = '';

		$form = $htmlForm->getForm(
			$urlArgs,
			$res,
			$queryLog
		);

		if ( $this->isBorrowedMode ) {
			$info = '';
			$this->print_borrowed_msg( $preFrom, $info );
		}

		// The overall form is "soft-disabled" so that when JS is fully
		// loaded, the ask module will remove this class and releases the form
		// for input
		$html = Html::rawElement(
			'div',
			[
				'id' => 'ask',
				"class" => ( $this->isBorrowedMode ? '' : 'is-disabled' )
			],
			$preFrom . $form . $error . $result
		);

		$this->getOutput()->addHTML(
			$html
		);
	}

	private function fetchResults( &$printer, &$queryobj, UrlArgs &$urlArgs ): array|int {
		// Copy the printout to retain the original state while in case of no
		// specific subject (THIS) request extend the query with a
		// `PrintRequest::PRINT_THIS` column
		QueryProcessor::addThisPrintout( $this->printouts, $this->parameters );

		$params = QueryProcessor::getProcessedParams(
			$this->parameters,
			$this->printouts
		);

		$this->parameters['format'] = $params['format']->getValue();
		$this->params = $params;

		$printer = QueryProcessor::getResultPrinter(
			$this->parameters['format'],
			QueryProcessor::SPECIAL_PAGE
		);

		// This page runs no parse of its own: the shared parser, or the one an
		// earlier #ask left there, holds the title and options of another parse
		$printer->setRecursiveTextProcessor(
			new RecursiveTextProcessor( MediaWikiServices::getInstance()->getParserFactory()->create() )
		);

		if ( $printer instanceof ResultPrinterDependency && $printer->hasMissingDependency() ) {
			return [ $printer->getDependencyError(), null, 0 ];
		}

		[ $res, $debug, $duration, $queryobj, $native_result ] = $this->fetchQueryResult(
			$params
		);

		$printer->setShowErrors( false );

		$hidequery = $this->getRequest()->getVal( 'eq' ) == 'no';
		$request_type = $this->getRequest()->getVal( 'request_type', '' );
		$result = '';

		if ( isset( $this->parameters['request_type'] ) ) {
			$request_type = $this->parameters['request_type'];
		}

		if ( !$printer->isExportFormat() ) {
			if ( $request_type !== '' ) {
				$this->getOutput()->disable();

				if ( $request_type === 'raw' ) {
					$this->sendInertResponseContentType();
				}

				$output = '';

				$count = $res->getCount();
				if ( $count > 0 ) {
					$further = $res->hasFurtherResults();

					if ( $request_type === 'raw' ) {
						$output = $printer->getResult( $res, $this->params, SMW_OUTPUT_RAW );
					} else {
						$output = $printer->getResult( $res, $this->params, SMW_OUTPUT_HTML );
					}

					// The `RemoteRequest` class will use the following information
					// when creating a `StringResult` instance
					$output .= "<!--COUNT:$count-->";
					$output .= "<!--FURTHERRESULTS:$further-->";
				} elseif ( $res->getCountValue() > 0 ) {
					$output = $res->getCountValue();
				}

				// Don't send an ID for a raw type but for all others add one
				// so that the `RemoteRequest` can respond appropriately and
				// filter those back-ends that don't send a clean output.
				if ( $request_type !== 'raw' ) {
					$output .= RemoteRequest::REQUEST_ID;
				}

				return print $output;
			} elseif ( ( $res instanceof QueryResult && $res->getCount() > 0 ) || $res instanceof StringResult ) {
				if ( $this->isEditMode ) {
					$urlArgs->set( 'eq', 'yes' );
				} elseif ( $hidequery ) {
					$urlArgs->set( 'eq', 'no' );
				}

				$query_result = $printer->getResult( $res, $this->params, SMW_OUTPUT_HTML );
				$result .= is_string( $debug ) ? $debug : '';

				if ( is_array( $query_result ) ) {
					$result .= $query_result[0];
				} else {
					$result .= $query_result;
				}
			} else {
				$result = ErrorWidget::noResult();
				$result .= is_string( $debug ) ? $debug : '';
			}
		}

		// A debug query (format=debug) returns the debug output as a string rather
		// than a QueryResult, so only query results expose a score set.
		$scoreSet = $res instanceof QueryResult ? $res->getScoreSet() : null;
		if ( $this->getRequest()->getVal( 'score_set' ) && $scoreSet !== null
			&& $this->canViewQueryDebugOutput() ) {
			$table = $scoreSet->asTable( 'sortable wikitable smwtable-striped broadtable' );

			if ( $table !== '' ) {
				$result .= '<h2>Score set</h2>' . $table;
			}
		}

		if ( $native_result !== '' ) {
			$result .= '<h2>Native result</h2>' . '<pre>' . htmlspecialchars( $native_result ) . '</pre>';
		}

		return [ $result, $res, $duration ];
	}

	/**
	 * A remote `request_type` response is echoed with the OutputPage disabled, so without an
	 * explicit content type it defaults to text/html; the file-export and raw branches carry
	 * user-supplied separators and stored property values verbatim, which then execute as markup.
	 * Serve those branches as inert plain text instead. The `embed` branch stays HTML by design.
	 */
	private function sendInertResponseContentType(): void {
		$response = $this->getRequest()->response();
		$response->header( 'Content-Type: text/plain; charset=UTF-8' );
		$response->header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * The `native_result`, `score_set` and `q_engine` request parameters expose
	 * query-engine internals (including the raw backend response) and are intended
	 * as administrative diagnostics, so honour them only for the `smw-admin`
	 * administration right rather than for every reader.
	 */
	private function canViewQueryDebugOutput(): bool {
		return $this->getAuthority()->isAllowed( 'smw-admin' );
	}

	private function getQueryLog( $duration, bool $isFromCache = false ): array {
		$source = null;

		if ( isset( $this->parameters['source'] ) ) {
			$source = $this->parameters['source'];
		}

		if ( $this->getRequest()->getVal( 'q_engine' ) === 'sql_store'
			&& $this->canViewQueryDebugOutput() ) {
			$source = 'sql_store';
		}

		$querySource = $this->querySourceFactory->toString(
			$source
		);

		return [
			'query_string' => htmlspecialchars( $this->queryString ),
			'query_source' => str_replace( '"', '', $querySource ),
			'query_time' => $duration,
			'from_cache' => $isFromCache
		];
	}

	/**
	 * Generate wikitext for the current query expressed as an {{#ask:}} parser function invocation.
	 * The return value is not HTML-safe; the caller must take care of escaping it.
	 * @return string
	 */
	private function print_code(): string {
		$code = $this->queryString ? $this->queryString . "\n" : "\n";

		foreach ( $this->printouts as $printout ) {
			$serialization = $printout->getSerialisation( true );
			if ( $serialization !== '' ) {
				$code .= ' |' . $serialization . "\n";
			}
		}

		foreach ( $this->params as $param ) {

			if ( !isset( $this->parameters[$param->getName()] ) ) {
				continue;
			}

			if ( !$param->wasSetToDefault() ) {
				$code .= ' |' . $param->getName() . '=';
				$code .= $this->parameters[$param->getName()] . "\n";
			}
		}

		return '{{#ask: ' . $code . '}}';
	}

	private function print_borrowed_msg( string &$html, string &$searchInfoText ): void {
		if ( !$this->isBorrowedMode ) {
			return;
		}

		$borrowedMessage = $this->getRequest()->getVal( 'bMsg' );

		if ( isset( $this->parameters['bmsg'] ) ) {
			$borrowedMessage = $this->parameters['bmsg'];
		}

		$searchInfoText = '';

		if ( $borrowedMessage !== null && $this->msg( $borrowedMessage )->exists() ) {
			$html = html::rawElement(
				'p',
				[
					'class' => 'plainlinks'
				],
				$this->msg( $borrowedMessage, $this->queryString )->parse()
			);
		}

		$borrowedTitle = $this->getRequest()->getVal( 'bTitle' );

		if ( isset( $this->parameters['btitle'] ) ) {
			$borrowedTitle = $this->parameters['btitle'];
		}

		if ( $borrowedTitle !== null && $this->msg( $borrowedTitle )->exists() ) {
			$this->getOutput()->setPageTitle( $this->msg( $borrowedTitle )->text() );
		}
	}

	private function newUrlArgs(): UrlArgs {
		$urlArgs = new UrlArgs();

		// build parameter strings for URLs, based on current settings
		$urlArgs->set( 'q', $this->queryString );

		$tmp_parray = [];

		foreach ( $this->parameters as $key => $value ) {
			if ( !in_array( $key, [ 'sort', 'order', 'limit', 'offset', 'title' ] ) ) {
				$tmp_parray[$key] = $value;
			}
		}

		$urlArgs->set( 'p', Infolink::encodeParameters( $tmp_parray ) );
		$printoutstring = '';

		/**
		 * @var PrintRequest $printout
		 */
		foreach ( $this->printouts as $printout ) {
			$printoutstring .= $printout->getSerialisation( true ) . "\n";
		}

		if ( $printoutstring !== '' ) {
			$urlArgs->set( 'po', $printoutstring );
		}

		if ( array_key_exists( 'sort', $this->parameters ) ) {
			$urlArgs->set( 'sort', $this->parameters['sort'] );
		}

		if ( array_key_exists( 'order', $this->parameters ) ) {
			$urlArgs->set( 'order', $this->parameters['order'] );
		}

		if ( $this->getRequest()->getCheck( 'bTitle' ) ) {
			$urlArgs->set( 'bTitle', $this->getRequest()->getVal( 'bTitle' ) );
			$urlArgs->set( 'bMsg', $this->getRequest()->getVal( 'bMsg' ) );
		}

		if ( isset( $this->parameters['btitle'] ) ) {
			$urlArgs->set( 'bTitle', $this->parameters['btitle'] );
			$urlArgs->set( 'bMsg', $this->parameters['bmsg'] );
		}

		return $urlArgs;
	}

	private function fetchQueryResult( array $params ): array {
		$res = null;
		$debug = '';
		$duration = 0;
		$queryobj = null;
		$native_result = '';

		$queryobj = QueryProcessor::createQuery(
			$this->queryString,
			$params,
			QueryProcessor::SPECIAL_PAGE,
			$this->parameters['format'],
			$this->printouts
		);

		if ( $this->getRequest()->getVal( 'cache' ) === 'no' ) {
			$queryobj->setOption( Query::NO_CACHE, true );
		}

		if ( $this->getRequest()->getVal( 'native_result' )
			&& $this->canViewQueryDebugOutput() ) {
			$queryobj->setOption( 'native_result', true );
		}

		$queryobj->setOption( Query::PROC_CONTEXT, 'SpecialAsk' );
		$source = $params['source']->getValue();
		$noSource = $source === '';

		if ( $this->getRequest()->getVal( 'q_engine' ) === 'sql_store'
			&& $this->canViewQueryDebugOutput() ) {
			$source = 'sql_store';
		}

		$qp = [];

		foreach ( $params as $key => $value ) {
			$qp[$key] = $value->getValue();
		}

		$queryobj->setOption( 'query.params', $qp );

		/**
		 * @var QueryEngine $queryEngine
		 */
		$queryEngine = $this->querySourceFactory->get(
			$source
		);

		// Measure explicit to account for a federated (sourced) query
		$duration = microtime( true );

		/**
		 * @var QueryResult $res
		 */
		$res = $queryEngine->getQueryResult(
			$queryobj
		);

		if ( $this->getRequest()->getVal( 'native_result' ) && $this->canViewQueryDebugOutput()
			&& $queryobj->native_result !== '' ) {
			$native_result = $queryobj->native_result;
		}

		$duration = number_format( ( microtime( true ) - $duration ), 4, '.', '' );

		// Allow to generate a debug output
		if ( $this->getRequest()->getVal( 'debug' ) && $noSource ) {

			$queryobj = QueryProcessor::createQuery(
				$this->queryString,
				$params,
				QueryProcessor::SPECIAL_PAGE,
				'debug',
				$this->printouts
			);

			$debug = $queryEngine->getQueryResult( $queryobj );
		}

		return [ $res, $debug, $duration, $queryobj, $native_result ];
	}

}
