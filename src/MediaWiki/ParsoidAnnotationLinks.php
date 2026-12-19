<?php

namespace SMW\MediaWiki;

use MediaWiki\Deferred\LinksUpdate\LinksUpdate;
use MediaWiki\Linker\LinkTargetLookup;
use MediaWiki\Title\TitleValue;
use SMW\MediaWiki\Parsoid\InTextAnnotationProcessor;
use Wikimedia\Rdbms\IConnectionProvider;

/**
 * Removes from pagelinks the links that Parsoid records for in-text
 * annotations, such as to the page "Has page::Foo", which the legacy parser
 * never records.
 *
 * @private
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class ParsoidAnnotationLinks {

	public function __construct(
		private readonly IConnectionProvider $connectionProvider,
		private readonly LinkTargetLookup $linkTargetLookup,
	) {
	}

	public function removeFrom( LinksUpdate $linksUpdate ): void {
		$links = $linksUpdate->getParserOutput()->getExtensionData( InTextAnnotationProcessor::ANNOTATION_LINKS );

		if ( !is_array( $links ) ) {
			return;
		}

		$ids = [];

		foreach ( array_keys( $links ) as $link ) {
			[ $namespace, $dbKey ] = explode( ':', $link, 2 );
			$id = $this->linkTargetLookup->getLinkTargetId( new TitleValue( (int)$namespace, $dbKey ) );

			if ( $id !== null ) {
				$ids[] = $id;
			}
		}

		if ( $ids === [] ) {
			return;
		}

		// The database domain core writes pagelinks to on MediaWiki 1.47, the
		// only version whose Parsoid output SMW reads annotations from
		$this->connectionProvider->getPrimaryDatabase( 'virtual-links' )->newDeleteQueryBuilder()
			->deleteFrom( 'pagelinks' )
			->where( [ 'pl_from' => $linksUpdate->getPageId(), 'pl_target_id' => $ids ] )
			->caller( __METHOD__ )
			->execute();
	}

}
