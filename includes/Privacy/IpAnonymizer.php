<?php
/**
 * IP anonymisation.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps wp_privacy_anonymize_ip (IPv4: last octet zeroed, IPv6: last 80 bits zeroed).
 */
final class IpAnonymizer {

	/**
	 * Anonymises an IP address; returns '' for invalid input.
	 *
	 * @param string $ip IP address.
	 */
	public static function anonymise( string $ip ): string {
		$ip = trim( $ip );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		return (string) wp_privacy_anonymize_ip( $ip );
	}
}
