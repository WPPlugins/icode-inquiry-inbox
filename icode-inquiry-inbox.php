<?php
/**
 * Plugin Name:       iCode Inquiry Inbox
 * Description:       Every form inquiry in one inbox: from all your form plugins, sorted into segments, with a reply list, reply templates and the source of each inquiry.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            iCode Marketing
 * Author URI:        https://icode-marketing.com/de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       icode-inquiry-inbox
 *
 * @package InquiryInbox
 */

defined( 'ABSPATH' ) || exit;

/*
 * Inquiry Inbox 0.x used the folder "inquiry-inbox" and the same PHP namespace. Both must never
 * run at the same time: until the old version is deactivated, this plugin loads nothing and only
 * says what to do. The data of 0.x is taken over on the first load after that.
 */
$inquiry_inbox_legacy = 'inquiry-inbox/inquiry-inbox.php';
if ( defined( 'IIB_VERSION' )
	|| in_array( $inquiry_inbox_legacy, (array) get_option( 'active_plugins', array() ), true )
	|| ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $inquiry_inbox_legacy ] ) ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p></div>',
				esc_html__( 'iCode Inquiry Inbox is waiting.', 'icode-inquiry-inbox' ),
				esc_html__( 'The old version Inquiry Inbox 0.x is still active. Deactivate it (do not delete it yet): iCode Inquiry Inbox then takes over all inquiries and settings automatically. After that you can delete the old version.', 'icode-inquiry-inbox' ),
				esc_url( admin_url( 'plugins.php' ) ),
				esc_html__( 'Go to Plugins', 'icode-inquiry-inbox' )
			);
		}
	);
	unset( $inquiry_inbox_legacy );
	return;
}
unset( $inquiry_inbox_legacy );

define( 'INQUIRY_INBOX_VERSION', '1.0.0' );
define( 'INQUIRY_INBOX_FILE', __FILE__ );
define( 'INQUIRY_INBOX_DIR', plugin_dir_path( __FILE__ ) );
define( 'INQUIRY_INBOX_URL', plugin_dir_url( __FILE__ ) );

/**
 * Page about Inquiry Inbox Pro, linked from the Pro hints ('' hides the links).
 */
if ( ! defined( 'INQUIRY_INBOX_UPGRADE_URL' ) ) {
	define( 'INQUIRY_INBOX_UPGRADE_URL', '' );
}

require_once INQUIRY_INBOX_DIR . 'includes/Autoloader.php';
\InquiryInbox\Autoloader::register();
require_once INQUIRY_INBOX_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( \InquiryInbox\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \InquiryInbox\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\InquiryInbox\Plugin::instance()->boot();
	}
);
