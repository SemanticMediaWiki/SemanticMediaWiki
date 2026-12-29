<?php

namespace SMW\Tests\Utils\Mock;

use DataValues\DataValue;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use SMW\DataItems\DataItem;
use SMW\DataItems\Error;
use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\DataModel\SemanticData;
use SMW\DependencyContainer;
use SMW\DependencyObject;
use SMW\Factbox\Factbox;
use SMW\MediaWiki\PageInfoProvider;
use SMW\NullDependencyContainer;
use SMW\Parser\ContentParser;
use SMW\ParserData;
use SMW\Query\Language\Description;
use SMW\Query\PrintRequest;
use SMW\Query\Query;
use SMW\Query\QueryResult;
use SMW\Query\Result\ResultArray;
use SMW\SQLStore\PropertyTableDefinition;
use SMW\Store;
use SMW\Store\CacheableResultCollector;
use stdClass;

/**
 * @codeCoverageIgnore
 *
 *
 * @group SMW
 * @group SMWExtension
 *
 * @license GPL-2.0-or-later
 * @since 1.9
 *
 * @author mwjames
 */
class CoreMockObjectRepository extends TestCase implements MockObjectRepository {

	/** @var MockObjectBuilder */
	protected $builder;

	/**
	 * @since 1.9
	 */
	public function registerBuilder( MockObjectBuilder $builder ) {
		$this->builder = $builder;
	}

	/**
	 * Returns a SemanticData object
	 *
	 * @since 1.9
	 *
	 * @return SemanticData
	 */
	public function SemanticData() {
		$semanticData = $this->getMockBuilder( SemanticData::class )
			->setConstructorArgs( [ WikiPage::newFromText( 'Foo' ) ] )
			->getMock();

		foreach ( $this->builder->getInvokedMethods() as $method ) {

			$semanticData->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $semanticData;
	}

	/**
	 * Helper method that returns a CacheableResultCollector object
	 *
	 * @since 1.9
	 *
	 * @return CacheableResultCollector
	 */
	public function CacheableResultCollector() {
		// CacheableResultCollector is an abstract class therefore necessary methods
		// are declared by default while other methods are only mocked if needed
		// because setMethods overrides the original signature
		$methods = [ 'cacheSetup', 'runCollector' ];

		if ( $this->builder->hasValue( 'getResults' ) ) {
			$methods[] = 'getResults';
		}

		$collector = $this->getMockBuilder( CacheableResultCollector::class )
			->setMethods( $methods )
			->getMock();

		$collector->expects( $this->any() )
			->method( 'runCollector' )
			->willReturn( $this->builder->setValue( 'runCollector' ) );

		$collector->expects( $this->any() )
			->method( 'cacheSetup' )
			->willReturn( $this->builder->setValue( 'cacheSetup' ) );

		$collector->expects( $this->any() )
			->method( 'getResults' )
			->willReturn( $this->builder->setValue( 'getResults' ) );

		return $collector;
	}

	/**
	 * @since 1.9
	 *
	 * @return DependencyObject
	 */
	public function DependencyObject() {
		$methods = $this->builder->getInvokedMethods();

		$dependencyObject = $this->getMockBuilder( DependencyObject::class )
			->setMethods( $methods )
			->getMock();

		foreach ( $methods as $method ) {

			$dependencyObject->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $dependencyObject;
	}

	/**
	 * @since 1.9
	 *
	 * @return DependencyContainer
	 */
	public function FakeDependencyContainer() {
		$methods = $this->builder->getInvokedMethods();

		$dependencyObject = $this->getMockBuilder( NullDependencyContainer::class )
			->setMethods( $methods )
			->getMock();

		foreach ( $methods as $method ) {

			$dependencyObject->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $dependencyObject;
	}

	/**
	 * @since 1.9
	 *
	 * @return ParserData
	 */
	public function ParserData() {
		$methods = $this->builder->getInvokedMethods();

		$parserData = $this->getMockBuilder( ParserData::class )
			->disableOriginalConstructor()
			->getMock();

		foreach ( $methods as $method ) {

			$parserData->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $parserData;
	}

	/**
	 * @since 1.9
	 *
	 * @return Factbox
	 */
	public function Factbox() {
		$factbox = $this->getMockBuilder( Factbox::class )
			->disableOriginalConstructor()
			->getMock();

		$factbox->expects( $this->any() )
			->method( 'isVisible' )
			->willReturn( $this->builder->setValue( 'isVisible' ) );

		$factbox->expects( $this->any() )
			->method( 'getContent' )
			->willReturn( $this->builder->setValue( 'getContent' ) );

		return $factbox;
	}

	/**
	 * @since 1.9
	 *
	 * @return Query
	 */
	public function Query() {
		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		return $query;
	}

	/**
	 * @since 1.9
	 *
	 * @return ContentParser
	 */
	public function ContentParser() {
		$contentParser = $this->getMockBuilder( ContentParser::class )
			->disableOriginalConstructor()
			->getMock();

		$contentParser->expects( $this->any() )
			->method( 'getOutput' )
			->willReturn( $this->builder->setValue( 'getOutput', $this->builder->newObject( 'ParserOutput' ) ) );

		$contentParser->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( $this->builder->setValue( 'getErrors', [] ) );

		$contentParser->expects( $this->any() )
			->method( 'getRevision' )
			->willReturn( $this->builder->setValue( 'getRevision', null ) );

		return $contentParser;
	}

	/**
	 * @since 1.9
	 *
	 * @return DataValue
	 * @throws OutOfBoundsException
	 */
	public function DataValue() {
		if ( !$this->builder->hasValue( 'DataValueType' ) ) {
			throw new OutOfBoundsException( 'DataValueType is missing' );
		}

		$dataValue = $this->getMockBuilder( $this->builder->setValue( 'DataValueType' ) )
			->disableOriginalConstructor()
			->getMock();

		foreach ( $this->builder->getInvokedMethods() as $method ) {

			if ( $method === 'DataValueType' ) {
				continue;
			}

			$dataValue->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $dataValue;
	}

	/**
	 * @since 1.9
	 *
	 * @return QueryResult
	 */
	public function QueryResult() {
		$query = $this->getMockBuilder( Query::class )
			->disableOriginalConstructor()
			->getMock();

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->getMock();

		$mockedMethods = array_unique( array_merge(
			[ 'getErrors', 'getNext' ],
			$this->builder->getInvokedMethods()
		) );

		$queryResult = $this->getMockBuilder( QueryResult::class )
			->setConstructorArgs( [ [], $query, [], $store ] )
			->onlyMethods( $mockedMethods )
			->getMock();

		$queryResult->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( $this->builder->setValue( 'getErrors', [] ) );

		// Word of caution, onConsecutiveCalls is used in order to ensure
		// that a while() loop is not trapped in an infinite loop and returns
		// a false at the end
		$queryResult->expects( $this->any() )
			->method( 'getNext' )
			->willReturnOnConsecutiveCalls( $this->builder->setValue( 'getNext' ), false );

		foreach ( $this->builder->getInvokedMethods() as $method ) {

			$queryResult->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $queryResult;
	}

	/**
	 * @since 1.9
	 *
	 * @return DIWikiPage
	 */
	public function DIWikiPage() {
		$diWikiPage = $this->getMockBuilder( WikiPage::class )
			->disableOriginalConstructor()
			->getMock();

		$diWikiPage->expects( $this->any() )
			->method( 'getTitle' )
			->willReturn( $this->builder->setValue( 'getTitle' ) );

		$diWikiPage->expects( $this->any() )
			->method( 'getDBkey' )
			->willReturn( $this->builder->setValue( 'getDBkey', $this->builder->newRandomString( 10, 'DIWikiPage-auto-dbkey' ) ) );

		$diWikiPage->expects( $this->any() )
			->method( 'getPrefixedText' )
			->willReturn( $this->builder->setValue( 'getPrefixedText', $this->builder->newRandomString( 10, 'DIWikiPage-auto-prefixedText' ) ) );

		$diWikiPage->expects( $this->any() )
			->method( 'getDIType' )
			->willReturn( DataItem::TYPE_WIKIPAGE );

		$diWikiPage->expects( $this->any() )
			->method( 'findPropertyValueType' )
			->willReturn( $this->builder->setValue( 'findPropertyValueType', '_wpg' ) );

		$diWikiPage->expects( $this->any() )
			->method( 'getSubobjectName' )
			->willReturn( $this->builder->setValue( 'getSubobjectName', '' ) );

		return $diWikiPage;
	}

	/**
	 * @since 1.9
	 *
	 * @return Property
	 */
	public function DIProperty() {
		$property = $this->getMockBuilder( Property::class )
			->disableOriginalConstructor()
			->getMock();

		$property->expects( $this->any() )
			->method( 'findPropertyValueType' )
			->willReturn( $this->builder->setValue( 'findPropertyValueType', '_wpg' ) );

		$property->expects( $this->any() )
			->method( 'getKey' )
			->willReturn( $this->builder->setValue( 'getKey', '_wpg' ) );

		$property->expects( $this->any() )
			->method( 'getDIType' )
			->willReturn( DataItem::TYPE_PROPERTY );

		foreach ( $this->builder->getInvokedMethods() as $method ) {

			$property->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $property;
	}

	/**
	 * @note MockStore is based on the abstract Store class which avoids
	 * dependency on a specific Store implementation (SQLStore etc.), the mock
	 * object will allow to override necessary methods
	 *
	 * @since 1.9
	 *
	 * @return Store
	 */
	public function Store() {
		// SMW\Store is an abstract class, use setMethods to implement
		// required abstract methods
		$requiredAbstractMethods = [
			'setup',
			'drop',
			'getStatisticsTable',
			'getObjectIds',
			'refreshData',
			'getStatistics',
			'getQueryResult',
			'fetchQueryResult',
			'getPropertiesSpecial',
			'getUnusedPropertiesSpecial',
			'getWantedPropertiesSpecial',
			'getPropertyTables',
			'deleteSubject',
			'doDataUpdate',
			'changeTitle',
			'getProperties',
			'getInProperties',
			'getAllPropertySubjects',
			'getSQLConditions',
			'getSemanticData',
			'getPropertyValues',
			'getPropertySubjects',
			'refreshConceptCache',
			'deleteConceptCache',
			'getConceptCacheStatus',
			'clearData',
			'updateData'
		];

		$methods = array_unique( array_merge( $requiredAbstractMethods, $this->builder->getInvokedMethods() ) );

		$idTable = $this->getMockBuilder( stdClass::class )
			->disableOriginalConstructor()
			->setMethods( [ 'getIdTable' ] )
			->getMock();

		$idTable->expects( $this->any() )
			->method( 'getIdTable' )
			->willReturn( 'smw_id_table_test' );

		$store = $this->getMockBuilder( Store::class )
			->disableOriginalConstructor()
			->setMethods( $methods )
			->getMock();

		$store->expects( $this->any() )
			->method( 'getObjectIds' )
			->willReturn( $idTable );

		$store->expects( $this->any() )
			->method( 'getProperties' )
			->will( $this->builder->setCallback( 'getProperties', [] ) );

		$store->expects( $this->any() )
			->method( 'getInProperties' )
			->will( $this->builder->setCallback( 'getInProperties', [] ) );

		$store->expects( $this->any() )
			->method( 'getStatisticsTable' )
			->willReturn( 'smw_statistics_table_test' );

		foreach ( $this->builder->getInvokedMethods() as $method ) {

			$store->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $store;
	}

	/**
	 * @since 1.9
	 *
	 * @return TableDefinition
	 */
	public function SQLStoreTableDefinition() {
		$tableDefinition = $this->getMockBuilder( PropertyTableDefinition::class )
			->disableOriginalConstructor()
			->getMock();

		foreach ( $this->builder->getInvokedMethods() as $method ) {

			$tableDefinition->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $tableDefinition;
	}

	/**
	 * @since 1.9
	 *
	 * @return Error
	 */
	public function DIError() {
		$errors = $this->getMockBuilder( Error::class )
			->disableOriginalConstructor()
			->getMock();

		$errors->expects( $this->any() )
			->method( 'getErrors' )
			->willReturn( $this->builder->setValue( 'getErrors' ) );

		return $errors;
	}

	/**
	 * @since 1.9
	 *
	 * @return DataItem
	 */
	public function DataItem() {
		$requiredMethods = [
			'getNumber',
			'getDIType',
			'getSortKey',
			'equals',
			'getSerialization',
		];

		$methods = array_unique( array_merge( $requiredMethods, $this->builder->getInvokedMethods() ) );

		$dataItem = $this->getMockBuilder( DataItem::class )
			->disableOriginalConstructor()
			->setMethods( $methods )
			->getMock();

		foreach ( $methods as $method ) {

			$dataItem->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $dataItem;
	}

	/**
	 * @since 1.9
	 *
	 * @return PrintRequest
	 */
	public function PrintRequest() {
		$printRequest = $this->getMockBuilder( PrintRequest::class )
			->disableOriginalConstructor()
			->getMock();

		$printRequest->expects( $this->any() )
			->method( 'getText' )
			->willReturn( $this->builder->setValue( 'getText', $this->builder->newRandomString( 10, 'Auto-printRequest' ) ) );

		$printRequest->expects( $this->any() )
			->method( 'getLabel' )
			->willReturn( $this->builder->setValue( 'getLabel' ) );

		$printRequest->expects( $this->any() )
			->method( 'getMode' )
			->willReturn( $this->builder->setValue( 'getMode', PrintRequest::PRINT_THIS ) );

		$printRequest->expects( $this->any() )
			->method( 'getTypeID' )
			->willReturn( $this->builder->setValue( 'getTypeID' ) );

		$printRequest->expects( $this->any() )
			->method( 'getOutputFormat' )
			->willReturn( $this->builder->setValue( 'getOutputFormat' ) );

		$printRequest->expects( $this->any() )
			->method( 'getParameter' )
			->willReturn( $this->builder->setValue( 'getParameter', 'center' ) );

		return $printRequest;
	}

	/**
	 * @since 1.9
	 *
	 * @return ResultArray
	 */
	public function ResultArray() {
		$resultArray = $this->getMockBuilder( ResultArray::class )
			->disableOriginalConstructor()
			->getMock();

		$resultArray->expects( $this->any() )
			->method( 'getPrintRequest' )
			->willReturn( $this->builder->setValue( 'getPrintRequest' ) );

		$resultArray->expects( $this->any() )
			->method( 'getContent' )
			->willReturn( $this->builder->setValue( 'getContent' ) );

		$resultArray->expects( $this->any() )
			->method( 'getNextDataValue' )
			->willReturnOnConsecutiveCalls( $this->builder->setValue( 'getNextDataValue' ), false );

		$resultArray->expects( $this->any() )
			->method( 'getNextDataItem' )
			->willReturnOnConsecutiveCalls( $this->builder->setValue( 'getNextDataItem' ), false );

		return $resultArray;
	}

	/**
	 * @since 1.9
	 *
	 * @return Description
	 */
	public function QueryDescription() {
		$requiredAbstractMethods = [
			'getQueryString',
			'isSingleton'
		];

		$methods = array_unique( array_merge( $requiredAbstractMethods, $this->builder->getInvokedMethods() ) );

		$queryDescription = $this->getMockBuilder( Description::class )
			->setMethods( $methods )
			->getMock();

		foreach ( $methods as $method ) {

			$queryDescription->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $queryDescription;
	}

	/**
	 * @since 1.9
	 *
	 * @return PageInfoProvider
	 */
	public function PageInfoProvider() {
		$methods = $this->builder->getInvokedMethods();

		$adapter = $this->getMockBuilder( PageInfoProvider::class )
			->disableOriginalConstructor()
			->getMock();

		foreach ( $methods as $method ) {

			$adapter->expects( $this->any() )
				->method( $method )
				->will( $this->builder->setCallback( $method ) );

		}

		return $adapter;
	}

}
