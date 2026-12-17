<?php
/**
 * Inquiry persistence.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Repository;

use InquiryInbox\Database\Schema;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables; caching handled where it matters (unread badge).
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from the internal table name and %s/%d placeholders; every value goes through $wpdb->prepare().

/**
 * All SQL for the inquiry_inbox_inquiries table.
 */
class InquiryRepository {

	public const UNREAD_CACHE_KEY = 'inquiry_inbox_unread_count';

	/**
	 * Columns that may be written.
	 */
	private const WRITABLE = array(
		'created_at',
		'updated_at',
		'form_plugin',
		'form_id',
		'form_name',
		'name',
		'email',
		'phone',
		'message',
		'arrival_date',
		'departure_date',
		'guests',
		'fields_json',
		'segment',
		'status',
		'assignee_id',
		'value',
		'currency',
		'first_touch_json',
		'last_touch_json',
		'channel',
		'first_channel',
		'campaign',
		'landing_page',
		'gclid',
		'ip_address',
		'first_reply_at',
		'reminded_at',
		'is_read',
		'alert_state',
		'alerted_at',
		'language',
		'offer_sent_at',
		'anonymised_at',
		'is_demo',
		'priority',
		'delivered_at',
		'seen_at',
		'seen_by',
		'claimed_at',
		'claimed_by',
		'done_at',
		'esc_policy',
		'esc_step',
		'esc_next_at',
	);

	/**
	 * Columns returned by list queries (no large JSON blobs).
	 */
	private const LIST_COLUMNS = 'id, created_at, updated_at, form_plugin, form_id, form_name, name, email, phone, LEFT(message, 200) AS excerpt, arrival_date, departure_date, guests, segment, status, assignee_id, value, currency, channel, first_channel, campaign, landing_page, gclid, first_reply_at, is_read, language, offer_sent_at, anonymised_at, is_demo, priority, delivered_at, seen_at, seen_by, claimed_at, claimed_by, done_at';

	/**
	 * Table name.
	 */
	private function table(): string {
		return Schema::inquiries();
	}

	/**
	 * Current UTC time in MySQL format.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Inserts an inquiry and returns its ID (0 on failure).
	 *
	 * @param array<string,mixed> $data Column values.
	 */
	public function insert( array $data ): int {
		global $wpdb;
		$now                = self::now();
		$data['created_at'] = $data['created_at'] ?? $now;
		$data['updated_at'] = $now;
		$data               = $this->filter_columns( $data );

		$ok = $wpdb->insert( $this->table(), $data );
		$this->flush_unread_cache();
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Updates an inquiry.
	 *
	 * @param int                 $id   Inquiry ID.
	 * @param array<string,mixed> $data Column values.
	 */
	public function update( int $id, array $data ): bool {
		global $wpdb;
		$data['updated_at'] = self::now();
		$data               = $this->filter_columns( $data );

		$ok = false !== $wpdb->update( $this->table(), $data, array( 'id' => $id ) );
		if ( isset( $data['is_read'] ) || isset( $data['status'] ) ) {
			$this->flush_unread_cache();
		}
		return $ok;
	}

	/**
	 * Deletes an inquiry (events are removed by the caller).
	 *
	 * @param int $id Inquiry ID.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		$ok = (bool) $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );

		/**
		 * Fires after an inquiry was deleted (extensions remove their own rows).
		 *
		 * @param int $id Inquiry ID.
		 */
		do_action( 'inquiry_inbox_inquiry_deleted', $id );
		$this->flush_unread_cache();
		return $ok;
	}

	/**
	 * Full row by ID.
	 *
	 * @param int $id Inquiry ID.
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Paginated, filtered, sorted list. The total comes from InquiryQuery::facets() (one query
	 * for total and chip counts); pass $with_total for callers that need it here.
	 *
	 * @param array<string,mixed> $args       See InquiryQuery::normalize().
	 * @param bool                $with_total Also run COUNT(*).
	 * @return array{items: array<int,array<string,mixed>>, total: int}
	 */
	public function query( array $args, bool $with_total = false ): array {
		global $wpdb;
		$args = self::normalize_args( $args );

		list( $where, $params )   = InquiryQuery::where( $args );
		list( $order, $o_params ) = InquiryQuery::order( $args );
		$offset                   = ( $args['page'] - 1 ) * $args['per_page'];

		$total = -1;
		if ( $with_total ) {
			$count_sql = "SELECT COUNT(*) FROM {$this->table()} WHERE {$where}";
			$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		}

		$list_sql = 'SELECT ' . self::LIST_COLUMNS . " FROM {$this->table()} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
		$items    = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, $o_params, array( $args['per_page'], $offset ) ) ), ARRAY_A );

		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Iterates over all rows matching the filters in batches (CSV export).
	 *
	 * @param array<string,mixed> $args  Filters.
	 * @param callable            $callback Receives each full row.
	 * @param int                 $batch Rows per query.
	 */
	public function each( array $args, callable $callback, int $batch = 500 ): void {
		global $wpdb;
		$args                     = self::normalize_args( $args );
		list( $where, $params )   = InquiryQuery::where( $args );
		list( $order, $o_params ) = InquiryQuery::order( $args );
		$offset                   = 0;

		do {
			$sql  = "SELECT * FROM {$this->table()} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, $o_params, array( $batch, $offset ) ) ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$callback( $row );
			}
			$offset += $batch;
			$fetched = is_array( $rows ) ? count( $rows ) : 0;
		} while ( $fetched === $batch );
	}

	/**
	 * Normalises query arguments (see InquiryQuery::normalize()).
	 *
	 * @param array<string,mixed> $args Raw args.
	 * @return array<string,mixed>
	 */
	public static function normalize_args( array $args ): array {
		return InquiryQuery::normalize( $args );
	}

	/**
	 * Builds the WHERE clause (shared with CSV).
	 *
	 * @param array<string,mixed> $args Normalised args.
	 * @return array{0: string, 1: array<int,mixed>}
	 */
	public function build_where( array $args ): array {
		return InquiryQuery::where( $args );
	}

	/**
	 * Count for the menu badge (cached for 5 minutes, flushed on change).
	 */
	public function count_unread(): int {
		$cached = get_transient( self::UNREAD_CACHE_KEY );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE is_read = 0 AND status <> %s", Status::SPAM ) );
		set_transient( self::UNREAD_CACHE_KEY, $count, 5 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Counts for the built-in views, in one query.
	 *
	 * @return array<string,int>
	 */
	public function view_counts(): array {
		global $wpdb;
		$open                   = Status::open();
		$ph                     = implode( ',', array_fill( 0, count( $open ), '%s' ) );
		$nr                     = "(first_reply_at IS NULL AND status IN ({$ph}))";
		list( $od, $od_params ) = \InquiryInbox\Support\ReplyTargets::overdue_sql();
		$sql                    = "SELECT
			SUM({$nr}) AS needs_reply,
			SUM({$nr} AND {$od}) AS overdue,
			SUM({$nr} AND assignee_id = %d) AS mine,
			SUM(status = %s AND offer_sent_at <= %s) AS followup,
			SUM(status = %s) AS offer_sent,
			SUM(status = %s) AS won,
			SUM(status <> %s) AS `all`,
			SUM(status = %s) AS spam,
			SUM(is_read = 0 AND status <> %s) AS unread
			FROM {$this->table()}";
		$params                 = array_merge(
			$open,
			$open,
			$od_params,
			$open,
			array( get_current_user_id(), Status::OFFER_SENT, InquiryQuery::followup_cutoff(), Status::OFFER_SENT, Status::WON, Status::SPAM, Status::SPAM, Status::SPAM )
		);
		$row                    = (array) $wpdb->get_row( $wpdb->prepare( $sql, $params ), ARRAY_A );
		return array_map( 'intval', array_merge( array_fill_keys( array( 'needs_reply', 'overdue', 'mine', 'followup', 'offer_sent', 'won', 'all', 'spam', 'unread' ), 0 ), array_filter( $row, 'is_numeric' ) ) );
	}

	/**
	 * Distinct forms that sent inquiries (latest name per form).
	 *
	 * @return array<int,array{form_plugin:string,form_id:string,form_name:string}>
	 */
	public function distinct_forms(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT form_plugin, form_id, SUBSTRING_INDEX(GROUP_CONCAT(form_name ORDER BY id DESC SEPARATOR '\\n'), '\\n', 1) AS form_name FROM {$this->table()} GROUP BY form_plugin, form_id ORDER BY form_name LIMIT 200", ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Recent submissions from the same email (duplicate detection).
	 *
	 * @param string $email Email.
	 * @param string $since UTC datetime.
	 * @return array<int,array<string,mixed>>
	 */
	public function recent_by_email( string $email, string $since ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, message, form_id FROM {$this->table()} WHERE email = %s AND created_at >= %s ORDER BY id DESC LIMIT 5", $email, $since ),
			ARRAY_A
		);
		return $rows ? $rows : array();
	}

	/**
	 * All inquiry IDs for an email address (privacy tools).
	 *
	 * @param string $email Email.
	 * @param int    $limit Max rows.
	 * @param int    $offset Offset.
	 * @return int[]
	 */
	public function ids_by_email( string $email, int $limit = 100, int $offset = 0 ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d", $email, $limit, $offset ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Open inquiries without reply that waited longer than the threshold and were not reminded yet.
	 *
	 * @param string $older_than UTC datetime.
	 * @param int    $limit      Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function due_for_reminder( string $older_than, int $limit = 50 ): array {
		global $wpdb;
		$open = Status::open();
		$ph   = implode( ',', array_fill( 0, count( $open ), '%s' ) );
		$sql  = "SELECT * FROM {$this->table()} WHERE status IN ({$ph}) AND first_reply_at IS NULL AND reminded_at IS NULL AND created_at <= %s ORDER BY created_at ASC LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $open, array( $older_than, $limit ) ) ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Closed inquiries last updated before the given date (retention).
	 *
	 * @param string $before UTC datetime.
	 * @param int    $limit  Max rows.
	 * @return int[]
	 */
	public function closed_before( string $before, int $limit = 200 ): array {
		global $wpdb;
		$closed = Status::closed();
		$ph     = implode( ',', array_fill( 0, count( $closed ), '%s' ) );
		$sql    = "SELECT id FROM {$this->table()} WHERE status IN ({$ph}) AND updated_at < %s ORDER BY id ASC LIMIT %d";
		$ids    = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $closed, array( $before, $limit ) ) ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Rows in an alert state (oldest first).
	 *
	 * @param int $state Alert state.
	 * @param int $limit Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function by_alert_state( int $state, int $limit = 100 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE alert_state = %d ORDER BY id ASC LIMIT %d", $state, $limit ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Atomically moves a row from one alert state to another; false if someone else did it first.
	 *
	 * @param int $id   Inquiry ID.
	 * @param int $from Expected state.
	 * @param int $to   New state.
	 */
	public function claim_alert( int $id, int $from, int $to ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->table()} SET alert_state = %d WHERE id = %d AND alert_state = %d", $to, $id, $from ) );
	}

	/**
	 * Alerted, still unopened, open inquiries whose alert is older than the cutoff.
	 *
	 * @param int    $state  Alert state for "alerted".
	 * @param string $cutoff UTC datetime.
	 * @param int    $limit  Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function due_for_escalation( int $state, string $cutoff, int $limit = 50 ): array {
		global $wpdb;
		$open = Status::open();
		$sql  = "SELECT * FROM {$this->table()} WHERE alert_state = %d AND alerted_at <= %s AND is_read = 0 AND status IN (%s, %s) ORDER BY alerted_at ASC LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $state, $cutoff, $open[0], $open[1], $limit ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Clears the cached unread count.
	 */
	public function flush_unread_cache(): void {
		delete_transient( self::UNREAD_CACHE_KEY );
	}

	/**
	 * Drops unknown columns.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return array<string,mixed>
	 */
	private function filter_columns( array $data ): array {
		return array_intersect_key( $data, array_flip( self::WRITABLE ) );
	}
}
