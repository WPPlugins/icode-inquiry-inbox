<?php
/**
 * New inquiry and assignment emails.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Notifications;

use InquiryInbox\Attribution\ChannelClassifier;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Emails the segment assignee (or the fallback address) about new inquiries.
 */
class NewInquiryNotifier {

	/**
	 * Events.
	 *
	 * @var EventRepository
	 */
	private EventRepository $events;

	/**
	 * Constructor.
	 *
	 * @param EventRepository $events Events.
	 */
	public function __construct( EventRepository $events ) {
		$this->events = $events;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'inquiry_inbox_inquiry_created', array( $this, 'on_created' ), 10, 3 );
		add_action( 'inquiry_inbox_inquiry_assigned', array( $this, 'on_assigned' ), 10, 4 );
	}

	/**
	 * New inquiry.
	 *
	 * @param int                 $id      Inquiry ID.
	 * @param array<string,mixed> $row     Row.
	 * @param bool                $is_spam Spam flag.
	 */
	public function on_created( int $id, $row, bool $is_spam ): void {
		if ( $is_spam || ! is_array( $row ) || ! Settings::get( 'notify_new' ) ) {
			return;
		}
		// Entered by staff: only tell a colleague it was assigned to.
		if ( 'manual' === ( $row['form_plugin'] ?? '' ) && ( ! (int) $row['assignee_id'] || get_current_user_id() === (int) $row['assignee_id'] ) ) {
			return;
		}
		$to      = Mailer::recipient_for( (int) $row['assignee_id'] );
		$segment = Presets::labels()[ $row['segment'] ] ?? $row['segment'];
		$subject = sprintf(
			/* translators: 1: site name, 2: segment, 3: guest name */
			__( '[%1$s] New inquiry: %2$s from %3$s', 'icode-inquiry-inbox' ),
			Mailer::site_name(),
			$segment,
			'' !== $row['name'] ? $row['name'] : $row['email']
		);

		$intro = (int) $row['assignee_id']
			? __( 'A new inquiry was assigned to you.', 'icode-inquiry-inbox' )
			: __( 'A new inquiry has arrived and is not assigned to anyone yet.', 'icode-inquiry-inbox' );

		$result = Mailer::send( $to, $subject, $intro . "\n\n" . self::summary( $row ), array( 'branded' => true ) );
		$user   = get_user_by( 'email', $to );
		if ( true === $result ) {
			$this->events->add( $id, EventRepository::NOTIFIED, 0, array( 'to' => $to ) );
		}

		/**
		 * Fires after the new-inquiry email was sent or failed.
		 *
		 * @param int            $id      Inquiry ID.
		 * @param string         $channel Channel ("email").
		 * @param int            $user_id Recipient user ID, 0 for an address without a user.
		 * @param true|\WP_Error $result  Result.
		 */
		do_action( 'inquiry_inbox_notification_sent', $id, 'email', $user ? (int) $user->ID : 0, $result );
	}

	/**
	 * Assigned to someone else.
	 *
	 * @param int                 $id       Inquiry ID.
	 * @param array<string,mixed> $row      Row.
	 * @param int                 $assignee New assignee.
	 * @param int                 $by       Acting user.
	 */
	public function on_assigned( int $id, $row, int $assignee, int $by ): void {
		if ( ! is_array( $row ) || ! Settings::get( 'notify_new' ) ) {
			return;
		}
		$user = get_userdata( $assignee );
		if ( ! $user ) {
			return;
		}
		$by_user = get_userdata( $by );
		$subject = sprintf(
			/* translators: 1: site name, 2: guest name */
			__( '[%1$s] Inquiry from %2$s assigned to you', 'icode-inquiry-inbox' ),
			Mailer::site_name(),
			'' !== $row['name'] ? $row['name'] : $row['email']
		);
		$intro = sprintf(
			/* translators: %s: user name */
			__( '%s assigned this inquiry to you.', 'icode-inquiry-inbox' ),
			$by_user ? $by_user->display_name : __( 'Someone', 'icode-inquiry-inbox' )
		);
		$result = Mailer::send( (string) $user->user_email, $subject, $intro . "\n\n" . self::summary( $row ), array( 'branded' => true ) );
		if ( true === $result ) {
			$this->events->add( $id, EventRepository::NOTIFIED, 0, array( 'to' => (string) $user->user_email ) );
		}
	}

	/**
	 * Plain-text summary of an inquiry.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public static function summary( array $row ): string {
		$lines   = array();
		$segment = Presets::labels()[ $row['segment'] ] ?? $row['segment'];
		$channel = ChannelClassifier::labels()[ $row['channel'] ] ?? $row['channel'];

		$pairs = array(
			__( 'Received', 'icode-inquiry-inbox' )       => \InquiryInbox\Support\Dates::local_labeled( (string) $row['created_at'] ),
			__( 'Name', 'icode-inquiry-inbox' )           => $row['name'],
			__( 'Email', 'icode-inquiry-inbox' )          => $row['email'],
			__( 'Phone', 'icode-inquiry-inbox' )          => $row['phone'],
			__( 'Segment', 'icode-inquiry-inbox' )        => $segment,
			__( 'Arrival / date', 'icode-inquiry-inbox' ) => $row['arrival_date'] ? ReplyService::format_date( (string) $row['arrival_date'] ) : '',
			__( 'Departure', 'icode-inquiry-inbox' )      => $row['departure_date'] ? ReplyService::format_date( (string) $row['departure_date'] ) : '',
			__( 'Guests', 'icode-inquiry-inbox' )         => null !== $row['guests'] ? (string) $row['guests'] : '',
			__( 'Source', 'icode-inquiry-inbox' )         => $channel . ( '' !== (string) $row['campaign'] ? ' / ' . $row['campaign'] : '' ),
			__( 'Form', 'icode-inquiry-inbox' )           => $row['form_name'],
		);
		foreach ( $pairs as $label => $value ) {
			if ( '' !== (string) $value ) {
				$lines[] = $label . ': ' . $value;
			}
		}

		$message = trim( (string) $row['message'] );
		if ( '' !== $message ) {
			$lines[] = '';
			$lines[] = mb_strlen( $message ) > 1000 ? mb_substr( $message, 0, 1000 ) . ' …' : $message;
		}

		$lines[] = '';
		$lines[] = __( 'Open and reply in the inbox:', 'icode-inquiry-inbox' );
		$lines[] = Mailer::inquiry_url( (int) $row['id'] );

		return implode( "\n", $lines );
	}
}
