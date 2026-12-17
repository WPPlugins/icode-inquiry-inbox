<?php
/**
 * Anonymises inquiries.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Privacy;

use InquiryInbox\Database\Schema;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only the internal table name is interpolated.

/**
 * Removes everything that identifies the guest and keeps what reports need.
 *
 * Removed: name, email, phone, message, all form fields, click IDs (gclid, gbraid, wbraid, fbclid,
 * msclkid) and referrer in both touches, IP address, internal notes and reply texts.
 * Kept: segment, status, channel, first channel, campaign, landing page, form, value, currency,
 * arrival/departure dates, guest count and all timestamps (so reports and response times stay correct).
 */
class Anonymizer {

	private const CLICK_IDS = array( 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'referrer' );

	/**
	 * Inquiries.
	 *
	 * @var InquiryRepository
	 */
	private InquiryRepository $inquiries;

	/**
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries Inquiries.
	 */
	public function __construct( InquiryRepository $inquiries ) {
		$this->inquiries = $inquiries;
	}

	/**
	 * Anonymises one inquiry. Returns false if it was already anonymised or does not exist.
	 *
	 * @param int $id Inquiry ID.
	 */
	public function anonymise( int $id ): bool {
		global $wpdb;
		$row = $this->inquiries->find( $id );
		if ( ! $row || ! empty( $row['anonymised_at'] ) ) {
			return false;
		}
		$this->inquiries->update(
			$id,
			array(
				'name'             => '',
				'email'            => '',
				'phone'            => '',
				'message'          => '',
				'fields_json'      => '[]',
				'gclid'            => '',
				'ip_address'       => '',
				'first_touch_json' => self::strip_touch( (string) $row['first_touch_json'] ),
				'last_touch_json'  => self::strip_touch( (string) $row['last_touch_json'] ),
				'anonymised_at'    => InquiryRepository::now(),
			)
		);

		/**
		 * Fires when an inquiry is anonymised (extensions remove their personal values).
		 *
		 * @param int $id Inquiry ID.
		 */
		do_action( 'inquiry_inbox_anonymize_inquiry', $id );

		// Timeline: keep the structure (what happened, when, by whom), drop texts and addresses.
		$table  = esc_sql( Schema::events() );
		$events = $wpdb->get_results( $wpdb->prepare( "SELECT id, type, data_json FROM {$table} WHERE inquiry_id = %d", $id ), ARRAY_A );
		foreach ( (array) $events as $event ) {
			$data = json_decode( (string) $event['data_json'], true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$before = $data;
			if ( EventRepository::NOTE === $event['type'] ) {
				$data = array();
			}
			if ( EventRepository::REPLY_SENT === $event['type'] ) {
				unset( $data['to'], $data['subject'], $data['body'] );
			}
			if ( EventRepository::CREATED === $event['type'] ) {
				unset( $data['spam_reasons'] );
			}
			if ( $data !== $before ) {
				$data['anonymised'] = true;
				$wpdb->update( $table, array( 'data_json' => wp_json_encode( $data ) ), array( 'id' => (int) $event['id'] ) );
			}
		}
		return true;
	}

	/**
	 * Removes click IDs and the referrer from a stored touch.
	 *
	 * @param string $json Touch JSON.
	 */
	private static function strip_touch( string $json ): ?string {
		$touch = json_decode( $json, true );
		if ( ! is_array( $touch ) ) {
			return null;
		}
		foreach ( self::CLICK_IDS as $key ) {
			unset( $touch[ $key ] );
		}
		return (string) wp_json_encode( $touch, JSON_UNESCAPED_SLASHES );
	}
}
