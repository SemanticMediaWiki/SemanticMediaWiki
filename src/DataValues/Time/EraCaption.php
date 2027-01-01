<?php

namespace SMW\DataValues\Time;

use SMW\DataItems\Time;

/**
 * How a caption writes the era of a year: the names of BC and AD, and the side
 * of the year they go on
 *
 * @license GPL-2.0-or-later
 * @since 7.5.0
 */
class EraCaption {

	public function __construct(
		private readonly string $beforeChrist,
		private readonly string $annoDomini,
		private readonly bool $beforeYear,
		private readonly string $space,
	) {
	}

	/**
	 * $year with the era of $dataItem: BC before Christ, and AD only where the
	 * value states it
	 */
	public function addTo( string $year, Time $dataItem ): string {
		return $this->beforeYear ? $this->addBefore( $year, $dataItem ) : $this->addAfter( $year, $dataItem );
	}

	/**
	 * As addTo(), but before the year whichever side the language puts the era on,
	 * for dates that begin with their year
	 */
	public function addBefore( string $year, Time $dataItem ): string {
		$name = $this->findName( $dataItem );

		return $name === null ? $year : $name . $this->space . $year;
	}

	private function addAfter( string $year, Time $dataItem ): string {
		$name = $this->findName( $dataItem );

		return $name === null ? $year : $year . $this->space . $name;
	}

	/**
	 * The name of the era of $dataItem, or null for a year AD that does not state it
	 */
	public function findName( Time $dataItem ): ?string {
		if ( $dataItem->getYear() < 0 ) {
			return $this->beforeChrist;
		}

		return $dataItem->getEra() > 0 ? $this->annoDomini : null;
	}

}
