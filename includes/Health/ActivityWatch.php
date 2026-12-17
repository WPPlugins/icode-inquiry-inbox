<?php
/**
 * Form activity watch.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

use InquiryInbox\Database\Schema;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Warns when a form that normally receives inquiries has captured nothing for N days
 * (Settings: health_quiet_days, default 3). "Normally" is the form's own average in the 30 days
 * before those N days: a warning needs at least MIN_EXPECTED inquiries expected in N days, so quiet
 * forms (one inquiry a week) never trigger false warnings. Spam is not counted.
 */
final class ActivityWatch {

	/**
	 * Inquiries a form must normally get within the quiet period before silence is a warning.
	 */
	public const MIN_EXPECTED = 2.0;

	/**
	 * Days of history used for the average.
	 */
	public const HISTORY_DAYS = 30;

	/**
	 * Per form: last capture, recent count, expected count and whether it is unusually quiet.
	 *
	 * @param int|null $now Timestamp (tests).
	 * @return array<string,array<string,array{last:string,recent:int,history:int,expected:float,quiet:bool}>>
	 */
	public static function stats( ?int $now = null ): array {
		global $wpdb;
		$now  = $now ?? time();
		$days = max( 1, (int) Settings::get( 'health_quiet_days' ) );
		$hist = self::HISTORY_DAYS;
		$cut  = gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
		$from = gmdate( 'Y-m-d H:i:s', $now - ( $hist + $days ) * DAY_IN_SECONDS );
		$t    = esc_sql( Schema::inquiries() );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT form_plugin, form_id, MAX(created_at) AS last_at, SUM(created_at >= %s) AS recent, SUM(created_at < %s) AS history FROM {$t} WHERE created_at >= %s AND status <> 'spam' AND form_plugin NOT IN ('manual') GROUP BY form_plugin, form_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cut,
				$cut,
				$from
			),
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$expected = (int) $r['history'] / $hist * $days;
			$out[ (string) $r['form_plugin'] ][ (string) $r['form_id'] ] = array(
				'last'     => (string) $r['last_at'],
				'recent'   => (int) $r['recent'],
				'history'  => (int) $r['history'],
				'expected' => round( $expected, 1 ),
				'quiet'    => 0 === (int) $r['recent'] && $expected >= self::MIN_EXPECTED,
			);
		}
		return $out;
	}
}
