<?php
/**
 * Outgoing URL validation.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Every URL the plugin posts to (webhook, Slack, Teams, Telegram) must be HTTPS and pass
 * WordPress' SSRF guard (wp_http_validate_url: no private, loopback or reserved IPs, standard
 * ports only). Requests are then sent with wp_safe_remote_post(), which re-checks on every
 * request and on redirects.
 */
final class UrlGuard {

	/**
	 * Validates a URL. Empty means "disabled" and is fine.
	 *
	 * @param string $url   URL.
	 * @param string $label Field label for the error message.
	 * @return true|\WP_Error
	 */
	public static function check( string $url, string $label ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return true;
		}
		if ( 0 !== stripos( $url, 'https://' ) ) {
			/* translators: %s: field name */
			return new \WP_Error( 'inquiry_inbox_url_not_https', sprintf( __( '%s must start with https://', 'icode-inquiry-inbox' ), $label ), array( 'status' => 400 ) );
		}
		if ( ! wp_http_validate_url( $url ) ) {
			/* translators: %s: field name */
			return new \WP_Error( 'inquiry_inbox_url_blocked', sprintf( __( '%s is not a valid public address (private, local or unresolvable addresses are blocked).', 'icode-inquiry-inbox' ), $label ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Returns the URL if it is valid, else ''.
	 *
	 * @param string $url URL.
	 */
	public static function clean( string $url ): string {
		$url = esc_url_raw( trim( $url ), array( 'https' ) );
		return '' !== $url && true === self::check( $url, 'URL' ) ? $url : '';
	}

	/**
	 * Posts JSON with the SSRF-safe HTTP API. Returns the HTTP code or an error.
	 *
	 * @param string              $url     URL (already validated).
	 * @param array<string,mixed> $payload Payload.
	 * @param callable|null       $sign    Optional: receives the raw body, returns extra headers (signature).
	 * @return int|\WP_Error
	 */
	public static function post_json( string $url, array $payload, ?callable $sign = null ) {
		$check = self::check( $url, 'URL' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$body    = (string) wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$headers = array(
			'Content-Type' => 'application/json; charset=utf-8',
			'User-Agent'   => 'InquiryInbox/' . INQUIRY_INBOX_VERSION . '; ' . home_url( '/' ),
		);
		if ( $sign ) {
			// The signer sees the exact bytes that are sent.
			$headers = array_merge( $headers, (array) $sign( $body ) );
		}
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$detail = wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) );
			/* translators: 1: HTTP status code, 2: response excerpt */
			return new \WP_Error( 'inquiry_inbox_http_status', sprintf( __( 'The service answered with HTTP %1$d. %2$s', 'icode-inquiry-inbox' ), $code, mb_substr( $detail, 0, 160 ) ) );
		}
		return $code;
	}
}
