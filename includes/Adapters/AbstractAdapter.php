<?php
/**
 * Base adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers for adapters.
 */
abstract class AbstractAdapter implements AdapterInterface {

	/**
	 * Capture callback set in register().
	 *
	 * @var callable|null
	 */
	protected $capture = null;

	/**
	 * Field types that never carry inquiry data.
	 *
	 * @var string[]
	 */
	protected array $skip_types = array( 'submit', 'captcha', 'captchac', 'captchar', 'quiz', 'recaptcha', 'recaptcha_v3', 'turnstile', 'hcaptcha', 'cloudflare', 'html', 'divider', 'pagebreak', 'page_break', 'page-break', 'section', 'content', 'entry-preview', 'layout', 'honeypot', 'password', 'hidden_honeypot', 'step', 'hr', 'spam', 'akismet', 'captcha_v3', 'signature', 'file', 'file-upload', 'upload', 'fileupload', 'mf-file-upload', 'mf-recaptcha', 'mf-simple-captcha', 'mf-signature', 'custom_html', 'save', 'button', 'nf_submit', 'calc', 'repeater', 'payment', 'stripe', 'paypal' );

	/**
	 * Number of submissions adapters saw in this request (read by the email fallback).
	 *
	 * @var int
	 */
	public static int $dispatched = 0;

	/**
	 * Number of times an adapter hook fired in this request, including submissions an adapter
	 * deliberately skipped (drafts, previews, switched-off forms). The missed-capture detection
	 * and the email fallback only act when this is 0.
	 *
	 * @var int
	 */
	public static int $seen = 0;

	/**
	 * Marks that the plugin's submission hook reached this adapter.
	 */
	protected function seen(): void {
		++self::$seen;
	}

	/**
	 * Maps a plugin field type to the generic types FieldMapper understands
	 * (email, phone, name, textarea, date, number, select, consent, text).
	 *
	 * @param string $type Plugin field type.
	 */
	protected function generic_type( string $type ): string {
		$t   = strtolower( $type );
		$map = array(
			'email'               => 'email',
			'input_email'         => 'email',
			'mf-email'            => 'email',
			'tel'                 => 'phone',
			'phone'               => 'phone',
			'phone_number'        => 'phone',
			'input_phone'         => 'phone',
			'mf-telephone'        => 'phone',
			'mf-mobile'           => 'phone',
			'name'                => 'name',
			'input_name'          => 'name',
			'mf-listing-fname'    => 'text',
			'textarea'            => 'textarea',
			'input_textarea'      => 'textarea',
			'paragraph'           => 'textarea',
			'mf-textarea'         => 'textarea',
			'message'             => 'textarea',
			'date'                => 'date',
			'datetime'            => 'date',
			'date-time'           => 'date',
			'date_time'           => 'date',
			'input_date'          => 'date',
			'datepicker'          => 'date',
			'mf-date'             => 'date',
			'number'              => 'number',
			'input_number'        => 'number',
			'mf-number'           => 'number',
			'quantity'            => 'number',
			'slider'              => 'number',
			'range'               => 'number',
			'rating'              => 'number',
			'select'              => 'select',
			'dropdown'            => 'select',
			'listselect'          => 'select',
			'input_select'        => 'select',
			'mf-select'           => 'select',
			'radio'               => 'select',
			'listradio'           => 'select',
			'input_radio'         => 'select',
			'mf-radio'            => 'select',
			'checkbox'            => 'select',
			'listcheckbox'        => 'select',
			'input_checkbox'      => 'select',
			'mf-checkbox'         => 'select',
			'gdpr'                => 'consent',
			'gdpr-checkbox'       => 'consent',
			'gdpr_agreement'      => 'consent',
			'consent'             => 'consent',
			'privacy'             => 'consent',
			'mf-gdpr-consent'     => 'consent',
			'terms_and_condition' => 'consent',
		);
		return $map[ $t ] ?? 'text';
	}

	/**
	 * Converts a date in a known display format to Y-m-d, so day and month are never swapped.
	 * Understands moment-style (DD/MM/YYYY, MM-DD-YYYY, YYYY-MM-DD) and PHP-style (d.m.Y, m/d/Y).
	 * Unknown formats are returned unchanged for FieldMapper to parse.
	 *
	 * @param string $value  Date as submitted.
	 * @param string $format Display format of the field.
	 */
	protected function date_to_ymd( string $value, string $format ): string {
		$value = trim( $value );
		if ( '' === $value || preg_match( '/^\d{4}-\d{2}-\d{2}/', $value ) ) {
			return $value;
		}
		$f     = strtoupper( str_replace( array( 'yyyy', 'yy' ), array( 'Y', 'Y' ), $format ) );
		$f     = str_replace( array( 'YYYY', 'DD', 'MM', 'J', 'N' ), array( 'Y', 'D', 'M', 'D', 'M' ), $f );
		$order = preg_replace( '/[^DMY]/', '', $f );
		if ( '' === $format || 'DEFAULT' === strtoupper( $format ) ) {
			$order = preg_replace( '/[^DMY]/', '', strtoupper( str_replace( array( 'j', 'n', 'm', 'd' ), array( 'D', 'M', 'M', 'D' ), \InquiryInbox\Support\Dates::date_format() ) ) );
		}
		$parts = preg_split( '/\D+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		if ( 3 !== strlen( (string) $order ) || 3 !== count( (array) $parts ) ) {
			return $value;
		}
		$p = array_combine( str_split( (string) $order ), array_map( 'intval', $parts ) );
		if ( ! isset( $p['D'], $p['M'], $p['Y'] ) || ! checkdate( $p['M'], $p['D'], $p['Y'] < 100 ? 2000 + $p['Y'] : $p['Y'] ) ) {
			return $value;
		}
		return sprintf( '%04d-%02d-%02d', $p['Y'] < 100 ? 2000 + $p['Y'] : $p['Y'], $p['M'], $p['D'] );
	}

	/**
	 * Forms stored as posts of one post type (id, title).
	 *
	 * @param string $post_type Post type.
	 * @return array<int,array{id:string,name:string}>
	 */
	protected function forms_from_posts( string $post_type ): array {
		$posts = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'private', 'draft' ),
				'numberposts'      => 200,  // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- settings list, bounded.
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		return array_map(
			static fn( $p ) => array(
				'id'   => (string) $p->ID,
				'name' => '' !== $p->post_title ? $p->post_title : '#' . $p->ID,
			),
			$posts
		);
	}

	/**
	 * Whether a field of this type should be skipped.
	 *
	 * @param string $type Field type.
	 */
	protected function skip_type( string $type ): bool {
		return in_array( strtolower( $type ), $this->skip_types, true );
	}

	/**
	 * Logs an adapter error in debug mode only; the form submission always continues.
	 *
	 * @param \Throwable $e Error.
	 */
	protected function log( \Throwable $e ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Inquiry Inbox (' . $this->id() . '): ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Runs the capture callback; never lets an exception break the form submission.
	 *
	 * @param \InquiryInbox\Capture\Submission $submission Submission.
	 */
	protected function dispatch( $submission ): void {
		// Any adapter seeing a submission means the email fallback must not capture it again.
		++self::$dispatched;
		if ( ! $this->capture ) {
			return;
		}
		try {
			call_user_func( $this->capture, $submission );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Inquiry Inbox capture failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}
