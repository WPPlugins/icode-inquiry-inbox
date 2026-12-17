<?php
/**
 * Capture log: deduplication across capture methods, rate limits, idempotency.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Capture;

use InquiryInbox\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names are internal constants; placeholders are built from the values present; custom table, internal name.

/**
 * One row per capture attempt that created (or would have created) an inquiry. Rows older than
 * seven days are removed by the daily cron.
 */
final class CaptureLog {

	/** Seconds in which the same email + message from another method counts as a duplicate. */
	public const DEDUPE_SECONDS = 120;

	/**
	 * Fingerprint of a guest + message (empty without email and phone).
	 *
	 * @param string $email   Email.
	 * @param string $phone   Phone.
	 * @param string $message Message.
	 */
	public static function fingerprint( string $email, string $phone, string $message ): string {
		$who = '' !== $email ? strtolower( trim( $email ) ) : preg_replace( '/\D/', '', $phone );
		if ( '' === $who ) {
			return '';
		}
		return hash( 'sha256', $who . '|' . FieldMapper::normalize( mb_substr( $message, 0, 2000 ) ) );
	}

	/**
	 * A recent capture with the same fingerprint: [inquiry_id, method] or null.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @param int    $seconds     Window.
	 * @return array{0:int,1:string}|null
	 */
	public static function recent( string $fingerprint, int $seconds = self::DEDUPE_SECONDS ): ?array {
		global $wpdb;
		if ( '' === $fingerprint ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT inquiry_id, method FROM %i WHERE fingerprint = %s AND created_at >= %s ORDER BY id DESC LIMIT 1', Schema::capture_log(), $fingerprint, gmdate( 'Y-m-d H:i:s', time() - $seconds ) ), ARRAY_A );
		return $row ? array( (int) $row['inquiry_id'], (string) $row['method'] ) : null;
	}

	/**
	 * Logs a capture.
	 *
	 * @param string $method      form|email|universal|webhook|api|manual.
	 * @param string $fingerprint Fingerprint ('' allowed).
	 * @param int    $inquiry_id  Inquiry ID (0 = rejected attempt, e.g. for rate limits).
	 * @param string $client      Client key (hashed IP, token, external ID …).
	 */
	public static function add( string $method, string $fingerprint, int $inquiry_id, string $client = '' ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::capture_log(),
			array(
				'method'      => substr( $method, 0, 20 ),
				'fingerprint' => '' !== $fingerprint ? $fingerprint : str_repeat( '0', 64 ),
				'inquiry_id'  => $inquiry_id,
				'client'      => substr( $client, 0, 64 ),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Number of log rows of a method + client within a window (rate limits).
	 *
	 * @param string $method  Method.
	 * @param string $client  Client key ('' = all clients of the method).
	 * @param int    $seconds Window.
	 */
	public static function count( string $method, string $client, int $seconds ): int {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		if ( '' === $client ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE method = %s AND created_at >= %s', Schema::capture_log(), $method, $since ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE method = %s AND client = %s AND created_at >= %s', Schema::capture_log(), $method, $client, $since ) );
	}

	/**
	 * Inquiry created for a client key (idempotency: universal form token, webhook external ID).
	 *
	 * @param string $method  Method.
	 * @param string $client  Client key.
	 * @param int    $seconds Window.
	 */
	public static function inquiry_for_client( string $method, string $client, int $seconds ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT inquiry_id FROM %i WHERE method = %s AND client = %s AND inquiry_id > 0 AND created_at >= %s ORDER BY id DESC LIMIT 1', Schema::capture_log(), $method, $client, gmdate( 'Y-m-d H:i:s', time() - $seconds ) ) );
	}

	/**
	 * Removes rows older than seven days.
	 */
	public static function cleanup(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Hashed client IP (never stored in clear).
	 */
	public static function ip_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 40 );
	}
}
