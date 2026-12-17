<?php
/**
 * Fluent Forms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Fluent Forms submissions via `fluentform/submission_inserted` ($insert_id, $form_data, $form).
 * Fluent Forms fires it after validation, once the entry is stored (SubmissionHandlerService).
 * Honeypot and failed captchas stop the submission before; Akismet/CleanTalk can store the entry
 * with status "spam" and still continue, so the stored status is checked.
 */
class FluentFormsAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'fluentforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Fluent Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' ) || function_exists( 'wpFluentForm' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'fluentform/submission_inserted', array( $this, 'handle' ), 20, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, type FROM %i ORDER BY title LIMIT 200', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map(
			static fn( $r ) => array(
				'id'   => (string) $r['id'],
				'name' => (string) $r['title'],
				'type' => 'form' === $r['type'] ? '' : (string) $r['type'],
			),
			(array) $rows
		);
	}

	/**
	 * Hook callback.
	 *
	 * @param int                 $insert_id Submission ID.
	 * @param array<string,mixed> $form_data Submitted values by field name.
	 * @param object              $form      Form model.
	 */
	public function handle( $insert_id, $form_data = array(), $form = null ): void {
		$this->seen();
		try {
			if ( ! is_object( $form ) || ! is_array( $form_data ) ) {
				return;
			}
			$inputs = array();
			if ( class_exists( '\FluentForm\App\Modules\Form\FormFieldsParser' ) ) {
				$inputs = (array) \FluentForm\App\Modules\Form\FormFieldsParser::getInputs( $form, array( 'element', 'label', 'admin_label' ) );
			}

			$fields = array();
			foreach ( $form_data as $name => $value ) {
				$name = (string) $name;
				if ( '' === $name || '_' === $name[0] || 0 === strpos( $name, 'fluentform_' ) || in_array( $name, array( 'g-recaptcha-response', 'h-captcha-response', 'cf-turnstile-response', '__fluent_form_embded_post_id', 'ff_ct_form_load_time', 'ct_bot_detector_event_token' ), true ) ) {
					continue;
				}
				$info    = (array) ( $inputs[ $name ] ?? array() );
				$element = (string) ( $info['element'] ?? '' );
				if ( '' !== $element && $this->skip_type( $element ) ) {
					continue;
				}
				$label = (string) ( $info['label'] ?? '' );
				if ( '' === $label ) {
					$label = (string) ( $info['admin_label'] ?? $name );
				}
				$meta = array();
				if ( 'input_name' === $element && is_array( $value ) ) {
					$meta['first'] = (string) ( $value['first_name'] ?? '' );
					$meta['last']  = (string) ( $value['last_name'] ?? '' );
					$value         = trim( implode( ' ', array_filter( array( $value['first_name'] ?? '', $value['middle_name'] ?? '', $value['last_name'] ?? '' ), 'strlen' ) ) );
				}
				$fields[] = array(
					'key'   => $name,
					'label' => $label,
					'type'  => '' !== $element ? $this->generic_type( $element ) : 'text',
					'value' => $value,
					'meta'  => $meta,
				);
			}

			$s            = new Submission( $this->id(), (string) $form->id, (string) ( $form->title ?? '' ), $fields );
			$s->entry_id  = (string) $insert_id;
			$s->form_type = 'form' === ( $form->type ?? 'form' ) ? '' : (string) $form->type;
			if ( 'spam' === $this->status( (int) $insert_id ) ) {
				$s->plugin_spam = 'fluentforms';
			}
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Stored status of the submission ("unread", "read", "spam", …).
	 *
	 * @param int $id Submission ID.
	 */
	private function status( int $id ): string {
		global $wpdb;
		if ( ! $id ) {
			return '';
		}
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}fluentform_submissions WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
