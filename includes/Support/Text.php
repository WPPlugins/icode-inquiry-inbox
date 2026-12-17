<?php
/**
 * Plain-text helpers.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Form titles and labels arrive HTML-encoded from many form plugins ("Hochzeit &amp; Events",
 * sometimes twice: "&amp;amp;"). Inquiry Inbox stores plain text and escapes once on output
 * (React, esc_html, CSV as is).
 */
final class Text {

	/**
	 * Decodes HTML entities (up to three levels), removes tags and trims.
	 *
	 * @param string $s Text.
	 */
	public static function plain( string $s ): string {
		for ( $i = 0; $i < 3; $i++ ) {
			if ( false === strpos( $s, '&' ) ) {
				break;
			}
			$decoded = html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $s ) {
				break;
			}
			$s = $decoded;
		}
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $s ) ) );
	}
}
