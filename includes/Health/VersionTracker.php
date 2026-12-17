<?php
/**
 * Form plugin version tracking.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the installed version of every supported form plugin. A change (update, downgrade,
 * activation) is logged and the adapter's self-check runs right away. Detection runs after
 * plugin updates (upgrader_process_complete), on activation/deactivation, once an hour on admin
 * pages and daily by cron.
 */
final class VersionTracker {

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'upgrader_process_complete', array( $this, 'after_upgrade' ), 20, 2 );
		add_action( 'activated_plugin', array( $this, 'schedule_detect' ) );
		add_action( 'deactivated_plugin', array( $this, 'schedule_detect' ) );
		add_action( 'admin_init', array( $this, 'maybe_detect' ), 30 );
		add_action( 'inquiry_inbox_health_daily', array( $this, 'daily' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Daily cron event.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( 'inquiry_inbox_health_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'inquiry_inbox_health_daily' );
		}
	}

	/**
	 * After WordPress updated plugins.
	 *
	 * @param \WP_Upgrader        $upgrader Upgrader.
	 * @param array<string,mixed> $extra    Hook extra (type, action, plugins).
	 */
	public function after_upgrade( $upgrader, $extra = array() ): void {
		unset( $upgrader );
		if ( 'plugin' === ( $extra['type'] ?? '' ) ) {
			Compatibility::flush();
			self::detect( 'update' );
		}
	}

	/**
	 * Activation changes: check on the next admin request (the plugin may not be loaded yet).
	 */
	public function schedule_detect(): void {
		delete_transient( 'inquiry_inbox_health_detected' );
	}

	/**
	 * At most once an hour on admin pages.
	 */
	public function maybe_detect(): void {
		if ( get_transient( 'inquiry_inbox_health_detected' ) || ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( \InquiryInbox\Capabilities::SETTINGS ) ) ) {
			return;
		}
		set_transient( 'inquiry_inbox_health_detected', 1, HOUR_IN_SECONDS );
		self::detect( 'admin' );
	}

	/**
	 * Daily: detect versions and re-check all active plugins.
	 */
	public function daily(): void {
		$changed = self::detect( 'daily' );
		foreach ( array_keys( Compatibility::all() ) as $id ) {
			$inst = Compatibility::installed( $id );
			if ( $inst && $inst['active'] && ! in_array( $id, $changed, true ) ) {
				SelfCheck::run( $id, 'daily' );
			}
		}
	}

	/**
	 * Compares installed versions with the stored ones; logs changes and runs self-checks.
	 *
	 * @param string $source What triggered the detection.
	 * @return string[] Adapter IDs whose version changed.
	 */
	public static function detect( string $source = 'admin' ): array {
		$stored  = HealthLog::get( HealthLog::VERSIONS );
		$changed = array();
		foreach ( array_keys( Compatibility::all() ) as $id ) {
			$inst    = Compatibility::installed( $id );
			$version = $inst && $inst['active'] ? $inst['version'] : '';
			$before  = (string) ( $stored[ $id ]['version'] ?? '' );
			if ( $version === $before ) {
				continue;
			}
			$stored[ $id ] = array(
				'version'  => $version,
				'since'    => gmdate( 'c' ),
				'previous' => $before,
			);
			$changed[]     = $id;
			HealthLog::add(
				'version',
				$id,
				array(
					'from'   => $before,
					'to'     => $version,
					'source' => $source,
				)
			);
		}
		if ( $changed ) {
			HealthLog::put( HealthLog::VERSIONS, $stored );
			foreach ( $changed as $id ) {
				SelfCheck::run( $id, 'version' );
			}
		}
		return $changed;
	}

	/**
	 * Version info for one plugin: version, since (ISO), previous.
	 *
	 * @param string $id Adapter ID.
	 * @return array{version?:string,since?:string,previous?:string}
	 */
	public static function info( string $id ): array {
		return (array) ( HealthLog::get( HealthLog::VERSIONS )[ $id ] ?? array() );
	}
}
