<?php
/**
 * Automatic field mapping.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Detects name, email, phone, message, dates and number of guests by field type, field key and label (EN + DE).
 */
final class FieldMapper {

	/**
	 * Keyword lists per target. Matched against the normalised key + label. Filterable via inquiry_inbox_field_keywords.
	 *
	 * @return array<string,string[]>
	 */
	public static function keywords(): array {
		$keywords = array(
			'email'     => array( 'email', 'e mail', 'mail', 'e mail adresse', 'emailadresse' ),
			'phone'     => array( 'phone', 'tel', 'telefon', 'telephone', 'telefonnummer', 'mobile', 'mobil', 'handy', 'rufnummer', 'cell' ),
			'name'      => array( 'name', 'your name', 'full name', 'ihr name', 'dein name', 'vollstandiger name', 'kontaktperson', 'contact person' ),
			'first'     => array( 'first name', 'firstname', 'vorname', 'given name', 'fname' ),
			'last'      => array( 'last name', 'lastname', 'nachname', 'surname', 'family name', 'familienname', 'lname' ),
			'message'   => array( 'message', 'nachricht', 'your message', 'comment', 'comments', 'kommentar', 'anfrage', 'inquiry', 'enquiry', 'request', 'bemerkung', 'bemerkungen', 'anmerkung', 'anmerkungen', 'mitteilung', 'wunsche', 'ihre nachricht', 'details' ),
			'arrival'   => array( 'arrival', 'anreise', 'check in', 'checkin', 'ankunft', 'anreisedatum', 'arrival date', 'start date', 'date from', 'from', 'von', 'event date', 'hochzeitsdatum', 'wedding date', 'veranstaltungsdatum', 'datum', 'date', 'wunschtermin', 'wunschdatum', 'termin', 'eventdatum', 'feiertermin', 'reservierungsdatum', 'reservation date', 'event date', 'hochzeitstermin' ),
			'departure' => array( 'departure', 'abreise', 'check out', 'checkout', 'abreisedatum', 'departure date', 'end date', 'date to', 'to', 'bis', 'abfahrt' ),
			'guests'    => array( 'guests', 'guest', 'persons', 'personen', 'people', 'gaste', 'gaeste', 'anzahl personen', 'personenanzahl', 'anzahl gaste', 'number of guests', 'pax', 'teilnehmer', 'participants', 'attendees', 'group size', 'gruppengrosse' ),
			'adults'    => array( 'adults', 'erwachsene' ),
			'children'  => array( 'children', 'kids', 'kinder' ),
		);
		return (array) apply_filters( 'inquiry_inbox_field_keywords', $keywords );
	}

	/**
	 * Maps fields to known columns.
	 *
	 * @param array<int,array{key:string,label:string,type:string,value:string,meta:array<string,mixed>}> $fields Fields.
	 * @return array{name:string,email:string,phone:string,message:string,arrival_date:?string,departure_date:?string,guests:?int,guessed:array<int,string>}
	 */
	public static function map( array $fields ): array {
		$kw   = self::keywords();
		$used = array();
		$out  = array(
			'name'           => '',
			'email'          => '',
			'phone'          => '',
			'message'        => '',
			'arrival_date'   => null,
			'departure_date' => null,
			'guests'         => null,
		);

		$norm = array();
		foreach ( $fields as $i => $f ) {
			$norm[ $i ] = array(
				'key'   => self::normalize( $f['key'] ),
				'label' => self::normalize( $f['label'] ),
			);
		}

		// Email: type first, then keyword + valid value, then any valid email value.
		$i = self::find( $fields, $norm, $used, static fn( $f ) => 'email' === $f['type'] && is_email( $f['value'] ) );
		if ( null === $i ) {
			$i = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['email'] ) && is_email( $f['value'] ) );
		}
		if ( null === $i ) {
			$i = self::find( $fields, $norm, $used, static fn( $f ) => (bool) is_email( trim( $f['value'] ) ) );
		}
		if ( null !== $i ) {
			$out['email'] = sanitize_email( trim( $fields[ $i ]['value'] ) );
			$used[ $i ]   = true;
		}

		// Phone.
		$i = self::find( $fields, $norm, $used, static fn( $f ) => 'phone' === $f['type'] );
		if ( null === $i ) {
			$i = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['phone'] ) && preg_match( '/\d{3,}/', $f['value'] ) );
		}
		if ( null !== $i ) {
			$out['phone'] = substr( $fields[ $i ]['value'], 0, 64 );
			$used[ $i ]   = true;
		}

		// Name: WPForms "name" type, a full-name field, or first + last.
		$i = self::find( $fields, $norm, $used, static fn( $f ) => 'name' === $f['type'] );
		if ( null === $i ) {
			$i = self::find(
				$fields,
				$norm,
				$used,
				static fn( $f, $n ) => self::matches( $n, $kw['name'] ) && ! self::matches( $n, array_merge( $kw['first'], $kw['last'], array( 'company', 'firma', 'username', 'hotel', 'event' ) ) ) && in_array( $f['type'], array( 'text', 'name' ), true )
			);
		}
		if ( null !== $i ) {
			$out['name'] = $fields[ $i ]['value'];
			$used[ $i ]  = true;
		} else {
			$first = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['first'] ) );
			$last  = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['last'] ) );
			$parts = array();
			foreach ( array( $first, $last ) as $idx ) {
				if ( null !== $idx ) {
					$parts[]      = $fields[ $idx ]['value'];
					$used[ $idx ] = true;
				}
			}
			$out['name'] = implode( ' ', $parts );
		}
		$out['name'] = substr( trim( $out['name'] ), 0, 191 );

		// Dates.
		$date_ok   = static fn( $f ) => null !== self::parse_date( $f );
		$arrival   = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['arrival'] ) && ! self::matches( $n, $kw['departure'] ) && $date_ok( $f ) );
		$departure = self::find(
			$fields,
			$norm,
			$used + ( null !== $arrival ? array( $arrival => true ) : array() ),
			static fn( $f, $n ) => self::matches( $n, $kw['departure'] ) && $date_ok( $f )
		);
		// Fallback: first and second date-typed fields.
		if ( null === $arrival || null === $departure ) {
			$taken = $used;
			foreach ( array( $arrival, $departure ) as $idx ) {
				if ( null !== $idx ) {
					$taken[ $idx ] = true;
				}
			}
			if ( null === $arrival ) {
				$arrival = self::find( $fields, $norm, $taken, static fn( $f ) => 'date' === $f['type'] && $date_ok( $f ) );
				if ( null !== $arrival ) {
					$taken[ $arrival ] = true;
				}
			}
			if ( null === $departure ) {
				$departure = self::find( $fields, $norm, $taken, static fn( $f ) => 'date' === $f['type'] && $date_ok( $f ) );
			}
		}
		if ( null !== $arrival ) {
			$out['arrival_date'] = self::parse_date( $fields[ $arrival ] );
			$used[ $arrival ]    = true;
		}
		if ( null !== $departure ) {
			$out['departure_date'] = self::parse_date( $fields[ $departure ] );
			$used[ $departure ]    = true;
		}

		// Guests: explicit field, otherwise adults + children.
		$num = static fn( $f ) => (bool) preg_match( '/\d/', $f['value'] );
		$i   = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['guests'] ) && $num( $f ) );
		if ( null !== $i ) {
			$out['guests'] = self::parse_int( $fields[ $i ]['value'] );
			$used[ $i ]    = true;
		} else {
			$adults   = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['adults'] ) && $num( $f ) );
			$children = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['children'] ) && $num( $f ) );
			if ( null !== $adults ) {
				$out['guests'] = self::parse_int( $fields[ $adults ]['value'] ) + ( null !== $children ? self::parse_int( $fields[ $children ]['value'] ) : 0 );
			}
		}
		if ( null !== $out['guests'] && ( $out['guests'] < 1 || $out['guests'] > 65535 ) ) {
			$out['guests'] = null;
		}

		// Message: keyword textarea, any textarea, keyword text.
		$i = self::find( $fields, $norm, $used, static fn( $f, $n ) => 'textarea' === $f['type'] && self::matches( $n, $kw['message'] ) );
		if ( null === $i ) {
			$i = self::find( $fields, $norm, $used, static fn( $f ) => 'textarea' === $f['type'] );
		}
		if ( null === $i ) {
			$i = self::find( $fields, $norm, $used, static fn( $f, $n ) => self::matches( $n, $kw['message'] ) );
		}
		if ( null !== $i ) {
			$out['message'] = $fields[ $i ]['value'];
			$used[ $i ]     = true;
		}

		// Guesses for forms with generic labels ("Text", "Text Field", "Textarea").
		$out['guessed'] = array();
		$free           = array();
		foreach ( $fields as $idx => $f ) {
			if ( empty( $used[ $idx ] ) && self::is_free_text( $f ) ) {
				$free[ $idx ] = trim( (string) $f['value'] );
			}
		}
		if ( '' === $out['phone'] ) {
			foreach ( $fields as $idx => $f ) {
				$v = trim( (string) $f['value'] );
				if ( empty( $used[ $idx ] ) && in_array( $f['type'], array( 'text', '' ), true ) && preg_match( '/^\+?[\d\s()\/.-]{7,24}$/', $v ) && preg_match_all( '/\d/', $v ) >= 7 && null === self::parse_date( $f ) ) {
					$out['phone']     = substr( $v, 0, 64 );
					$out['guessed'][] = 'phone';
					$used[ $idx ]     = true;
					break;
				}
			}
		}
		if ( '' === $out['message'] && $free ) {
			// Longest free text – unless it is the only one and reads like a name.
			uasort( $free, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );
			$idx = (int) array_key_first( $free );
			if ( count( $free ) > 1 || '' !== $out['name'] || ! self::looks_like_name( $free[ $idx ] ) ) {
				$out['message']   = $free[ $idx ];
				$out['guessed'][] = 'message';
				unset( $free[ $idx ] );
			}
		}
		if ( '' === $out['name'] && $free ) {
			// Shortest value that could be a name: 1–3 words, no digits, no @.
			uasort( $free, static fn( $a, $b ) => mb_strlen( $a ) <=> mb_strlen( $b ) );
			foreach ( $free as $idx => $v ) {
				if ( self::could_be_name( $v ) ) {
					$out['name']      = substr( $v, 0, 191 );
					$out['guessed'][] = 'name';
					break;
				}
			}
		}

		/**
		 * Filters the mapped values.
		 *
		 * @param array $out    Mapped values.
		 * @param array $fields Raw fields.
		 */
		return (array) apply_filters( 'inquiry_inbox_mapped_fields', $out, $fields );
	}

	/**
	 * Free text a visitor typed: not an email, phone, date, number, choice or hidden value.
	 *
	 * @param array<string,mixed> $f Field.
	 */
	private static function is_free_text( array $f ): bool {
		$v = trim( (string) $f['value'] );
		if ( '' === $v || ! in_array( $f['type'], array( 'text', 'textarea', '' ), true ) ) {
			return false;
		}
		if ( is_email( $v ) || preg_match( '#^https?://#i', $v ) || preg_match( '/^[\d\s+()\/.,:-]+$/', $v ) ) {
			return false;
		}
		return null === self::parse_date( $f ) || mb_strlen( $v ) > 20;
	}

	/**
	 * 1–3 words, no digits, no @ (a value that may be a name).
	 *
	 * @param string $v Value.
	 */
	public static function could_be_name( string $v ): bool {
		$v = trim( $v );
		if ( '' === $v || mb_strlen( $v ) > 60 || preg_match( '/[\d@]/u', $v ) ) {
			return false;
		}
		$words = preg_split( '/\s+/u', $v );
		return count( $words ) >= 1 && count( $words ) <= 3 && (bool) preg_match( "/^[\\p{L}\\p{M}'. -]+$/u", $v );
	}

	/**
	 * A possible name that is also written like one (every word capitalised), e.g. "Test Testić".
	 *
	 * @param string $v Value.
	 */
	private static function looks_like_name( string $v ): bool {
		if ( ! self::could_be_name( $v ) ) {
			return false;
		}
		foreach ( preg_split( '/\s+/u', trim( $v ) ) as $w ) {
			if ( ! preg_match( '/^\p{Lu}/u', $w ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Lowercase, umlauts folded, non-alphanumerics to spaces, CF7-style prefixes removed.
	 *
	 * @param string $s Input.
	 */
	public static function normalize( string $s ): string {
		$s = mb_strtolower( $s );
		$s = strtr(
			$s,
			array(
				'ä' => 'a',
				'ö' => 'o',
				'ü' => 'u',
				'ß' => 'ss',
				'é' => 'e',
				'è' => 'e',
			)
		);
		$s = (string) preg_replace( '/[^a-z0-9]+/', ' ', $s );
		$s = (string) preg_replace( '/^(your|ihr|ihre|dein|deine)\s+/', '', trim( $s ) );
		return trim( $s );
	}

	/**
	 * Whether the normalised key or label matches any keyword (whole-word match).
	 *
	 * @param array{key:string,label:string} $n        Normalised key/label.
	 * @param string[]                       $keywords Keywords.
	 */
	public static function matches( array $n, array $keywords ): bool {
		foreach ( array( $n['key'], $n['label'] ) as $hay ) {
			if ( '' === $hay ) {
				continue;
			}
			$padded = ' ' . $hay . ' ';
			foreach ( $keywords as $word ) {
				$word = self::normalize( $word );
				if ( '' !== $word && false !== strpos( $padded, ' ' . $word . ' ' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Parses a date field into Y-m-d.
	 *
	 * @param array{value:string,meta:array<string,mixed>} $f Field.
	 */
	public static function parse_date( array $f ): ?string {
		if ( ! empty( $f['meta']['unix'] ) ) {
			return gmdate( 'Y-m-d', (int) $f['meta']['unix'] );
		}
		$v = trim( (string) $f['value'] );
		// Only the date part of "05/12/2025 2:00 pm" / "12.06.2027, 18 Uhr".
		$v = (string) preg_replace( '/(,\s*|\s+)((um|at)\s+)?(\d{1,2}[:.]\d{2}\s*(uhr|h|am|pm)?|\d{1,2}\s*(uhr|h|am|pm))\s*$/i', '', $v );
		// Strip a leading weekday, as in Sa., Samstag or Saturday before the date.
		$v = (string) preg_replace( '/^(mo|di|mi|do|fr|sa|so|montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag|mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?,?\s+/iu', '', $v );

		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m ) ) {
			return self::ymd( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/', $v, $m ) ) {
			return self::ymd( self::year( (int) $m[3] ), (int) $m[2], (int) $m[1] );
		}
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{2,4})$#', $v, $m ) ) {
			$a = (int) $m[1];
			$b = (int) $m[2];
			$y = self::year( (int) $m[3] );
			// Unambiguous if one part > 12; otherwise US sites use m/d/Y, everyone else d/m/Y.
			$us = $a <= 12 && ( $b > 12 || 0 === strpos( get_locale(), 'en_US' ) );
			/** This filter decides how ambiguous slash dates are read. Return "mdy" or "dmy". */
			$order = apply_filters( 'inquiry_inbox_slash_date_order', $us ? 'mdy' : 'dmy', $v );
			return 'mdy' === $order ? self::ymd( $y, $a, $b ) : self::ymd( $y, $b, $a );
		}
		// Day + month name + year (German and English, e.g. 12. Juni 2027, 1. März 27, June 12, 2027).
		$month = self::month_number_pattern();
		if ( preg_match( '/^(\d{1,2})\.?\s*(' . $month . ')\.?\s*(\d{2,4})$/iu', $v, $m ) ) {
			return self::ymd( self::year( (int) $m[3] ), self::month( $m[2] ), (int) $m[1] );
		}
		if ( preg_match( '/^(' . $month . ')\.?\s+(\d{1,2})(st|nd|rd|th)?,?\s+(\d{2,4})$/iu', $v, $m ) ) {
			return self::ymd( self::year( (int) $m[4] ), self::month( $m[1] ), (int) $m[2] );
		}
		if ( preg_match( '/[a-z]/i', $v ) && preg_match( '/\d/', $v ) ) {
			$ts = strtotime( $v );
			if ( false !== $ts ) {
				return gmdate( 'Y-m-d', $ts );
			}
		}
		return null;
	}

	/**
	 * Month names (German and English, full and abbreviated) → number.
	 *
	 * @return array<string,int>
	 */
	private static function months(): array {
		return array(
			'januar'    => 1,
			'jaenner'   => 1,
			'janner'    => 1,
			'jan'       => 1,
			'january'   => 1,
			'februar'   => 2,
			'feb'       => 2,
			'february'  => 2,
			'maerz'     => 3,
			'marz'      => 3,
			'mrz'       => 3,
			'mar'       => 3,
			'march'     => 3,
			'april'     => 4,
			'apr'       => 4,
			'mai'       => 5,
			'may'       => 5,
			'juni'      => 6,
			'jun'       => 6,
			'june'      => 6,
			'juli'      => 7,
			'jul'       => 7,
			'july'      => 7,
			'august'    => 8,
			'aug'       => 8,
			'september' => 9,
			'sept'      => 9,
			'sep'       => 9,
			'oktober'   => 10,
			'okt'       => 10,
			'oct'       => 10,
			'october'   => 10,
			'november'  => 11,
			'nov'       => 11,
			'dezember'  => 12,
			'dez'       => 12,
			'dec'       => 12,
			'december'  => 12,
		); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	/**
	 * Regex alternation of all month names (longest first, umlauts allowed).
	 */
	private static function month_number_pattern(): string {
		$names   = array_keys( self::months() );
		$names[] = 'märz';
		$names[] = 'jänner';
		usort( $names, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		return implode( '|', array_map( static fn( $n ) => preg_quote( $n, '/' ), $names ) );
	}

	/**
	 * Month name → number (0 if unknown).
	 *
	 * @param string $name Month name.
	 */
	private static function month( string $name ): int {
		$key = strtr( mb_strtolower( $name ), array( 'ä' => 'ae' ) );
		return self::months()[ $key ] ?? 0;
	}

	/**
	 * Validated Y-m-d or null.
	 *
	 * @param int $y Year.
	 * @param int $m Month.
	 * @param int $d Day.
	 */
	private static function ymd( int $y, int $m, int $d ): ?string {
		return checkdate( $m, $d, $y ) ? sprintf( '%04d-%02d-%02d', $y, $m, $d ) : null;
	}

	/**
	 * Two-digit years become 20xx.
	 *
	 * @param int $y Year.
	 */
	private static function year( int $y ): int {
		return $y < 100 ? 2000 + $y : $y;
	}

	/**
	 * First integer in a string ("2 Erwachsene" → 2).
	 *
	 * @param string $v Value.
	 */
	public static function parse_int( string $v ): int {
		return preg_match( '/\d+/', $v, $m ) ? (int) $m[0] : 0;
	}

	/**
	 * Index of the first unused field matching the predicate.
	 *
	 * @param array<int,array<string,mixed>>  $fields Fields.
	 * @param array<int,array<string,string>> $norm  Normalised key/label.
	 * @param array<int,bool>                 $used   Used indexes.
	 * @param callable                        $pred   Predicate( field, normalised ).
	 */
	private static function find( array $fields, array $norm, array $used, callable $pred ): ?int {
		foreach ( $fields as $i => $f ) {
			if ( ! empty( $used[ $i ] ) || 'consent' === $f['type'] || 'hidden' === $f['type'] ) {
				continue;
			}
			if ( $pred( $f, $norm[ $i ] ) ) {
				return $i;
			}
		}
		return null;
	}
}
