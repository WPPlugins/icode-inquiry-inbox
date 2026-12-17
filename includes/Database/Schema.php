<?php
/**
 * Database schema.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Table names and dbDelta definitions.
 */
final class Schema {

	/**
	 * Bump when the schema changes; Migrator runs dbDelta again.
	 */
	public const VERSION = 5;

	public const VERSION_OPTION = 'inquiry_inbox_db_version';

	/**
	 * Inquiries table name.
	 */
	public static function inquiries(): string {
		global $wpdb;
		return $wpdb->prefix . 'inquiry_inbox_inquiries';
	}

	/**
	 * Events table name.
	 */
	public static function events(): string {
		global $wpdb;
		return $wpdb->prefix . 'inquiry_inbox_events';
	}

	/**
	 * Capture log for deduplication across capture methods and rate limits (schema v4).
	 */
	public static function capture_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'inquiry_inbox_capture_log';
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$inq     = esc_sql( self::inquiries() );
		$events  = esc_sql( self::events() );
		$log     = esc_sql( self::capture_log() );

		// dbDelta is picky: two spaces after PRIMARY KEY, one field per line, no IF NOT EXISTS.
		$sql = "CREATE TABLE {$inq} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  form_plugin varchar(32) NOT NULL DEFAULT '',
  form_id varchar(64) NOT NULL DEFAULT '',
  form_name varchar(191) NOT NULL DEFAULT '',
  name varchar(191) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  phone varchar(64) NOT NULL DEFAULT '',
  message longtext NULL,
  arrival_date date NULL,
  departure_date date NULL,
  guests smallint(5) unsigned NULL,
  fields_json longtext NULL,
  segment varchar(64) NOT NULL DEFAULT 'other',
  status varchar(20) NOT NULL DEFAULT 'new',
  assignee_id bigint(20) unsigned NOT NULL DEFAULT 0,
  value decimal(12,2) NULL,
  currency char(3) NOT NULL DEFAULT 'EUR',
  first_touch_json text NULL,
  last_touch_json text NULL,
  channel varchar(32) NOT NULL DEFAULT 'direct',
  first_channel varchar(32) NOT NULL DEFAULT 'direct',
  campaign varchar(191) NOT NULL DEFAULT '',
  landing_page varchar(255) NOT NULL DEFAULT '',
  gclid varchar(255) NOT NULL DEFAULT '',
  ip_address varchar(45) NOT NULL DEFAULT '',
  first_reply_at datetime NULL,
  reminded_at datetime NULL,
  is_read tinyint(1) NOT NULL DEFAULT 0,
  alert_state tinyint(1) NOT NULL DEFAULT 0,
  alerted_at datetime NULL,
  language varchar(10) NOT NULL DEFAULT '',
  offer_sent_at datetime NULL,
  anonymised_at datetime NULL,
  is_demo tinyint(1) NOT NULL DEFAULT 0,
  priority tinyint(1) NOT NULL DEFAULT 1,
  delivered_at datetime NULL,
  seen_at datetime NULL,
  seen_by bigint(20) unsigned NOT NULL DEFAULT 0,
  claimed_at datetime NULL,
  claimed_by bigint(20) unsigned NOT NULL DEFAULT 0,
  done_at datetime NULL,
  esc_policy varchar(64) NOT NULL DEFAULT '',
  esc_step tinyint(3) unsigned NOT NULL DEFAULT 0,
  esc_next_at datetime NULL,
  PRIMARY KEY  (id),
  KEY needs_reply (status,first_reply_at,created_at),
  KEY created_at (created_at),
  KEY segment_created (segment,created_at),
  KEY channel_created (channel,created_at),
  KEY first_channel_created (first_channel,created_at),
  KEY assignee_status (assignee_id,status),
  KEY unread (is_read,status),
  KEY email (email),
  KEY alert_state (alert_state,alerted_at),
  KEY arrival_date (arrival_date),
  KEY form (form_plugin,form_id),
  KEY followup (status,offer_sent_at),
  KEY is_demo (is_demo),
  KEY esc_next (esc_next_at),
  KEY claimed (claimed_by,claimed_at)
) {$charset};

CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  inquiry_id bigint(20) unsigned NOT NULL,
  type varchar(32) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  data_json longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY inquiry_created (inquiry_id,created_at),
  KEY type_created (type,created_at)
) {$charset};

CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  method varchar(20) NOT NULL,
  fingerprint char(64) NOT NULL,
  inquiry_id bigint(20) unsigned NOT NULL DEFAULT 0,
  client varchar(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY fingerprint_created (fingerprint,created_at),
  KEY method_client_created (method,client,created_at),
  KEY created_at (created_at)
) {$charset};";

		dbDelta( $sql );
		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Drops both tables (uninstall only).
	 */
	public static function drop(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i, %i, %i', self::capture_log(), self::events(), self::inquiries() ) );
		delete_option( self::VERSION_OPTION );
	}
}
