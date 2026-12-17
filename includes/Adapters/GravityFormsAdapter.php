<?php
/**
 * Gravity Forms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Gravity Forms entries via `gform_after_submission` ($entry, $form), which Gravity Forms
 * fires after validation and after the entry was saved. Entries Gravity Forms marked as spam
 * (honeypot, Akismet, reCAPTCHA add-ons) have `status = spam`.
 */
class GravityFormsAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'gravityforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Gravity Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( '\GFForms' ) || class_exists( '\GFAPI' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'gform_after_submission', array( $this, 'handle' ), 20, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		if ( ! class_exists( '\GFAPI' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) \GFAPI::get_forms() as $form ) {
			$out[] = array(
				'id'   => (string) ( $form['id'] ?? '' ),
				'name' => (string) ( $form['title'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Hook callback.
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @param array<string,mixed> $form  Form.
	 */
	public function handle( $entry, $form ): void {
		$this->seen();
		try {
			if ( ! is_array( $entry ) || ! is_array( $form ) ) {
				return;
			}
			$fields = array();
			foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
				$type = (string) $this->prop( $field, 'type' );
				if ( '' === $type || $this->skip_type( $type ) || in_array( $type, array( 'page', 'fileupload', 'post_image' ), true ) ) {
					continue;
				}
				$fid   = (string) $this->prop( $field, 'id' );
				$label = (string) ( $this->prop( $field, 'adminLabel' ) ? $this->prop( $field, 'adminLabel' ) : $this->prop( $field, 'label' ) );
				$meta  = array();
				// Dates are stored as Y-m-d; the export value would use the field's display format.
				$value = 'date' === $type ? (string) ( $entry[ $fid ] ?? '' ) : $this->value( $field, $entry, $fid );
				if ( 'name' === $type ) {
					$meta['first'] = (string) ( $entry[ $fid . '.3' ] ?? '' );
					$meta['last']  = (string) ( $entry[ $fid . '.6' ] ?? '' );
				}
				$fields[] = array(
					'key'   => 'input_' . $fid,
					'label' => $label,
					'type'  => $this->generic_type( 'date' === $type ? 'date' : $type ),
					'value' => $value,
					'meta'  => $meta,
				);
			}

			$s           = new Submission( $this->id(), (string) ( $form['id'] ?? '' ), (string) ( $form['title'] ?? '' ), $fields );
			$s->entry_id = (string) ( $entry['id'] ?? '' );
			if ( 'spam' === ( $entry['status'] ?? '' ) ) {
				$s->plugin_spam = 'gravityforms';
			}
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Field property for GF_Field objects and plain arrays.
	 *
	 * @param mixed  $field Field.
	 * @param string $key   Property.
	 * @return mixed
	 */
	private function prop( $field, string $key ) {
		if ( is_object( $field ) ) {
			return $field->$key ?? null;
		}
		return is_array( $field ) ? ( $field[ $key ] ?? null ) : null;
	}

	/**
	 * Field value, joining multi-input fields (name, address, checkboxes).
	 *
	 * @param mixed               $field Field.
	 * @param array<string,mixed> $entry Entry.
	 * @param string              $fid   Field ID.
	 */
	private function value( $field, array $entry, string $fid ): string {
		if ( is_object( $field ) && method_exists( $field, 'get_value_export' ) ) {
			return (string) $field->get_value_export( $entry, $fid, true );
		}
		$inputs = (array) $this->prop( $field, 'inputs' );
		if ( $inputs ) {
			$parts = array();
			foreach ( $inputs as $input ) {
				$v = $entry[ (string) ( $input['id'] ?? '' ) ] ?? '';
				if ( '' !== (string) $v ) {
					$parts[] = (string) $v;
				}
			}
			return implode( ' ', $parts );
		}
		return (string) ( $entry[ $fid ] ?? '' );
	}
}
