<?php
/**
 * Inquiry statuses.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

defined( 'ABSPATH' ) || exit;

/**
 * Status constants and helpers.
 */
final class Status {

	public const NEW         = 'new';
	public const IN_PROGRESS = 'in_progress';
	public const OFFER_SENT  = 'offer_sent';
	public const WON         = 'won';
	public const LOST        = 'lost';
	public const SPAM        = 'spam';

	/**
	 * Translated labels keyed by status.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		// Label of "won" follows the industry (Booked/Won, Order placed, Deal closed, Enrolled).
		return array(
			self::NEW         => __( 'New', 'icode-inquiry-inbox' ),
			self::IN_PROGRESS => __( 'In progress', 'icode-inquiry-inbox' ),
			self::OFFER_SENT  => __( 'Offer sent', 'icode-inquiry-inbox' ),
			self::WON         => self::won_label(),
			self::LOST        => __( 'Lost', 'icode-inquiry-inbox' ),
			self::SPAM        => __( 'Spam', 'icode-inquiry-inbox' ),
		);
	}

	/**
	 * Label of the won status for the first chosen industry.
	 */
	public static function won_label(): string {
		$first = \InquiryInbox\Segmentation\Industries::active()[0] ?? 'hotel';
		if ( in_array( $first, array( 'hotel', 'eventlocation' ), true ) ) {
			return __( 'Booked/Won', 'icode-inquiry-inbox' );
		}
		return (string) \InquiryInbox\Segmentation\Industries::vocab()['won'];
	}

	/**
	 * Statuses that belong in the "Needs reply" list (if no reply was logged yet).
	 *
	 * @return string[]
	 */
	public static function open(): array {
		return array( self::NEW, self::IN_PROGRESS );
	}

	/**
	 * Statuses considered closed (used by data retention).
	 *
	 * @return string[]
	 */
	public static function closed(): array {
		return array( self::WON, self::LOST, self::SPAM );
	}

	/**
	 * Whether the given status exists.
	 *
	 * @param string $status Status slug.
	 */
	public static function is_valid( string $status ): bool {
		return array_key_exists( $status, self::labels() );
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status slug.
	 */
	public static function label( string $status ): string {
		$labels = self::labels();
		return $labels[ $status ] ?? $status;
	}
}
