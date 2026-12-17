<?php
/**
 * SureForms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures SureForms submissions via `srfm_submission_accepted` ($entry_id, $form_id, $form_data),
 * which SureForms fires once a submission passed validation, the honeypot and captchas, on both the
 * stored-entry path and the "do not store entries" path (inc/form-submit.php, since 2.12.9).
 * Field keys look like `srfm-{type}-{block}-lbl-{base64 label}-{slug}`.
 */
class SureFormsAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'sureforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'SureForms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'SRFM_VER' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'srfm_submission_accepted', array( $this, 'handle' ), 20, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		return $this->forms_from_posts( defined( 'SRFM_FORMS_POST_TYPE' ) ? (string) SRFM_FORMS_POST_TYPE : 'sureforms_form' );
	}

	/**
	 * Hook callback.
	 *
	 * @param int                 $entry_id  Entry ID (0 when entries are not stored).
	 * @param int                 $form_id   Form ID.
	 * @param array<string,mixed> $form_data Submitted data.
	 */
	public function handle( $entry_id, $form_id = 0, $form_data = array() ): void {
		$this->seen();
		try {
			if ( ! is_array( $form_data ) ) {
				return;
			}
			$fields = array();
			foreach ( $form_data as $key => $value ) {
				$key = (string) $key;
				$pos = strpos( $key, '-lbl-' );
				if ( false === $pos || 0 !== strpos( $key, 'srfm-' ) ) {
					continue;
				}
				$head  = explode( '-', substr( $key, 0, $pos ) );
				$type  = (string) ( $head[1] ?? 'input' );
				$after = substr( $key, $pos + 5 );
				$dash  = strpos( $after, '-' );
				$enc   = false === $dash ? $after : substr( $after, 0, $dash );
				$slug  = false === $dash ? '' : substr( $after, $dash + 1 );
				$label = $this->decode( $enc );
				if ( $this->skip_type( $type ) || in_array( $type, array( 'upload', 'hidden', 'password', 'payment', 'signature' ), true ) ) {
					continue;
				}
				$fields[] = array(
					'key'   => '' !== $slug ? $slug : $key,
					'label' => '' !== $label ? $label : $slug,
					'type'  => $this->srfm_type( $type ),
					'value' => $value,
					'meta'  => array(),
				);
			}
			$form_id     = (int) $form_id;
			$s           = new Submission( $this->id(), (string) $form_id, (string) get_the_title( $form_id ), $fields );
			$s->entry_id = (string) $entry_id;
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Base64 label without padding (SureForms Helper::encode()).
	 *
	 * @param string $enc Encoded label.
	 */
	private function decode( string $enc ): string {
		if ( '' === $enc || preg_match( '#[^A-Za-z0-9+/]#', $enc ) ) {
			return '';
		}
		$pad = strlen( $enc ) % 4;
		$raw = base64_decode( $enc . ( $pad ? str_repeat( '=', 4 - $pad ) : '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return false === $raw ? '' : wp_strip_all_tags( $raw );
	}

	/**
	 * SureForms block types to generic types.
	 *
	 * @param string $type Block type.
	 */
	private function srfm_type( string $type ): string {
		$map = array(
			'input'      => 'text',
			'email'      => 'email',
			'phone'      => 'phone',
			'textarea'   => 'textarea',
			'number'     => 'number',
			'datepicker' => 'date',
			'date'       => 'date',
			'dropdown'   => 'select',
			'multi'      => 'select',
			'checkbox'   => 'select',
			'gdpr'       => 'consent',
			'address'    => 'text',
			'url'        => 'text',
			'rating'     => 'number',
			'slider'     => 'number',
		);
		return $map[ $type ] ?? $this->generic_type( $type );
	}
}
