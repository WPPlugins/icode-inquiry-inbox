<?php
/**
 * Optionally turns off the form plugins' own admin emails.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Setting "Turn off the form plugins' own admin emails" (off by default).
 *
 * Only emails to the hotel are suppressed. Emails to the guest (CF7 "Mail (2)" auto-reply,
 * WPForms notifications sent to a form field such as {field_id="1"}) are never touched, and the
 * inquiry is always captured first.
 *
 * Contact Form 7: wpcf7_skip_mail would also skip "Mail (2)", because CF7 only sends Mail (2) after
 * the primary mail succeeded. So the primary mail is cancelled at wp_mail level instead (pre_wp_mail
 * returns true = "sent"), and only when its recipient is a fixed address rather than a form tag.
 *
 * WPForms: wpforms_entry_email_process is filtered per notification.
 */
class FormEmailControl {

	/**
	 * Set while CF7 is composing its primary admin mail.
	 *
	 * @var bool
	 */
	private bool $skip_next_cf7_mail = false;

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_filter( 'wpcf7_mail_components', array( $this, 'cf7_components' ), 999, 3 );
		add_filter( 'pre_wp_mail', array( $this, 'pre_wp_mail' ), 1, 2 );
		add_filter( 'wpforms_entry_email_process', array( $this, 'wpforms_process' ), 999, 4 );
	}

	/**
	 * Whether the setting is on.
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( 'suppress_form_mail' );
	}

	/**
	 * Marks CF7's primary "Mail" to the hotel for suppression.
	 *
	 * @param array<string,mixed> $components Mail components.
	 * @param mixed               $form       Contact form.
	 * @param mixed               $mail       WPCF7_Mail (template "mail" or "mail_2").
	 * @return array<string,mixed>
	 */
	public function cf7_components( $components, $form = null, $mail = null ) {
		$this->skip_next_cf7_mail = false;
		if ( ! self::enabled() || ! is_object( $mail ) || ! method_exists( $mail, 'name' ) || 'mail' !== $mail->name() ) {
			return $components;
		}
		// A recipient built from a form field tag (e.g. [your-email]) goes to the guest: keep it.
		// Special tags such as CF7's default [_site_admin_email] start with "_" and mean the hotel.
		$template = method_exists( $mail, 'get' ) ? (string) $mail->get( 'recipient' ) : '';
		if ( ! preg_match( '/\[(?!_)[^\]]+\]/', $template ) ) {
			$this->skip_next_cf7_mail = true;
		}
		return $components;
	}

	/**
	 * Cancels exactly the next wp_mail() call after CF7 composed its admin mail.
	 *
	 * @param null|bool           $short_circuit Short-circuit value.
	 * @param array<string,mixed> $atts          Mail arguments.
	 * @return null|bool
	 */
	public function pre_wp_mail( $short_circuit, $atts = array() ) {
		if ( $this->skip_next_cf7_mail ) {
			$this->skip_next_cf7_mail = false;
			/**
			 * Fires when a form plugin's admin email was suppressed.
			 *
			 * @param string $plugin "cf7".
			 * @param array  $atts   Mail arguments.
			 */
			do_action( 'inquiry_inbox_form_mail_suppressed', 'cf7', $atts );
			return true;
		}
		return $short_circuit;
	}

	/**
	 * WPForms: skip notifications to fixed addresses (e.g. {admin_email}); keep those to a form field.
	 *
	 * @param bool                $process         Whether to send.
	 * @param array<mixed>        $fields          Fields.
	 * @param array<string,mixed> $form_data       Form data.
	 * @param int|string          $notification_id Notification ID.
	 */
	public function wpforms_process( $process, $fields = array(), $form_data = array(), $notification_id = 0 ) {
		if ( ! $process || ! self::enabled() ) {
			return $process;
		}
		$recipient = (string) ( $form_data['settings']['notifications'][ $notification_id ]['email'] ?? '' );
		if ( false !== strpos( $recipient, '{field_id=' ) ) {
			return $process;
		}
		do_action( 'inquiry_inbox_form_mail_suppressed', 'wpforms', array( 'notification' => $notification_id ) );
		return false;
	}
}
