<?php
/**
 * Health log and stored health state.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Small, bounded storage in options (autoload off): version history, self-check results, missed
 * captures and the event log shown in Settings → Form plugins. Contains no guest data.
 */
final class HealthLog {

	public const VERSIONS = 'inquiry_inbox_health_versions';
	public const CHECKS   = 'inquiry_inbox_health_checks';
	public const MISSED   = 'inquiry_inbox_health_missed';
	public const LOG      = 'inquiry_inbox_health_log';

	private const MAX_LOG = 60;

	/**
	 * Reads one stored map.
	 *
	 * @param string $option Option name.
	 * @return array<string,mixed>
	 */
	public static function get( string $option ): array {
		$v = get_option( $option, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Saves one stored map.
	 *
	 * @param string              $option Option name.
	 * @param array<string,mixed> $value  Value.
	 */
	public static function put( string $option, array $value ): void {
		update_option( $option, $value, false );
		delete_transient( HealthService::SUMMARY );
	}

	/**
	 * Adds a log entry: type (version, check, missed, notice), plugin and data.
	 *
	 * @param string              $type   Type.
	 * @param string              $plugin Adapter ID.
	 * @param array<string,mixed> $data   Data (no guest data).
	 */
	public static function add( string $type, string $plugin, array $data = array() ): void {
		$log = self::get( self::LOG );
		array_unshift(
			$log,
			array(
				'time'   => gmdate( 'c' ),
				'type'   => $type,
				'plugin' => $plugin,
				'data'   => $data,
			)
		);
		self::put( self::LOG, array_slice( $log, 0, self::MAX_LOG ) );
	}

	/**
	 * Latest log entries.
	 *
	 * @param int $n Number.
	 * @return array<int,array<string,mixed>>
	 */
	public static function latest( int $n = 15 ): array {
		return array_slice( array_values( self::get( self::LOG ) ), 0, $n );
	}
}
