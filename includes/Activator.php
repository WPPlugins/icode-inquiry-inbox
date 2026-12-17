<?php
/**
 * Activation.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

use InquiryInbox\Database\Schema;
use InquiryInbox\Privacy\Retention;
use InquiryInbox\Segmentation\Presets;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables, capabilities, default options and cron events.
 */
final class Activator {

	public const REDIRECT_TRANSIENT = 'inquiry_inbox_activation_redirect';

	/**
	 * Activation callback.
	 *
	 * @param bool $network_wide Whether activated network-wide (not supported in v0.1).
	 */
	public static function activate( $network_wide = false ): void {
		unset( $network_wide );

		\InquiryInbox\Database\PrefixMigration::maybe_run();
		Schema::install();

		add_option( Settings::OPTION, Settings::defaults() );
		Capabilities::install();

		if ( false === get_option( Presets::OPTION, false ) ) {
			update_option( Presets::OPTION, Presets::for_industry( 'hotel' ), false );
		}

		Retention::schedule();

		if ( ! Settings::get( 'setup_done' ) ) {
			set_transient( self::REDIRECT_TRANSIENT, 1, 60 );
		}
	}
}
