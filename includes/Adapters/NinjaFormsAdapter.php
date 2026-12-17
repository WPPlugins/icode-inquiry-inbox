<?php
/**
 * Ninja Forms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Ninja Forms submissions via `ninja_forms_after_submission` ($form_data). Ninja Forms fires
 * it after field validation and after all actions ran (AJAX/Controllers/Submission.php). Errors from
 * validation, the honeypot, reCAPTCHA or the Akismet action end the request before, so spam never
 * reaches this hook. Preview submissions are skipped.
 */
class NinjaFormsAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'ninjaforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Ninja Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( '\Ninja_Forms' ) || function_exists( 'Ninja_Forms' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'ninja_forms_after_submission', array( $this, 'handle' ), 20, 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		if ( ! function_exists( 'Ninja_Forms' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) Ninja_Forms()->form()->get_forms() as $form ) {
			if ( is_object( $form ) && method_exists( $form, 'get_id' ) ) {
				$out[] = array(
					'id'   => (string) $form->get_id(),
					'name' => (string) $form->get_setting( 'title' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Hook callback.
	 *
	 * @param array<string,mixed> $data Submission data (form_id, settings, fields, extra, actions).
	 */
	public function handle( $data ): void {
		$this->seen();
		try {
			if ( ! is_array( $data ) || ! empty( $data['settings']['is_preview'] ) || ! empty( $data['errors'] ) ) {
				return;
			}
			$fields = array();
			foreach ( (array) ( $data['fields'] ?? array() ) as $id => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$settings = is_array( $field['settings'] ?? null ) ? array_merge( $field['settings'], $field ) : $field;
				$type     = (string) ( $settings['type'] ?? 'textbox' );
				if ( $this->skip_type( $type ) || in_array( $type, array( 'submit', 'hr', 'html', 'spam', 'recaptcha', 'recaptcha_v3', 'hcaptcha', 'turnstile', 'password', 'passwordconfirm', 'file_upload', 'confirm', 'product', 'total', 'shipping', 'creditcard' ), true ) ) {
					continue;
				}
				$key   = (string) ( $settings['key'] ?? $id );
				$value = $settings['value'] ?? '';
				if ( 'date' === $type && is_string( $value ) ) {
					$value = $this->date_to_ymd( $value, (string) ( $settings['date_format'] ?? '' ) );
				}
				$fields[] = array(
					'key'   => $key,
					'label' => (string) ( $settings['admin_label'] ?? '' ) !== '' ? (string) $settings['admin_label'] : (string) ( $settings['label'] ?? $key ),
					'type'  => $this->ninja_type( $type, $key ),
					'value' => $value,
					'meta'  => array(),
				);
			}

			$form_id     = (string) ( $data['form_id'] ?? '' );
			$s           = new Submission( $this->id(), $form_id, (string) ( $data['settings']['title'] ?? '' ), $fields );
			$s->entry_id = (string) ( $data['actions']['save']['sub_id'] ?? '' );
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Ninja field types to generic types.
	 *
	 * @param string $type Ninja type.
	 * @param string $key  Field key.
	 */
	private function ninja_type( string $type, string $key ): string {
		unset( $key );
		$map = array(
			'textbox'         => 'text',
			'firstname'       => 'text',
			'lastname'        => 'text',
			'phone'           => 'phone',
			'email'           => 'email',
			'textarea'        => 'textarea',
			'date'            => 'date',
			'number'          => 'number',
			'starrating'      => 'number',
			'listselect'      => 'select',
			'listradio'       => 'select',
			'listcheckbox'    => 'select',
			'listmultiselect' => 'select',
			'checkbox'        => 'consent',
			'listcountry'     => 'select',
			'liststate'       => 'select',
		);
		return $map[ $type ] ?? $this->generic_type( $type );
	}
}
