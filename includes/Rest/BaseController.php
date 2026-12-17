<?php
/**
 * Shared REST helpers.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Rest;

use InquiryInbox\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Permission callbacks for the inquiry-inbox/v1 namespace.
 *
 * Cookie-authenticated requests must carry the wp_rest nonce (X-WP-Nonce, sent automatically
 * by @wordpress/api-fetch); without it WordPress treats the request as logged out and every
 * capability check below fails.
 */
abstract class BaseController {

	public const NAMESPACE = 'inquiry-inbox/v1';

	/**
	 * Registers routes.
	 */
	abstract public function register_routes(): void;

	/**
	 * Can view inquiries.
	 */
	public function can_view(): bool {
		return current_user_can( Capabilities::VIEW );
	}

	/**
	 * Can change inquiries.
	 */
	public function can_manage(): bool {
		return current_user_can( Capabilities::MANAGE );
	}

	/**
	 * Can change settings.
	 */
	public function can_manage_settings(): bool {
		return current_user_can( Capabilities::SETTINGS );
	}

	/**
	 * Standard "not found" error.
	 */
	protected function not_found(): \WP_Error {
		return new \WP_Error( 'inquiry_inbox_not_found', __( 'Inquiry not found.', 'icode-inquiry-inbox' ), array( 'status' => 404 ) );
	}

	/**
	 * Common ID arg.
	 *
	 * @return array<string,mixed>
	 */
	protected function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}
}
