<?php
/**
 * Email fallback: inquiries from form plugins without an adapter.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Capture;

use InquiryInbox\Adapters\AbstractAdapter;
use InquiryInbox\Capabilities;
use InquiryInbox\Health\Compatibility;
use InquiryInbox\Health\MissedCapture;
use InquiryInbox\Notifications\Mailer;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Optional (off by default). Reads the admin notification email that a form plugin sends after a
 * submission and turns its "Label: value" lines into an inquiry marked "Captured from email".
 *
 * The email is only remembered while it is sent (pre_wp_mail, the mail itself is never changed or
 * blocked). At the end of the request it is captured only if no adapter handled a submission in
 * the same request, so a form with an adapter never produces a second inquiry. The capture
 * pipeline also drops it when the same email address and message arrived in the last 60 seconds.
 */
final class EmailCapture {

	/**
	 * Minimum number of "Label: value" pairs for an email to count as a form notification.
	 */
	private const MIN_FIELDS = 2;

	/**
	 * Capture pipeline.
	 *
	 * @var InquiryService
	 */
	private InquiryService $service;

	/**
	 * Candidates seen in this request.
	 *
	 * @var array<int,array{to:string[],subject:string,message:string,headers:string}>
	 */
	private array $candidates = array();

	/**
	 * Constructor.
	 *
	 * @param InquiryService $service Capture pipeline.
	 */
	public function __construct( InquiryService $service ) {
		$this->service = $service;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		// Early, before mail/SMTP plugins short-circuit the call; the value is passed through unchanged.
		add_filter( 'pre_wp_mail', array( $this, 'remember' ), 1, 2 );
		add_action( 'shutdown', array( $this, 'flush' ), 0 );
	}

	/**
	 * Remembers an outgoing email that may be a form notification. Never changes the email.
	 *
	 * @param null|bool           $short_circuit Value from other filters (returned unchanged).
	 * @param array<string,mixed> $atts          wp_mail() arguments.
	 * @return null|bool
	 */
	public function remember( $short_circuit, $atts = array() ) {
		try {
			if ( false !== $short_circuit && ! Mailer::$sending && count( $this->candidates ) < 3 && $this->request_qualifies() ) {
				$to = $atts['to'] ?? array();
				$to = is_array( $to ) ? $to : explode( ',', (string) $to );
				// A supported plugin's mail is always watched (missed-capture detection); other
				// forms only when the email fallback is switched on.
				$plugin = MissedCapture::calling_plugin();
				if ( ( '' !== $plugin || Settings::get( 'email_capture' ) ) && $this->to_staff( $to ) ) {
					$headers            = $atts['headers'] ?? '';
					$this->candidates[] = array(
						'to'      => array_map( 'trim', array_map( 'strval', $to ) ),
						'subject' => (string) ( $atts['subject'] ?? '' ),
						'message' => (string) ( $atts['message'] ?? '' ),
						'headers' => is_array( $headers ) ? implode( "\n", array_map( 'strval', $headers ) ) : (string) $headers,
						'plugin'  => $plugin,
						'form_id' => '' !== $plugin ? MissedCapture::request_form_id( $plugin ) : '',
					);
				}
			}
		} catch ( \Throwable $e ) {
			$this->candidates = array();
		}
		return $short_circuit;
	}

	/**
	 * End of request: an adapter saw the submission → nothing to do. Otherwise a supported
	 * plugin's mail is a missed capture (saved from the email and reported); any other form's
	 * mail is captured only when the email fallback is on.
	 */
	public function flush(): void {
		if ( ! $this->candidates ) {
			return;
		}
		$candidates       = $this->candidates;
		$this->candidates = array();
		if ( AbstractAdapter::$seen > 0 || AbstractAdapter::$dispatched > 0 ) {
			return;
		}
		foreach ( $candidates as $mail ) {
			try {
				$plugin = (string) ( $mail['plugin'] ?? '' );
				if ( '' !== $plugin ) {
					$this->missed( $mail, $plugin );
					return;
				}
				$submission = self::to_submission( $mail['subject'], $mail['message'], $mail['headers'] );
				if ( $submission ) {
					$this->service->capture( $submission );
					return; // One submission per request.
				}
			} catch ( \Throwable $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'Inquiry Inbox email fallback: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		}
	}

	/**
	 * A supported plugin mailed a submission its adapter never saw.
	 *
	 * @param array<string,mixed> $mail   Candidate.
	 * @param string              $plugin Adapter ID.
	 */
	private function missed( array $mail, string $plugin ): void {
		$form_id   = (string) ( $mail['form_id'] ?? '' );
		$form_name = MissedCapture::form_name( $plugin, $form_id );
		if ( ! FormCapture::plugin_on( $plugin ) || ( '' !== $form_id && ! FormCapture::form_on( $plugin, $form_id, $form_name ) ) ) {
			return; // Switched off by the admin: nothing was missed.
		}
		$id         = 0;
		$submission = self::to_submission( $mail['subject'], $mail['message'], $mail['headers'] );
		if ( $submission ) {
			$label                     = (string) ( Compatibility::get( $plugin )['label'] ?? $plugin );
			$submission->missed_plugin = $plugin;
			$submission->form_id       = substr( 'missed-' . $plugin . '-' . ( '' !== $form_id ? $form_id : $submission->form_id ), 0, 64 );
			$submission->form_name     = substr( $label . ': ' . ( '' !== $form_name ? $form_name : $submission->form_name ), 0, 191 );
			$id                        = $this->service->capture( $submission );
		}
		MissedCapture::record( $plugin, $form_id, $form_name, (int) $id );
	}

	/**
	 * Only front-end form posts: AJAX, REST or a POST to a normal page. Never logins, cron, CLI,
	 * comments or admin screens.
	 */
	private function request_qualifies(): bool {
		if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			return false;
		}
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
		if ( in_array( $script, array( 'wp-login.php', 'wp-comments-post.php', 'wp-signup.php', 'wp-activate.php' ), true ) ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		/**
		 * Filters whether outgoing emails of this request may be read by the email fallback.
		 *
		 * @param bool $qualifies Default decision.
		 */
		return (bool) apply_filters( 'inquiry_inbox_email_capture_request', true );
	}

	/**
	 * Whether the email goes to the site owner or team (not to a guest).
	 *
	 * @param array<int,string> $to Recipients.
	 */
	private function to_staff( array $to ): bool {
		$staff = array_filter(
			array(
				strtolower( (string) get_option( 'admin_email' ) ),
				strtolower( (string) Settings::get( 'fallback_email' ) ),
			)
		);
		foreach ( $to as $raw ) {
			$email = strtolower( self::address( (string) $raw ) );
			if ( '' === $email ) {
				continue;
			}
			if ( in_array( $email, $staff, true ) ) {
				return true;
			}
			$user = get_user_by( 'email', $email );
			if ( $user && ( user_can( $user, 'manage_options' ) || user_can( $user, Capabilities::VIEW ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * "Name <a@b.c>" => "a@b.c".
	 *
	 * @param string $raw Address.
	 */
	private static function address( string $raw ): string {
		if ( preg_match( '/<([^>]+)>/', $raw, $m ) ) {
			$raw = $m[1];
		}
		$raw = trim( $raw );
		return is_email( $raw ) ? $raw : '';
	}

	/**
	 * Builds a submission from a notification email, or null if it does not look like one.
	 *
	 * @param string $subject Subject.
	 * @param string $message Body (plain text or HTML).
	 * @param string $headers Raw headers.
	 */
	public static function to_submission( string $subject, string $message, string $headers = '' ): ?Submission {
		if ( self::is_system_mail( $subject ) ) {
			return null;
		}
		$pairs = self::parse( $message );
		if ( count( $pairs ) < self::MIN_FIELDS ) {
			return null;
		}

		$fields    = array();
		$has_email = false;
		$labels    = array();
		$kw        = FieldMapper::keywords();
		foreach ( $pairs as $i => $p ) {
			$n     = array(
				'key'   => '',
				'label' => FieldMapper::normalize( $p['label'] ),
			);
			$value = $p['value'];
			$type  = 'text';
			if ( is_email( trim( $value ) ) ) {
				$type      = 'email';
				$has_email = true;
			} elseif ( FieldMapper::matches( $n, $kw['phone'] ) ) {
				$type = 'phone';
			} elseif ( false !== strpos( $value, "\n" ) || mb_strlen( $value ) > 120 || FieldMapper::matches( $n, $kw['message'] ) ) {
				$type = 'textarea';
			}
			$labels[] = $n['label'];
			$fields[] = array(
				'key'   => 'mail_' . ( $i + 1 ),
				'label' => $p['label'],
				'type'  => $type,
				'value' => $value,
				'meta'  => array(),
			);
		}

		// Reply-To header of the notification usually carries the guest's address.
		if ( ! $has_email && preg_match( '/^reply-to:\s*(.+)$/mi', $headers, $m ) ) {
			$reply = self::address( trim( $m[1] ) );
			if ( '' !== $reply && strtolower( $reply ) !== strtolower( (string) get_option( 'admin_email' ) ) ) {
				$fields[]  = array(
					'key'   => 'reply_to',
					'label' => 'Reply-To',
					'type'  => 'email',
					'value' => $reply,
					'meta'  => array(),
				);
				$has_email = true;
			}
		}
		if ( ! $has_email ) {
			return null; // Without a way to answer it is not an inquiry we can handle.
		}

		sort( $labels );
		$form_id = 'mail-' . substr( md5( implode( '|', $labels ) ), 0, 10 );

		$s         = new Submission( 'email', $form_id, self::form_name( $subject, $fields ), $fields );
		$s->source = 'email';
		return $s->fields ? $s : null;
	}

	/**
	 * Core and shop emails that are never inquiries.
	 *
	 * @param string $subject Subject.
	 */
	private static function is_system_mail( string $subject ): bool {
		return (bool) preg_match( '/(password|passwort|kennwort|new user registration|neue benutzerregistrierung|please moderate|bitte moderieren|new comment|neuer kommentar|(order|bestellung)\s*#|invoice|rechnung|admin email|e-mail-adresse des administrators|site health|website-zustand|automatic update|automatische aktualisierung)/i', $subject );
	}

	/**
	 * A name for the "form" in filters and settings: the subject without the guest's own data.
	 *
	 * @param string                         $subject Subject.
	 * @param array<int,array<string,mixed>> $fields  Fields.
	 */
	private static function form_name( string $subject, array $fields ): string {
		$name = wp_specialchars_decode( wp_strip_all_tags( $subject ) );
		foreach ( $fields as $f ) {
			$v = trim( (string) $f['value'] );
			if ( mb_strlen( $v ) >= 3 && mb_strlen( $v ) <= 80 && false === strpos( $v, "\n" ) ) {
				$name = str_ireplace( $v, '…', $name );
			}
		}
		$name = trim( (string) preg_replace( '/\s+/', ' ', $name ) );
		return '' !== $name ? mb_substr( $name, 0, 120 ) : __( 'Form notification', 'icode-inquiry-inbox' );
	}

	/**
	 * "Label: value" pairs from a plain-text or HTML email. HTML tables become "Label: value" lines;
	 * a value can continue on the following lines until the next label. Also understands the
	 * "label line, value line" layout that several form plugins use in HTML emails.
	 *
	 * @param string $body Body.
	 * @return array<int,array{label:string,value:string}>
	 */
	public static function parse( string $body ): array {
		$text = $body;
		if ( preg_match( '/<(html|body|table|p|br|div|td)\b/i', $body ) ) {
			$text = preg_replace( '#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $text );
			$text = preg_replace( '#</t[dh]>\s*<t[dh][^>]*>#i', ': ', (string) $text );
			$text = preg_replace( '#<br\s*/?>|</(p|div|tr|li|h[1-6]|table)>#i', "\n", (string) $text );
			$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$text  = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$lines = array_map( 'trim', explode( "\n", $text ) );

		$pairs = self::colon_pairs( $lines );
		if ( count( $pairs ) < self::MIN_FIELDS ) {
			$pairs = self::block_pairs( $lines );
		}
		return array_slice( self::tidy( $pairs ), 0, 60 );
	}

	/**
	 * Drops unreplaced template tags ("[your-subject]", "{field}") and splits a sender line
	 * such as "From: Jane Doe <jane@example.com>" (the Contact Form 7 default) into name and email.
	 *
	 * @param array<int,array{label:string,value:string}> $pairs Pairs.
	 * @return array<int,array{label:string,value:string}>
	 */
	private static function tidy( array $pairs ): array {
		$out = array();
		foreach ( $pairs as $p ) {
			if ( preg_match( '/^(\[[\w-]+\]|\{[\w:-]+\})$/u', $p['value'] ) ) {
				continue;
			}
			if ( preg_match( '/^(from|von|absender|sender)$/iu', $p['label'] ) && preg_match( '/^(.*?)\s*<?([^\s<>@]+@[^\s<>@]+\.[^\s<>@]+)>?$/u', $p['value'], $m ) ) {
				$name = trim( $m[1], " \t\"'" );
				if ( '' !== $name ) {
					$out[] = array(
						'label' => 'Name',
						'value' => $name,
					);
				}
				$out[] = array(
					'label' => 'E-Mail',
					'value' => $m[2],
				);
				continue;
			}
			$out[] = $p;
		}
		return $out;
	}

	/**
	 * "Label: value" lines with continuation lines.
	 *
	 * @param string[] $lines Lines.
	 * @return array<int,array{label:string,value:string}>
	 */
	private static function colon_pairs( array $lines ): array {
		$pairs = array();
		$cur   = -1;
		foreach ( $lines as $line ) {
			if ( self::is_footer( $line ) ) {
				break;
			}
			if ( preg_match( '/^([^:]{1,60}?)\s*:\s*(.*)$/u', $line, $m ) && preg_match( '/\p{L}/u', $m[1] ) && ! preg_match( '#(https?|www\.)#i', $m[1] ) ) {
				$pairs[] = array(
					'label' => trim( $m[1], " \t*_-•" ),
					// "Label:" cells in HTML tables leave a second colon in front of the value.
					'value' => trim( ltrim( trim( $m[2] ), ':' ) ),
				);
				$cur     = count( $pairs ) - 1;
				continue;
			}
			if ( $cur >= 0 && '' !== $line ) {
				$pairs[ $cur ]['value'] = trim( $pairs[ $cur ]['value'] . "\n" . $line );
			}
		}
		return array_values( array_filter( $pairs, static fn( $p ) => '' !== $p['label'] && '' !== $p['value'] ) );
	}

	/**
	 * Blocks separated by empty lines: first line is the label, the rest the value.
	 *
	 * @param string[] $lines Lines.
	 * @return array<int,array{label:string,value:string}>
	 */
	private static function block_pairs( array $lines ): array {
		$pairs   = array();
		$block   = array();
		$lines[] = '';
		foreach ( $lines as $line ) {
			if ( self::is_footer( $line ) ) {
				break;
			}
			if ( '' !== $line ) {
				$block[] = $line;
				continue;
			}
			if ( count( $block ) >= 2 && mb_strlen( $block[0] ) <= 60 && preg_match( '/\p{L}/u', $block[0] ) ) {
				$pairs[] = array(
					'label' => rtrim( $block[0], ': ' ),
					'value' => implode( "\n", array_slice( $block, 1 ) ),
				);
			}
			$block = array();
		}
		return $pairs;
	}

	/**
	 * Signature / footer lines that end the field list.
	 *
	 * @param string $line Line.
	 */
	private static function is_footer( string $line ): bool {
		return '--' === $line || '-- ' === $line || (bool) preg_match( '/^(this (e-?mail|message) was sent|diese (e-?mail|nachricht) wurde|sent from|gesendet von|powered by)/i', $line );
	}
}
