<?php
/**
 * Adapter health: status per form plugin and form, admin notice, REST endpoint.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

use InquiryInbox\Capabilities;
use InquiryInbox\Capture\FormCapture;

defined( 'ABSPATH' ) || exit;

/**
 * Combines the self-check, missed captures, the compatibility list and the activity watch into
 * one status per plugin and form: ok, warning or error, each with readable reasons.
 */
final class HealthService {

	/** Cached dashboard summary. */
	public const SUMMARY = 'inquiry_inbox_health_summary';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		( new VersionTracker() )->register_hooks();
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_post_inquiry_inbox_health_dismiss', array( $this, 'dismiss' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * POST /inquiry-inbox/v1/health/check {plugin?}: runs the self-check (one plugin or all active ones)
	 * and returns the updated form plugin overview.
	 */
	public function routes(): void {
		register_rest_route(
			'inquiry-inbox/v1',
			'/health/check',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( Capabilities::SETTINGS ),
				'args'                => array(
					'plugin' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					Compatibility::flush();
					VersionTracker::detect( 'manual' );
					$plugin = (string) $r->get_param( 'plugin' );
					$ids    = '' !== $plugin ? array( $plugin ) : array_keys( Compatibility::all() );
					foreach ( $ids as $id ) {
						if ( Compatibility::get( $id ) ) {
							SelfCheck::run( $id, 'manual' );
						}
					}
					return rest_ensure_response(
						array(
							'form_plugins' => FormCapture::overview(),
							'health_log'   => self::log_for_ui(),
						)
					);
				},
			)
		);
	}

	/**
	 * Adds a "health" block to the plugin and form rows of FormCapture::overview().
	 *
	 * @param array<int,array<string,mixed>> $rows Plugin rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function decorate( array $rows ): array {
		$checks   = HealthLog::get( HealthLog::CHECKS );
		$activity = ActivityWatch::stats();
		$days     = (int) \InquiryInbox\Settings::get( 'health_quiet_days' );

		foreach ( $rows as &$p ) {
			$id = (string) $p['id'];
			if ( ! empty( $p['fallback'] ) || ! Compatibility::get( $id ) ) {
				continue;
			}
			$inst    = Compatibility::installed( $id );
			$compat  = Compatibility::get( $id );
			$version = (string) ( $inst['version'] ?? '' );
			$reasons = array();

			if ( $inst && $inst['active'] ) {
				$check = $checks[ $id ] ?? null;
				$stale = ! $check || ( $check['version'] ?? '' ) !== $version || 'ok' !== ( $check['state'] ?? '' ) || ( $check['iib'] ?? '' ) !== INQUIRY_INBOX_VERSION || strtotime( (string) ( $check['checked_at'] ?? '' ) ) < time() - DAY_IN_SECONDS;
				if ( $stale ) {
					$check = SelfCheck::run( $id, 'auto' );
				}
				foreach ( (array) ( $check['reasons'] ?? array() ) as $r ) {
					$reasons[] = array( $r[0], self::reason_text( (string) $r[1], (string) ( $r[2] ?? '' ), $compat ) );
				}
				$p['checked_at'] = (string) ( $check['checked_at'] ?? '' );
			}

			// Missed captures (open until a later direct capture or until dismissed).
			$last_ok = '';
			foreach ( (array) $p['forms'] as $f ) {
				if ( '' !== $f['last'] && ( '' === $last_ok || $f['last'] > $last_ok ) ) {
					$last_ok = $f['last'];
				}
			}
			$miss = MissedCapture::open( $id, '' !== $last_ok ? gmdate( 'Y-m-d H:i:s', (int) strtotime( $last_ok ) ) : '' );
			if ( $miss ) {
				array_unshift( $reasons, array( 'error', MissedCapture::sentence( $id, $miss ) ) );
			}

			// Forms that are unusually quiet.
			$quiet = 0;
			foreach ( $p['forms'] as &$f ) {
				$a           = $activity[ $id ][ $f['id'] ] ?? null;
				$f['health'] = array(
					'state'  => 'ok',
					'reason' => '',
				);
				if ( $miss && ( (string) $miss['form_id'] === (string) $f['id'] ) ) {
					$f['health'] = array(
						'state'  => 'error',
						'reason' => ! empty( $miss['inquiry'] )
							? __( 'Last submission was not captured directly (saved from the email).', 'icode-inquiry-inbox' )
							: __( 'Last submission was not captured directly (the email could not be read).', 'icode-inquiry-inbox' ),
					);
				} elseif ( $a && $a['quiet'] && $f['on'] && $p['on'] ) {
					++$quiet;
					$f['health'] = array(
						'state'  => 'warning',
						'reason' => sprintf(
							/* translators: 1: days without inquiry, 2: usual number of inquiries in that time */
							_n( 'No inquiry for %1$d day, usually about %2$s in that time.', 'No inquiry for %1$d days, usually about %2$s in that time.', $days, 'icode-inquiry-inbox' ),
							$days,
							number_format_i18n( $a['expected'], $a['expected'] < 10 ? 1 : 0 )
						),
					);
				}
			}
			unset( $f );
			if ( $quiet ) {
				$reasons[] = array(
					'warning',
					sprintf(
						/* translators: 1: number of forms, 2: days */
						_n( '%1$d form has captured nothing for %2$d days although it usually gets inquiries.', '%1$d forms have captured nothing for %2$d days although they usually get inquiries.', $quiet, 'icode-inquiry-inbox' ),
						$quiet,
						$days
					),
				);
			}

			// Errors before warnings; the first reason is the one shown on the dashboard.
			usort( $reasons, static fn( $a, $b ) => ( 'error' === $b[0] ) <=> ( 'error' === $a[0] ) );
			$levels      = array_column( $reasons, 0 );
			$state       = ! ( $inst && $inst['active'] ) ? 'inactive' : ( in_array( 'error', $levels, true ) ? 'error' : ( in_array( 'warning', $levels, true ) ? 'warning' : 'ok' ) );
			$p['health'] = array(
				'state'         => $state,
				'reasons'       => array_map(
					static fn( $r ) => array(
						'level' => $r[0],
						'text'  => $r[1],
					),
					$reasons
				),
				'version'       => $version,
				'version_since' => (string) ( VersionTracker::info( $id )['since'] ?? '' ),
				'tested_max'    => (string) $compat['tested_max'],
				'tested'        => (string) $compat['tested'],
				'compat'        => Compatibility::state( $id, $version ),
			);
		}
		unset( $p );
		return $rows;
	}

	/**
	 * Readable text for a self-check reason.
	 *
	 * @param string              $code   Code.
	 * @param string              $arg    Argument (hook or version).
	 * @param array<string,mixed> $compat Compatibility entry.
	 */
	public static function reason_text( string $code, string $arg, array $compat ): string {
		switch ( $code ) {
			case 'not_detected':
				return __( 'The plugin is active but Inquiry Inbox does not detect it.', 'icode-inquiry-inbox' );
			case 'no_adapter':
				return __( 'No connection for this plugin is loaded.', 'icode-inquiry-inbox' );
			case 'hook_not_registered':
				/* translators: %s: hook name */
				return sprintf( __( 'Inquiry Inbox is not connected to the hook %s.', 'icode-inquiry-inbox' ), $arg );
			case 'hook_missing':
				/* translators: %s: hook name */
				return sprintf( __( 'The hook %s no longer exists in this version of the plugin. New submissions may not be captured.', 'icode-inquiry-inbox' ), $arg );
			case 'forms_unreadable':
				return __( 'The list of forms could not be read.', 'icode-inquiry-inbox' );
			case 'untested_major':
				/* translators: 1: installed version, 2: last tested version */
				return sprintf( __( 'Not yet checked with version %1$s (tested up to %2$s).', 'icode-inquiry-inbox' ), $arg, (string) $compat['tested_max'] );
			case 'older':
				/* translators: 1: installed version, 2: oldest tested version */
				return sprintf( __( 'Version %1$s is older than the oldest tested version %2$s. Please update the plugin.', 'icode-inquiry-inbox' ), $arg, (string) $compat['tested_min'] );
		}
		return $code;
	}

	/**
	 * Short summary for the dashboard widget: counts and the most important lines.
	 *
	 * @return array{errors:int,warnings:int,lines:array<int,array{level:string,text:string}>}
	 */
	public static function summary(): array {
		$cached = get_transient( self::SUMMARY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array(
			'errors'   => 0,
			'warnings' => 0,
			'lines'    => array(),
		);
		foreach ( FormCapture::overview() as $p ) {
			$h = $p['health'] ?? null;
			if ( ! $h || ! in_array( $h['state'], array( 'error', 'warning' ), true ) ) {
				continue;
			}
			'error' === $h['state'] ? $out['errors']++ : $out['warnings']++;
			$first          = $h['reasons'][0]['text'] ?? '';
			$out['lines'][] = array(
				'level' => $h['state'],
				'text'  => 0 === strpos( $first, (string) $p['label'] ) ? $first : $p['label'] . ': ' . $first,
			);
		}

		/**
		 * Filters extra lines of the health summary (e.g. escalations of Inquiry Inbox Pro that
		 * stopped running).
		 *
		 * @param array $lines List of array( level => error|warning, text ).
		 */
		foreach ( (array) apply_filters( 'inquiry_inbox_health_lines', array() ) as $line ) {
			if ( is_array( $line ) && isset( $line['level'], $line['text'] ) ) {
				'error' === $line['level'] ? $out['errors']++ : $out['warnings']++;
				$out['lines'][] = $line;
			}
		}
		usort( $out['lines'], static fn( $a, $b ) => ( 'error' === $b['level'] ) <=> ( 'error' === $a['level'] ) );
		set_transient( self::SUMMARY, $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Log entries for the settings screen, as readable lines.
	 *
	 * @return array<int,array{time:string,text:string,type:string}>
	 */
	public static function log_for_ui(): array {
		$out = array();
		foreach ( HealthLog::latest( 12 ) as $e ) {
			$label = (string) ( Compatibility::get( (string) $e['plugin'] )['label'] ?? $e['plugin'] );
			$d     = (array) $e['data'];
			switch ( $e['type'] ) {
				case 'version':
					$text = '' === (string) ( $d['from'] ?? '' )
						/* translators: 1: plugin, 2: version */
						? sprintf( __( '%1$s %2$s detected', 'icode-inquiry-inbox' ), $label, $d['to'] ?? '' )
						: ( '' === (string) ( $d['to'] ?? '' )
							/* translators: %s: plugin */
							? sprintf( __( '%s deactivated or removed', 'icode-inquiry-inbox' ), $label )
							/* translators: 1: plugin, 2: old version, 3: new version */
							: sprintf( __( '%1$s updated from %2$s to %3$s', 'icode-inquiry-inbox' ), $label, $d['from'], $d['to'] ) );
					break;
				case 'check':
					$states = array(
						'ok'      => __( 'OK', 'icode-inquiry-inbox' ),
						'warning' => __( 'Warning', 'icode-inquiry-inbox' ),
						'error'   => __( 'Error', 'icode-inquiry-inbox' ),
					);
					/* translators: 1: plugin, 2: version, 3: result (OK, Warning, Error) */
					$text = sprintf( __( 'Check of %1$s %2$s: %3$s', 'icode-inquiry-inbox' ), $label, $d['version'] ?? '', $states[ $d['state'] ?? '' ] ?? ( $d['state'] ?? '' ) );
					break;
				case 'missed':
					$form = (string) ( $d['form_name'] ?? '' );
					$form = '' === $form ? (string) ( $d['form_id'] ?? '?' ) : $form;
					$text = ! empty( $d['inquiry'] )
						/* translators: 1: plugin, 2: form name or ID */
						? sprintf( __( '%1$s: submission of “%2$s” not captured directly, saved from the email', 'icode-inquiry-inbox' ), $label, $form )
						/* translators: 1: plugin, 2: form name or ID */
						: sprintf( __( '%1$s: submission of “%2$s” not captured directly, the email could not be read', 'icode-inquiry-inbox' ), $label, $form );
					break;
				default:
					$text = $label;
			}
			$out[] = array(
				'time' => (string) $e['time'],
				'type' => (string) $e['type'],
				'text' => $text,
			);
		}
		return $out;
	}

	/**
	 * Admin notice while a supported plugin has an open missed capture.
	 */
	public function notice(): void {
		if ( ! current_user_can( Capabilities::SETTINGS ) ) {
			return;
		}
		$missed = HealthLog::get( HealthLog::MISSED );
		if ( ! $missed ) {
			return;
		}
		$stats = FormCapture::stats();
		foreach ( $missed as $plugin => $row ) {
			$last_ok = '';
			foreach ( (array) ( $stats[ $plugin ] ?? array() ) as $s ) {
				$last_ok = max( $last_ok, (string) $s['last'] );
			}
			$open = MissedCapture::open( (string) $plugin, $last_ok );
			if ( ! $open ) {
				continue;
			}
			$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=inquiry_inbox_health_dismiss&plugin=' . rawurlencode( (string) $plugin ) ), 'inquiry_inbox_health_dismiss' );
			printf(
				'<div class="notice notice-error iib-notice"><p><strong>%1$s</strong> %2$s %3$s</p><p><a class="button button-primary" href="%4$s">%5$s</a> <a class="button" href="%6$s">%7$s</a></p></div>',
				esc_html__( 'Inquiry Inbox: a form submission was not captured directly.', 'icode-inquiry-inbox' ),
				esc_html( MissedCapture::sentence( (string) $plugin, $open ) ),
				esc_html( MissedCapture::saved_text( (string) $plugin, $open ) ),
				esc_url( admin_url( 'admin.php?page=inquiry-inbox-settings#forms' ) ),
				esc_html__( 'Open form plugins', 'icode-inquiry-inbox' ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'icode-inquiry-inbox' )
			);
		}
	}

	/**
	 * Dismisses the notice of one plugin.
	 */
	public function dismiss(): void {
		check_admin_referer( 'inquiry_inbox_health_dismiss' );
		if ( ! current_user_can( Capabilities::SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'icode-inquiry-inbox' ), 403 );
		}
		MissedCapture::dismiss( sanitize_key( wp_unslash( $_GET['plugin'] ?? '' ) ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
