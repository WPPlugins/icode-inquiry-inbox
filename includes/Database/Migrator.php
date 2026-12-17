<?php
/**
 * Upgrade routine.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Runs dbDelta when the stored schema version is older than the code.
 */
final class Migrator {

	/** Data migrations that need no schema change (one option read per request). */
	public const DATA_VERSION = 1;
	public const DATA_OPTION  = 'inquiry_inbox_data_version';

	/**
	 * Runs pending data migrations.
	 */
	public static function data_upgrades(): void {
		$done = (int) get_option( self::DATA_OPTION, 0 );
		if ( $done < 1 ) {
			self::plain_form_names();
		}
		update_option( self::DATA_OPTION, self::DATA_VERSION, true );
	}

	/**
	 * 0.4.2: form names were stored HTML-encoded by some adapters ("Hochzeit &amp; Events").
	 * Stores them as plain text, in the inquiries and in the "created" events.
	 */
	public static function plain_form_names(): void {
		global $wpdb;
		$inq = esc_sql( Schema::inquiries() );
		$ev  = esc_sql( Schema::events() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names, one-time migration.
		$names = $wpdb->get_col( "SELECT DISTINCT form_name FROM {$inq} WHERE form_name LIKE '%&%;%'" );
		foreach ( (array) $names as $name ) {
			$plain = \InquiryInbox\Support\Text::plain( (string) $name );
			if ( $plain !== $name ) {
				$wpdb->update( $inq, array( 'form_name' => $plain ), array( 'form_name' => $name ) );
			}
		}
		$rows = $wpdb->get_results( "SELECT id, data_json FROM {$ev} WHERE type = 'created' AND data_json LIKE '%&%;%'", ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$data = json_decode( (string) $r['data_json'], true );
			if ( is_array( $data ) && isset( $data['form'] ) && is_string( $data['form'] ) ) {
				$data['form'] = \InquiryInbox\Support\Text::plain( $data['form'] );
				$wpdb->update( $ev, array( 'data_json' => wp_json_encode( $data ) ), array( 'id' => (int) $r['id'] ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * On German sites, renames segments that still carry an English default name (from v0.1/v0.2)
	 * to the German name. Segments the hotel renamed itself are left alone. Templates are converted
	 * to per-language templates by Presets::get()/save().
	 */
	public static function german_segment_names(): void {
		$stored = get_option( \InquiryInbox\Segmentation\Presets::OPTION );
		if ( ! is_array( $stored ) || 'de' !== \InquiryInbox\Segmentation\Presets::site_lang() ) {
			return;
		}
		$labels  = \InquiryInbox\Segmentation\Presets::default_labels();
		$changed = false;
		foreach ( $stored as &$seg ) {
			$slug = $seg['slug'] ?? '';
			if ( isset( $labels[ $slug ] ) && ( $seg['label'] ?? '' ) === $labels[ $slug ]['en'] && 'Spam' !== $labels[ $slug ]['en'] ) {
				$seg['label'] = $labels[ $slug ]['de'];
				$changed      = true;
			}
		}
		unset( $seg );
		if ( $changed ) {
			\InquiryInbox\Segmentation\Presets::save( $stored );
		}
	}

	/**
	 * Data migration to v3: offer_sent_at from the timeline, and inquiries assigned to users that no
	 * longer exist become Unassigned (they showed "DU" in v0.2).
	 */
	public static function to_v3(): void {
		global $wpdb;
		$inq = esc_sql( Schema::inquiries() );
		$ev  = esc_sql( Schema::events() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names, one-time migration.
		$wpdb->query(
			"UPDATE {$inq} i JOIN (SELECT inquiry_id, MIN(created_at) AS t FROM {$ev} WHERE type = 'status_changed' AND data_json LIKE '%\"to\":\"offer_sent\"%' GROUP BY inquiry_id) e ON e.inquiry_id = i.id SET i.offer_sent_at = e.t WHERE i.offer_sent_at IS NULL"
		);
		$wpdb->query( "UPDATE {$inq} SET offer_sent_at = updated_at WHERE status = 'offer_sent' AND offer_sent_at IS NULL" );
		$orphans = $wpdb->get_results( "SELECT i.id, i.assignee_id FROM {$inq} i LEFT JOIN {$wpdb->users} u ON u.ID = i.assignee_id WHERE i.assignee_id > 0 AND u.ID IS NULL", ARRAY_A );
		// phpcs:enable
		self::german_segment_names();
		$events = new \InquiryInbox\Repository\EventRepository();
		$repo   = new \InquiryInbox\Repository\InquiryRepository();
		foreach ( (array) $orphans as $row ) {
			$repo->update( (int) $row['id'], array( 'assignee_id' => 0 ) );
			$events->add(
				(int) $row['id'],
				\InquiryInbox\Repository\EventRepository::ASSIGNED,
				0,
				array(
					'from'   => (int) $row['assignee_id'],
					'to'     => 0,
					'reason' => 'user_deleted',
				)
			);
		}
	}

	/**
	 * 0.8.0: response states. Fills what is known from before (delivered = alerted, done = won/
	 * lost, priority from the segment). "Seen" and "taken over" were not recorded before, so they
	 * stay empty; reports measure those times only for inquiries from 0.8.0 on (option
	 * inquiry_inbox_response_since). Open inquiries of the last two days get an escalation plan on the next
	 * run; older ones are not escalated (they show as overdue).
	 */
	public static function to_v5(): void {
		global $wpdb;
		$inq = esc_sql( Schema::inquiries() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table, one-time migration.
		$wpdb->query( "UPDATE {$inq} SET delivered_at = alerted_at WHERE delivered_at IS NULL AND alerted_at IS NOT NULL" );
		$wpdb->query( "UPDATE {$inq} SET done_at = updated_at WHERE done_at IS NULL AND status IN ('won','lost','spam')" );
		foreach ( \InquiryInbox\Segmentation\Presets::get() as $seg ) {
			$p = max( 1, min( 3, (int) ( $seg['priority'] ?? 1 ) ) );
			if ( $p > 1 ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$inq} SET priority = %d WHERE segment = %s AND priority = 1", $p, (string) $seg['slug'] ) );
			}
		}
		// phpcs:enable
		add_option( 'inquiry_inbox_response_since', gmdate( 'Y-m-d H:i:s' ), '', false );
	}

	/**
	 * Compares versions and upgrades if needed. Cheap: one autoloaded option read.
	 */
	public static function maybe_upgrade(): void {
		PrefixMigration::maybe_run();
		if ( (int) get_option( self::DATA_OPTION, 0 ) < self::DATA_VERSION && (int) get_option( Schema::VERSION_OPTION, 0 ) > 0 ) {
			self::data_upgrades();
		}
		$installed = (int) get_option( Schema::VERSION_OPTION, 0 );
		if ( $installed >= Schema::VERSION ) {
			return;
		}

		Schema::install();
		if ( $installed > 0 && $installed < 3 ) {
			self::to_v3();
		}
		if ( $installed > 0 && $installed < 5 ) {
			self::to_v5();
		}

		/**
		 * Fires after the schema was upgraded. Use for data migrations.
		 *
		 * @param int $from Previous schema version.
		 * @param int $to   New schema version.
		 */
		do_action( 'inquiry_inbox_schema_upgraded', $installed, Schema::VERSION );
	}
}
