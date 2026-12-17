<?php
/**
 * Timeline events.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Repository;

use InquiryInbox\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only the internal table name is interpolated.

/**
 * All SQL for the inquiry_inbox_events table.
 */
class EventRepository {

	public const CREATED         = 'created';
	public const STATUS_CHANGED  = 'status_changed';
	public const ASSIGNED        = 'assigned';
	public const SEGMENT_CHANGED = 'segment_changed';
	public const NOTE            = 'note';
	public const REPLY_SENT      = 'reply_sent';
	public const MARKED_REPLIED  = 'marked_replied';
	public const NOTIFIED        = 'notified';
	public const REMINDER_SENT   = 'reminder_sent';
	public const WEBHOOK_SENT    = 'webhook_sent';
	public const WEBHOOK_FAILED  = 'webhook_failed';
	public const ALERT_SENT      = 'alert_sent';
	public const ALERT_HELD      = 'alert_held';
	public const ALERT_ESCALATED = 'alert_escalated';
	public const FIELDS_CHANGED  = 'fields_changed';
	public const REMAPPED        = 'remapped';
	public const RESUBMITTED     = 'resubmitted';
	public const SEEN            = 'seen';
	public const CLAIMED         = 'claimed';
	public const RELEASED        = 'released';
	public const PRIORITY        = 'priority_changed';
	public const ESC_SKIPPED     = 'escalation_skipped';

	/**
	 * Table name.
	 */
	private function table(): string {
		return Schema::events();
	}

	/**
	 * Adds an event.
	 *
	 * @param int                 $inquiry_id Inquiry ID.
	 * @param string              $type       Event type.
	 * @param int                 $user_id    Acting user (0 = system).
	 * @param array<string,mixed> $data       Payload.
	 */
	public function add( int $inquiry_id, string $type, int $user_id = 0, array $data = array() ): int {
		global $wpdb;
		$wpdb->insert(
			$this->table(),
			array(
				'inquiry_id' => $inquiry_id,
				'type'       => sanitize_key( $type ),
				'user_id'    => $user_id,
				'data_json'  => $data ? wp_json_encode( $data ) : null,
				'created_at' => InquiryRepository::now(),
			),
			array( '%d', '%s', '%d', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Events for one inquiry, oldest first.
	 *
	 * @param int $inquiry_id Inquiry ID.
	 * @return array<int,array<string,mixed>>
	 */
	public function for_inquiry( int $inquiry_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table()} WHERE inquiry_id = %d ORDER BY created_at ASC, id ASC LIMIT 500", $inquiry_id ),
			ARRAY_A
		);
		return $rows ? $rows : array();
	}

	/**
	 * Deletes all events of an inquiry.
	 *
	 * @param int $inquiry_id Inquiry ID.
	 */
	public function delete_for_inquiry( int $inquiry_id ): void {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'inquiry_id' => $inquiry_id ), array( '%d' ) );
	}
}
