<?php
/**
 * Tested version ranges of the supported form plugins.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Reads includes/Health/compatibility.json (also used by the CI version check) and compares it with
 * the installed plugin versions.
 */
final class Compatibility {

	/**
	 * Parsed list.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private static ?array $list = null;

	/**
	 * Installed plugins (basename => header data), per request.
	 *
	 * @var array<string,array<string,string>>|null
	 */
	private static ?array $plugins = null;

	/**
	 * All supported plugins: adapter ID => label, wporg, files, hooks, tested_min, tested_max, tested.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		if ( null === self::$list ) {
			$raw        = file_get_contents( __DIR__ . '/compatibility.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$data       = json_decode( (string) $raw, true );
			self::$list = is_array( $data['plugins'] ?? null ) ? $data['plugins'] : array();
		}
		return self::$list;
	}

	/**
	 * One entry.
	 *
	 * @param string $id Adapter ID.
	 * @return array<string,mixed>
	 */
	public static function get( string $id ): array {
		return self::all()[ $id ] ?? array();
	}

	/**
	 * Installed plugin data for an adapter: [basename, version, active] or null.
	 *
	 * @param string $id Adapter ID.
	 * @return array{file:string,version:string,active:bool}|null
	 */
	public static function installed( string $id ): ?array {
		if ( null === self::$plugins ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			self::$plugins = get_plugins();
		}
		foreach ( (array) ( self::get( $id )['files'] ?? array() ) as $file ) {
			if ( isset( self::$plugins[ $file ] ) ) {
				return array(
					'file'    => $file,
					'version' => (string) ( self::$plugins[ $file ]['Version'] ?? '' ),
					'active'  => is_plugin_active( $file ),
				);
			}
		}
		return null;
	}

	/**
	 * Clears the per-request plugin cache (after updates).
	 */
	public static function flush(): void {
		self::$plugins = null;
		if ( function_exists( 'wp_clean_plugins_cache' ) ) {
			wp_clean_plugins_cache( false );
		}
	}

	/**
	 * Major version number ("6.2.17" => 6).
	 *
	 * @param string $version Version.
	 */
	public static function major( string $version ): int {
		return (int) strtok( $version, '.' );
	}

	/**
	 * How a version relates to the tested range:
	 * "ok", "newer" (newer minor/patch, same major), "untested_major" (newer major), "older" (below tested_min) or "unknown".
	 *
	 * @param string $id      Adapter ID.
	 * @param string $version Installed version.
	 */
	public static function state( string $id, string $version ): string {
		$c = self::get( $id );
		if ( ! $c || '' === $version ) {
			return 'unknown';
		}
		if ( version_compare( $version, (string) $c['tested_min'], '<' ) ) {
			return 'older';
		}
		if ( self::major( $version ) > self::major( (string) $c['tested_max'] ) ) {
			return 'untested_major';
		}
		return version_compare( $version, (string) $c['tested_max'], '>' ) ? 'newer' : 'ok';
	}
}
