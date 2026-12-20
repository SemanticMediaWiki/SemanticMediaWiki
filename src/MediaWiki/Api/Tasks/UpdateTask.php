<?php

namespace SMW\MediaWiki\Api\Tasks;

use SMW\DataItems\WikiPage;
use SMW\Enum;
use SMW\MediaWiki\JobFactory;
use SMW\MediaWiki\Jobs\UpdateJob;

/**
 * @license GPL-2.0-or-later
 * @since 3.1
 *
 * @author mwjames
 */
class UpdateTask extends Task {

	/**
	 * One request settles chains of `@annotation` queries up to this deep.
	 */
	private const MAX_UPDATES = 10;

	/**
	 * @since 3.1
	 */
	public function __construct( private readonly JobFactory $jobFactory ) {
	}

	/**
	 * Forces a store update for the subject, so the caller must be authorized
	 * to edit that specific page rather than merely holding a wiki-wide right.
	 * The legitimate post-edit flow acts on the page the caller just saved.
	 *
	 * @since 7.3.1
	 */
	public function getAuthorizationSubject( array $parameters ): ?string {
		return $parameters['subject'] ?? '';
	}

	/**
	 * @since 3.1
	 */
	public function process( array $parameters ): array {
		if ( !isset( $parameters['subject'] ) || $parameters['subject'] === '' ) {
			return [ 'done' => false ];
		}

		$subject = WikiPage::doUnserialize( $parameters['subject'] );
		$title = $subject->getTitle();
		$log = [];

		if ( $title === null ) {
			return [ 'done' => false ];
		}

		// Each single update is required to allow for a cascading computation
		// where one query follows another to ensure that results are updated
		// according to the value dependency of the referenced annotations that
		// rely on a computed (#ask) value
		$refs = (array)( $parameters['ref'] ?? [ $subject->getHash() ] );

		$isPost = $parameters['post'] ?? false;
		$origin = [];

		if ( isset( $parameters['origin'] ) ) {
			$origin = [ 'origin' => $parameters['origin'] ];
		}

		foreach ( array_slice( $refs, 0, self::MAX_UPDATES ) as $ref ) {
			$updateJob = $this->jobFactory->newUpdateJob(
				$title,
				[
					UpdateJob::FORCED_UPDATE => true,
					Enum::OPT_SUSPEND_PURGE => false,
					'ref' => $ref
				] + $origin
			);

			if ( $isPost ) {
				$updateJob->insert();
			} else {
				$updateJob->run();
			}
		}

		return [ 'done' => true, 'log' => $log ];
	}

}
