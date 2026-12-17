<?php
/**
 * Everest Forms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Everest Forms submissions via `everest_forms_process_complete`
 * ($form_fields, $entry, $form_data, $entry_id). Everest Forms fires it after validation, after the
 * entry was saved and the emails were sent (class-evf-form-task.php). A triggered honeypot returns
 * before; Akismet/CleanTalk can let the entry through with `evf_spam_status = spam`.
 */
class EverestFormsAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'everestforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Everest Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'EVF_PLUGIN_FILE' ) || class_exists( '\EverestForms' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'everest_forms_process_complete', array( $this, 'handle' ), 20, 4 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		return $this->forms_from_posts( 'everest_form' );
	}

	/**
	 * Hook callback.
	 *
	 * @param array<int|string,array<string,mixed>> $form_fields Processed fields.
	 * @param array<string,mixed>                   $entry       Raw entry.
	 * @param array<string,mixed>                   $form_data   Form data.
	 * @param int                                   $entry_id    Entry ID.
	 */
	public function handle( $form_fields, $entry = array(), $form_data = array(), $entry_id = 0 ): void {
		$this->seen();
		try {
			if ( ! is_array( $form_fields ) || ! is_array( $form_data ) ) {
				return;
			}
			$fields = array();
			foreach ( $form_fields as $id => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$type = (string) ( $field['type'] ?? 'text' );
				if ( $this->skip_type( $type ) || in_array( $type, array( 'title', 'divider', 'html', 'captcha', 'recaptcha', 'hcaptcha', 'turnstile', 'password', 'file-upload', 'image-upload', 'signature', 'private-note', 'progress', 'reset', 'credit-card' ), true ) || 0 === strpos( $type, 'payment-' ) ) {
					continue;
				}
				$label = (string) ( $field['name'] ?? $id );
				$key   = (string) ( $field['meta_key'] ?? $id );
				$value = $field['value'] ?? '';
				if ( 'date-time' === $type && is_string( $value ) ) {
					$format = (string) ( $form_data['form_fields'][ $id ]['date_format'] ?? 'Y-m-d' );
					if ( false !== strpos( $value, ' to ' ) ) {
						list( $from, $to ) = array_map( 'trim', explode( ' to ', $value, 2 ) );
						$fields[]          = $this->field( $key . '_from', $label . ' (from)', 'date', $this->date_to_ymd( $from, $format ) );
						$fields[]          = $this->field( $key . '_to', $label . ' (to)', 'date', $this->date_to_ymd( $to, $format ) );
						continue;
					}
					$value = $this->date_to_ymd( $value, $format );
				}
				$fields[] = $this->field( $key, $label, $this->evf_type( $type ), $value );
			}

			$s           = new Submission( $this->id(), (string) ( $form_data['id'] ?? '' ), (string) ( $form_data['settings']['form_title'] ?? '' ), $fields );
			$s->entry_id = (string) $entry_id;
			if ( 'spam' === ( is_array( $entry ) ? ( $entry['evf_spam_status'] ?? '' ) : '' ) ) {
				$s->plugin_spam = 'everestforms';
			}
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Field row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $type  Generic type.
	 * @param mixed  $value Value.
	 * @return array<string,mixed>
	 */
	private function field( string $key, string $label, string $type, $value ): array {
		return array(
			'key'   => $key,
			'label' => $label,
			'type'  => $type,
			'value' => $value,
			'meta'  => array(),
		);
	}

	/**
	 * Everest field types to generic types.
	 *
	 * @param string $type Field type.
	 */
	private function evf_type( string $type ): string {
		$map = array(
			'first-name'     => 'text',
			'last-name'      => 'text',
			'date-time'      => 'date',
			'range-slider'   => 'number',
			'privacy-policy' => 'consent',
		);
		return $map[ $type ] ?? $this->generic_type( $type );
	}
}
