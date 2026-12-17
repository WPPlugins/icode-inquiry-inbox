<?php
/**
 * Report queries.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Reports;

use InquiryInbox\Database\Schema;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only the internal table name and a whitelisted column are interpolated.

/**
 * KPIs and breakdowns. Ranges are site-local dates; inquiries are counted by creation date
 * (a booking value belongs to the inquiry's creation date, i.e. cohort view). Spam is excluded.
 */
class ReportService {

	/**
	 * Today / this week / unanswered (now) and median response for the last 30 days.
	 *
	 * @return array<string,int|null>
	 */
	public function kpis(): array {
		$today_start = get_gmt_from_date( wp_date( 'Y-m-d' ) . ' 00:00:00' );
		$week_start  = get_gmt_from_date( $this->week_start() . ' 00:00:00' );
		$now         = gmdate( 'Y-m-d H:i:s', time() + 60 );

		// Comparisons use the same elapsed time: yesterday until this time of day, last week
		// until this weekday and time. DST shifts are handled by converting local dates.
		$elapsed_day  = time() - strtotime( $today_start . ' UTC' );
		$yday_start   = get_gmt_from_date( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) . ' 00:00:00' );
		$yday_until   = gmdate( 'Y-m-d H:i:s', strtotime( $yday_start . ' UTC' ) + $elapsed_day );
		$elapsed_week = time() - strtotime( $week_start . ' UTC' );
		$lweek_start  = get_gmt_from_date( wp_date( 'Y-m-d', strtotime( $this->week_start() . ' 12:00:00' ) - WEEK_IN_SECONDS ) . ' 00:00:00' );
		$lweek_until  = gmdate( 'Y-m-d H:i:s', strtotime( $lweek_start . ' UTC' ) + $elapsed_week );

		return array(
			'today'          => $this->count_between( $today_start, $now ),
			'yesterday_same' => $this->count_between( $yday_start, $yday_until ),
			'this_week'      => $this->count_between( $week_start, $now ),
			'last_week_same' => $this->count_between( $lweek_start, $lweek_until ),
			'unanswered'     => $this->unanswered(),
			'overdue'        => $this->overdue(),
			'threshold'      => (int) \InquiryInbox\Settings::get( 'threshold_minutes' ),
			'median_30d'     => $this->median_response_minutes( gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), $now ),
		);
	}

	/**
	 * Non-spam inquiries created in a UTC range.
	 *
	 * @param string $from UTC start.
	 * @param string $to   UTC end (exclusive).
	 */
	public function count_between( string $from, string $to ): int {
		global $wpdb;
		$t = esc_sql( Schema::inquiries() );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE created_at >= %s AND created_at < %s AND status <> %s", $from, $to, Status::SPAM ) );
	}

	/**
	 * Current "Needs reply" count.
	 */
	public function unanswered(): int {
		global $wpdb;
		$t = esc_sql( Schema::inquiries() );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status IN (%s, %s) AND first_reply_at IS NULL", Status::NEW, Status::IN_PROGRESS ) );
	}

	/**
	 * Unanswered inquiries waiting longer than the reply target.
	 */
	public function overdue(): int {
		global $wpdb;
		$t                     = esc_sql( Schema::inquiries() );
		list( $cond, $params ) = \InquiryInbox\Support\ReplyTargets::overdue_sql();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $cond holds placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status IN (%s, %s) AND first_reply_at IS NULL AND {$cond}", array_merge( array( Status::NEW, Status::IN_PROGRESS ), $params ) ) );
	}

	/**
	 * Median minutes from creation to first reply (null if no replies). Uses OFFSET instead of
	 * loading all rows, so it stays fast on large tables.
	 *
	 * @param string $from UTC start.
	 * @param string $to   UTC end.
	 */
	public function median_response_minutes( string $from, string $to ): ?int {
		global $wpdb;
		$t     = esc_sql( Schema::inquiries() );
		$where = $wpdb->prepare( 'created_at >= %s AND created_at < %s AND status <> %s AND first_reply_at IS NOT NULL', $from, $to, Status::SPAM );
		$n     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE {$where}" );
		if ( ! $n ) {
			return null;
		}
		$offset = (int) floor( ( $n - 1 ) / 2 );
		$limit  = 0 === $n % 2 ? 2 : 1;
		$vals   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT TIMESTAMPDIFF(MINUTE, created_at, first_reply_at) AS d FROM {$t} WHERE {$where} ORDER BY d ASC LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);
		if ( ! $vals ) {
			return null;
		}
		return (int) round( array_sum( array_map( 'intval', $vals ) ) / count( $vals ) );
	}

	/**
	 * Local start date of the current week (respects the "Week starts on" setting).
	 */
	private function week_start(): string {
		$start = (int) get_option( 'start_of_week', 1 );
		$today = (int) wp_date( 'w' );
		$diff  = ( $today - $start + 7 ) % 7;
		return wp_date( 'Y-m-d', time() - $diff * DAY_IN_SECONDS );
	}
}
