<?php
/**
 * Replies to guests.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Notifications;

use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Renders templates and sends replies via wp_mail.
 * From name = site name, Reply-To = the replying user, so the guest's answer reaches a person.
 */
class ReplyService {

	public const MISSING = '…';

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
	 * Y-m-d → readable date. With a guest language, the date is written for the guest
	 * (de_DE: 12.06.2027, en_US: 12 June 2027) regardless of the admin language; without one, the
	 * site date format is used (emails to staff, alerts).
	 *
	 * @param string $ymd  Date.
	 * @param string $lang Guest language (de_DE, en_US) or ''.
	 */
	public static function format_date( string $ymd, string $lang = '' ): string {
		$ts = strtotime( $ymd . ' 12:00:00 UTC' );
		if ( false === $ts ) {
			return $ymd;
		}
		if ( 'de_DE' === $lang ) {
			return gmdate( 'd.m.Y', $ts );
		}
		if ( 'en_US' === $lang ) {
			return gmdate( 'j F Y', $ts ); // English month names, independent of the WordPress locale.
		}
		return wp_date( \InquiryInbox\Support\Dates::date_format(), $ts, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Language the guest is answered in: the inquiry's own choice, else the setting, else the site language.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public static function guest_language( array $row ): string {
		$own = (string) ( $row['language'] ?? '' );
		if ( in_array( $own, Presets::LANGUAGES, true ) ) {
			return $own;
		}
		$setting = (string) \InquiryInbox\Settings::get( 'guest_language' );
		if ( in_array( $setting, Presets::LANGUAGES, true ) ) {
			return $setting;
		}
		return 'de' === Presets::site_lang() ? 'de_DE' : 'en_US';
	}

	/**
	 * Hotel name for signatures (setting, else site title).
	 */
	public static function hotel_name(): string {
		$name = trim( (string) \InquiryInbox\Settings::get( 'hotel_name' ) );
		return '' !== $name ? $name : Mailer::site_name();
	}

	/**
	 * Signature for a guest language with placeholders filled. Lines that only held an empty
	 * placeholder (e.g. no phone number set) are dropped.
	 *
	 * @param string        $lang  de_DE or en_US.
	 * @param \WP_User|null $agent Replying user.
	 */
	public static function signature( string $lang, ?\WP_User $agent ): string {
		$template = (string) \InquiryInbox\Settings::get( 'signature_' . $lang );
		$website  = trim( (string) \InquiryInbox\Settings::get( 'website' ) );
		$values   = array(
			'{sender_name}' => $agent && $agent->exists() ? (string) $agent->display_name : '',
			'{hotel_name}'  => self::hotel_name(),
			'{hotel_phone}' => trim( (string) \InquiryInbox\Settings::get( 'hotel_phone' ) ),
			'{website}'     => '' !== $website ? $website : home_url( '/' ),
		);
		$lines    = array();
		foreach ( explode( "\n", str_replace( "\r", '', $template ) ) as $line ) {
			$filled = strtr( $line, $values );
			if ( '' === trim( $filled ) && '' !== trim( $line ) ) {
				continue;
			}
			$lines[] = rtrim( $filled );
		}
		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Placeholder values. Missing guest details become "…" so they are easy to spot before sending.
	 *
	 * @param array<string,mixed> $row   Row.
	 * @param \WP_User|null       $agent Replying user.
	 * @param string              $lang  Guest language (default: guest_language( $row )).
	 * @return array<string,string>
	 */
	public static function placeholders( array $row, ?\WP_User $agent, string $lang = '' ): array {
		$lang   = '' !== $lang ? $lang : self::guest_language( $row );
		$sender = $agent && $agent->exists() ? (string) $agent->display_name : '';
		$values = array(
			'{name}'        => '' !== (string) $row['name'] ? (string) $row['name'] : self::MISSING,
			'{phone}'       => '' !== (string) ( $row['phone'] ?? '' ) ? (string) $row['phone'] : self::MISSING,
			'{email}'       => '' !== (string) ( $row['email'] ?? '' ) ? (string) $row['email'] : self::MISSING,
			'{arrival}'     => ! empty( $row['arrival_date'] ) ? self::format_date( (string) $row['arrival_date'], $lang ) : self::MISSING,
			'{departure}'   => ! empty( $row['departure_date'] ) ? self::format_date( (string) $row['departure_date'], $lang ) : self::MISSING,
			'{guests}'      => null !== $row['guests'] && '' !== (string) $row['guests'] ? (string) $row['guests'] : self::MISSING,
			'{signature}'   => self::signature( $lang, $agent ),
			'{sender_name}' => $sender,
			'{hotel_name}'  => self::hotel_name(),
			'{hotel_phone}' => trim( (string) \InquiryInbox\Settings::get( 'hotel_phone' ) ),
			'{website}'     => '' !== trim( (string) \InquiryInbox\Settings::get( 'website' ) ) ? trim( (string) \InquiryInbox\Settings::get( 'website' ) ) : home_url( '/' ),
			// Placeholders from v0.1/v0.2 templates.
			'{agent}'       => $sender,
			'{site}'        => self::hotel_name(),
		);
		/**
		 * Filters template placeholders.
		 *
		 * @param array<string,string> $values Placeholder => value.
		 * @param array                $row    Inquiry row.
		 * @param string               $lang   Guest language.
		 */
		return (array) apply_filters( 'inquiry_inbox_template_placeholders', $values, $row, $lang );
	}

	/**
	 * Replaces placeholders.
	 *
	 * @param string              $text  Template text.
	 * @param array<string,mixed> $row   Row.
	 * @param \WP_User|null       $agent Replying user.
	 * @param string              $lang  Guest language.
	 */
	public static function render( string $text, array $row, ?\WP_User $agent, string $lang = '' ): string {
		return strtr( $text, self::placeholders( $row, $agent, $lang ) );
	}

	/**
	 * Rendered templates of all segments, per guest language.
	 *
	 * @param array<string,mixed> $row   Row.
	 * @param \WP_User|null       $agent Replying user.
	 * @return array<string,array<int,array{slug:string,label:string,subject:string,body:string}>>
	 */
	public function templates_for( array $row, ?\WP_User $agent ): array {
		$out = array();
		foreach ( Presets::LANGUAGES as $lang ) {
			$out[ $lang ] = array();
			foreach ( Presets::get() as $seg ) {
				$tpl = $seg['templates'][ $lang ] ?? array();
				if ( '' === trim( (string) ( $tpl['body'] ?? '' ) ) ) {
					continue;
				}
				$out[ $lang ][] = array(
					'slug'    => $seg['slug'],
					'label'   => $seg['label'],
					'subject' => self::render( (string) $tpl['subject'], $row, $agent, $lang ),
					'body'    => self::render( (string) $tpl['body'], $row, $agent, $lang ),
				);
			}
		}
		return $out;
	}

	/**
	 * Sends a reply and logs it. New inquiries move to "In progress".
	 *
	 * @param array<string,mixed> $row      Row.
	 * @param string              $subject  Subject.
	 * @param string              $body     Body.
	 * @param \WP_User            $user     Replying user.
	 * @param string              $template Template slug used.
	 * @param string              $lang     Guest language used (saved on the inquiry).
	 * @return array<string,mixed>|\WP_Error Updated row.
	 */
	public function send( array $row, string $subject, string $body, \WP_User $user, string $template = '', string $lang = '' ) {
		$lang = in_array( $lang, Presets::LANGUAGES, true ) ? $lang : self::guest_language( $row );
		$to   = (string) $row['email'];
		if ( ! is_email( $to ) ) {
			return new \WP_Error( 'inquiry_inbox_no_email', __( 'This inquiry has no valid email address. Please reply by phone and use "Mark as replied".', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$subject = trim( self::render( $subject, $row, $user, $lang ) );
		$body    = trim( self::render( $body, $row, $user, $lang ) );
		if ( '' === $subject || '' === $body ) {
			return new \WP_Error( 'inquiry_inbox_empty_reply', __( 'Subject and message are required.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}

		$result = Mailer::send(
			$to,
			$subject,
			$body,
			array(
				'reply_to'      => (string) $user->user_email,
				'reply_to_name' => (string) $user->display_name,
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 500 ) );
			return $result;
		}

		$id      = (int) $row['id'];
		$changes = array();
		if ( empty( $row['first_reply_at'] ) ) {
			$changes['first_reply_at'] = InquiryRepository::now();
		}
		if ( Status::NEW === $row['status'] ) {
			$changes['status'] = Status::IN_PROGRESS;
		}
		if ( (string) ( $row['language'] ?? '' ) !== $lang ) {
			$changes['language'] = $lang;
		}
		$this->inquiries->update( $id, $changes + array( 'is_read' => 1 ) );
		ReplyState::replied( $id );

		$this->events->add(
			$id,
			EventRepository::REPLY_SENT,
			(int) $user->ID,
			array(
				'to'       => $to,
				'subject'  => $subject,
				'body'     => $body,
				'template' => $template,
				'language' => $lang,
				'reply_to' => (string) $user->user_email,
			)
		);
		if ( isset( $changes['status'] ) ) {
			$this->events->add(
				$id,
				EventRepository::STATUS_CHANGED,
				(int) $user->ID,
				array(
					'from' => $row['status'],
					'to'   => $changes['status'],
				)
			);
		}

		/**
		 * Fires after a reply was sent.
		 *
		 * @param int    $id      Inquiry ID.
		 * @param string $subject Subject.
		 * @param int    $user_id User.
		 */
		do_action( 'inquiry_inbox_reply_sent', $id, $subject, (int) $user->ID );

		return (array) $this->inquiries->find( $id );
	}
}
