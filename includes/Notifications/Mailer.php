<?php
/**
 * Mail helper around wp_mail().
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Sends mails with the site name as From name and an optional Reply-To. Replies to guests are
 * plain text (they come from a person); team notifications can be "branded": a simple HTML
 * layout with the Inquiry Inbox mark and the same text as plain-text alternative.
 * The From address stays whatever WordPress / your SMTP plugin uses.
 */
final class Mailer {

	/**
	 * True while Inquiry Inbox itself sends an email (the email fallback ignores these).
	 *
	 * @var bool
	 */
	public static bool $sending = false;

	/**
	 * Last wp_mail error.
	 *
	 * @var \WP_Error|null
	 */
	private static ?\WP_Error $last_error = null;

	/**
	 * Site name without HTML entities.
	 */
	public static function site_name(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Sends an email.
	 *
	 * @param string              $to      Recipient.
	 * @param string              $subject Subject.
	 * @param string              $body    Plain text body.
	 * @param array<string,mixed> $opts    reply_to (email), reply_to_name, branded (bool), html (own HTML body), attachments (files).
	 * @return true|\WP_Error
	 */
	public static function send( string $to, string $subject, string $body, array $opts = array() ) {
		if ( ! is_email( $to ) ) {
			return new \WP_Error( 'inquiry_inbox_invalid_recipient', __( 'Invalid recipient email address.', 'icode-inquiry-inbox' ) );
		}

		$branded = ! empty( $opts['branded'] ) || ! empty( $opts['html'] );
		/**
		 * Filters the footer line of staff emails (e.g. the agency that manages the site).
		 *
		 * @param string $footer Footer line, '' for none.
		 */
		$footer = ! empty( $opts['branded'] ) ? (string) apply_filters( 'inquiry_inbox_email_footer', '' ) : '';
		if ( '' !== $footer ) {
			$body .= "\n\n-- \n" . $footer;
		}
		$headers = array( $branded ? 'Content-Type: text/html; charset=UTF-8' : 'Content-Type: text/plain; charset=UTF-8' );
		if ( ! empty( $opts['reply_to'] ) && is_email( $opts['reply_to'] ) ) {
			$name      = isset( $opts['reply_to_name'] ) ? str_replace( array( '"', "\r", "\n" ), '', (string) $opts['reply_to_name'] ) : '';
			$headers[] = 'Reply-To: ' . ( '' !== $name ? '"' . $name . '" <' . $opts['reply_to'] . '>' : $opts['reply_to'] );
		}

		/**
		 * Filters mail headers.
		 *
		 * @param string[] $headers Headers.
		 * @param string   $to      Recipient.
		 * @param array    $opts    Options.
		 */
		$headers = (array) apply_filters( 'inquiry_inbox_mail_headers', $headers, $to, $opts );

		$from_name = static fn() => self::site_name();
		$on_error  = static function ( $error ) {
			self::$last_error = $error instanceof \WP_Error ? $error : null;
		};

		$alt_body = static function ( $phpmailer ) use ( $body ) {
			$phpmailer->AltBody = $body; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		};

		self::$last_error = null;
		add_filter( 'wp_mail_from_name', $from_name, 99 );
		add_action( 'wp_mail_failed', $on_error );
		if ( $branded ) {
			add_action( 'phpmailer_init', $alt_body );
		}

		$subject       = str_replace( array( "\r", "\n" ), ' ', $subject );
		self::$sending = true;
		$html          = ! empty( $opts['html'] ) ? (string) $opts['html'] : self::html( $subject, $body );
		$ok            = wp_mail( $to, $subject, $branded ? $html : $body, $headers, (array) ( $opts['attachments'] ?? array() ) );
		self::$sending = false;

		remove_filter( 'wp_mail_from_name', $from_name, 99 );
		remove_action( 'wp_mail_failed', $on_error );
		remove_action( 'phpmailer_init', $alt_body );

		if ( ! $ok ) {
			return self::$last_error ? self::$last_error : new \WP_Error( 'inquiry_inbox_mail_failed', __( 'The email could not be sent. Please check your mail setup (an SMTP plugin is recommended).', 'icode-inquiry-inbox' ) );
		}
		return true;
	}

	/**
	 * Recipient for an inquiry: assignee, else fallback setting, else admin email.
	 *
	 * @param int $assignee_id Assignee.
	 */
	public static function recipient_for( int $assignee_id ): string {
		if ( $assignee_id ) {
			$user = get_userdata( $assignee_id );
			if ( $user && is_email( $user->user_email ) ) {
				return (string) $user->user_email;
			}
		}
		$fallback = (string) \InquiryInbox\Settings::get( 'fallback_email' );
		return is_email( $fallback ) ? $fallback : (string) get_option( 'admin_email' );
	}

	/**
	 * Link to an inquiry in the inbox.
	 *
	 * @param int $id Inquiry ID.
	 */
	public static function inquiry_url( int $id ): string {
		return admin_url( 'admin.php?page=inquiry-inbox&view=all&inquiry=' . $id );
	}

	/**
	 * Simple, robust HTML layout for team notifications (tables + inline styles for mail clients).
	 *
	 * @param string $title Title (subject).
	 * @param string $text  Plain text body; URLs become links.
	 */
	public static function html( string $title, string $text ): string {
		$lines = array();
		foreach ( explode( "\n", str_replace( "\r", '', $text ) ) as $line ) {
			$escaped = esc_html( $line );
			$lines[] = (string) preg_replace( '#(https?://[^\s<]+)#', '<a href="$1" style="color:#1D5FD1;">$1</a>', $escaped );
		}
		$mark = INQUIRY_INBOX_URL . 'assets/brand/mark-64.png';
		/**
		 * Filters the brand in the header of HTML emails: null for Inquiry Inbox, or an array with
		 * "name" and "logo" (URL).
		 *
		 * @param array|null $brand Brand.
		 */
		$agency = apply_filters( 'inquiry_inbox_email_brand', null );
		$agency = is_array( $agency ) ? $agency + array(
			'name' => '',
			'logo' => '',
		) : null;
		$head   = '<img src="' . esc_url( $mark ) . '" width="32" height="32" alt="Inquiry Inbox" style="display:block;border:0;border-radius:7px;">';
		if ( $agency && $agency['logo'] ) {
			$head = '<img src="' . esc_url( $agency['logo'] ) . '" height="32" alt="' . esc_attr( $agency['name'] ) . '" style="display:block;border:0;height:32px;width:auto;max-width:200px;">';
		}
		$bar = $agency ? '<tr><td style="height:4px;background:' . esc_attr( $agency['color'] ) . ';border-radius:12px 12px 0 0;font-size:0;line-height:0;">&nbsp;</td></tr>' : '';
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#F5F6F8;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6F8;"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border:1px solid #E3E6EB;border-radius:12px;">'
			. $bar
			. '<tr><td style="padding:20px 24px 0;">' . $head . '</td></tr>'
			. '<tr><td style="padding:12px 24px 24px;font:14px/1.6 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#161B26;">'
			. implode( '<br>', $lines )
			. '</td></tr></table>'
			. '<p style="font:12px/1.5 Arial,sans-serif;color:#5B6474;margin:12px 0 0;">' . esc_html( self::site_name() ) . ' · ' . esc_html(
				$agency
					/* translators: %s: agency name */
					? sprintf( __( 'Managed by %s', 'icode-inquiry-inbox' ), $agency['name'] )
					: 'Inquiry Inbox'
			) . '</p>'
			. '</td></tr></table></body></html>';
	}
}
