<?php
/**
 * Inquiry payload (inbound webhook and developer API) → Submission.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Connect;

use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Accepted keys (all optional, but email or phone is required):
 *   name | first_name + last_name, email, phone, message,
 *   arrival, departure (Y-m-d or d.m.Y), guests | adults + children,
 *   form_name, form_id, language (de|en), external_id,
 *   custom: { field_key: value },
 *   fields: { label: value } or [ { key, label, value } ] (more form fields, kept as they are),
 *   source: { utm_source, utm_medium, utm_campaign, referrer, landing_page, gclid }
 */
final class Payload {

	/**
	 * Validates a payload; returns error messages (empty = fine).
	 *
	 * @param mixed $data Payload.
	 * @return string[]
	 */
	public static function errors( $data ): array {
		if ( ! is_array( $data ) ) {
			return array( __( 'The request body must be a JSON object.', 'icode-inquiry-inbox' ) );
		}
		$errors = array();
		$email  = trim( (string) ( $data['email'] ?? '' ) );
		$phone  = trim( (string) ( $data['phone'] ?? '' ) );
		if ( '' === $email && '' === $phone ) {
			$errors[] = __( 'Either “email” or “phone” is required.', 'icode-inquiry-inbox' );
		}
		if ( '' !== $email && ! is_email( $email ) ) {
			$errors[] = __( '“email” is not a valid email address.', 'icode-inquiry-inbox' );
		}
		if ( strlen( (string) wp_json_encode( $data ) ) > 64000 ) {
			$errors[] = __( 'The request is too large (maximum 64 KB).', 'icode-inquiry-inbox' );
		}
		return $errors;
	}

	/**
	 * Builds the submission.
	 *
	 * @param array<string,mixed> $data   Payload.
	 * @param string              $method webhook|api.
	 */
	public static function submission( array $data, string $method ): Submission {
		$str    = static fn( $k ) => is_scalar( $data[ $k ] ?? null ) ? trim( (string) $data[ $k ] ) : '';
		$fields = array();
		$add    = static function ( string $key, string $label, string $type, string $value ) use ( &$fields ) {
			if ( '' !== $value ) {
				$fields[] = array(
					'key'   => $key,
					'label' => $label,
					'type'  => $type,
					'value' => $value,
				);
			}
		};
		$name   = $str( 'name' );
		if ( '' === $name && ( '' !== $str( 'first_name' ) || '' !== $str( 'last_name' ) ) ) {
			$add( 'first_name', 'Vorname', 'text', $str( 'first_name' ) );
			$add( 'last_name', 'Nachname', 'text', $str( 'last_name' ) );
		} else {
			$add( 'name', 'Name', 'name', $name );
		}
		$add( 'email', 'E-Mail', 'email', $str( 'email' ) );
		$add( 'phone', 'Telefon', 'phone', $str( 'phone' ) );
		$add( 'arrival', 'Anreise', 'date', $str( 'arrival' ) );
		$add( 'departure', 'Abreise', 'date', $str( 'departure' ) );
		$add( 'guests', 'Personen', 'number', $str( 'guests' ) );
		$add( 'adults', 'Erwachsene', 'number', $str( 'adults' ) );
		$add( 'children', 'Kinder', 'number', $str( 'children' ) );

		// More fields: { label: value } or [ { key, label, value } ].
		$extra = $data['fields'] ?? array();
		if ( is_array( $extra ) ) {
			foreach ( array_slice( $extra, 0, 50, true ) as $k => $v ) {
				if ( is_array( $v ) && isset( $v['value'] ) ) {
					$label = (string) ( $v['label'] ?? $v['key'] ?? $k );
					$add( (string) ( $v['key'] ?? sanitize_title( $label ) ), $label, (string) ( $v['type'] ?? 'text' ), is_scalar( $v['value'] ) ? (string) $v['value'] : implode( ', ', array_map( 'strval', (array) $v['value'] ) ) );
				} elseif ( is_scalar( $v ) && ! is_int( $k ) ) {
					$add( sanitize_title( (string) $k ), (string) $k, 'text', (string) $v );
				}
			}
		}
		// Message last: the field mapper takes the textarea as message.
		$add( 'message', 'Nachricht', 'textarea', $str( 'message' ) );

		$form_id   = '' !== $str( 'form_id' ) ? substr( sanitize_key( $str( 'form_id' ) ), 0, 40 ) : 'default';
		$form_name = '' !== $str( 'form_name' ) ? $str( 'form_name' ) : ( 'api' === $method ? 'API' : 'Webhook' );
		$s         = new Submission( $method, $form_id, $form_name, $fields );
		$s->source = $method;

		if ( isset( $data['custom'] ) && is_array( $data['custom'] ) ) {
			foreach ( array_slice( $data['custom'], 0, 40, true ) as $k => $v ) {
				if ( is_scalar( $v ) || null === $v ) {
					$s->custom[ sanitize_key( (string) $k ) ] = (string) $v;
				}
			}
		}
		if ( isset( $data['source'] ) && is_array( $data['source'] ) ) {
			$touch = array();
			foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'referrer', 'landing_page', 'gclid' ) as $k ) {
				$v = $data['source'][ $k ] ?? '';
				if ( is_scalar( $v ) && '' !== (string) $v ) {
					$touch[ $k ] = 'referrer' === $k ? substr( esc_url_raw( (string) $v, array( 'http', 'https' ) ), 0, 255 ) : substr( sanitize_text_field( (string) $v ), 0, 150 );
				}
			}
			if ( $touch ) {
				$touch['timestamp'] = time();
				$s->touch           = $touch;
			}
		}
		if ( '' !== $str( 'external_id' ) ) {
			$s->client = 'ext:' . substr( hash( 'sha256', $str( 'external_id' ) ), 0, 40 );
		}
		return $s;
	}

	/**
	 * Example payload for the documentation and the test button (fake data only).
	 *
	 * @return array<string,mixed>
	 */
	public static function example(): array {
		return array(
			'name'        => 'Test Testić',
			'email'       => 'test@example.com',
			'phone'       => '+49 30 5550123',
			'message'     => 'Haben Sie vom 12. bis 14. Juni ein Doppelzimmer frei?',
			'arrival'     => '2027-06-12',
			'departure'   => '2027-06-14',
			'guests'      => 2,
			'form_name'   => 'Buchungsmaschine',
			'form_id'     => 'booking-engine',
			'external_id' => 'TEST-1001',
			'custom'      => array(
				'zimmertyp' => 'Doppelzimmer',
				'haustiere' => 'nein',
			),
			'fields'      => array(
				'Wie haben Sie uns gefunden?' => 'Instagram',
			),
			'source'      => array(
				'utm_source'   => 'newsletter',
				'utm_medium'   => 'email',
				'utm_campaign' => 'sommer-2027',
			),
		);
	}
}
