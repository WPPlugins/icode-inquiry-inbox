<?php
/**
 * Which form plugins and forms are captured.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Capture;

use InquiryInbox\Adapters\AdapterRegistry;
use InquiryInbox\Adapters\FormListingInterface;
use InquiryInbox\Database\Schema;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Capture on/off per plugin and per form. Only explicit choices are stored; everything else
 * follows the default: capture, except forms that look like newsletter, login, registration,
 * search or comment forms.
 */
final class FormCapture {

	/**
	 * Form types (as reported by form plugins) that are never inquiries.
	 */
	private const NON_INQUIRY_TYPES = array( 'login', 'registration', 'register', 'newsletter', 'subscribe', 'subscription', 'search', 'comment', 'comments', 'password', 'lostpassword', 'reset_password', 'poll', 'quiz' );

	/**
	 * Whether a form name or type looks like a form that never carries an inquiry.
	 * Returns a reason key ("newsletter", "login", …) or an empty string.
	 *
	 * @param string $name Form name.
	 * @param string $type Form type reported by the form plugin.
	 */
	public static function non_inquiry_reason( string $name, string $type = '' ): string {
		$type = strtolower( trim( $type ) );
		if ( '' !== $type && in_array( $type, self::NON_INQUIRY_TYPES, true ) ) {
			return self::reason_from_word( $type );
		}
		$n        = ' ' . FieldMapper::normalize( $name ) . ' ';
		$patterns = array(
			'newsletter'   => '/\b(newsletter|subscribe|subscription|abonn\w*|mailing ?list|e ?mail ?list)\b/',
			'login'        => '/\b(login|log in|sign in|signin|anmelde ?formular|einloggen)\b/',
			'registration' => '/\b(registration|register|registrierung|registrieren|sign ?up|konto erstellen|create account)\b/',
			'search'       => '/\b(search|suche|suchformular)\b/',
			'comment'      => '/\b(comment|comments|kommentar|kommentare)\b/',
			'password'     => '/\b(password|passwort|kennwort)\b/',
		);
		foreach ( $patterns as $reason => $re ) {
			if ( preg_match( $re, $n ) ) {
				return $reason;
			}
		}
		return '';
	}

	/**
	 * Maps a plugin form type to a reason key.
	 *
	 * @param string $word Type.
	 */
	private static function reason_from_word( string $word ): string {
		$map = array(
			'register'       => 'registration',
			'subscribe'      => 'newsletter',
			'subscription'   => 'newsletter',
			'comments'       => 'comment',
			'lostpassword'   => 'password',
			'reset_password' => 'password',
		);
		return $map[ $word ] ?? $word;
	}

	/**
	 * Stored choices: plugin => {on?: bool, forms?: {form_id: bool}}.
	 *
	 * @return array<string,array{on?:bool,forms?:array<string,bool>}>
	 */
	public static function choices(): array {
		$c = Settings::get( 'form_capture' );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * Whether a plugin is captured at all.
	 *
	 * @param string $plugin Adapter ID.
	 */
	public static function plugin_on( string $plugin ): bool {
		$c = self::choices();
		return ! isset( $c[ $plugin ]['on'] ) || (bool) $c[ $plugin ]['on'];
	}

	/**
	 * Whether one form is captured (default when not chosen explicitly).
	 *
	 * @param string $plugin  Adapter ID.
	 * @param string $form_id Form ID.
	 * @param string $name    Form name (for the default).
	 * @param string $type    Form type (for the default).
	 */
	public static function form_on( string $plugin, string $form_id, string $name = '', string $type = '' ): bool {
		$c = self::choices();
		if ( isset( $c[ $plugin ]['forms'][ $form_id ] ) ) {
			return (bool) $c[ $plugin ]['forms'][ $form_id ];
		}
		return '' === self::non_inquiry_reason( $name, $type );
	}

	/**
	 * Final decision for a submission.
	 *
	 * @param Submission $s Submission.
	 */
	public static function allowed( Submission $s ): bool {
		if ( 'email' === $s->source ) {
			if ( '' !== $s->missed_plugin ) {
				return true; // Checked against the plugin's own switches by EmailCapture.
			}
			return (bool) Settings::get( 'email_capture' ) && self::form_on( 'email', $s->form_id, $s->form_name );
		}
		return self::plugin_on( $s->form_plugin ) && self::form_on( $s->form_plugin, $s->form_id, $s->form_name, $s->form_type );
	}

	/**
	 * Sanitises the stored choices.
	 *
	 * @param mixed $in Raw value.
	 * @return array<string,array{on?:bool,forms?:array<string,bool>}>
	 */
	public static function sanitize( $in ): array {
		$out = array();
		if ( ! is_array( $in ) ) {
			return $out;
		}
		foreach ( array_slice( $in, 0, 50, true ) as $plugin => $row ) {
			$plugin = sanitize_key( (string) $plugin );
			if ( '' === $plugin || ! is_array( $row ) ) {
				continue;
			}
			$clean = array();
			if ( array_key_exists( 'on', $row ) ) {
				$clean['on'] = (bool) $row['on'];
			}
			if ( isset( $row['forms'] ) && is_array( $row['forms'] ) ) {
				foreach ( array_slice( $row['forms'], 0, 500, true ) as $form_id => $on ) {
					$form_id = substr( sanitize_text_field( (string) $form_id ), 0, 64 );
					if ( '' !== $form_id ) {
						$clean['forms'][ $form_id ] = (bool) $on;
					}
				}
			}
			if ( $clean ) {
				$out[ $plugin ] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Captured inquiries per plugin and form: count and last capture time (GMT).
	 *
	 * @return array<string,array<string,array{count:int,last:string,name:string}>>
	 */
	public static function stats(): array {
		global $wpdb;
		$t    = esc_sql( Schema::inquiries() );
		$rows = $wpdb->get_results( "SELECT form_plugin, form_id, MAX(form_name) AS name, COUNT(*) AS n, MAX(created_at) AS last_at FROM {$t} GROUP BY form_plugin, form_id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['form_plugin'] ][ (string) $r['form_id'] ] = array(
				'count' => (int) $r['n'],
				'last'  => (string) $r['last_at'],
				'name'  => \InquiryInbox\Support\Text::plain( (string) $r['name'] ),
			);
		}
		return $out;
	}

	/**
	 * Everything the settings screen shows: plugins, their forms, counts, last capture, on/off.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function overview(): array {
		$stats = self::stats();
		$out   = array();

		$plugins = AdapterRegistry::adapters();
		foreach ( $plugins as $adapter ) {
			$id        = $adapter->id();
			$available = $adapter->is_available();
			$listed    = array();
			if ( $available && $adapter instanceof FormListingInterface ) {
				try {
					$listed = $adapter->forms();
				} catch ( \Throwable $e ) {
					$listed = array();
				}
			}
			$forms = self::merge_forms( $id, $listed, $stats[ $id ] ?? array() );
			if ( ! $available && ! $forms ) {
				$out[] = self::row( $id, $adapter->label(), false, array() );
				continue;
			}
			$out[] = self::row( $id, $adapter->label(), $available, $forms );
		}

		// Email fallback: "forms" are the label sets seen so far.
		$out[] = array_merge(
			self::row( 'email', __( 'Captured from email', 'icode-inquiry-inbox' ), true, self::merge_forms( 'email', array(), $stats['email'] ?? array() ) ),
			array(
				'on'       => (bool) Settings::get( 'email_capture' ),
				'fallback' => true,
			)
		);

		// Developer API: shown once it captured something.
		$forms = self::merge_forms( 'api', array(), $stats['api'] ?? array() );
		if ( $forms ) {
			$out[] = array_merge( self::row( 'api', __( 'Developer API', 'icode-inquiry-inbox' ), true, $forms ), array( 'connection' => true ) );
		}

		/**
		 * Filters the capture sources listed under Settings → Form plugins and in the health
		 * check (e.g. universal capture and inbound webhook of Inquiry Inbox Pro). Use
		 * FormCapture::source_row() for new rows.
		 *
		 * @param array $out   Rows.
		 * @param array $stats Captured inquiries per source and form.
		 */
		$out = (array) apply_filters( 'inquiry_inbox_capture_sources', $out, $stats );

		return \InquiryInbox\Health\HealthService::decorate( $out );
	}

	/**
	 * One plugin row.
	 *
	 * @param string                         $id        Adapter ID.
	 * @param string                         $label     Label.
	 * @param bool                           $available Plugin active.
	 * @param array<int,array<string,mixed>> $forms     Forms.
	 * @return array<string,mixed>
	 */
	public static function row( string $id, string $label, bool $available, array $forms ): array {
		return array(
			'id'        => $id,
			'label'     => $label,
			'available' => $available,
			'on'        => self::plugin_on( $id ),
			'fallback'  => false,
			'count'     => array_sum( wp_list_pluck( $forms, 'count' ) ),
			'forms'     => $forms,
		);
	}

	/**
	 * Forms listed by the plugin plus forms only known from captured inquiries.
	 *
	 * @param string                            $plugin Adapter ID.
	 * @param array<int,array<string,string>>   $listed Forms from the plugin: id, name, type.
	 * @param array<string,array<string,mixed>> $stats Captured stats by form ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function merge_forms( string $plugin, array $listed, array $stats ): array {
		$c     = self::choices();
		$forms = array();
		foreach ( $listed as $f ) {
			$fid           = substr( (string) ( $f['id'] ?? '' ), 0, 64 );
			$forms[ $fid ] = array(
				'id'   => $fid,
				'name' => \InquiryInbox\Support\Text::plain( (string) ( $f['name'] ?? $fid ) ),
				'type' => (string) ( $f['type'] ?? '' ),
			);
		}
		foreach ( $stats as $fid => $st ) {
			if ( ! isset( $forms[ $fid ] ) ) {
				$forms[ $fid ] = array(
					'id'   => (string) $fid,
					'name' => '' !== $st['name'] ? $st['name'] : (string) $fid,
					'type' => '',
				);
			}
		}
		$rows = array();
		foreach ( $forms as $fid => $f ) {
			$reason = self::non_inquiry_reason( $f['name'], $f['type'] );
			$last   = $stats[ $fid ]['last'] ?? '';
			$rows[] = array(
				'id'          => (string) $fid,
				'name'        => $f['name'],
				/**
				 * Whether a field mapping is saved for this form (Inquiry Inbox Pro).
				 *
				 * @param bool   $mapped  Mapped.
				 * @param string $plugin  Form plugin.
				 * @param string $form_id Form ID.
				 */
				'mapped'      => (bool) apply_filters( 'inquiry_inbox_form_mapped', false, $plugin, (string) $fid ),
				'count'       => (int) ( $stats[ $fid ]['count'] ?? 0 ),
				'last'        => $last ? gmdate( 'c', (int) strtotime( $last . ' UTC' ) ) : '',
				'on'          => isset( $c[ $plugin ]['forms'][ $fid ] ) ? (bool) $c[ $plugin ]['forms'][ $fid ] : '' === $reason,
				'default_on'  => '' === $reason,
				'excluded_by' => $reason,
				'listed'      => in_array( (string) $fid, array_map( 'strval', wp_list_pluck( $listed, 'id' ) ), true ),
			);
		}
		usort( $rows, static fn( $a, $b ) => array( ! $a['on'], -$a['count'], $a['name'] ) <=> array( ! $b['on'], -$b['count'], $b['name'] ) );
		return $rows;
	}
}
