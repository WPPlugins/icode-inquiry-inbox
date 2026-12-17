<?php
/**
 * Splits a full name into first and last name (for CRM exports).
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Name helper.
 */
final class Names {

	/**
	 * Salutations and titles that are not part of the first name.
	 */
	private const PREFIXES = array( 'herr', 'frau', 'hr.', 'fr.', 'dr.', 'prof.', 'mr', 'mr.', 'mrs', 'mrs.', 'ms', 'ms.', 'dipl.-ing.', 'ing.', 'mag.' );

	/**
	 * "Dr. Test Testić" → [ "Test", "Testić" ]; "Testić, Test" → [ "Test", "Testić" ]; a single word is the last name.
	 *
	 * @param string $name Full name.
	 * @return array{0:string,1:string} First name, last name.
	 */
	public static function split( string $name ): array {
		$name = trim( preg_replace( '/\s+/u', ' ', $name ) ?? '' );
		if ( '' === $name ) {
			return array( '', '' );
		}
		if ( false !== strpos( $name, ',' ) ) {
			list( $last, $first ) = array_map( 'trim', explode( ',', $name, 2 ) );
			return array( $first, $last );
		}
		$parts = explode( ' ', $name );
		$n     = count( $parts );
		while ( $n > 1 && in_array( mb_strtolower( $parts[0] ), self::PREFIXES, true ) ) {
			array_shift( $parts );
			--$n;
		}
		if ( 1 === count( $parts ) ) {
			return array( '', $parts[0] );
		}
		$last = array_pop( $parts );
		--$n;
		// Name particles belong to the last name: "Test von Testić".
		while ( $n > 1 && in_array( mb_strtolower( (string) end( $parts ) ), array( 'von', 'van', 'de', 'der', 'zu', 'vom', 'zur', 'di', 'da' ), true ) ) {
			$last = array_pop( $parts ) . ' ' . $last;
			--$n;
		}
		return array( implode( ' ', $parts ), $last );
	}
}
