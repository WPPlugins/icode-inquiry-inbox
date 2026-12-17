<?php
/**
 * WPForms adapter (Lite and Pro).
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures WPForms submissions via wpforms_process_complete.
 */
class WPFormsAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'wpforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WPForms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'wpforms_process_complete', array( $this, 'handle' ), 20, 4 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		return $this->forms_from_posts( 'wpforms' );
	}

	/**
	 * Hook callback.
	 *
	 * @param array<int|string,array<string,mixed>> $fields    Processed fields.
	 * @param array<string,mixed>                   $entry     Raw entry.
	 * @param array<string,mixed>                   $form_data Form data.
	 * @param int                                   $entry_id  Entry ID (0 in Lite).
	 */
	public function handle( $fields, $entry = array(), $form_data = array(), $entry_id = 0 ): void {
		$this->seen();
		unset( $entry, $entry_id );
		$out = array();

		foreach ( (array) $fields as $field_id => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = (string) ( $field['type'] ?? 'text' );
			if ( $this->skip_type( $type ) ) {
				continue;
			}
			$meta = array();
			if ( 'date-time' === $type && ! empty( $field['unix'] ) ) {
				$meta['unix'] = (int) $field['unix'];
			}
			if ( 'name' === $type ) {
				$meta['first'] = (string) ( $field['first'] ?? '' );
				$meta['last']  = (string) ( $field['last'] ?? '' );
			}
			$out[] = array(
				'key'   => 'field_' . $field_id,
				'label' => (string) ( $field['name'] ?? '' ),
				'type'  => $this->map_type( $type ),
				'value' => $field['value'] ?? '',
				'meta'  => $meta,
			);
		}

		$form_id   = (string) ( $form_data['id'] ?? '' );
		$form_name = (string) ( $form_data['settings']['form_title'] ?? '' );

		$this->dispatch( new Submission( $this->id(), $form_id, $form_name, $out ) );
	}

	/**
	 * Maps WPForms types to generic types.
	 *
	 * @param string $type WPForms field type.
	 */
	private function map_type( string $type ): string {
		$map = array(
			'date-time'      => 'date',
			'number-slider'  => 'number',
			'gdpr-checkbox'  => 'consent',
			'payment-select' => 'select',
		);
		return $map[ $type ] ?? $type;
	}
}
