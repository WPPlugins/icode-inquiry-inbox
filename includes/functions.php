<?php
/**
 * Public functions for developers.
 *
 * @package InquiryInbox
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'inquiry_inbox_capture' ) ) {
	/**
	 * Creates an inquiry in Inquiry Inbox from any PHP code (a form plugin without adapter, a
	 * booking engine callback, an import). Deduplicated with all other capture methods.
	 *
	 * Keys: name | first_name + last_name, email, phone (email or phone required), message,
	 * arrival, departure, guests | adults + children, form_name, form_id, external_id,
	 * custom { field_key: value }, fields { label: value }, source { utm_source, utm_medium,
	 * utm_campaign, referrer, landing_page, gclid }.
	 *
	 * @param array<string,mixed> $data Inquiry data.
	 * @return int|WP_Error Inquiry ID (existing ID for a duplicate), 0 if not captured, or an error.
	 */
	function inquiry_inbox_capture( array $data ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- public API, named after the plugin.
		return \InquiryInbox\Connect\Api::capture( $data );
	}
}

if ( ! function_exists( 'inquiry_inbox_mark_replied' ) ) {
	/**
	 * Reports that an inquiry was answered outside Inquiry Inbox (e.g. from Outlook, a CRM or a
	 * booking system). Stops the reply clock (and, with Inquiry Inbox Pro, the escalation); logged in the timeline.
	 *
	 * @param int                 $inquiry_id Inquiry ID.
	 * @param array<string,mixed> $args       via (short source name, e.g. "outlook"), at (time of the reply, ISO 8601), user_id.
	 * @return true|WP_Error
	 */
	function inquiry_inbox_mark_replied( int $inquiry_id, array $args = array() ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- public API, named after the plugin.
		return \InquiryInbox\Notifications\ReplyState::external( $inquiry_id, $args );
	}
}
