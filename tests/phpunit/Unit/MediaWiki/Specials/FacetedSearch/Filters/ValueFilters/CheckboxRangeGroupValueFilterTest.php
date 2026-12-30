<?php

namespace SMW\Tests\Unit\MediaWiki\Specials\FacetedSearch\Filters\ValueFilters;

use MediaWiki\Html\TemplateParser;
use PHPUnit\Framework\TestCase;
use SMW\Localizer\MessageLocalizer;
use SMW\MediaWiki\Specials\FacetedSearch\Filters\ValueFilters\CheckboxRangeGroupValueFilter;
use SMW\Schema\CompartmentIterator;
use SMW\Utils\UrlArgs;

/**
 * @covers \SMW\MediaWiki\Specials\FacetedSearch\Filters\ValueFilters\CheckboxRangeGroupValueFilter
 * @group semantic-mediawiki
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
class CheckboxRangeGroupValueFilterTest extends TestCase {

	private $templateParser;
	private $urlArgs;
	private $messageLocalizer;
	private $compartmentIterator;

	protected function setUp(): void {
		parent::setUp();

		$this->messageLocalizer = $this->getMockBuilder( MessageLocalizer::class )
			->disableOriginalConstructor()
			->getMock();

		$this->templateParser = $this->getMockBuilder( TemplateParser::class )
			->disableOriginalConstructor()
			->getMock();

		$this->urlArgs = $this->getMockBuilder( UrlArgs::class )
			->disableOriginalConstructor()
			->getMock();

		$this->compartmentIterator = $this->getMockBuilder( CompartmentIterator::class )
			->disableOriginalConstructor()
			->getMock();
	}

	public function testCanConstruct() {
		$this->assertInstanceOf(
			CheckboxRangeGroupValueFilter::class,
			new CheckboxRangeGroupValueFilter( $this->templateParser, $this->compartmentIterator, [] )
		);
	}

	public function testCreate_NoFilter() {
		$this->templateParser->expects( $this->any() )
			->method( 'processTemplate' )
			->willReturn( '' );

		$params = [
			'min_item' => 1
		];

		$instance = new CheckboxRangeGroupValueFilter(
			$this->templateParser,
			$this->compartmentIterator,
			$params
		);

		$instance->setMessageLocalizer(
			$this->messageLocalizer
		);

		$filters = [];
		$raw = [];

		$this->assertIsString(

			$instance->create( $this->urlArgs, 'Foo', $filters, $raw )
		);
	}

	/**
	 * @dataProvider unreadableRangeProvider
	 */
	public function testRangeWithUnreadableDateIsSkipped( string $unreadableRange ): void {
		$ranges = $this->getShownDateRanges(
			[ 'Old' => '1900-01-01...2000-01-01', 'Broken' => $unreadableRange, 'New' => '2000-01-01...INF' ],
			[ '1990-05-01', '2005-05-01', '2006-05-01' ]
		);

		$this->assertSame( [ 'Old' => 1, 'New' => 2 ], $ranges );
	}

	public static function unreadableRangeProvider(): iterable {
		yield 'empty minimum' => [ '...2000-01-01' ];
		yield 'empty maximum' => [ '2000-01-01...' ];
		yield 'text' => [ 'someday...2000-01-01' ];
		yield 'impossible date' => [ '2000-13-45...INF' ];
	}

	public function testValueThatIsNotADateIsNotCounted(): void {
		$this->assertSame(
			[ 'All' => 1 ],
			$this->getShownDateRanges( [ 'All' => 'INF...2100-01-01' ], [ 'someday', '1990-05-01' ] )
		);
	}

	/**
	 * @return array<string, int> count of matching values by range label
	 */
	private function getShownDateRanges( array $rangeGroup, array $values ): array {
		$ranges = [];

		$this->templateParser->method( 'processTemplate' )->willReturnCallback(
			static function ( string $template, array $args ) use ( &$ranges ): string {
				if ( $template === 'item.checkbox' ) {
					$ranges[$args['label']] = $args['count'];
				}
				return '';
			}
		);
		$this->messageLocalizer->method( 'msg' )->willReturnCallback(
			static fn ( $key ): string => is_array( $key ) ? $key[0] : $key
		);
		$this->urlArgs->method( 'find' )->willReturnArgument( 1 );

		$instance = new CheckboxRangeGroupValueFilter(
			$this->templateParser,
			new CompartmentIterator( [ [ 'range_group' => $rangeGroup ] ] ),
			[ 'min_item' => 10, 'condition_field' => false ]
		);
		$instance->setMessageLocalizer( $this->messageLocalizer );
		$instance->create( $this->urlArgs, 'Modification date', array_flip( $values ), $values );

		return $ranges;
	}

}
