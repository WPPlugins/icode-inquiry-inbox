<?php
/**
 * Uninstall: removes data only if "Delete all inquiries and settings when the plugin is deleted" is on.
 *
 * @package InquiryInbox
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$inquiry_inbox_settings = get_option( 'inquiry_inbox_settings', array() );

// Cron events never outlive the plugin.
wp_clear_scheduled_hook( 'inquiry_inbox_retention_cleanup' );
wp_clear_scheduled_hook( 'inquiry_inbox_health_daily' );

if ( ! is_array( $inquiry_inbox_settings ) || empty( $inquiry_inbox_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}inquiry_inbox_capture_log, {$wpdb->prefix}inquiry_inbox_events, {$wpdb->prefix}inquiry_inbox_inquiries" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:enable

foreach ( array( 'inquiry_inbox_settings', 'inquiry_inbox_segments', 'inquiry_inbox_db_version', 'inquiry_inbox_data_version', 'inquiry_inbox_health_versions', 'inquiry_inbox_health_checks', 'inquiry_inbox_health_missed', 'inquiry_inbox_health_log', 'inquiry_inbox_demo_mode', 'inquiry_inbox_prefix_migration', 'inquiry_inbox_prefix_done', 'inquiry_inbox_migration_ack', 'inquiry_inbox_user_cleanup_notices' ) as $inquiry_inbox_option ) {
	delete_option( $inquiry_inbox_option );
}
delete_transient( 'inquiry_inbox_unread_count' );
delete_transient( 'inquiry_inbox_activation_redirect' );
delete_transient( 'inquiry_inbox_health_detected' );

// Capabilities and the Inquiry Agent role.
foreach ( array_keys( wp_roles()->roles ) as $inquiry_inbox_role_name ) {
	$inquiry_inbox_role = get_role( $inquiry_inbox_role_name );
	if ( $inquiry_inbox_role ) {
		$inquiry_inbox_role->remove_cap( 'inquiry_inbox_view_inquiries' );
		$inquiry_inbox_role->remove_cap( 'inquiry_inbox_manage_inquiries' );
		$inquiry_inbox_role->remove_cap( 'inquiry_inbox_manage_settings' );
	}
}
remove_role( 'inquiry_inbox_agent' );
delete_metadata( 'user', 0, 'inquiry_inbox_saved_views', '', true );
delete_metadata( 'user', 0, 'inquiry_inbox_inbox_prefs', '', true );
