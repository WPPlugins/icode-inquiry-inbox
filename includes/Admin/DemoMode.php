<?php
/**
 * Demo mode: sample inquiries for trying out and presenting Inquiry Inbox.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Cli\DemoData;

defined( 'ABSPATH' ) || exit;

/**
 * On: about 120 fake inquiries of the last six months (names at example.com, fictional phone
 * numbers, flagged as demo). Off: removes all demo inquiries; real inquiries are never touched.
 */
final class DemoMode {

	public const OPTION = 'inquiry_inbox_demo_mode';

	public const ACTION = 'inquiry_inbox_demo';

	/**
	 * Hooks.
	 */
	public static function register_hooks(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'toggle' ) );
	}

	/**
	 * Demo mode on?
	 */
	public static function on(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	/**
	 * Signed URL that switches demo mode.
	 *
	 * @param bool $on Switch on (true) or off.
	 */
	public static function url( bool $on ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'on'     => $on ? 1 : 0,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * Link for the help panel.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function help_link(): array {
		return array(
			self::url( ! self::on() ),
			self::on() ? __( 'End demo mode (removes the sample data)', 'icode-inquiry-inbox' ) : __( 'Start demo mode (sample data)', 'icode-inquiry-inbox' ),
		);
	}

	/**
	 * Demo mode on/off (admin-post).
	 */
	public static function toggle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'icode-inquiry-inbox' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$on = ! empty( $_GET['on'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above.
		self::set( $on );
		wp_safe_redirect( admin_url( 'admin.php?page=inquiry-inbox' . ( $on ? '&inquiry_inbox_demo=1' : '' ) ) );
		exit;
	}

	/**
	 * Switches demo mode.
	 *
	 * @param bool $on On.
	 * @return int Inquiries created or removed.
	 */
	public static function set( bool $on ): int {
		if ( $on ) {
			if ( self::on() ) {
				return 0;
			}
			$n = DemoData::create( 120, 6 );
			update_option( self::OPTION, true, false );
			return $n;
		}
		$n = DemoData::delete();
		delete_option( self::OPTION );
		return $n;
	}
}
