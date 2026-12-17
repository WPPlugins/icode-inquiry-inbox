<?php
/**
 * Hints at Inquiry Inbox Pro (WordPress.org guideline 11: informative, dismissible, only on the
 * plugin's own screens).
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Plugin;
use InquiryInbox\Rest\ViewsController;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing here limits the free plugin: the hints only say what Pro adds. There is at most one
 * notice, shown on the Inquiry Inbox screen after two weeks of use and 10 inquiries, and it can
 * be closed for good. No request leaves the site; the link is a plain link.
 */
final class Upsell {

	/**
	 * Days of use before the notice.
	 */
	public const NOTICE_AFTER_DAYS = 14;

	/**
	 * Inquiries before the notice.
	 */
	public const NOTICE_AFTER_INQUIRIES = 10;

	/**
	 * Page about Inquiry Inbox Pro ('' hides the links).
	 */
	public static function url(): string {
		$url = defined( 'INQUIRY_INBOX_UPGRADE_URL' ) ? (string) INQUIRY_INBOX_UPGRADE_URL : '';

		/**
		 * Filters the link of the Pro hints.
		 *
		 * @param string $url URL.
		 */
		return esc_url_raw( (string) apply_filters( 'inquiry_inbox_upgrade_url', $url ), array( 'https' ) );
	}

	/**
	 * Whether the one notice is due for the current user.
	 */
	public static function notice_due(): bool {
		if ( did_action( 'inquiry_inbox_pro_loaded' ) || ! current_user_can( 'manage_options' ) || 'hidden' === ViewsController::prefs()['upsell'] ) {
			return false;
		}
		global $wpdb;
		$table = esc_sql( \InquiryInbox\Database\Schema::inquiries() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table, cheap aggregate.
		$row = $wpdb->get_row( "SELECT COUNT(*) AS n, MIN(created_at) AS first FROM {$table} WHERE is_demo = 0 AND status <> 'spam'", ARRAY_A );
		return $row && (int) $row['n'] >= self::NOTICE_AFTER_INQUIRIES && ! empty( $row['first'] ) && strtotime( $row['first'] . ' UTC' ) <= time() - self::NOTICE_AFTER_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Data for the admin apps.
	 *
	 * @return array{url:string,notice:bool}
	 */
	public static function data(): array {
		return array(
			'url'    => self::url(),
			'notice' => self::notice_due(),
		);
	}
}
