<?php
/**
 * Missed-capture detection.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Health;

use InquiryInbox\Adapters\FormListingInterface;
use InquiryInbox\Notifications\Mailer;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A supported form plugin sent its admin notification email, but none of its hooks reached
 * Inquiry Inbox in the same request: the adapter missed the submission (e.g. the plugin renamed
 * its hook in an update). EmailCapture saves the inquiry from the email; this class records the
 * miss, logs it and tells the admin by admin notice and email (no guest data).
 */
final class MissedCapture {

	/**
	 * Which supported plugin called wp_mail(), from the call stack.
	 *
	 * @return string Adapter ID or "".
	 */
	public static function calling_plugin(): string {
		$dirs = array();
		foreach ( Compatibility::all() as $id => $c ) {
			foreach ( (array) $c['files'] as $file ) {
				$dirs[ dirname( $file ) ] = $id;
			}
		}
		$root = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 60 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
			$file = wp_normalize_path( (string) ( $frame['file'] ?? '' ) );
			if ( 0 !== strpos( $file, $root ) ) {
				continue;
			}
			$dir = strtok( substr( $file, strlen( $root ) ), '/' );
			if ( isset( $dirs[ $dir ] ) ) {
				return $dirs[ $dir ];
			}
		}
		return '';
	}

	/**
	 * Form ID of the current submission, read from the request the way each plugin posts it.
	 *
	 * @param string $plugin Adapter ID.
	 */
	public static function request_form_id( string $plugin ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only, after the form plugin verified its own request.
		$p   = wp_unslash( $_POST );
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// phpcs:enable
		$id = '';
		switch ( $plugin ) {
			case 'cf7':
				$id = $p['_wpcf7'] ?? '';
				break;
			case 'wpforms':
				$id = $p['wpforms']['id'] ?? '';
				break;
			case 'everestforms':
				$id = $p['everest_forms']['id'] ?? '';
				break;
			case 'sureforms':
				$id = $p['form-id'] ?? '';
				break;
			case 'gravityforms':
				$id = $p['gform_submit'] ?? '';
				break;
			case 'ninjaforms':
				$data = json_decode( (string) ( $p['formData'] ?? '' ), true );
				$id   = is_array( $data ) ? ( $data['id'] ?? '' ) : '';
				break;
			case 'metform':
				$id = preg_match( '#entries/insert/(\d+)#', $uri, $m ) ? $m[1] : ( $p['id'] ?? '' );
				break;
			case 'elementor':
				$id = trim( ( $p['post_id'] ?? '' ) . '-' . ( $p['form_id'] ?? '' ), '-' );
				break;
			default:
				$id = $p['form_id'] ?? '';
		}
		return is_scalar( $id ) ? substr( sanitize_text_field( (string) $id ), 0, 64 ) : '';
	}

	/**
	 * Form name for an ID from the plugin's form list.
	 *
	 * @param string $plugin  Adapter ID.
	 * @param string $form_id Form ID.
	 */
	public static function form_name( string $plugin, string $form_id ): string {
		$adapter = SelfCheck::adapter( $plugin );
		if ( '' === $form_id || ! $adapter instanceof FormListingInterface ) {
			return '';
		}
		try {
			foreach ( $adapter->forms() as $f ) {
				if ( (string) $f['id'] === $form_id ) {
					return (string) $f['name'];
				}
			}
		} catch ( \Throwable $e ) {
			return '';
		}
		return '';
	}

	/**
	 * Records a miss, logs it and notifies the admin (email at most once a day per plugin).
	 *
	 * @param string $plugin    Adapter ID.
	 * @param string $form_id   Form ID ("" if unknown).
	 * @param string $form_name Form name ("" if unknown).
	 * @param int    $inquiry   Inquiry saved from the email (0 if the email could not be read).
	 */
	public static function record( string $plugin, string $form_id, string $form_name, int $inquiry ): void {
		$all     = HealthLog::get( HealthLog::MISSED );
		$version = VersionTracker::info( $plugin );
		$inst    = Compatibility::installed( $plugin );
		$row     = $all[ $plugin ] ?? array(
			'count' => 0,
			'first' => gmdate( 'c' ),
		);

		$row['count']     = (int) $row['count'] + 1;
		$row['last']      = gmdate( 'c' );
		$row['form_id']   = $form_id;
		$row['form_name'] = $form_name;
		$row['version']   = (string) ( $inst['version'] ?? ( $version['version'] ?? '' ) );
		$row['since']     = (string) ( $version['since'] ?? '' );
		$row['inquiry']   = $inquiry;
		$row['dismissed'] = '';
		$all[ $plugin ]   = $row;
		HealthLog::put( HealthLog::MISSED, $all );
		HealthLog::add(
			'missed',
			$plugin,
			array(
				'form_id'   => $form_id,
				'form_name' => $form_name,
				'version'   => $row['version'],
				'inquiry'   => $inquiry,
			)
		);

		// Re-check the adapter right away; the result shows in Settings → Form plugins.
		SelfCheck::run( $plugin, 'missed' );

		if ( Settings::get( 'health_notify' ) && ( empty( $row['notified'] ) || strtotime( (string) $row['notified'] ) < time() - DAY_IN_SECONDS ) ) {
			self::email( $plugin, $row );
			$all[ $plugin ]['notified'] = gmdate( 'c' );
			HealthLog::put( HealthLog::MISSED, $all );
		}
	}

	/**
	 * Whether the plugin currently has an open (not dismissed, not resolved) miss.
	 *
	 * @param string $plugin    Adapter ID.
	 * @param string $last_ok   Last direct capture (GMT MySQL datetime) of this plugin.
	 * @return array<string,mixed>|null The miss or null.
	 */
	public static function open( string $plugin, string $last_ok = '' ): ?array {
		$row = HealthLog::get( HealthLog::MISSED )[ $plugin ] ?? null;
		if ( ! $row || ! empty( $row['dismissed'] ) ) {
			return null;
		}
		// A later direct capture means the adapter works again.
		if ( '' !== $last_ok && strtotime( $last_ok . ' UTC' ) > strtotime( (string) $row['last'] ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Marks a plugin's miss as seen (admin notice dismissed).
	 *
	 * @param string $plugin Adapter ID.
	 */
	public static function dismiss( string $plugin ): void {
		$all = HealthLog::get( HealthLog::MISSED );
		if ( isset( $all[ $plugin ] ) ) {
			$all[ $plugin ]['dismissed'] = gmdate( 'c' );
			HealthLog::put( HealthLog::MISSED, $all );
		}
	}

	/**
	 * Sentence used in the notice and the email.
	 *
	 * @param string              $plugin Adapter ID.
	 * @param array<string,mixed> $row    Miss.
	 */
	public static function sentence( string $plugin, array $row ): string {
		$label = (string) ( Compatibility::get( $plugin )['label'] ?? $plugin );
		$form  = '' !== (string) ( $row['form_name'] ?? '' ) ? (string) $row['form_name'] : ( '' !== (string) ( $row['form_id'] ?? '' ) ? '#' . $row['form_id'] : __( 'unknown form', 'icode-inquiry-inbox' ) );
		$since = '';
		if ( ! empty( $row['since'] ) ) {
			$since = \InquiryInbox\Support\Dates::date( (int) strtotime( (string) $row['since'] ) );
		}
		return sprintf(
			/* translators: 1: plugin name, 2: form name, 3: plugin version, 4: date the version was first seen, 5: number of missed submissions */
			_n(
				'%1$s, form “%2$s”: %5$d submission reached Inquiry Inbox only through the notification email. Active version: %3$s (since %4$s).',
				'%1$s, form “%2$s”: %5$d submissions reached Inquiry Inbox only through the notification email. Active version: %3$s (since %4$s).',
				(int) $row['count'],
				'icode-inquiry-inbox'
			),
			$label,
			$form,
			'' !== (string) $row['version'] ? (string) $row['version'] : '?',
			'' !== $since ? $since : '?',
			(int) $row['count']
		);
	}

	/**
	 * Whether the inquiry could be saved from the email, as a sentence.
	 *
	 * @param string              $plugin Adapter ID.
	 * @param array<string,mixed> $row    Miss.
	 */
	public static function saved_text( string $plugin, array $row ): string {
		if ( ! empty( $row['inquiry'] ) ) {
			return __( 'The inquiry was saved from the notification email and is marked “Captured from email” in the inbox. Please check its details.', 'icode-inquiry-inbox' );
		}
		return sprintf(
			/* translators: %s: form plugin name */
			__( 'The notification email could not be read, so no inquiry was saved. Please look at the latest entries in %s.', 'icode-inquiry-inbox' ),
			(string) ( Compatibility::get( $plugin )['label'] ?? $plugin )
		);
	}

	/**
	 * Email to the site admin (and the fallback address). No guest data.
	 *
	 * @param string              $plugin Adapter ID.
	 * @param array<string,mixed> $row    Miss.
	 */
	private static function email( string $plugin, array $row ): void {
		$label = (string) ( Compatibility::get( $plugin )['label'] ?? $plugin );
		$to    = array_unique( array_filter( array( (string) get_option( 'admin_email' ), (string) Settings::get( 'fallback_email' ) ) ) );
		$url   = admin_url( 'admin.php?page=inquiry-inbox-settings#forms' );
		/* translators: %s: form plugin name */
		$subject = sprintf( __( 'Inquiry Inbox: %s submission not captured directly', 'icode-inquiry-inbox' ), $label );
		$body    = self::sentence( $plugin, $row ) . "\n\n"
			. self::saved_text( $plugin, $row ) . "\n\n"
			. __( 'This usually means the form plugin changed after an update. Open Settings → Form plugins and click “Check now”. If the problem stays, please send us the plugin name and version.', 'icode-inquiry-inbox' ) . "\n\n"
			. $url;
		foreach ( $to as $address ) {
			Mailer::send( $address, $subject, $body );
		}
	}
}
