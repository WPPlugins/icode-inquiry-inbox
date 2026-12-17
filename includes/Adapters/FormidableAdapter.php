<?php
/**
 * Formidable Forms adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Captures Formidable entries via `frm_after_create_entry` ($entry_id, $form_id, $args). Formidable
 * fires it after validation, once the entry and its field values are stored (FrmEntry). Entries that
 * Formidable keeps as spam have `is_draft = 4` (FrmEntriesHelper::SPAM_ENTRY_STATUS); rejected spam
 * is never stored. Drafts and child entries (repeaters, embedded forms) are skipped.
 */
class FormidableAdapter extends AbstractAdapter implements FormListingInterface {

	private const DRAFT = 1;
	private const SPAM  = 4;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'formidable';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Formidable Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( '\FrmAppHelper' ) && class_exists( '\FrmEntry' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param callable $capture Capture callback.
	 */
	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'frm_after_create_entry', array( $this, 'handle' ), 40, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'frm_forms';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM %i WHERE is_template = 0 AND (parent_form_id = 0 OR parent_form_id IS NULL) AND status IN ('published','draft') ORDER BY name LIMIT 200", $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map(
			static fn( $r ) => array(
				'id'   => (string) $r['id'],
				'name' => (string) $r['name'],
			),
			(array) $rows
		);
	}

	/**
	 * Hook callback.
	 *
	 * @param int                 $entry_id Entry ID.
	 * @param int                 $form_id  Form ID.
	 * @param array<string,mixed> $args     Contains is_child.
	 */
	public function handle( $entry_id, $form_id = 0, $args = array() ): void {
		$this->seen();
		try {
			if ( ! empty( $args['is_child'] ) || ! class_exists( '\FrmEntry' ) || ! class_exists( '\FrmField' ) ) {
				return;
			}
			$entry = \FrmEntry::getOne( (int) $entry_id, true );
			if ( ! is_object( $entry ) || ! empty( $entry->parent_item_id ) ) {
				return;
			}
			$status = (int) ( $entry->is_draft ?? 0 );
			if ( self::DRAFT === $status ) {
				return;
			}
			$metas  = is_array( $entry->metas ?? null ) ? $entry->metas : array();
			$fields = array();
			foreach ( (array) \FrmField::get_all_for_form( (int) $form_id ) as $field ) {
				$type = (string) ( $field->type ?? 'text' );
				if ( $this->skip_type( $type ) || in_array( $type, array( 'break', 'divider', 'end_divider', 'form', 'html', 'captcha', 'file', 'summary', 'credit_card', 'password', 'submit' ), true ) ) {
					continue;
				}
				$value = $metas[ $field->id ] ?? '';
				$meta  = array();
				if ( 'name' === $type && is_array( $value ) ) {
					$meta['first'] = (string) ( $value['first'] ?? '' );
					$meta['last']  = (string) ( $value['last'] ?? '' );
					$value         = trim( implode( ' ', array_filter( array( $value['first'] ?? '', $value['middle'] ?? '', $value['last'] ?? '' ), 'strlen' ) ) );
				}
				$fields[] = array(
					'key'   => (string) ( $field->field_key ?? $field->id ),
					'label' => (string) ( $field->name ?? '' ),
					'type'  => $this->frm_type( $type ),
					'value' => $value,
					'meta'  => $meta,
				);
			}

			$form        = class_exists( '\FrmForm' ) ? \FrmForm::getOne( (int) $form_id ) : null;
			$s           = new Submission( $this->id(), (string) $form_id, is_object( $form ) ? (string) $form->name : '', $fields );
			$s->entry_id = (string) $entry_id;
			if ( self::SPAM === $status ) {
				$s->plugin_spam = 'formidable';
			}
			$this->dispatch( $s );
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/**
	 * Formidable types to generic types.
	 *
	 * @param string $type Field type.
	 */
	private function frm_type( string $type ): string {
		$map = array(
			'text'     => 'text',
			'textarea' => 'textarea',
			'rte'      => 'textarea',
			'email'    => 'email',
			'phone'    => 'phone',
			'date'     => 'date',
			'number'   => 'number',
			'range'    => 'number',
			'quantity' => 'number',
			'select'   => 'select',
			'radio'    => 'select',
			'checkbox' => 'select',
			'name'     => 'name',
			'toggle'   => 'consent',
		);
		return $map[ $type ] ?? $this->generic_type( $type );
	}
}
