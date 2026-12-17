<?php
/**
 * Marks inquiries as answered.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Notifications;

use InquiryInbox\Plugin;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

/**
 * One place that records the first reply: a reply sent from the inbox, "Mark as replied", or a
 * reply reported by an integration (inquiry_inbox_mark_replied()). Opening an inquiry never
 * counts as a reply.
 */
final class ReplyState {

	/**
	 * Records a reply (the first reply time is kept if there is one).
	 *
	 * @param int         $id Inquiry ID.
	 * @param string|null $at Time of the reply (UTC, Y-m-d H:i:s), default now.
	 */
	public static function replied( int $id, ?string $at = null ): void {
		$repo = Plugin::instance()->inquiries();
		$row  = $repo->find( $id );
		if ( ! $row ) {
			return;
		}
		if ( empty( $row['first_reply_at'] ) ) {
			$repo->update( $id, array( 'first_reply_at' => $at ?? InquiryRepository::now() ) );
		}

		/**
		 * Fires when an inquiry was answered (also when it had been answered before).
		 *
		 * @param int         $id Inquiry ID.
		 * @param string|null $at Time of the reply (UTC) if known.
		 */
		do_action( 'inquiry_inbox_replied', $id, $at );
	}

	/**
	 * A reply made outside Inquiry Inbox (Outlook, a CRM, a booking system).
	 *
	 * @param int                 $id   Inquiry ID.
	 * @param array<string,mixed> $args via, at (ISO 8601), user_id.
	 * @return true|\WP_Error
	 */
	public static function external( int $id, array $args = array() ) {
		$repo = Plugin::instance()->inquiries();
		$row  = $repo->find( $id );
		if ( ! $row ) {
			return new \WP_Error( 'inquiry_inbox_not_found', __( 'Inquiry not found.', 'icode-inquiry-inbox' ), array( 'status' => 404 ) );
		}
		$at = null;
		if ( ! empty( $args['at'] ) ) {
			$ts = strtotime( (string) $args['at'] );
			if ( $ts && $ts <= time() + 300 && $ts >= strtotime( $row['created_at'] . ' UTC' ) ) {
				$at = gmdate( 'Y-m-d H:i:s', $ts );
			}
		}
		$already = ! empty( $row['first_reply_at'] );
		self::replied( $id, $at );
		if ( Status::NEW === $row['status'] ) {
			$repo->update( $id, array( 'status' => Status::IN_PROGRESS ) );
		}
		Plugin::instance()->events()->add(
			$id,
			EventRepository::MARKED_REPLIED,
			absint( $args['user_id'] ?? 0 ),
			array_filter(
				array(
					'via'      => substr( sanitize_key( (string) ( $args['via'] ?? 'integration' ) ), 0, 32 ),
					'external' => true,
					'already'  => $already,
				)
			)
		);
		return true;
	}
}
