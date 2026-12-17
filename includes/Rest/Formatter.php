<?php
/**
 * Converts DB rows to API responses.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Rest;

use InquiryInbox\Adapters\AdapterRegistry;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Formatting helpers shared by REST, CSV and privacy export.
 */
final class Formatter {

	/**
	 * Display-name cache.
	 *
	 * @var array<int,string>
	 */
	private static array $users = array();

	/**
	 * UTC MySQL datetime → ISO 8601 (Z) or null.
	 *
	 * @param string|null $utc Datetime.
	 */
	public static function iso( ?string $utc ): ?string {
		if ( ! $utc || '0000-00-00 00:00:00' === $utc ) {
			return null;
		}
		$ts = strtotime( $utc . ' UTC' );
		return false === $ts ? null : gmdate( 'Y-m-d\TH:i:s\Z', $ts );
	}

	/**
	 * Minutes waited for the first reply (until now if none yet).
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public static function waiting_minutes( array $row ): int {
		$start = strtotime( $row['created_at'] . ' UTC' );
		$end   = ! empty( $row['first_reply_at'] ) ? strtotime( $row['first_reply_at'] . ' UTC' ) : time();
		return max( 0, (int) floor( ( $end - $start ) / 60 ) );
	}

	/**
	 * List item.
	 *
	 * @param array<string,mixed> $row Row (list columns or full).
	 * @return array<string,mixed>
	 */
	public static function item( array $row ): array {
		$threshold = \InquiryInbox\Support\ReplyTargets::for_segment( (string) ( $row['segment'] ?? '' ) );
		$waiting   = self::waiting_minutes( $row );
		$replied   = ! empty( $row['first_reply_at'] );
		$excerpt   = $row['excerpt'] ?? wp_html_excerpt( (string) $row['message'], 200 );

		$item = array(
			'id'                => (int) $row['id'],
			'created_at'        => self::iso( $row['created_at'] ),
			'updated_at'        => self::iso( $row['updated_at'] ),
			'form_plugin'       => (string) $row['form_plugin'],
			'form_plugin_label' => AdapterRegistry::label_for( (string) $row['form_plugin'] ),
			'form_id'           => (string) $row['form_id'],
			'form_name'         => (string) $row['form_name'],
			'name'              => (string) $row['name'],
			'email'             => (string) $row['email'],
			'phone'             => (string) $row['phone'],
			'excerpt'           => (string) $excerpt,
			'arrival_date'      => $row['arrival_date'] ? (string) $row['arrival_date'] : null,
			'departure_date'    => $row['departure_date'] ? (string) $row['departure_date'] : null,
			'guests'            => null !== $row['guests'] ? (int) $row['guests'] : null,
			'segment'           => (string) $row['segment'],
			'status'            => (string) $row['status'],
			'assignee_id'       => (int) $row['assignee_id'],
			'assignee_name'     => self::user_name( (int) $row['assignee_id'] ),
			'assignee_missing'  => (int) $row['assignee_id'] > 0 && ! get_userdata( (int) $row['assignee_id'] ),
			'value'             => null !== $row['value'] ? (float) $row['value'] : null,
			'currency'          => (string) $row['currency'],
			'channel'           => (string) $row['channel'],
			'first_channel'     => (string) $row['first_channel'],
			'campaign'          => (string) $row['campaign'],
			'landing_page'      => (string) $row['landing_page'],
			'gclid'             => (string) $row['gclid'],
			'first_reply_at'    => self::iso( $row['first_reply_at'] ),
			'is_read'           => (bool) (int) $row['is_read'],
			'anonymised'        => ! empty( $row['anonymised_at'] ),
			'language'          => (string) ( $row['language'] ?? '' ),
			'offer_sent_at'     => self::iso( $row['offer_sent_at'] ?? null ),
			'waiting_minutes'   => $waiting,
			'reply_target'      => $threshold,
			'overdue'           => ! $replied && in_array( $row['status'], array( 'new', 'in_progress' ), true ) && $waiting > $threshold,
			'followup'          => 'offer_sent' === $row['status'] && ! empty( $row['offer_sent_at'] ) && (string) $row['offer_sent_at'] <= \InquiryInbox\Repository\InquiryQuery::followup_cutoff(),
		);

		/**
		 * Filters an inquiry as the inbox list and the REST API return it.
		 *
		 * @param array $item Item.
		 * @param array $row  Database row.
		 */
		return (array) apply_filters( 'inquiry_inbox_rest_item', $item, $row );
	}

	/**
	 * Lets extensions add values to a page of list items (one query for the page).
	 *
	 * @param array<int,array<string,mixed>> $items Items.
	 * @return array<int,array<string,mixed>>
	 */
	public static function with_custom( array $items ): array {
		/**
		 * Filters a page of list items, e.g. to add values loaded with one query for the page.
		 *
		 * @param array $items Items.
		 */
		return (array) apply_filters( 'inquiry_inbox_rest_items', $items );
	}

	/**
	 * Detail with fields, touches and timeline.
	 *
	 * @param array<string,mixed>            $row    Full row.
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<string,mixed>
	 */
	public static function detail( array $row, array $events ): array {
		$out                = self::item( $row );
		$out['message']     = (string) $row['message'];
		$fields             = json_decode( (string) $row['fields_json'], true );
		$out['fields']      = is_array( $fields ) ? array_values( $fields ) : array();
		$first              = json_decode( (string) $row['first_touch_json'], true );
		$last               = json_decode( (string) $row['last_touch_json'], true );
		$out['first_touch'] = is_array( $first ) ? self::touch( $first ) : null;
		$out['last_touch']  = is_array( $last ) ? self::touch( $last ) : null;
		$out['ip_address']  = (string) $row['ip_address'];
		$out['events']      = array_map( array( self::class, 'event' ), $events );

		/**
		 * Filters the inquiry detail (inbox detail panel and REST API).
		 *
		 * @param array $out Detail.
		 * @param array $row Database row.
		 */
		return (array) apply_filters( 'inquiry_inbox_rest_detail', $out, $row );
	}

	/**
	 * Touch with ISO timestamp.
	 *
	 * @param array<string,mixed> $touch Touch.
	 * @return array<string,mixed>
	 */
	public static function touch( array $touch ): array {
		if ( ! empty( $touch['timestamp'] ) ) {
			$touch['time'] = gmdate( 'Y-m-d\TH:i:s\Z', (int) $touch['timestamp'] );
		}
		unset( $touch['timestamp'] );
		return $touch;
	}

	/**
	 * Timeline event.
	 *
	 * @param array<string,mixed> $e Event row.
	 * @return array<string,mixed>
	 */
	public static function event( array $e ): array {
		$data = json_decode( (string) $e['data_json'], true );
		if ( is_array( $data ) && isset( $data['user_id'] ) ) {
			$data['user_name'] = self::user_name( (int) $data['user_id'] );
		}
		return array(
			'id'         => (int) $e['id'],
			'type'       => (string) $e['type'],
			'user_id'    => (int) $e['user_id'],
			'user_name'  => (int) $e['user_id'] ? self::user_name( (int) $e['user_id'] ) : '',
			'data'       => is_array( $data ) ? $data : new \stdClass(),
			'created_at' => self::iso( $e['created_at'] ),
		);
	}

	/**
	 * User display name (cached).
	 *
	 * @param int $id User ID.
	 */
	public static function user_name( int $id ): string {
		if ( ! $id ) {
			return '';
		}
		if ( ! isset( self::$users[ $id ] ) ) {
			$user               = get_userdata( $id );
			self::$users[ $id ] = $user ? (string) $user->display_name : __( 'Former user', 'icode-inquiry-inbox' );
		}
		return self::$users[ $id ];
	}
}
