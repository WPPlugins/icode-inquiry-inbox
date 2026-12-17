<?php
/**
 * 1.0: moves all data from the old "iib_" prefix to "inquiry_inbox_".
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Inquiry Inbox 0.x stored everything under the three-letter prefix "iib_". WordPress.org asks for
 * at least four letters, so 1.0 uses "inquiry_inbox_". This class renames, without copying data:
 * tables, options, user meta, the logo post meta, capabilities and the role, and scheduled events
 * (with their times). It runs once per site, is safe to run again, and keeps a report that the
 * migration screen and `wp inquiry-inbox migrate --status` show.
 *
 * Conflicts: if a new table already exists because 1.0 was activated before the migration ran,
 * it is replaced only when it is empty. If both old and new hold rows, the old table is kept as it
 * is and the report names the conflict (nothing is deleted).
 */
final class PrefixMigration {

	public const OLD = 'iib_';
	public const NEW = 'inquiry_inbox_';

	/** Report of the last run (autoload off). */
	public const REPORT_OPTION = 'inquiry_inbox_prefix_migration';

	/** Table suffixes of 0.x. */
	public const TABLES = array( 'inquiries', 'events', 'push_subscriptions', 'inquiry_meta', 'capture_log', 'deliveries' );

	/** Old names that keep their name on purpose (cookie, honeypot field, service worker URL). */
	public const KEEP = array( 'iib_attr', 'iib_hp', 'iib_hp_website', 'iib_sw' );

	private const LOCK = 'inquiry_inbox_prefix_migration_lock';

	/** Set once nothing is left under the old prefix (autoloaded, so the check costs no query). */
	public const DONE_OPTION = 'inquiry_inbox_prefix_done';

	/**
	 * Whether anything is left under the old prefix.
	 */
	public static function needed(): bool {
		return false !== get_option( self::OLD . 'db_version', false ) || self::old_tables_exist();
	}

	/**
	 * Runs the migration if needed (called before the schema check and on activation). Costs one
	 * autoloaded option read per request once done.
	 *
	 * @return array<string,mixed>|null Report, or null if nothing was to do.
	 */
	public static function maybe_run(): ?array {
		if ( false !== get_option( self::OLD . 'db_version', false ) ) {
			return self::run();
		}
		if ( get_option( self::DONE_OPTION ) ) {
			return null;
		}
		if ( self::old_tables_exist() ) {
			return self::run();
		}
		update_option( self::DONE_OPTION, 1, true );
		return null;
	}

	/**
	 * Old tables present?
	 */
	public static function old_tables_exist(): bool {
		return self::table_exists( self::old_table( 'inquiries' ) );
	}

	/**
	 * Full run. Returns the report.
	 *
	 * @param bool $dry_run Only count, change nothing.
	 * @return array<string,mixed>
	 */
	public static function run( bool $dry_run = false ): array {
		if ( ! $dry_run ) {
			if ( ! add_option( self::LOCK, time(), '', false ) ) {
				$since = (int) get_option( self::LOCK, 0 );
				if ( $since > time() - 300 ) {
					return array( 'status' => 'locked' );
				}
				update_option( self::LOCK, time(), false );
			}
		}
		$report = array(
			'status'    => 'done',
			'dry_run'   => $dry_run,
			'at'        => gmdate( 'Y-m-d H:i:s' ),
			'tables'    => self::tables( $dry_run ),
			'options'   => self::options( $dry_run ),
			'user_meta' => self::user_meta( $dry_run ),
			'post_meta' => self::post_meta( $dry_run ),
			'roles'     => self::roles( $dry_run ),
			'cron'      => self::cron( $dry_run ),
		);
		foreach ( $report['tables'] as $t ) {
			if ( 'conflict' === $t['result'] ) {
				$report['status'] = 'conflict';
			}
		}
		if ( ! $dry_run ) {
			$report['counts'] = self::counts();
			update_option( self::REPORT_OPTION, $report, false );
			// Also after a conflict: the report names it, and the check must not run on every request.
			update_option( self::DONE_OPTION, 1, true );
			delete_option( self::LOCK );
			wp_cache_flush();

			/**
			 * Fires after data moved from the 0.x prefix "iib_" to "inquiry_inbox_".
			 *
			 * @param array $report Report.
			 */
			do_action( 'inquiry_inbox_prefix_migrated', $report );
		}
		return $report;
	}

	/**
	 * Old table name.
	 *
	 * @param string $suffix Suffix.
	 */
	public static function old_table( string $suffix ): string {
		global $wpdb;
		return $wpdb->prefix . self::OLD . $suffix;
	}

	/**
	 * New table name.
	 *
	 * @param string $suffix Suffix.
	 */
	public static function new_table( string $suffix ): string {
		global $wpdb;
		return $wpdb->prefix . self::NEW . $suffix;
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Rows in a table.
	 *
	 * @param string $table Table.
	 */
	private static function rows( string $table ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * Renames the tables.
	 *
	 * @param bool $dry_run Dry run.
	 * @return array<int,array<string,mixed>>
	 */
	private static function tables( bool $dry_run ): array {
		global $wpdb;
		$out = array();
		foreach ( self::TABLES as $suffix ) {
			$old = self::old_table( $suffix );
			$new = self::new_table( $suffix );
			if ( ! self::table_exists( $old ) ) {
				continue;
			}
			$rows = self::rows( $old );
			$row  = array(
				'table'  => $suffix,
				'rows'   => $rows,
				'result' => 'renamed',
			);
			if ( self::table_exists( $new ) ) {
				if ( 0 === $rows && self::rows( $new ) > 0 ) {
					// An empty 0.x table next to the moved data (e.g. re-created by a stale 0.x request
					// while the update was copied): nothing to keep, remove it.
					$row['result'] = 'removed_empty';
					if ( ! $dry_run ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- empty internal table.
						$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $old ) );
					}
					$out[] = $row;
					continue;
				}
				if ( self::rows( $new ) > 0 ) {
					$row['result'] = 'conflict';
					$out[]         = $row;
					continue;
				}
				if ( ! $dry_run ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- empty table created by activation.
					$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $new ) );
				}
			}
			if ( ! $dry_run ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names.
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) );
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Renames options (old value wins over a default written by an early activation) and drops
	 * old transients.
	 *
	 * @param bool $dry_run Dry run.
	 * @return array<string,int>
	 */
	private static function options( bool $dry_run ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-time migration over all options of the prefix.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OLD ) . '%' ) );
		$trans = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . self::OLD ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::OLD ) . '%'
			)
		);
		$moved = 0;
		foreach ( (array) $names as $name ) {
			if ( in_array( $name, self::KEEP, true ) ) {
				continue;
			}
			$target = self::NEW . substr( (string) $name, strlen( self::OLD ) );
			++$moved;
			if ( $dry_run ) {
				continue;
			}
			$wpdb->delete( $wpdb->options, array( 'option_name' => $target ) );
			$wpdb->update( $wpdb->options, array( 'option_name' => $target ), array( 'option_name' => $name ) );
		}
		if ( ! $dry_run ) {
			foreach ( (array) $trans as $name ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
			}
		}
		// phpcs:enable
		return array(
			'renamed'            => $moved,
			'transients_removed' => count( (array) $trans ),
		);
	}

	/**
	 * Renames user meta (saved views, inbox preferences, notices).
	 *
	 * @param bool $dry_run Dry run.
	 */
	private static function user_meta( bool $dry_run ): int {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- one-time migration.
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( self::OLD ) . '%' ) );
		$n    = 0;
		foreach ( (array) $keys as $key ) {
			$target = self::NEW . substr( (string) $key, strlen( self::OLD ) );
			$n     += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", $key ) );
			if ( ! $dry_run ) {
				$users = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", $key ) );
				foreach ( (array) $users as $uid ) {
					$wpdb->delete(
						$wpdb->usermeta,
						array(
							'user_id'  => (int) $uid,
							'meta_key' => $target,
						)
					);
				}
				$wpdb->update( $wpdb->usermeta, array( 'meta_key' => $target ), array( 'meta_key' => $key ) );
			}
		}
		// phpcs:enable
		return $n;
	}

	/**
	 * Renames the logo hash of imported setup templates.
	 *
	 * @param bool $dry_run Dry run.
	 */
	private static function post_meta( bool $dry_run ): int {
		global $wpdb;
		$old = '_' . self::OLD . 'logo_hash';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- one-time migration.
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", $old ) );
		if ( $n && ! $dry_run ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_' . self::NEW . 'logo_hash' ), array( 'meta_key' => $old ) );
		}
		// phpcs:enable
		return $n;
	}

	/**
	 * Renames capabilities in every role and moves users of the old agent role to the new one.
	 *
	 * @param bool $dry_run Dry run.
	 * @return array<string,int>
	 */
	private static function roles( bool $dry_run ): array {
		$roles = wp_roles();
		$caps  = 0;
		foreach ( $roles->roles as $slug => $role ) {
			foreach ( (array) ( $role['capabilities'] ?? array() ) as $cap => $grant ) {
				if ( 0 !== strpos( (string) $cap, self::OLD ) ) {
					continue;
				}
				++$caps;
				if ( ! $dry_run ) {
					$roles->add_cap( $slug, self::NEW . substr( (string) $cap, strlen( self::OLD ) ), (bool) $grant );
					$roles->remove_cap( $slug, $cap );
				}
			}
		}
		$users    = 0;
		$old_role = self::OLD . 'agent';
		$new_role = self::NEW . 'agent';
		$old      = get_role( $old_role );
		if ( $old ) {
			$found = get_users(
				array(
					'role'   => $old_role,
					'fields' => 'ID',
				)
			);
			$users = count( $found );
			if ( ! $dry_run ) {
				if ( ! get_role( $new_role ) ) {
					$grant = array();
					foreach ( (array) ( $roles->roles[ $old_role ]['capabilities'] ?? $old->capabilities ) as $cap => $on ) {
						$cap           = 0 === strpos( (string) $cap, self::OLD ) ? self::NEW . substr( (string) $cap, strlen( self::OLD ) ) : (string) $cap;
						$grant[ $cap ] = (bool) $on;
					}
					add_role( $new_role, $roles->role_names[ $old_role ] ?? 'Inquiry agent', $grant );
				}
				foreach ( $found as $uid ) {
					$u = new \WP_User( (int) $uid );
					$u->add_role( $new_role );
					$u->remove_role( $old_role );
				}
				remove_role( $old_role );
			}
		}
		// User-level capabilities (rare: given directly to a user by a role editor plugin).
		$direct = 0;
		foreach ( get_users( array( 'fields' => 'all_with_meta' ) ) as $u ) {
			foreach ( array_keys( (array) $u->caps ) as $cap ) {
				if ( 0 === strpos( (string) $cap, self::OLD ) && ! get_role( (string) $cap ) ) {
					++$direct;
					if ( ! $dry_run ) {
						$u->add_cap( self::NEW . substr( (string) $cap, strlen( self::OLD ) ), (bool) $u->caps[ $cap ] );
						$u->remove_cap( $cap );
					}
				}
			}
		}
		return array(
			'role_caps'   => $caps,
			'agent_users' => $users,
			'user_caps'   => $direct,
		);
	}

	/**
	 * Renames scheduled events and their schedules, keeping times and arguments.
	 *
	 * @param bool $dry_run Dry run.
	 */
	private static function cron( bool $dry_run ): int {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return 0;
		}
		$n   = 0;
		$new = array();
		foreach ( $crons as $ts => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				$target = $hook;
				if ( 0 === strpos( (string) $hook, self::OLD ) ) {
					$target = self::NEW . substr( (string) $hook, strlen( self::OLD ) );
					++$n;
				}
				foreach ( (array) $events as $key => $ev ) {
					if ( isset( $ev['schedule'] ) && is_string( $ev['schedule'] ) && 0 === strpos( $ev['schedule'], self::OLD ) ) {
						$ev['schedule'] = self::NEW . substr( $ev['schedule'], strlen( self::OLD ) );
					}
					$new[ $ts ][ $target ][ $key ] = $ev;
				}
			}
		}
		if ( $n && ! $dry_run ) {
			ksort( $new );
			_set_cron_array( $new );
		}
		return $n;
	}

	/**
	 * Row counts after the migration (for the report and the migration screen).
	 *
	 * @return array<string,int>
	 */
	public static function counts(): array {
		$out = array();
		foreach ( self::TABLES as $suffix ) {
			$t = self::new_table( $suffix );
			if ( self::table_exists( $t ) ) {
				$out[ $suffix ] = self::rows( $t );
			}
		}
		return $out;
	}
}
