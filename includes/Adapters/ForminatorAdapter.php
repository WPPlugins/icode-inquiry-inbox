<?php
/**
 * Forminator adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Forminator form entries via `forminator_custom_form_submit_before_set_fields`
 * ($entry, $form_id, $field_data_array). Forminator fires it after validation, once the entry
 * row exists (front-action.php, save_entry_fields). A failed honeypot never gets there; entries
 * flagged by Akismet/reCAPTCHA have `status = spam`. Drafts and abandoned forms are skipped.
 */
class ForminatorAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'forminator';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Forminator';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'FORMINATOR_VERSION' ) || class_exists( '\Forminator' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'forminator_custom_form_submit_before_set_fields', array( $this, 'handle' ), 20, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		$out = array();
		foreach ( $this->forms_from_posts( 'forminator_forms' ) as $f ) {
			$out[] = array(
				'id'   => $f['id'],
				'name' => $this->form_name( (int) $f['id'], $f['name'] ),
				'type' => $this->form_type( (int) $f['id'] ),
			);
		}
		return $out;
	}

	/**
	 * Hook callback.
	 *
	 * @param object                         $entry      Forminator_Form_Entry_Model.
	 * @param int                            $form_id    Form ID.
	 * @param array<int,array<string,mixed>> $field_data Field data array.
	 */
	public function handle( $entry, $form_id = 0, $field_data = array() ): void {
		$this->seen();
		try {
			if ( ! is_object( $entry ) || ! is_array( $field_data ) ) {
				return;
			}
			$status = (string) ( $entry->status ?? '' );
			if ( in_array( $status, array( 'draft', 'abandoned' ), true ) || 'quizzes' === ( $entry->entry_type ?? '' ) ) {
				return;
			}

			$fields = array();
			foreach ( $field_data as $item ) {
				if ( ! is_array( $item ) || empty( $item['name'] ) || '_' === substr( (string) $item['name'], 0, 1 ) ) {
					continue;
				}
				$name  = (string) $item['name'];
				$array = is_array( $item['field_array'] ?? null ) ? $item['field_array'] : array();
				$type  = (string) ( $item['field_type'] ?? ( $array['type'] ?? strtok( $name, '-' ) ) );
				if ( $this->skip_type( $type ) || in_array( $type, array( 'postdata', 'upload', 'stripe', 'paypal', 'captcha', 'password', 'section', 'page-break' ), true ) ) {
					continue;
				}
				$value = $item['value'] ?? '';
				$meta  = array();
				if ( 'name' === $type && is_array( $value ) ) {
					$meta['first'] = (string) ( $value['first-name'] ?? '' );
					$meta['last']  = (string) ( $value['last-name'] ?? '' );
					$value         = trim( implode( ' ', array_filter( array( $value['first-name'] ?? '', $value['middle-name'] ?? '', $value['last-name'] ?? '' ), 'strlen' ) ) );
				}
				if ( 'date' === $type && is_array( $value ) ) {
					$value = $this->date_from_parts( $value );
				}
				$fields[] = array(
					'key'   => $name,
					'label' => (string) ( $array['field_label'] ?? $name ),
					'type'  => $this->generic_type( $type ),
					'value' => $value,
					'meta'  => $meta,
				);
			}

			$form_id      = (int) ( $form_id ? $form_id : ( $entry->form_id ?? 0 ) );
			$s            = new Submission( $this->id(), (string) $form_id, $this->form_name( $form_id ), $fields );
			$s->entry_id  = (string) ( $entry->entry_id ?? '' );
			$s->form_type = $this->form_type( $form_id );
			if ( 'spam' === $status || ! empty( $entry->is_spam ) ) {
				$s->plugin_spam = 'forminator';
			}
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Date fields with separate day/month/year inputs.
	 *
	 * @param array<string,mixed> $v Parts.
	 */
	private function date_from_parts( array $v ): string {
		$y = (int) ( $v['year'] ?? 0 );
		$m = (int) ( $v['month'] ?? 0 );
		$d = (int) ( $v['day'] ?? 0 );
		if ( $y && $m && $d ) {
			return sprintf( '%04d-%02d-%02d', $y, $m, $d );
		}
		return (string) ( $v['date'] ?? implode( ' ', array_map( 'strval', $v ) ) );
	}

	/**
	 * Form settings.
	 *
	 * @param int $form_id Form ID.
	 * @return array<string,mixed>
	 */
	private function settings( int $form_id ): array {
		if ( ! class_exists( '\Forminator_Base_Form_Model' ) || ! $form_id ) {
			return array();
		}
		$model = \Forminator_Base_Form_Model::get_model( $form_id );
		return is_object( $model ) && is_array( $model->settings ?? null ) ? $model->settings : array();
	}

	/**
	 * Form name.
	 *
	 * @param int    $form_id  Form ID.
	 * @param string $fallback Fallback name.
	 */
	private function form_name( int $form_id, string $fallback = '' ): string {
		$s = $this->settings( $form_id );
		if ( ! empty( $s['formName'] ) ) {
			return (string) $s['formName'];
		}
		$title = get_the_title( $form_id );
		return '' !== $title ? $title : $fallback;
	}

	/**
	 * Form type: "login" and "registration" forms are not inquiries.
	 *
	 * @param int $form_id Form ID.
	 */
	private function form_type( int $form_id ): string {
		$type = (string) ( $this->settings( $form_id )['form-type'] ?? '' );
		return in_array( $type, array( 'login', 'registration' ), true ) ? $type : '';
	}
}
