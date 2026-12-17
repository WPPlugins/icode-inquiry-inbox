<?php
/**
 * Capture pipeline.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Capture;

use InquiryInbox\Attribution\ChannelClassifier;
use InquiryInbox\Attribution\CookieReader;
use InquiryInbox\Privacy\IpAnonymizer;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Segmentation\RuleEngine;
use InquiryInbox\Segmentation\SpamDetector;
use InquiryInbox\Settings;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Submission → mapped fields → attribution → spam → segment → save → events → inquiry_inbox_inquiry_created.
 */
class InquiryService {

	/**
	 * Dependencies.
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
	 * Segmentation.
	 *
	 * @var RuleEngine
	 */
	private RuleEngine $rules;

	/**
	 * Spam heuristics.
	 *
	 * @var SpamDetector
	 */
	private SpamDetector $spam;

	/**
	 * Attribution cookie reader.
	 *
	 * @var CookieReader
	 */
	private CookieReader $cookie;

	/**
	 * Channel classifier.
	 *
	 * @var ChannelClassifier
	 */
	private ChannelClassifier $classifier;

	/**
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries  Inquiries.
	 * @param EventRepository   $events     Events.
	 * @param RuleEngine        $rules      Rules.
	 * @param SpamDetector      $spam       Spam.
	 * @param CookieReader      $cookie     Cookie.
	 * @param ChannelClassifier $classifier Classifier.
	 */
	public function __construct( InquiryRepository $inquiries, EventRepository $events, RuleEngine $rules, SpamDetector $spam, CookieReader $cookie, ChannelClassifier $classifier ) {
		$this->inquiries  = $inquiries;
		$this->events     = $events;
		$this->rules      = $rules;
		$this->spam       = $spam;
		$this->cookie     = $cookie;
		$this->classifier = $classifier;
	}

	/**
	 * Inquiry that made the last capture() call a duplicate (0 = none).
	 *
	 * @var int
	 */
	public int $last_duplicate = 0;

	/**
	 * Updates an inquiry with a newer version of the same submission (universal capture: the
	 * visitor sent the form again, e.g. after fixing a validation error). Segment, status and
	 * assignment stay as they are.
	 *
	 * @param int        $id         Inquiry ID.
	 * @param Submission $submission Newer submission.
	 */
	public function refresh( int $id, Submission $submission ): bool {
		$row = $this->inquiries->find( $id );
		if ( ! $row || ! empty( $row['anonymised_at'] ) ) {
			return false;
		}
		$mapped = self::map( $submission );
		$this->inquiries->update(
			$id,
			array(
				'name'           => $mapped['name'],
				'email'          => $mapped['email'],
				'phone'          => $mapped['phone'],
				'message'        => $mapped['message'],
				'arrival_date'   => $mapped['arrival_date'],
				'departure_date' => $mapped['departure_date'],
				'guests'         => $mapped['guests'],
				'fields_json'    => wp_json_encode( $submission->fields_for_storage(), JSON_UNESCAPED_UNICODE ),
			)
		);
		self::inserted( $id, $submission, $mapped, (string) $row['segment'], true );
		$this->events->add( $id, EventRepository::RESUBMITTED, 0, array( 'form' => $submission->form_name ) );
		return true;
	}

	/**
	 * Core values of a submission (name, email, phone, message, dates, guests), detected
	 * automatically by field type, key and label.
	 *
	 * @param Submission $submission Submission.
	 * @return array<string,mixed>
	 */
	public static function map( Submission $submission ): array {
		$out           = FieldMapper::map( $submission->fields );
		$out['custom'] = array();
		$out['mapped'] = array();

		/**
		 * Filters the detected core values of a submission, e.g. to apply a saved field mapping.
		 *
		 * @param array      $out        Values: name, email, phone, message, arrival_date,
		 *                               departure_date, guests, custom (extension values), mapped.
		 * @param Submission $submission Submission.
		 */
		return (array) apply_filters( 'inquiry_inbox_map_fields', $out, $submission );
	}

	/**
	 * Fires the action after a captured inquiry was saved or refreshed.
	 *
	 * @param int                 $id         Inquiry ID.
	 * @param Submission          $submission Submission.
	 * @param array<string,mixed> $mapped     Mapped values.
	 * @param string              $segment    Segment slug.
	 * @param bool                $refresh    Whether an existing inquiry was refreshed.
	 */
	private static function inserted( int $id, Submission $submission, array $mapped, string $segment, bool $refresh ): void {
		/**
		 * Fires after a captured inquiry was saved (or refreshed by a newer submission), before its
		 * "created" event and alerts. Extensions store their own values here.
		 *
		 * @param int        $id         Inquiry ID.
		 * @param Submission $submission Submission.
		 * @param array      $mapped     Mapped values (see inquiry_inbox_map_fields).
		 * @param string     $segment    Segment slug.
		 * @param bool       $refresh    True when an existing inquiry was refreshed.
		 */
		do_action( 'inquiry_inbox_inquiry_saved', $id, $submission, $mapped, $segment, $refresh );
	}

	/**
	 * Captures a submission. Returns the new inquiry ID or 0.
	 *
	 * @param Submission $submission Submission.
	 */
	public function capture( Submission $submission ): int {
		/**
		 * Return false to skip capturing this submission (e.g. newsletter forms).
		 *
		 * @param bool       $capture    Whether to capture.
		 * @param Submission $submission Submission.
		 */
		if ( ! $submission->fields || ! FormCapture::allowed( $submission ) || ! apply_filters( 'inquiry_inbox_capture_submission', true, $submission ) ) {
			return 0;
		}
		// Spam the form plugin itself detected: keep it in the Spam view or drop it (setting).
		if ( '' !== $submission->plugin_spam && 'skip' === Settings::get( 'plugin_spam' ) ) {
			return 0;
		}

		$mapped = self::map( $submission );

		// The email fallback never creates a second inquiry for the same guest and message.
		if ( 'email' === $submission->source && $this->is_recent_duplicate( $mapped['email'], $mapped['message'] ) ) {
			return 0;
		}

		// Across methods: the same guest and message from another way of capturing (adapter +
		// universal capture, webhook + email …) is one inquiry.
		$fingerprint          = CaptureLog::fingerprint( $mapped['email'], $mapped['phone'], $mapped['message'] );
		$recent               = CaptureLog::recent( $fingerprint );
		$this->last_duplicate = 0;
		if ( $recent && $recent[0] && ( $recent[1] !== $submission->source || in_array( $submission->source, array( 'universal', 'webhook', 'api' ), true ) ) ) {
			$this->last_duplicate = $recent[0];
			return 0;
		}

		// Attribution.
		$touches = array(
			'first' => null,
			'last'  => null,
		);
		if ( $submission->touch ) {
			// Given with the inquiry (webhook, API): the source as the sender reports it.
			$touches = array(
				'first' => $submission->touch,
				'last'  => $submission->touch,
			);
		} elseif ( apply_filters( 'inquiry_inbox_tracking_allowed', true, 'capture' ) ) { // Filter documented in Attribution/TrackingScript.php.
			$touches = $this->cookie->read();
		}
		$last    = $touches['last'] ?? $touches['first'];
		$channel = $this->classifier->classify( $last );
		$first_c = $this->classifier->classify( $touches['first'] ?? $last );

		// Spam + segment.
		$spam = $this->spam->check( $submission, $mapped );
		if ( '' !== $submission->plugin_spam ) {
			$spam['is_spam']   = true;
			$spam['reasons'][] = 'plugin:' . sanitize_key( $submission->plugin_spam );
		}
		$segment = $this->rules->match( $submission, $mapped );
		$is_spam = $spam['is_spam'] || 'spam' === $segment['slug'];
		if ( $is_spam ) {
			$segment['slug']        = 'spam';
			$segment['assignee_id'] = 0;
		}

		$ip = '';
		if ( 'anonymised' === Settings::get( 'ip_mode' ) && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = IpAnonymizer::anonymise( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
		}

		$data = array(
			'form_plugin'      => $submission->form_plugin,
			'form_id'          => $submission->form_id,
			'form_name'        => $submission->form_name,
			'name'             => $mapped['name'],
			'email'            => $mapped['email'],
			'phone'            => $mapped['phone'],
			'message'          => $mapped['message'],
			'arrival_date'     => $mapped['arrival_date'],
			'departure_date'   => $mapped['departure_date'],
			'guests'           => $mapped['guests'],
			'fields_json'      => wp_json_encode( $submission->fields_for_storage(), JSON_UNESCAPED_UNICODE ),
			'segment'          => $segment['slug'],
			'status'           => $is_spam ? Status::SPAM : Status::NEW,
			'assignee_id'      => (int) $segment['assignee_id'],
			'currency'         => (string) Settings::get( 'currency' ),
			'first_touch_json' => $touches['first'] ? wp_json_encode( $touches['first'], JSON_UNESCAPED_SLASHES ) : null,
			'last_touch_json'  => $touches['last'] ? wp_json_encode( $touches['last'], JSON_UNESCAPED_SLASHES ) : null,
			'channel'          => $channel,
			'first_channel'    => $first_c,
			'campaign'         => substr( (string) ( $last['utm_campaign'] ?? '' ), 0, 191 ),
			'landing_page'     => substr( (string) ( $last['landing_page'] ?? '' ), 0, 255 ),
			'gclid'            => substr( (string) ( $last['gclid'] ?? '' ), 0, 255 ),
			'ip_address'       => $ip,
			'is_read'          => $is_spam ? 1 : 0,
		);

		/**
		 * Filters the row before it is inserted.
		 *
		 * @param array      $data       Row.
		 * @param Submission $submission Submission.
		 */
		$data = (array) apply_filters( 'inquiry_inbox_inquiry_data', $data, $submission );

		$id = $this->inquiries->insert( $data );
		if ( ! $id ) {
			return 0;
		}

		CaptureLog::add( $submission->source, $fingerprint, $id, $submission->client );

		self::inserted( $id, $submission, $mapped, (string) $segment['slug'], false );

		$this->events->add(
			$id,
			EventRepository::CREATED,
			0,
			array_filter(
				array(
					'form'          => $submission->form_name,
					'segment'       => $segment['slug'],
					'segment_rule'  => $segment['reason'],
					'auto_assigned' => (int) $segment['assignee_id'],
					'spam_reasons'  => $spam['reasons'],
					'entry_id'      => $submission->entry_id,
					'captured_from' => 'email' === $submission->source ? 'email' : '',
					'missed_plugin' => $submission->missed_plugin,
					'guessed'       => $mapped['guessed'] ?? array(),
				)
			)
		);

		$row = $this->inquiries->find( $id );

		/**
		 * Fires after an inquiry was saved. Notifications and the webhook listen here.
		 *
		 * @param int   $id      Inquiry ID.
		 * @param array $row     Inquiry row.
		 * @param bool  $is_spam Whether it was classified as spam.
		 */
		do_action( 'inquiry_inbox_inquiry_created', $id, $row, $is_spam );

		return $id;
	}

	/**
	 * Whether an inquiry with the same email and message arrived in the last 60 seconds.
	 *
	 * @param string $email   Guest email.
	 * @param string $message Message.
	 */
	public function is_recent_duplicate( string $email, string $message ): bool {
		global $wpdb;
		if ( '' === $email ) {
			return false;
		}
		$t     = esc_sql( \InquiryInbox\Database\Schema::inquiries() );
		$since = gmdate( 'Y-m-d H:i:s', time() - 60 );
		$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT message FROM {$t} WHERE email = %s AND created_at >= %s", $email, $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$norm  = static fn( $m ) => preg_replace( '/\s+/u', ' ', trim( (string) $m ) );
		foreach ( (array) $rows as $m ) {
			if ( $norm( $m ) === $norm( $message ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Manual sources ("+ Inquiry" in the inbox) => channel.
	 */
	public const MANUAL_SOURCES = array(
		'phone'   => 'phone',
		'walk_in' => 'walk_in',
		'email'   => 'direct_email',
		'other'   => 'offline',
	);

	/**
	 * Saves an inquiry taken by phone, at the desk or from a direct email. No cookie attribution
	 * (the browser is the staff member's), no spam check; segmentation runs when no segment is
	 * chosen. Fires inquiry_inbox_inquiry_created like a form submission.
	 *
	 * @param array<string,mixed> $in      source, name, email, phone, message, arrival_date, departure_date, guests, segment, assignee_id.
	 * @param int                 $user_id Staff member who entered it.
	 * @return int|\WP_Error Inquiry ID.
	 */
	public function create_manual( array $in, int $user_id ) {
		$source  = isset( self::MANUAL_SOURCES[ $in['source'] ?? '' ] ) ? (string) $in['source'] : 'phone';
		$labels  = array(
			'phone'   => __( 'Phone', 'icode-inquiry-inbox' ),
			'walk_in' => __( 'Walk-in', 'icode-inquiry-inbox' ),
			'email'   => __( 'Email to the hotel', 'icode-inquiry-inbox' ),
			'other'   => __( 'Other (offline)', 'icode-inquiry-inbox' ),
		);
		$name    = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
		$email   = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$phone   = trim( sanitize_text_field( (string) ( $in['phone'] ?? '' ) ) );
		$message = trim( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ) );
		if ( '' === $name && '' === $email && '' === $phone ) {
			return new \WP_Error( 'inquiry_inbox_manual_contact', __( 'Please enter at least a name, an email address or a phone number.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		if ( '' !== (string) ( $in['email'] ?? '' ) && ! is_email( $email ) ) {
			return new \WP_Error( 'inquiry_inbox_manual_email', __( 'The email address is not valid.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$date = static fn( $v ) => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ? (string) $v : null;
		$arr  = $date( $in['arrival_date'] ?? '' );
		$dep  = $date( $in['departure_date'] ?? '' );
		if ( $arr && $dep && $dep < $arr ) {
			return new \WP_Error( 'inquiry_inbox_manual_dates', __( 'Departure is before arrival.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$guests = isset( $in['guests'] ) && '' !== (string) $in['guests'] ? max( 0, min( 10000, (int) $in['guests'] ) ) : null;

		$fields     = array_filter(
			array(
				array(
					'key'   => 'name',
					'label' => __( 'Name', 'icode-inquiry-inbox' ),
					'type'  => 'text',
					'value' => $name,
				),
				array(
					'key'   => 'email',
					'label' => __( 'Email', 'icode-inquiry-inbox' ),
					'type'  => 'email',
					'value' => $email,
				),
				array(
					'key'   => 'phone',
					'label' => __( 'Phone', 'icode-inquiry-inbox' ),
					'type'  => 'tel',
					'value' => $phone,
				),
				array(
					'key'   => 'message',
					'label' => __( 'Message', 'icode-inquiry-inbox' ),
					'type'  => 'textarea',
					'value' => $message,
				),
			),
			static fn( $f ) => '' !== $f['value']
		);
		$submission = new Submission( 'manual', $source, $labels[ $source ], array_values( $fields ) );
		$mapped     = FieldMapper::map( $submission->fields );

		$slugs   = array_column( Presets::get(), 'slug' );
		$chosen  = sanitize_key( (string) ( $in['segment'] ?? '' ) );
		$segment = in_array( $chosen, $slugs, true ) && 'spam' !== $chosen
			? array(
				'slug'        => $chosen,
				'assignee_id' => (int) ( Presets::find( $chosen )['assignee_id'] ?? 0 ),
				'reason'      => array( 'type' => 'manual' ),
			)
			: $this->rules->match( $submission, $mapped, true );
		if ( 'spam' === $segment['slug'] ) {
			$segment = array(
				'slug'        => 'other',
				'assignee_id' => 0,
				'reason'      => array( 'type' => 'fallback' ),
			);
		}
		$assignee = array_key_exists( 'assignee_id', $in ) && null !== $in['assignee_id'] && '' !== (string) $in['assignee_id'] ? absint( $in['assignee_id'] ) : (int) $segment['assignee_id'];
		if ( $assignee && ! user_can( $assignee, \InquiryInbox\Capabilities::VIEW ) ) {
			return new \WP_Error( 'inquiry_inbox_manual_assignee', __( 'This person has no access to the inbox.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$channel = self::MANUAL_SOURCES[ $source ];

		$id = $this->inquiries->insert(
			array(
				'form_plugin'    => 'manual',
				'form_id'        => $source,
				'form_name'      => $labels[ $source ],
				'name'           => $name,
				'email'          => $email,
				'phone'          => $phone,
				'message'        => $message,
				'arrival_date'   => $arr,
				'departure_date' => $dep,
				'guests'         => $guests,
				'fields_json'    => wp_json_encode( $submission->fields_for_storage(), JSON_UNESCAPED_UNICODE ),
				'segment'        => $segment['slug'],
				'status'         => Status::NEW,
				'assignee_id'    => $assignee,
				'currency'       => (string) Settings::get( 'currency' ),
				'channel'        => $channel,
				'first_channel'  => $channel,
				'is_read'        => 1,
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'inquiry_inbox_manual_failed', __( 'The inquiry could not be saved.', 'icode-inquiry-inbox' ), array( 'status' => 500 ) );
		}
		/**
		 * Fires after a manual inquiry was saved, before its "created" event and alerts.
		 *
		 * @param int   $id Inquiry ID.
		 * @param array $in Input of the form (e.g. "custom" values of extensions).
		 */
		do_action( 'inquiry_inbox_manual_inquiry_saved', $id, $in );
		$this->events->add(
			$id,
			EventRepository::CREATED,
			$user_id,
			array(
				'manual'       => $source,
				'form'         => $labels[ $source ],
				'segment'      => $segment['slug'],
				'segment_rule' => $segment['reason'],
			)
		);
		$row = $this->inquiries->find( $id );
		/** Documented in capture(). */
		do_action( 'inquiry_inbox_inquiry_created', $id, $row, false );
		return $id;
	}

	/**
	 * Re-runs segmentation for an existing inquiry (used by "Not spam").
	 *
	 * @param array<string,mixed> $row Inquiry row.
	 * @return array{slug:string,assignee_id:int,reason:array<string,mixed>}
	 */
	public function resegment( array $row ): array {
		$fields     = json_decode( (string) $row['fields_json'], true );
		$submission = new Submission( (string) $row['form_plugin'], (string) $row['form_id'], (string) $row['form_name'], is_array( $fields ) ? $fields : array() );
		$mapped     = array(
			'name'    => (string) $row['name'],
			'email'   => (string) $row['email'],
			'message' => (string) $row['message'],
		);
		$segment    = $this->rules->match( $submission, $mapped, true );
		if ( 'spam' === $segment['slug'] ) {
			$segment = array(
				'slug'        => 'other',
				'assignee_id' => $this->rules->assignee_for( 'other' ),
				'reason'      => array( 'type' => 'fallback' ),
			);
		}
		return $segment;
	}
}
