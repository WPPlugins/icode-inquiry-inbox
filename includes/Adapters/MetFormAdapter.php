<?php
/**
 * MetForm adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures MetForm submissions via `metform_after_store_form_data`
 * ($form_id, $form_data, $form_settings, $attributes). MetForm fires it after validation, reCAPTCHA
 * and captcha checks, once the entry was stored (or skipped when "store entries" is off)
 * (core/entries/action.php). Field labels and types come from MetForm's own field map.
 */
class MetFormAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * Request keys that are not fields.
	 */
	private const INTERNAL = array( 'action', 'id', 'form_nonce', 'hidden-fields', 'g-recaptcha-response', 'g-recaptcha-response-v3', 'mf-captcha-challenge', 'mf-signature', 'form_id', 'entry_id', 'mf_id', 'mf_form_name', 'mf-page-id', '_wpnonce' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'metform';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'MetForm';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'METFORM_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'metform_after_store_form_data', array( $this, 'handle' ), 20, 4 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		return $this->forms_from_posts( 'metform-form' );
	}

	/**
	 * Hook callback.
	 *
	 * @param int                 $form_id       Form ID.
	 * @param array<string,mixed> $form_data     Submitted data.
	 * @param array<string,mixed> $form_settings Form settings.
	 * @param array<string,mixed> $attributes    Extra info.
	 */
	public function handle( $form_id, $form_data = array(), $form_settings = array(), $attributes = array() ): void {
		$this->seen();
		unset( $attributes );
		try {
			if ( ! is_array( $form_data ) ) {
				return;
			}
			$map = $this->field_map( (int) $form_id );

			$fields = array();
			foreach ( $form_data as $name => $value ) {
				$name = (string) $name;
				if ( '' === $name || in_array( $name, self::INTERNAL, true ) || '_' === $name[0] ) {
					continue;
				}
				$info   = $map[ $name ] ?? null;
				$widget = is_object( $info ) ? str_replace( '[]', '', (string) ( $info->widgetType ?? '' ) ) : '';  // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- MetForm property.
				if ( '' !== $widget && $this->skip_type( $widget ) ) {
					continue;
				}
				$label = is_object( $info ) && ! empty( $info->mf_input_label ) ? (string) $info->mf_input_label : $name;
				$type  = '' !== $widget ? $this->generic_type( $widget ) : $this->generic_type( $name );
				if ( 'date' === $type && is_string( $value ) && false !== strpos( $value, ' to ' ) ) {
					list( $from, $to ) = array_map( 'trim', explode( ' to ', $value, 2 ) );
					$fields[]          = $this->row( $name . '_from', $label . ' (from)', 'date', $from );
					$fields[]          = $this->row( $name . '_to', $label . ' (to)', 'date', $to );
					continue;
				}
				$fields[] = $this->row( $name, wp_strip_all_tags( $label ), $type, $value );
			}

			$s = new Submission( $this->id(), (string) (int) $form_id, (string) get_the_title( (int) $form_id ), $fields );
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * MetForm's field map: input name => settings object (widgetType, mf_input_label).
	 *
	 * @param int $form_id Form ID.
	 * @return array<string,object>
	 */
	private function field_map( int $form_id ): array {
		if ( ! class_exists( '\MetForm\Core\Entries\Action' ) ) {
			return array();
		}
		try {
			$map = \MetForm\Core\Entries\Action::instance()->get_fields( $form_id );
			return is_array( $map ) ? $map : array();
		} catch ( \Throwable $e ) {
			return array();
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
	private function row( string $key, string $label, string $type, $value ): array {
		return array(
			'key'   => $key,
			'label' => $label,
			'type'  => $type,
			'value' => $value,
			'meta'  => array(),
		);
	}
}
