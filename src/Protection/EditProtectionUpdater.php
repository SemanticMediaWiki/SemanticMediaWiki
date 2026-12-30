<?php

namespace SMW\Protection;

use MediaWiki\MediaWikiServices;
use MediaWiki\User\UserIdentity;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use SMW\DataItems\Boolean;
use SMW\DataItems\Property;
use SMW\DataModel\SemanticData;
use SMW\Localizer\Message;
use SMW\MediaWiki\Hooks\ArticleProtectComplete;
use SMW\Property\Annotators\EditProtectedPropertyAnnotator;
use WikiPage;

/**
 * @license GPL-2.0-or-later
 * @since 2.5
 *
 * @author mwjames
 */
class EditProtectionUpdater implements LoggerAwareInterface {

	private bool $isRestrictedUpdate = false;

	/**
	 * @var bool|string
	 */
	private $editProtectionRight = false;

	/**
	 * LoggerInterface
	 */
	private ?LoggerInterface $logger = null;

	/**
	 * $user is the user whose save may change the page's protection; with null, no one may.
	 *
	 * @since 2.5
	 */
	public function __construct(
		private readonly WikiPage $wikiPage,
		private readonly ?UserIdentity $user,
	) {
	}

	/**
	 * @see LoggerAwareInterface::setLogger
	 *
	 * @since 2.5
	 *
	 * @param LoggerInterface $logger
	 */
	public function setLogger( LoggerInterface $logger ): void {
		$this->logger = $logger;
	}

	/**
	 * @since 2.5
	 *
	 * @param string|bool $editProtectionRight
	 */
	public function setEditProtectionRight( $editProtectionRight ): void {
		$this->editProtectionRight = $editProtectionRight;
	}

	/**
	 * @since 2.5
	 *
	 * @return bool
	 */
	public function isRestrictedUpdate(): bool {
		return $this->isRestrictedUpdate;
	}

	/**
	 * @since 2.5
	 *
	 * @param SemanticData $semanticData
	 */
	public function doUpdateFrom( SemanticData $semanticData ): void {
		// Do nothing
		if ( $this->editProtectionRight === false ) {
			return;
		}

		[ $isEditProtected, $isAnnotationBySystem ] = $this->fetchEditProtectedInfo( $semanticData );

		$title = $this->wikiPage->getTitle();

		$restrictionStore = MediaWikiServices::getInstance()->getRestrictionStore();
		$restrictions = array_flip( $restrictionStore->getRestrictions( $title, 'edit' ) );

		// No `Is edit protected` was found and the restriction doesn't contain
		// a matchable `editProtectionRight`
		if ( $isEditProtected === null && !isset( $restrictions[$this->editProtectionRight] ) ) {
			$this->log( __METHOD__ . ' no update required' );
			return;
		}

		if ( $isEditProtected && !isset( $restrictions[$this->editProtectionRight] ) && !$isAnnotationBySystem ) {
			$this->doUpdateRestrictions( $isEditProtected );
			return;
		}

		if ( (bool)$isEditProtected === $restrictionStore->isProtected( $title, 'edit' ) ) {
			$this->log( __METHOD__ . ' Status already set, no update required' );
			return;
		}

		$this->doUpdateRestrictions( $isEditProtected );
	}

	private function fetchEditProtectedInfo( SemanticData $semanticData ): array {
		// Whether or not the update was invoked by the ArticleProtectComplete hook
		$this->isRestrictedUpdate = $semanticData->getOption( ArticleProtectComplete::RESTRICTED_UPDATE ) === true;
		$property = new Property( '_EDIP' );

		$isEditProtected = null;
		$isAnnotationBySystem = false;

		$dataItems = $semanticData->getPropertyValues(
			$property
		);

		if ( $dataItems !== [] ) {
			$isEditProtected = false;

			// In case of two competing values, true always wins
			foreach ( $dataItems as $dataItem ) {

				$isEditProtected = $dataItem instanceof Boolean && $dataItem->getBoolean();

				if ( $isEditProtected ) {
					break;
				}
			}

			$isAnnotationBySystem = $dataItem->getOption( EditProtectedPropertyAnnotator::SYSTEM_ANNOTATION );
		}

		return [ $isEditProtected, $isAnnotationBySystem ];
	}

	private function doUpdateRestrictions( $isEditProtected ): void {
		// Applying or lifting the annotation-driven protection is a privileged
		// action: only the configured `editProtectionRight` (or the generic
		// `protect` right) may change restrictions. `WikiPage::doUpdateRestrictions`
		// performs no authorization of its own, so without this gate any editor
		// able to add `[[Is edit protected::true]]` could impose indefinite
		// protection at a right they do not hold.
		if ( !$this->userMayChangeProtection() ) {
			$this->log( __METHOD__ . ' skipped, not saved in this request by a user with the required right' );
			return;
		}

		$protections = [];
		$expiry = [];

		if ( $isEditProtected ) {
			$this->log( __METHOD__ . ' add protection on edit, move' );

			$protections = [
				'edit' => $this->editProtectionRight,
				'move' => $this->editProtectionRight
			];

			$expiry = [
				'edit' => 'infinity',
				'move' => 'infinity'
			];
		} else {
			$this->log( __METHOD__ . ' remove protection on edit, move' );
		}

		$reason = Message::get( 'smw-edit-protection-auto-update' );
		$cascade = false;

		$status = $this->wikiPage->doUpdateRestrictions(
			$protections,
			$expiry,
			$cascade,
			$reason,
			// @phan-suppress-next-line PhanTypeMismatchArgumentNullable userMayChangeProtection() rejects null
			$this->user
		);
	}

	private function userMayChangeProtection(): bool {
		if ( $this->user === null || !is_string( $this->editProtectionRight ) ) {
			return false;
		}

		$permissionManager = MediaWikiServices::getInstance()->getPermissionManager();

		return $permissionManager->userHasRight( $this->user, $this->editProtectionRight )
			|| $permissionManager->userHasRight( $this->user, 'protect' );
	}

	private function log( string $message, array $context = [] ): void {
		if ( $this->logger === null ) {
			return;
		}

		$this->logger->info( $message, $context );
	}

}
