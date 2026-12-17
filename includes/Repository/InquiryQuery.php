<?php
/**
 * Inbox query arguments: views, combined multi-value filters, date presets, sorting and
 * facet counts. Shared by the REST list, CSV export and dashboard widget.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Repository;

use InquiryInbox\Database\Schema;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;
use InquiryInbox\Status;
use InquiryInbox\Support\ReplyTargets;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, live inbox data.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from whitelisted column names and %s/%d placeholders; values go through $wpdb->prepare().

/**
 * Builds WHERE/ORDER BY clauses and facet counts for the inbox.
 */
class InquiryQuery {

	/**
	 * Request parameters understood by the inbox (REST, CSV export, URL).
	 */
	public const PARAM_KEYS = array( 'view', 'status', 'segment', 'channel', 'channel_field', 'assignee', 'form', 'campaign', 'landing', 'arrival_month', 'date', 'date_from', 'date_to', 'search', 'sort', 'group' );

	/**
	 * Base views. Saved views and the built-in "Mine" or "Booked" views are these plus filters.
	 */
	public const VIEWS = array( 'needs_reply', 'overdue', 'followup', 'all', 'spam' );

	public const SORTS = array( 'waiting', 'received', 'arrival', 'value' );

	public const GROUPS = array( 'date', 'segment', 'status', 'none' );

	public const DATE_PRESETS = array( 'today', 'yesterday', '7d', '30d', 'this_month', 'last_month', 'custom' );

	/**
	 * Facets shown as filter chips.
	 */
	public const FACETS = array( 'segment', 'status', 'channel', 'assignee', 'form' );

	public const PER_PAGE = 50;

	/**
	 * Normalises raw arguments. List filters accept arrays or comma-separated strings.
	 *
	 * @param array<string,mixed> $args Raw args.
	 * @return array<string,mixed>
	 */
	public static function normalize( array $args ): array {
		$defaults = array(
			'view'          => 'all',
			'status'        => array(),
			'segment'       => array(),
			'channel'       => array(),
			'channel_field' => 'channel',
			'assignee'      => array(),
			'form'          => array(),
			'campaign'      => array(),
			'landing'       => array(),
			'arrival_month' => array(),
			'date'          => '',
			'date_from'     => '',
			'date_to'       => '',
			'search'        => '',
			'sort'          => '',
			'group'         => '',
			'page'          => 1,
			'per_page'      => self::PER_PAGE,
			'ids'           => array(),
		);
		$raw_args = $args;
		$args     = array_merge( $defaults, array_intersect_key( $args, $defaults ) );

		$out = array();
		/**
		 * Filters the normalised filters on extension values (e.g. custom inquiry fields of
		 * Inquiry Inbox Pro: "cf_<key>" request args). Applied in inquiry_inbox_query_where.
		 *
		 * @param array $cf       Filters by key.
		 * @param array $raw_args Raw args.
		 */
		$out['cf']   = (array) apply_filters( 'inquiry_inbox_query_extension_filters', array(), $raw_args );
		$out['view'] = in_array( $args['view'], self::VIEWS, true ) ? $args['view'] : 'all';

		$out['status']        = array_values( array_filter( self::to_list( $args['status'] ), array( Status::class, 'is_valid' ) ) );
		$out['segment']       = array_map( 'sanitize_key', self::to_list( $args['segment'] ) );
		$out['channel']       = array_map( 'sanitize_key', self::to_list( $args['channel'] ) );
		$out['channel_field'] = 'first_channel' === $args['channel_field'] ? 'first_channel' : 'channel';

		$assignees = array();
		foreach ( self::to_list( $args['assignee'] ) as $a ) {
			if ( 'me' === $a ) {
				$assignees[] = get_current_user_id();
			} elseif ( 'none' === $a || '0' === (string) $a ) {
				$assignees[] = 0;
			} elseif ( ctype_digit( (string) $a ) ) {
				$assignees[] = (int) $a;
			}
		}
		$out['assignee'] = array_values( array_unique( $assignees ) );

		$forms = array();
		foreach ( self::to_list( $args['form'] ) as $f ) {
			if ( preg_match( '/^([a-z0-9_-]{1,20}):([A-Za-z0-9_-]{1,40})$/', (string) $f, $m ) ) {
				$forms[] = $m[1] . ':' . $m[2];
			}
		}
		$out['form'] = array_values( array_unique( $forms ) );

		// Drill-down filters from the reports (shown as chips, not as facets).
		$out['campaign']      = array_map( static fn( $v ) => mb_substr( sanitize_text_field( $v ), 0, 100 ), self::to_list( $args['campaign'] ) );
		$out['landing']       = array_values( array_filter( array_map( 'esc_url_raw', self::to_list( $args['landing'] ) ), 'strlen' ) );
		$out['arrival_month'] = array_values( array_filter( self::to_list( $args['arrival_month'] ), static fn( $m ) => 'none' === $m || (bool) preg_match( '/^\d{4}-\d{2}$/', $m ) ) );

		$out['date_from'] = self::valid_date( (string) $args['date_from'] );
		$out['date_to']   = self::valid_date( (string) $args['date_to'] );
		$out['date']      = in_array( $args['date'], self::DATE_PRESETS, true ) ? $args['date'] : '';
		if ( '' === $out['date'] && ( '' !== $out['date_from'] || '' !== $out['date_to'] ) ) {
			$out['date'] = 'custom';
		}
		if ( 'custom' === $out['date'] && '' === $out['date_from'] && '' === $out['date_to'] ) {
			$out['date'] = '';
		}

		$out['search'] = mb_substr( trim( sanitize_text_field( (string) $args['search'] ) ), 0, 100 );
		$default_sort  = in_array( $out['view'], array( 'needs_reply', 'overdue' ), true ) ? 'waiting' : 'received';
		$out['sort']   = in_array( $args['sort'], self::SORTS, true ) ? $args['sort'] : $default_sort;
		$out['group']  = in_array( $args['group'], self::GROUPS, true ) ? $args['group'] : 'date';

		$out['page']     = max( 1, absint( $args['page'] ) );
		$out['per_page'] = max( 1, min( 100, absint( $args['per_page'] ) ) );
		$out['ids']      = array_slice( array_values( array_filter( array_map( 'absint', self::to_list( $args['ids'] ) ) ) ), 0, 5000 );
		return $out;
	}

	/**
	 * WHERE for the base scope only (view + search): the part facet counts share.
	 *
	 * @param array<string,mixed> $args Normalised args.
	 * @return array{0:string[],1:array<int,mixed>}
	 */
	public static function base_where( array $args ): array {
		global $wpdb;
		$where  = array();
		$params = array();

		if ( $args['ids'] ) {
			$where[] = 'id IN (' . implode( ',', array_fill( 0, count( $args['ids'] ), '%d' ) ) . ')';
			return array( $where, $args['ids'] );
		}

		switch ( $args['view'] ) {
			case 'needs_reply':
			case 'overdue':
				$open    = Status::open();
				$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $open ), '%s' ) ) . ')';
				$params  = array_merge( $params, $open );
				$where[] = 'first_reply_at IS NULL';
				if ( 'overdue' === $args['view'] ) {
					list( $cond, $cond_params ) = ReplyTargets::overdue_sql();
					$where[]                    = $cond;
					$params                     = array_merge( $params, $cond_params );
				}
				break;
			case 'followup':
				$where[]  = 'status = %s';
				$params[] = Status::OFFER_SENT;
				$where[]  = 'offer_sent_at <= %s';
				$params[] = self::followup_cutoff();
				break;
			case 'spam':
				$where[]  = 'status = %s';
				$params[] = Status::SPAM;
				break;
			default:
				// "All" hides spam unless the status filter asks for it.
				if ( ! in_array( Status::SPAM, $args['status'], true ) ) {
					$where[]  = 'status <> %s';
					$params[] = Status::SPAM;
				}
		}

		if ( $args['campaign'] ) {
			$where[] = 'campaign IN (' . implode( ',', array_fill( 0, count( $args['campaign'] ), '%s' ) ) . ')';
			$params  = array_merge( $params, array_map( static fn( $c ) => 'none' === $c ? '' : $c, $args['campaign'] ) );
		}
		if ( $args['landing'] ) {
			$or = array();
			foreach ( $args['landing'] as $url ) {
				$or[]     = '(landing_page = %s OR landing_page LIKE %s OR landing_page LIKE %s)';
				$params[] = $url;
				$params[] = $wpdb->esc_like( $url ) . '?%';
				$params[] = $wpdb->esc_like( $url ) . '#%';
			}
			$where[] = '(' . implode( ' OR ', $or ) . ')';
		}
		if ( $args['arrival_month'] ) {
			$or = array();
			foreach ( $args['arrival_month'] as $month ) {
				if ( 'none' === $month ) {
					$or[] = 'arrival_date IS NULL';
					continue;
				}
				$or[]     = '(arrival_date >= %s AND arrival_date < %s)';
				$params[] = $month . '-01';
				$params[] = gmdate( 'Y-m-01', (int) strtotime( $month . '-01 +1 month' ) );
			}
			$where[] = '(' . implode( ' OR ', $or ) . ')';
		}

		if ( '' !== $args['search'] ) {
			$term = ltrim( $args['search'], '#' );
			$like = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			if ( '' !== $term && ctype_digit( $term ) ) {
				$where[]  = '(id = %d OR phone LIKE %s OR REPLACE(REPLACE(phone, " ", ""), "-", "") LIKE %s)';
				$params[] = (int) $term;
				$params[] = $like;
				$params[] = '%' . $wpdb->esc_like( $term ) . '%';
			} else {
				$where[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR message LIKE %s OR form_name LIKE %s OR campaign LIKE %s)';
				array_push( $params, $like, $like, $like, $like, $like, $like );
			}
		}
		/**
		 * Filters the base WHERE conditions (like search, part of the scope the facet counts
		 * share), e.g. for filters on extension values.
		 *
		 * @param array $pair array( conditions[], params[] ) for $wpdb->prepare().
		 * @param array $args Normalised args (extension filters in "cf").
		 */
		$pair = (array) apply_filters( 'inquiry_inbox_query_where', array( $where, $params ), $args );
		return array( (array) ( $pair[0] ?? $where ), (array) ( $pair[1] ?? $params ) );
	}

	/**
	 * Full WHERE (base + facets + date).
	 *
	 * @param array<string,mixed> $args Normalised args.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public static function where( array $args ): array {
		list( $where, $params ) = self::base_where( $args );
		if ( $args['ids'] ) {
			return array( implode( ' AND ', $where ), $params );
		}
		foreach ( array( 'status', 'segment' ) as $col ) {
			if ( $args[ $col ] ) {
				$where[] = $col . ' IN (' . implode( ',', array_fill( 0, count( $args[ $col ] ), '%s' ) ) . ')';
				$params  = array_merge( $params, $args[ $col ] );
			}
		}
		if ( $args['channel'] ) {
			$where[] = $args['channel_field'] . ' IN (' . implode( ',', array_fill( 0, count( $args['channel'] ), '%s' ) ) . ')';
			$params  = array_merge( $params, $args['channel'] );
		}
		if ( $args['assignee'] ) {
			$where[] = 'assignee_id IN (' . implode( ',', array_fill( 0, count( $args['assignee'] ), '%d' ) ) . ')';
			$params  = array_merge( $params, $args['assignee'] );
		}
		if ( $args['form'] ) {
			$or = array();
			foreach ( $args['form'] as $form ) {
				list( $plugin, $id ) = explode( ':', $form, 2 );
				$or[]                = '(form_plugin = %s AND form_id = %s)';
				$params[]            = $plugin;
				$params[]            = $id;
			}
			$where[] = '(' . implode( ' OR ', $or ) . ')';
		}
		$range = self::date_range( $args );
		if ( $range ) {
			$where[]  = 'created_at >= %s AND created_at < %s';
			$params[] = $range[0];
			$params[] = $range[1];
		}
		return array( $where ? implode( ' AND ', $where ) : '1=1', $params );
	}

	/**
	 * ORDER BY clause.
	 *
	 * @param array<string,mixed> $args Normalised args.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public static function order( array $args ): array {
		$parts  = array();
		$params = array();

		if ( 'segment' === $args['group'] ) {
			$slugs = array_column( Presets::get(), 'slug' );
			if ( $slugs ) {
				$parts[] = 'FIELD(segment, ' . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . ') = 0, FIELD(segment, ' . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . ')';
				$params  = array_merge( $params, $slugs, $slugs );
			}
		} elseif ( 'status' === $args['group'] ) {
			$statuses = array_keys( Status::labels() );
			$parts[]  = 'FIELD(status, ' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$params   = array_merge( $params, $statuses );
		}

		// Needs reply: overdue inquiries always first.
		if ( 'needs_reply' === $args['view'] && 'waiting' !== $args['sort'] ) {
			list( $cond, $cond_params ) = ReplyTargets::overdue_sql();
			$parts[]                    = "({$cond}) DESC";
			$params                     = array_merge( $params, $cond_params );
		}

		switch ( $args['sort'] ) {
			case 'waiting':
				$parts[] = 'created_at ASC, id ASC';
				break;
			case 'arrival':
				$parts[] = 'arrival_date IS NULL, arrival_date ASC, created_at DESC, id DESC';
				break;
			case 'value':
				$parts[] = 'value IS NULL, value DESC, created_at DESC, id DESC';
				break;
			default:
				$parts[] = 'created_at DESC, id DESC';
		}
		return array( implode( ', ', $parts ), $params );
	}

	/**
	 * Facet counts and the total for the current filters in ONE query.
	 *
	 * The query groups the base scope (view + search) by every facet column and by date bucket;
	 * PHP then counts each facet with all *other* active filters applied, so a chip shows how
	 * many results you get when you add it.
	 *
	 * @param array<string,mixed> $args Normalised args.
	 * @return array{total:int,facets:array<string,array<string,int>>,dates:array<string,int>}
	 */
	public static function facets( array $args ): array {
		global $wpdb;
		$table                  = esc_sql( Schema::inquiries() );
		list( $where, $params ) = self::base_where( array_merge( $args, array( 'ids' => array() ) ) );
		$where                  = $where ? implode( ' AND ', $where ) : '1=1';
		$col                    = $args['channel_field'];

		$selects     = array();
		$date_params = array();
		foreach ( self::DATE_PRESETS as $preset ) {
			$range = self::date_range( array_merge( $args, array( 'date' => $preset ) ) );
			if ( ! $range ) {
				continue;
			}
			$selects[]     = "SUM(created_at >= %s AND created_at < %s) AS d_{$preset}";
			$date_params[] = $range[0];
			$date_params[] = $range[1];
		}

		$sql  = "SELECT segment, status, {$col} AS channel, assignee_id, form_plugin, form_id, COUNT(*) AS c"
			. ( $selects ? ', ' . implode( ', ', $selects ) : '' )
			. " FROM {$table} WHERE {$where} GROUP BY segment, status, {$col}, assignee_id, form_plugin, form_id";
		$all  = array_merge( $date_params, $params );
		$rows = $all ? $wpdb->get_results( $wpdb->prepare( $sql, $all ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );

		$facets = array_fill_keys( self::FACETS, array() );
		$dates  = array_fill_keys( array_diff( self::DATE_PRESETS, array( 'custom' ) ), 0 );
		$total  = 0;
		$date   = $args['date'];
		foreach ( (array) $rows as $row ) {
			$values  = array(
				'segment'  => (string) $row['segment'],
				'status'   => (string) $row['status'],
				'channel'  => (string) $row['channel'],
				'assignee' => (string) (int) $row['assignee_id'],
				'form'     => $row['form_plugin'] . ':' . $row['form_id'],
			);
			$in_date = '' === $date ? (int) $row['c'] : (int) ( $row[ 'd_' . $date ] ?? 0 );
			$misses  = array();
			foreach ( self::FACETS as $facet ) {
				if ( ! self::matches( $facet, $values[ $facet ], $args ) ) {
					$misses[] = $facet;
				}
			}
			if ( ! $misses ) {
				$total += $in_date;
				foreach ( array_keys( $dates ) as $preset ) {
					$dates[ $preset ] += (int) ( $row[ 'd_' . $preset ] ?? 0 );
				}
			}
			// A facet's own selection does not limit its counts.
			foreach ( self::FACETS as $facet ) {
				if ( ! $misses || array( $facet ) === $misses ) {
					$key                      = $values[ $facet ];
					$facets[ $facet ][ $key ] = ( $facets[ $facet ][ $key ] ?? 0 ) + $in_date;
				}
			}
		}
		foreach ( $facets as &$counts ) {
			$counts = array_filter( $counts );
			arsort( $counts );
		}
		unset( $counts );

		return array(
			'total'  => $total,
			'facets' => $facets,
			'dates'  => $dates,
		);
	}

	/**
	 * Whether a facet value passes the active filter.
	 *
	 * @param string              $facet Facet.
	 * @param string              $value Value.
	 * @param array<string,mixed> $args  Normalised args.
	 */
	private static function matches( string $facet, string $value, array $args ): bool {
		$selected = $args[ $facet ];
		if ( ! $selected ) {
			return true;
		}
		if ( 'assignee' === $facet ) {
			return in_array( (int) $value, $selected, true );
		}
		return in_array( $value, $selected, true );
	}

	/**
	 * UTC range [from, to) for the date filter in the site timezone, or null for "any time".
	 *
	 * @param array<string,mixed> $args Normalised args.
	 * @return array{0:string,1:string}|null
	 */
	public static function date_range( array $args ): ?array {
		$tz    = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $tz );
		switch ( $args['date'] ) {
			case 'today':
				$from = $today;
				$to   = $today->modify( '+1 day' );
				break;
			case 'yesterday':
				$from = $today->modify( '-1 day' );
				$to   = $today;
				break;
			case '7d':
				$from = $today->modify( '-6 days' );
				$to   = $today->modify( '+1 day' );
				break;
			case '30d':
				$from = $today->modify( '-29 days' );
				$to   = $today->modify( '+1 day' );
				break;
			case 'this_month':
				$from = $today->modify( 'first day of this month' );
				$to   = $from->modify( '+1 month' );
				break;
			case 'last_month':
				$to   = $today->modify( 'first day of this month' );
				$from = $to->modify( '-1 month' );
				break;
			case 'custom':
				if ( '' === $args['date_from'] && '' === $args['date_to'] ) {
					return null;
				}
				$from = '' !== $args['date_from'] ? new \DateTimeImmutable( $args['date_from'], $tz ) : new \DateTimeImmutable( '2000-01-01', $tz );
				$to   = '' !== $args['date_to'] ? ( new \DateTimeImmutable( $args['date_to'], $tz ) )->modify( '+1 day' ) : $today->modify( '+1 day' );
				break;
			default:
				return null;
		}
		$utc = new \DateTimeZone( 'UTC' );
		return array( $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Inquiries created before this UTC time are overdue if still unanswered.
	 */
	public static function overdue_cutoff(): string {
		return gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) Settings::get( 'threshold_minutes' ) ) * MINUTE_IN_SECONDS );
	}

	/**
	 * Offers sent before this UTC time need a follow-up.
	 */
	public static function followup_cutoff(): string {
		return gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) Settings::get( 'followup_days' ) ) * DAY_IN_SECONDS );
	}

	/**
	 * Array or comma-separated string → list of non-empty strings.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function to_list( $value ): array {
		if ( is_string( $value ) || is_int( $value ) ) {
			$value = explode( ',', (string) $value );
		}
		$out = array();
		foreach ( (array) $value as $v ) {
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				$out[] = trim( (string) $v );
			}
		}
		return array_slice( $out, 0, 50 );
	}

	/**
	 * Returns Y-m-d if valid, else ''.
	 *
	 * @param string $date Date string.
	 */
	public static function valid_date( string $date ): string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && false !== strtotime( $date ) ? $date : '';
	}
}
