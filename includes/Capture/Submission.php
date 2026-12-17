<?php
/**
 * Normalised form submission.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Value object every adapter produces. Field values are plain strings.
 */
final class Submission {

	private const MAX_FIELDS      = 100;
	private const MAX_VALUE_CHARS = 10000;

	/**
	 * Form plugin ID, e.g. "cf7".
	 *
	 * @var string
	 */
	public string $form_plugin;

	/**
	 * Form ID within the plugin.
	 *
	 * @var string
	 */
	public string $form_id;

	/**
	 * Human form name.
	 *
	 * @var string
	 */
	public string $form_name;

	/**
	 * Fields: list of [key, label, type, value, meta].
	 *
	 * @var array<int,array{key:string,label:string,type:string,value:string,meta:array<string,mixed>}>
	 */
	public array $fields = array();

	/**
	 * Spam verdict of the form plugin itself (e.g. "akismet", "honeypot"); empty when not spam.
	 *
	 * @var string
	 */
	public string $plugin_spam = '';

	/**
	 * Form type reported by the form plugin (e.g. "registration", "login"), if any.
	 *
	 * @var string
	 */
	public string $form_type = '';

	/**
	 * Entry ID in the form plugin, if any.
	 *
	 * @var string
	 */
	public string $entry_id = '';

	/**
	 * How the data was obtained: "form" (adapter hook) or "email" (notification email fallback).
	 *
	 * @var string
	 */
	public string $source = 'form';

	/**
	 * Supported form plugin whose adapter missed this submission (set by the missed-capture
	 * detection when the inquiry is saved from the plugin's notification email).
	 *
	 * @var string
	 */
	public string $missed_plugin = '';

	/**
	 * Attribution given directly (inbound webhook, developer API): utm_source, utm_medium,
	 * utm_campaign, referrer, landing_page, gclid. Used instead of the visitor cookie.
	 *
	 * @var array<string,string>|null
	 */
	public ?array $touch = null;

	/**
	 * Client key for idempotency and rate limits (form token, external ID).
	 *
	 * @var string
	 */
	public string $client = '';

	/**
	 * Values for custom inquiry fields given directly (inbound webhook, developer API), key => raw.
	 *
	 * @var array<string,mixed>
	 */
	public array $custom = array();

	/**
	 * Constructor.
	 *
	 * @param string                         $form_plugin Plugin ID.
	 * @param string                         $form_id     Form ID.
	 * @param string                         $form_name   Form name.
	 * @param array<int,array<string,mixed>> $fields      Raw fields (key, label, type, value, meta).
	 */
	public function __construct( string $form_plugin, string $form_id, string $form_name, array $fields ) {
		$this->form_plugin = sanitize_key( $form_plugin );
		$this->form_id     = substr( sanitize_text_field( $form_id ), 0, 64 );
		$this->form_name   = mb_substr( \InquiryInbox\Support\Text::plain( sanitize_text_field( $form_name ) ), 0, 191 );

		foreach ( array_slice( $fields, 0, self::MAX_FIELDS ) as $field ) {
			$value = $field['value'] ?? '';
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_filter( array_map( 'strval', self::flatten( $value ) ), 'strlen' ) );
			}
			$value = sanitize_textarea_field( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			$this->fields[] = array(
				'key'   => substr( sanitize_text_field( (string) ( $field['key'] ?? '' ) ), 0, 100 ),
				'label' => mb_substr( \InquiryInbox\Support\Text::plain( sanitize_text_field( (string) ( $field['label'] ?? '' ) ) ), 0, 191 ),
				'type'  => sanitize_key( (string) ( $field['type'] ?? 'text' ) ),
				'value' => mb_substr( $value, 0, self::MAX_VALUE_CHARS ),
				'meta'  => is_array( $field['meta'] ?? null ) ? $field['meta'] : array(),
			);
		}
	}

	/**
	 * Fields without internal meta, for storage as JSON.
	 *
	 * @return array<int,array{key:string,label:string,type:string,value:string}>
	 */
	public function fields_for_storage(): array {
		return array_map(
			static fn( $f ) => array(
				'key'   => $f['key'],
				'label' => $f['label'],
				'type'  => $f['type'],
				'value' => $f['value'],
			),
			$this->fields
		);
	}

	/**
	 * Flattens nested arrays.
	 *
	 * @param array<mixed> $value Value.
	 * @return array<int,mixed>
	 */
	private static function flatten( array $value ): array {
		$out = array();
		array_walk_recursive(
			$value,
			static function ( $v ) use ( &$out ) {
				if ( is_scalar( $v ) ) {
					$out[] = $v;
				}
			}
		);
		return $out;
	}
}
