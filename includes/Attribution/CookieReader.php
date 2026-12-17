<?php
/**
 * Reads the attribution cookie.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Parses and sanitises the first-party cookie written by assets/js/iib-source.js.
 */
class CookieReader {

	public const COOKIE = 'iib_attr';

	/**
	 * Short JS keys → stored keys.
	 */
	private const KEYS = array(
		's'  => 'utm_source',
		'm'  => 'utm_medium',
		'c'  => 'utm_campaign',
		't'  => 'utm_term',
		'n'  => 'utm_content',
		'g'  => 'gclid',
		'gb' => 'gbraid',
		'wb' => 'wbraid',
		'fb' => 'fbclid',
		'ms' => 'msclkid',
		'r'  => 'referrer',
		'l'  => 'landing_page',
		'ts' => 'timestamp',
	);

	/**
	 * Reads both touches from the current request.
	 *
	 * @return array{first: ?array<string,mixed>, last: ?array<string,mixed>}
	 */
	public function read(): array {
		$empty = array(
			'first' => null,
			'last'  => null,
		);
		if ( empty( $_COOKIE[ self::COOKIE ] ) || ! is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return $empty;
		}
		// Sanitised per value below; the raw value is JSON.
		$raw = wp_unslash( $_COOKIE[ self::COOKIE ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( strlen( $raw ) > 4096 ) {
			return $empty;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return $empty;
		}
		return array(
			'first' => isset( $data['f'] ) && is_array( $data['f'] ) ? self::expand( $data['f'] ) : null,
			'last'  => isset( $data['l'] ) && is_array( $data['l'] ) ? self::expand( $data['l'] ) : null,
		);
	}

	/**
	 * Maps short keys and sanitises values.
	 *
	 * @param array<string,mixed> $touch Short-key touch.
	 * @return array<string,mixed>
	 */
	public static function expand( array $touch ): array {
		$out = array();
		foreach ( self::KEYS as $short => $long ) {
			if ( ! isset( $touch[ $short ] ) || ! is_scalar( $touch[ $short ] ) ) {
				continue;
			}
			$value = (string) $touch[ $short ];
			switch ( $long ) {
				case 'timestamp':
					$out[ $long ] = absint( $value );
					break;
				case 'referrer':
					$out[ $long ] = substr( esc_url_raw( $value, array( 'http', 'https' ) ), 0, 255 );
					break;
				case 'landing_page':
					$path         = (string) wp_parse_url( $value, PHP_URL_PATH );
					$out[ $long ] = substr( sanitize_text_field( '' !== $path ? $path : '/' ), 0, 255 );
					break;
				default:
					$out[ $long ] = substr( sanitize_text_field( $value ), 0, 150 );
			}
			if ( '' === $out[ $long ] ) {
				unset( $out[ $long ] );
			}
		}
		return $out;
	}
}
