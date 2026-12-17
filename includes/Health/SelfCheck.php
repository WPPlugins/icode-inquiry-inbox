<?php
/**
 * Self-check of one adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

use InquiryInbox\Adapters\AdapterInterface;
use InquiryInbox\Adapters\AdapterRegistry;
use InquiryInbox\Adapters\FormListingInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Checks, without submitting anything:
 * 1. the plugin is detected by the adapter,
 * 2. the adapter is hooked into the plugin's submission hook,
 * 3. the plugin's code still contains that hook (it may be renamed in an update),
 * 4. the forms of the plugin can be read,
 * 5. the installed version is inside the tested range.
 * Results are stored per plugin with the checked version.
 */
final class SelfCheck {

	/**
	 * Adapter instance by ID.
	 *
	 * @param string $id Adapter ID.
	 */
	public static function adapter( string $id ): ?AdapterInterface {
		foreach ( AdapterRegistry::adapters() as $a ) {
			if ( $a->id() === $id ) {
				return $a;
			}
		}
		return null;
	}

	/**
	 * Runs the check for one plugin and stores the result.
	 *
	 * @param string $id     Adapter ID.
	 * @param string $reason Why it ran ("manual", "version", "daily").
	 * @return array<string,mixed> Result: state, reasons, version, checked_at.
	 */
	public static function run( string $id, string $reason = 'manual' ): array {
		$compat    = Compatibility::get( $id );
		$installed = Compatibility::installed( $id );
		$adapter   = self::adapter( $id );
		$reasons   = array();

		if ( ! $installed || ! $installed['active'] ) {
			$result = array(
				'state'      => 'inactive',
				'reasons'    => array(),
				'version'    => $installed['version'] ?? '',
				'checked_at' => gmdate( 'c' ),
			);
			self::store( $id, $result );
			return $result;
		}

		if ( ! $adapter ) {
			$reasons[] = array( 'error', 'no_adapter' );
		} else {
			if ( ! $adapter->is_available() ) {
				$reasons[] = array( 'error', 'not_detected' );
			}
			foreach ( (array) ( $compat['hooks'] ?? array() ) as $hook ) {
				if ( ! has_action( $hook, array( $adapter, 'handle' ) ) ) {
					$reasons[] = array( 'error', 'hook_not_registered', $hook );
				} elseif ( ! self::hook_in_source( $installed['file'], $hook, $installed['version'] ) ) {
					$reasons[] = array( 'error', 'hook_missing', $hook );
				}
			}
			if ( $adapter instanceof FormListingInterface ) {
				try {
					$adapter->forms();
				} catch ( \Throwable $e ) {
					$reasons[] = array( 'warning', 'forms_unreadable' );
				}
			}
		}

		$state = Compatibility::state( $id, $installed['version'] );
		if ( 'untested_major' === $state ) {
			$reasons[] = array( 'warning', 'untested_major', $installed['version'] );
		} elseif ( 'older' === $state ) {
			$reasons[] = array( 'warning', 'older', $installed['version'] );
		}

		$levels = array_column( $reasons, 0 );
		$result = array(
			'state'      => in_array( 'error', $levels, true ) ? 'error' : ( in_array( 'warning', $levels, true ) ? 'warning' : 'ok' ),
			'reasons'    => $reasons,
			'version'    => $installed['version'],
			'checked_at' => gmdate( 'c' ),
			'iib'        => defined( 'INQUIRY_INBOX_VERSION' ) ? INQUIRY_INBOX_VERSION : '',
		);
		$before = HealthLog::get( HealthLog::CHECKS )[ $id ] ?? null;
		self::store( $id, $result );

		// The history keeps what matters: changed results and checks after an update or a miss.
		$changed = ! $before || ( $before['state'] ?? '' ) !== $result['state'] || ( $before['version'] ?? '' ) !== $result['version'];
		if ( ! $changed && ! in_array( $reason, array( 'update', 'version', 'missed' ), true ) ) {
			return $result;
		}
		HealthLog::add(
			'check',
			$id,
			array(
				'state'   => $result['state'],
				'reason'  => $reason,
				'version' => $installed['version'],
				'codes'   => array_column( $reasons, 1 ),
			)
		);
		return $result;
	}

	/**
	 * Stores a result.
	 *
	 * @param string              $id     Adapter ID.
	 * @param array<string,mixed> $result Result.
	 */
	private static function store( string $id, array $result ): void {
		$all        = HealthLog::get( HealthLog::CHECKS );
		$all[ $id ] = $result;
		HealthLog::put( HealthLog::CHECKS, $all );
	}

	/**
	 * Whether the plugin's PHP code contains the hook name. Cached per plugin version, because
	 * the scan reads files (at most 4000 PHP files, stops at the first match).
	 *
	 * @param string $file    Plugin basename.
	 * @param string $hook    Hook name.
	 * @param string $version Plugin version.
	 */
	public static function hook_in_source( string $file, string $hook, string $version ): bool {
		$key   = 'inquiry_inbox_hook_src_' . md5( $file . '|' . $hook . '|' . $version );
		$found = get_transient( $key );
		if ( false !== $found ) {
			return '1' === $found;
		}
		$dir = WP_PLUGIN_DIR . '/' . dirname( $file );
		$hit = false;
		if ( is_dir( $dir ) ) {
			$needle = array( "'" . $hook . "'", '"' . $hook . '"' );
			$n      = 0;
			$it     = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( 'php' !== strtolower( $f->getExtension() ) || false !== strpos( $f->getPathname(), '/node_modules/' ) ) {
					continue;
				}
				if ( ++$n > 4000 ) {
					break;
				}
				$src = file_get_contents( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
				if ( false !== $src && ( false !== strpos( $src, $needle[0] ) || false !== strpos( $src, $needle[1] ) ) ) {
					$hit = true;
					break;
				}
			}
		}
		set_transient( $key, $hit ? '1' : '0', WEEK_IN_SECONDS );
		return $hit;
	}
}
