<?php
/**
 * WordPress personal data exporter and eraser.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Privacy;

use InquiryInbox\Attribution\ChannelClassifier;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Status;
use InquiryInbox\Support\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → Export / Erase Personal Data by email address.
 * Erasing deletes the inquiries and their timeline (including sent replies).
 */
class PersonalData {

	private const PER_PAGE = 50;

	/**
	 * Inquiries.
	 *
	 * @var InquiryRepository
	 */
	private InquiryRepository $inquiries;

	/**
	 * Events.
	 *
	 * @var EventRepository
	 */
	private EventRepository $events;

	/**
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries Inquiries.
	 * @param EventRepository   $events    Events.
	 */
	public function __construct( InquiryRepository $inquiries, EventRepository $events ) {
		$this->inquiries = $inquiries;
		$this->events    = $events;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy_text' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string,array<string,mixed>> $exporters Exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_exporter( $exporters ): array {
		$exporters                  = (array) $exporters;
		$exporters['inquiry-inbox'] = array(
			'exporter_friendly_name' => __( 'Inquiry Inbox', 'icode-inquiry-inbox' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string,array<string,mixed>> $erasers Erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_eraser( $erasers ): array {
		$erasers                  = (array) $erasers;
		$erasers['inquiry-inbox'] = array(
			'eraser_friendly_name' => __( 'Inquiry Inbox', 'icode-inquiry-inbox' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter callback.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1-based).
	 * @return array{data: array<int,array<string,mixed>>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		$email = sanitize_email( (string) $email );
		$page  = max( 1, (int) $page );
		$ids   = '' !== $email ? $this->inquiries->ids_by_email( $email, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) : array();

		$segments = Presets::labels();
		$channels = ChannelClassifier::labels();
		$items    = array();

		foreach ( $ids as $id ) {
			$row = $this->inquiries->find( $id );
			if ( ! $row ) {
				continue;
			}
			$data = array(
				array(
					'name'  => __( 'Received', 'icode-inquiry-inbox' ),
					'value' => Dates::local_labeled( $row['created_at'] ),
				),
				array(
					'name'  => __( 'Form', 'icode-inquiry-inbox' ),
					'value' => $row['form_name'],
				),
				array(
					'name'  => __( 'Name', 'icode-inquiry-inbox' ),
					'value' => $row['name'],
				),
				array(
					'name'  => __( 'Email', 'icode-inquiry-inbox' ),
					'value' => $row['email'],
				),
				array(
					'name'  => __( 'Phone', 'icode-inquiry-inbox' ),
					'value' => $row['phone'],
				),
				array(
					'name'  => __( 'Message', 'icode-inquiry-inbox' ),
					'value' => $row['message'],
				),
				array(
					'name'  => __( 'Segment', 'icode-inquiry-inbox' ),
					'value' => $segments[ $row['segment'] ] ?? $row['segment'],
				),
				array(
					'name'  => __( 'Status', 'icode-inquiry-inbox' ),
					'value' => Status::label( (string) $row['status'] ),
				),
				array(
					'name'  => __( 'Channel', 'icode-inquiry-inbox' ),
					'value' => $channels[ $row['channel'] ] ?? $row['channel'],
				),
				array(
					'name'  => __( 'Campaign', 'icode-inquiry-inbox' ),
					'value' => $row['campaign'],
				),
				array(
					'name'  => __( 'Landing page', 'icode-inquiry-inbox' ),
					'value' => $row['landing_page'],
				),
				array(
					'name'  => 'gclid',
					'value' => $row['gclid'],
				),
				array(
					'name'  => __( 'IP address (anonymised)', 'icode-inquiry-inbox' ),
					'value' => $row['ip_address'],
				),
			);

			/**
			 * Filters the personal data export of one inquiry (Tools → Export Personal Data).
			 *
			 * @param array $data List of array( name, value ).
			 * @param array $row  Inquiry row.
			 */
			$data = (array) apply_filters( 'inquiry_inbox_personal_data', $data, $row );

			$fields = json_decode( (string) $row['fields_json'], true );
			foreach ( is_array( $fields ) ? $fields : array() as $f ) {
				$data[] = array(
					/* translators: %s: form field label */
					'name'  => sprintf( __( 'Form field: %s', 'icode-inquiry-inbox' ), '' !== ( $f['label'] ?? '' ) ? $f['label'] : ( $f['key'] ?? '' ) ),
					'value' => (string) ( $f['value'] ?? '' ),
				);
			}

			foreach ( $this->events->for_inquiry( $id ) as $event ) {
				if ( EventRepository::REPLY_SENT !== $event['type'] ) {
					continue;
				}
				$e      = json_decode( (string) $event['data_json'], true );
				$data[] = array(
					/* translators: %s: date */
					'name'  => sprintf( __( 'Reply sent %s', 'icode-inquiry-inbox' ), Dates::local_labeled( $event['created_at'] ) ),
					'value' => (string) ( $e['subject'] ?? '' ) . "\n\n" . (string) ( $e['body'] ?? '' ),
				);
			}

			$items[] = array(
				'group_id'    => 'inquiry-inbox',
				'group_label' => __( 'Inquiries', 'icode-inquiry-inbox' ),
				'item_id'     => 'inquiry-' . $id,
				'data'        => array_values( array_filter( $data, static fn( $d ) => '' !== (string) $d['value'] ) ),
			);
		}

		return array(
			'data' => $items,
			'done' => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * Eraser callback: deletes inquiries and their events.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (always re-queries from the start because rows are deleted).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email, $page = 1 ): array {
		unset( $page );
		$email     = sanitize_email( (string) $email );
		$ids       = '' !== $email ? $this->inquiries->ids_by_email( $email, self::PER_PAGE, 0 ) : array();
		$anonymise = 'delete' !== \InquiryInbox\Settings::get( 'erase_mode' );
		$anon      = new Anonymizer( $this->inquiries );
		foreach ( $ids as $id ) {
			if ( $anonymise ) {
				// Email becomes empty, so the next page query does not find this inquiry again.
				$anon->anonymise( $id );
			} else {
				$this->events->delete_for_inquiry( $id );
				$this->inquiries->delete( $id );
			}
		}
		$messages = array();
		if ( $ids && $anonymise ) {
			$messages[] = __( 'Inquiry Inbox: inquiries were anonymised. Name, email, phone, message, form fields, click IDs, notes and reply texts were removed; anonymous statistics (segment, channel, status, value, dates) were kept.', 'icode-inquiry-inbox' );
		}
		return array(
			'items_removed'  => (bool) $ids,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function privacy_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . __( 'When you send us a message through a form on this website, we store your entries (for example name, email address, phone number, travel dates and message) so that we can answer your inquiry. We also store how you found our website (for example search engine, advertising campaign or referring website, as well as advertising click IDs), if you have agreed to this in our cookie settings. For this, a first-party cookie and browser storage entry named "iib_attr" is kept for up to 90 days. Your data is not shared with third parties by this function. You can request access to or deletion of your data at any time.', 'icode-inquiry-inbox' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Inquiry Inbox', 'icode-inquiry-inbox' ), wp_kses_post( wpautop( $text, false ) ) );
	}
}
