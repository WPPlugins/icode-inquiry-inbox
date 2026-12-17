<?php
/**
 * Deactivation.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

use InquiryInbox\Privacy\Retention;

defined( 'ABSPATH' ) || exit;

/**
 * Clears scheduled events. Data stays until uninstall.
 */
final class Deactivator {

	/**
	 * Deactivation callback.
	 */
	public static function deactivate(): void {
		/**
		 * Fires when Inquiry Inbox is deactivated (extensions clear their scheduled events).
		 */
		do_action( 'inquiry_inbox_deactivated' );
		wp_clear_scheduled_hook( Retention::HOOK );
		wp_clear_scheduled_hook( 'inquiry_inbox_health_daily' );
	}
}
