<?php

namespace SMW\MediaWiki;

use MediaWiki\User\UserTimeCorrection;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class LocalTime {

	/**
	 * Language::userAdjust() does the same for a MediaWiki timestamp, which has
	 * no years before 0 or after 9999
	 *
	 * @since 3.0
	 *
	 * @param ExtendedDateTime $dateTime in UTC
	 */
	public static function getLocalizedTime( ExtendedDateTime $dateTime, UserTimeCorrection $timeCorrection ): ExtendedDateTime {
		$timezone = $timeCorrection->getTimeZone();

		if ( $timezone !== null ) {
			$dateTime->setTimezone( $timezone );
			$dateTime->hasLocalTimeCorrection = $dateTime->getOffset() !== 0;

			return $dateTime;
		}

		$dateTime->modify( $timeCorrection->getTimeOffset() . ' minutes' );
		$dateTime->hasLocalTimeCorrection = $timeCorrection->getTimeOffset() !== 0;

		return $dateTime;
	}

}
