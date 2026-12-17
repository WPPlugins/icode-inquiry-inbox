<?php
/**
 * Plugin settings stored in the inquiry_inbox_settings option.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

defined( 'ABSPATH' ) || exit;

/**
 * Typed access to settings with defaults and sanitising.
 */
final class Settings {

	public const OPTION = 'inquiry_inbox_settings';

	/**
	 * Currencies offered in the settings UI (ISO 4217). Filterable.
	 *
	 * @return string[]
	 */
	public static function currencies(): array {
		return (array) apply_filters( 'inquiry_inbox_currencies', array( 'EUR', 'CHF', 'USD', 'GBP', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'HRK' ) );
	}

	/**
	 * Default values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		/**
		 * Filters the default settings (extensions add their own keys).
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters(
			'inquiry_inbox_setting_defaults',
			array(
				'setup_done'          => false,
				'industry'            => 'hotel',
				'industries'          => array(),
				'threshold_minutes'   => 120,
				'currency'            => 'EUR',
				'notify_new'          => true,
				'fallback_email'      => '',
				'wait_for_consent'    => false,
				'ip_mode'             => 'none',
				'retention_days'      => 0,
				'delete_on_uninstall' => false,
				'access_roles'        => array(),
				'guest_language'      => 'auto',
				'hotel_name'          => '',
				'hotel_phone'         => '',
				'website'             => '',
				'signature_de_DE'     => "Mit freundlichen Grüßen\n\n{sender_name}\n{hotel_name}\n{hotel_phone}\n{website}",
				'signature_en_US'     => "Kind regards\n\n{sender_name}\n{hotel_name}\n{hotel_phone}\n{website}",
				'suppress_form_mail'  => false,
				'csv_delimiter'       => 'auto',
				'erase_mode'          => 'anonymise',
				'followup_days'       => 3,
				'form_capture'        => array(),
				'email_capture'       => false,
				'plugin_spam'         => 'store',
				'health_quiet_days'   => 3,
				'health_notify'       => true,
			)
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Updates (merges) settings after sanitising.
	 *
	 * @param array<string,mixed> $values New values.
	 * @return array<string,mixed> Saved settings.
	 */
	public static function update( array $values ): array {
		$current = self::all();
		$clean   = self::sanitize( array_merge( $current, $values ) );
		update_option( self::OPTION, $clean );
		delete_transient( Health\HealthService::SUMMARY );

		if ( $current['access_roles'] !== $clean['access_roles'] ) {
			Capabilities::sync_access_roles( $clean['access_roles'] );
		}
		return $clean;
	}

	/**
	 * Validates values that must not be silently dropped (outgoing URLs).
	 *
	 * @param array<string,mixed> $values New values.
	 * @return true|\WP_Error
	 */
	public static function validate( array $values ) {
		$errors = self::errors( $values );
		return $errors ? new \WP_Error(
			'inquiry_inbox_invalid_settings',
			$errors[0],
			array(
				'status' => 400,
				'errors' => $errors,
			)
		) : true;
	}

	/**
	 * All problems (empty = valid).
	 *
	 * @param array<string,mixed> $values New values.
	 * @return string[]
	 */
	public static function errors( array $values ): array {
		$errors   = array();
		$fallback = trim( (string) ( $values['fallback_email'] ?? '' ) );
		if ( '' !== $fallback && ! is_email( $fallback ) ) {
			/* translators: %s: entered value */
			$errors[] = sprintf( __( 'General → Email address for new inquiries: "%s" is not a valid email address.', 'icode-inquiry-inbox' ), $fallback );
		}

		/**
		 * Filters problems in submitted settings (extensions check their own keys).
		 *
		 * @param string[] $errors Problems.
		 * @param array    $values Submitted values.
		 */
		return array_values( (array) apply_filters( 'inquiry_inbox_settings_errors', $errors, $values ) );
	}

	/**
	 * Sanitises a full settings array.
	 *
	 * @param array<string,mixed> $in Raw values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $in ): array {
		$d   = self::defaults();
		$out = array();

		$out['setup_done']        = ! empty( $in['setup_done'] );
		$out['industry']          = in_array( $in['industry'] ?? '', Segmentation\Industries::IDS, true ) ? $in['industry'] : $d['industry'];
		$out['industries']        = Segmentation\Industries::sanitize( $in['industries'] ?? array() );
		$out['threshold_minutes'] = max( 1, min( 10080, absint( $in['threshold_minutes'] ?? $d['threshold_minutes'] ) ) );

		$currency        = strtoupper( sanitize_text_field( (string) ( $in['currency'] ?? '' ) ) );
		$out['currency'] = preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : $d['currency'];

		$out['notify_new'] = ! empty( $in['notify_new'] );

		$fallback              = sanitize_email( (string) ( $in['fallback_email'] ?? '' ) );
		$out['fallback_email'] = is_email( $fallback ) ? $fallback : '';

		$out['wait_for_consent']    = ! empty( $in['wait_for_consent'] );
		$out['ip_mode']             = in_array( $in['ip_mode'] ?? '', array( 'none', 'anonymised' ), true ) ? $in['ip_mode'] : 'none';
		$out['retention_days']      = min( 3650, absint( $in['retention_days'] ?? 0 ) );
		$out['delete_on_uninstall'] = ! empty( $in['delete_on_uninstall'] );

		$roles     = array();
		$all_roles = array_keys( wp_roles()->roles );
		foreach ( (array) ( $in['access_roles'] ?? array() ) as $role ) {
			$role = sanitize_key( (string) $role );
			if ( in_array( $role, $all_roles, true ) && ! in_array( $role, Capabilities::ALWAYS_ROLES, true ) ) {
				$roles[] = $role;
			}
		}
		$out['access_roles'] = array_values( array_unique( $roles ) );

		$out['guest_language']     = in_array( $in['guest_language'] ?? '', array( 'auto', 'de_DE', 'en_US' ), true ) ? $in['guest_language'] : 'auto';
		$out['hotel_name']         = substr( sanitize_text_field( (string) ( $in['hotel_name'] ?? '' ) ), 0, 120 );
		$out['hotel_phone']        = substr( sanitize_text_field( (string) ( $in['hotel_phone'] ?? '' ) ), 0, 60 );
		$out['website']            = esc_url_raw( trim( (string) ( $in['website'] ?? '' ) ), array( 'http', 'https' ) );
		$out['signature_de_DE']    = substr( sanitize_textarea_field( (string) ( $in['signature_de_DE'] ?? $d['signature_de_DE'] ) ), 0, 1000 );
		$out['signature_en_US']    = substr( sanitize_textarea_field( (string) ( $in['signature_en_US'] ?? $d['signature_en_US'] ) ), 0, 1000 );
		$out['suppress_form_mail'] = ! empty( $in['suppress_form_mail'] );
		$out['csv_delimiter']      = in_array( $in['csv_delimiter'] ?? '', array( 'auto', ';', ',' ), true ) ? $in['csv_delimiter'] : 'auto';
		$out['erase_mode']         = in_array( $in['erase_mode'] ?? '', array( 'anonymise', 'delete' ), true ) ? $in['erase_mode'] : 'anonymise';
		$out['followup_days']      = max( 1, min( 90, absint( $in['followup_days'] ?? 3 ) ) );
		$out['form_capture']       = \InquiryInbox\Capture\FormCapture::sanitize( $in['form_capture'] ?? array() );
		$out['email_capture']      = ! empty( $in['email_capture'] );
		$out['plugin_spam']        = in_array( $in['plugin_spam'] ?? '', array( 'store', 'skip' ), true ) ? $in['plugin_spam'] : 'store';
		$out['health_quiet_days']  = max( 1, min( 60, absint( $in['health_quiet_days'] ?? 3 ) ) );
		$out['health_notify']      = ! empty( $in['health_notify'] );

		// Values of extensions that are not active right now stay as they were.
		$stored = get_option( self::OPTION, array() );
		foreach ( is_array( $stored ) ? $stored : array() as $key => $value ) {
			if ( ! array_key_exists( $key, $out ) && ! array_key_exists( $key, $d ) ) {
				$out[ $key ] = $value;
			}
		}

		/**
		 * Filters sanitised settings (extensions sanitise their own keys from $in).
		 *
		 * @param array $out Sanitised settings.
		 * @param array $in  Raw values.
		 */
		return (array) apply_filters( 'inquiry_inbox_sanitize_settings', $out, $in );
	}
}
