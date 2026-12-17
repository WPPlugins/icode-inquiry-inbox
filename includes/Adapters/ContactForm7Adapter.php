<?php
/**
 * Contact Form 7 adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures CF7 submissions via wpcf7_before_send_mail.
 */
class ContactForm7Adapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'cf7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Contact Form 7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'WPCF7_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		// Late priority so we can respect $abort set by other plugins.
		add_action( 'wpcf7_before_send_mail', array( $this, 'handle' ), 99, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		return $this->forms_from_posts( 'wpcf7_contact_form' );
	}

	/**
	 * Hook callback.
	 *
	 * @param \WPCF7_ContactForm $contact_form Form.
	 * @param bool               $abort        Whether sending was aborted.
	 * @param \WPCF7_Submission  $submission   Submission (CF7 5.2+).
	 */
	public function handle( $contact_form, $abort = false, $submission = null ): void {
		$this->seen();
		if ( $abort || ! is_object( $contact_form ) ) {
			return;
		}
		if ( ! $submission && class_exists( '\WPCF7_Submission' ) ) {
			$submission = \WPCF7_Submission::get_instance();
		}
		if ( ! $submission ) {
			return;
		}

		$posted = (array) $submission->get_posted_data();
		$labels = $this->extract_labels( (string) $contact_form->prop( 'form' ) );
		$fields = array();

		foreach ( $contact_form->scan_form_tags() as $tag ) {
			$name = (string) $tag->name;
			$type = (string) $tag->basetype;
			if ( '' === $name || $this->skip_type( $type ) || 'file' === $type || ! array_key_exists( $name, $posted ) ) {
				continue;
			}
			$fields[] = array(
				'key'   => $name,
				'label' => $labels[ $name ] ?? '',
				'type'  => $this->map_type( $type ),
				'value' => $posted[ $name ],
			);
		}

		$this->dispatch( new Submission( $this->id(), (string) $contact_form->id(), (string) $contact_form->title(), $fields ) );
	}

	/**
	 * Maps CF7 types to generic types used by FieldMapper.
	 *
	 * @param string $type CF7 basetype.
	 */
	private function map_type( string $type ): string {
		$map = array(
			'tel'        => 'phone',
			'acceptance' => 'consent',
		);
		return $map[ $type ] ?? $type;
	}

	/**
	 * Reads label text around tags, e.g. "<label> Anreise [date anreise] </label>".
	 *
	 * @param string $form CF7 form template.
	 * @return array<string,string> Field name => label.
	 */
	private function extract_labels( string $form ): array {
		$labels = array();
		if ( ! preg_match_all( '#<label[^>]*>(.*?)</label>#is', $form, $matches ) ) {
			return $labels;
		}
		foreach ( $matches[1] as $inner ) {
			if ( ! preg_match( '/\[[a-z_]+\*?\s+([A-Za-z0-9_-]+)/', $inner, $tag ) ) {
				continue;
			}
			$text = trim( wp_strip_all_tags( (string) preg_replace( '/\[[^\]]*\]/', ' ', $inner ) ) );
			$text = trim( (string) preg_replace( '/\s+/', ' ', $text ), " \t\n\r\0\x0B*:" );
			if ( '' !== $text ) {
				$labels[ $tag[1] ] = $text;
			}
		}
		return $labels;
	}
}
