<?php
/**
 * Elementor Pro Forms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Elementor Pro form submissions via elementor_pro/forms/new_record. Elementor fires
 * this hook only for submissions that passed its own validation (required fields, reCAPTCHA,
 * honeypot), before its actions (email, webhook …) run.
 */
class ElementorAdapter extends AbstractAdapter implements FormListingInterface {

	/**
	 * Elementor field types that never carry inquiry data.
	 *
	 * @var string[]
	 */
	private const SKIP = array( 'honeypot', 'recaptcha', 'recaptcha_v3', 'html', 'step', 'password' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'elementor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Elementor Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'elementor_pro/forms/new_record', array( $this, 'handle' ), 20, 2 );
	}

	/**
	 * Elementor Pro keeps forms inside pages: lists the Form widgets found in Elementor data
	 * (ID "{page}-{widget}", the same ID a submission gets).
	 *
	 * @return array<int,array{id:string,name:string}>
	 */
	public function forms(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND pm.meta_value LIKE %s AND p.post_status IN ('publish','private','draft') AND p.post_type <> 'revision' LIMIT 200", '%' . $wpdb->esc_like( '"widgetType":"form"' ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$data = json_decode( (string) $row['meta_value'], true );
			foreach ( $this->form_widgets( is_array( $data ) ? $data : array() ) as $w ) {
				$out[] = array(
					'id'   => $row['post_id'] . '-' . $w['id'],
					'name' => '' !== $w['name'] ? $w['name'] : get_the_title( (int) $row['post_id'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Form widgets in an Elementor element tree.
	 *
	 * @param array<int,array<string,mixed>> $elements Elements.
	 * @return array<int,array{id:string,name:string}>
	 */
	private function form_widgets( array $elements ): array {
		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( 'widget' === ( $el['elType'] ?? '' ) && 'form' === ( $el['widgetType'] ?? '' ) ) {
				$out[] = array(
					'id'   => (string) ( $el['id'] ?? '' ),
					'name' => (string) ( $el['settings']['form_name'] ?? '' ),
				);
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$out = array_merge( $out, $this->form_widgets( $el['elements'] ) );
			}
		}
		return $out;
	}

	/**
	 * Hook callback.
	 *
	 * @param object $record       ElementorPro\Modules\Forms\Classes\Form_Record.
	 * @param object $ajax_handler ElementorPro\Modules\Forms\Classes\Ajax_Handler.
	 */
	public function handle( $record, $ajax_handler = null ): void {
		$this->seen();
		try {
			$this->capture_record( $record, $ajax_handler );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Builds the submission from the record.
	 *
	 * @param object $record       Record.
	 * @param object $ajax_handler Handler.
	 */
	private function capture_record( $record, $ajax_handler ): void {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		if ( is_object( $ajax_handler ) && ! empty( $ajax_handler->errors ) ) {
			return;
		}

		$out = array();
		foreach ( (array) $record->get( 'fields' ) as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = (string) ( $field['type'] ?? 'text' );
			if ( in_array( $type, self::SKIP, true ) || $this->skip_type( $type ) ) {
				continue;
			}
			$value = $field['raw_value'] ?? $field['value'] ?? '';
			if ( 'acceptance' === $type ) {
				$type = 'consent';
			}
			$out[] = array(
				'key'   => 'field_' . ( $field['id'] ?? $key ),
				'label' => (string) ( $field['title'] ?? '' ),
				'type'  => in_array( $type, array( 'text', 'consent', 'hidden' ), true ) ? $type : $this->generic_type( $type ),
				'value' => $value,
				'meta'  => array(),
			);
		}

		$settings = method_exists( $record, 'get_form_settings' ) ? array(
			'id'           => (string) $record->get_form_settings( 'id' ),
			'form_name'    => (string) $record->get_form_settings( 'form_name' ),
			'form_post_id' => (string) $record->get_form_settings( 'form_post_id' ),
		) : array(
			'id'           => '',
			'form_name'    => '',
			'form_post_id' => '',
		);
		// The widget ID is unique only within a page, so the page ID is part of the form ID.
		$form_id = trim( $settings['form_post_id'] . '-' . $settings['id'], '-' );

		$this->dispatch( new Submission( $this->id(), $form_id, $settings['form_name'], $out ) );
	}
}
