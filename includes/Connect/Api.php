<?php
/**
 * Developer API: create inquiries from PHP.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Connect;

defined( 'ABSPATH' ) || exit;

/**
 * Backs inquiry_inbox_capture( array $data ): int|WP_Error and do_action( 'inquiry_inbox_capture', $data ).
 * $data uses the same keys as the inbound webhook (see Payload). Returns the inquiry ID (also
 * for a duplicate: the existing inquiry), 0 when capture is switched off or the inquiry was
 * dropped as spam, or a WP_Error for invalid data.
 */
final class Api {

	/**
	 * Hooks.
	 */
	public static function register_hooks(): void {
		add_action( 'inquiry_inbox_capture', array( self::class, 'capture' ), 10, 1 );
	}

	/**
	 * Creates an inquiry.
	 *
	 * @param mixed $data Payload.
	 * @return int|\WP_Error
	 */
	public static function capture( $data ) {
		$errors = Payload::errors( $data );
		if ( $errors ) {
			return new \WP_Error( 'inquiry_inbox_invalid_inquiry', implode( ' ', $errors ), array( 'errors' => $errors ) );
		}
		$res = self::create( (array) $data, 'api' );
		return (int) ( $res->get_data()['id'] ?? 0 );
	}

	/**
	 * Creates an inquiry from a payload (developer API; also used by the inbound webhook of
	 * Inquiry Inbox Pro). Duplicates of the same client submission within 7 days return the
	 * existing ID.
	 *
	 * @param array<string,mixed> $data   Payload (see Payload).
	 * @param string              $method Capture method, e.g. "api" or "webhook".
	 * @param bool                $demo   Mark as demo inquiry.
	 */
	public static function create( array $data, string $method, bool $demo = false ): \WP_REST_Response {
		$s = Payload::submission( $data, $method );
		if ( '' !== $s->client ) {
			$existing = \InquiryInbox\Capture\CaptureLog::inquiry_for_client( $method, $s->client, 7 * DAY_IN_SECONDS );
			if ( $existing ) {
				return new \WP_REST_Response(
					array(
						'id'        => $existing,
						'duplicate' => true,
					),
					200
				);
			}
		}
		$mark = static fn( $row ) => array( 'is_demo' => 1 ) + $row;
		if ( $demo ) {
			add_filter( 'inquiry_inbox_inquiry_data', $mark );
		}
		$svc = \InquiryInbox\Plugin::instance()->inquiry_service();
		$id  = $svc->capture( $s );
		if ( $demo ) {
			remove_filter( 'inquiry_inbox_inquiry_data', $mark );
		}
		if ( ! $id && $svc->last_duplicate ) {
			return new \WP_REST_Response(
				array(
					'id'        => $svc->last_duplicate,
					'duplicate' => true,
				),
				200
			);
		}
		if ( ! $id ) {
			return new \WP_REST_Response(
				array(
					'id'       => 0,
					'captured' => false,
				),
				202
			);
		}
		return new \WP_REST_Response(
			array(
				'id'        => $id,
				'duplicate' => false,
			),
			201
		);
	}
}
