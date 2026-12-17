<?php
/**
 * Front-end attribution script.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Attribution;

use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues assets/js/iib-source.min.js on every front-end page.
 */
final class TrackingScript {

	public const HANDLE = 'inquiry-inbox-source';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 5 );
	}

	/**
	 * Enqueues the script and its config.
	 */
	public function enqueue(): void {
		/**
		 * Whether attribution tracking is allowed. Return false to disable the script and
		 * ignore the attribution cookie on capture (context "capture").
		 *
		 * @param bool   $allowed Default true.
		 * @param string $context "script" or "capture".
		 */
		if ( ! apply_filters( 'inquiry_inbox_tracking_allowed', true, 'script' ) ) {
			return;
		}

		$debug = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;
		$file  = $debug ? 'assets/js/iib-source.js' : 'assets/js/iib-source.min.js';

		wp_enqueue_script(
			self::HANDLE,
			INQUIRY_INBOX_URL . $file,
			array(),
			INQUIRY_INBOX_VERSION,
			array(
				'in_footer' => false,
				'strategy'  => 'defer',
			)
		);

		$config = array(
			'wait'   => (bool) Settings::get( 'wait_for_consent' ),
			'cookie' => CookieReader::COOKIE,
			'days'   => 90,
			/**
			 * Hostnames treated as internal, e.g. an external booking engine or payment page
			 * that sends visitors back to your site.
			 *
			 * @param string[] $hosts Hostnames without protocol.
			 */
			'ignore' => array_values( (array) apply_filters( 'inquiry_inbox_internal_hosts', array() ) ),
		);

		wp_add_inline_script( self::HANDLE, 'window.inquiryInboxConfig=' . wp_json_encode( $config ) . ';', 'before' );
	}
}
