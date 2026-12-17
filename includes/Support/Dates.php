<?php
/**
 * Site-time formatting.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Support;

defined( 'ABSPATH' ) || exit;

/**
 * All times are stored in UTC and shown in the site timezone (Settings → General), with a
 * timezone label wherever they leave the admin UI (CSV, privacy export, emails).
 */
final class Dates {

	/**
	 * Timezone label, e.g. "Europe/Berlin" or "UTC+01:00".
	 */
	public static function tz_label(): string {
		$tz = wp_timezone_string();
		return preg_match( '/^[+-]\d{2}:\d{2}$/', $tz ) ? 'UTC' . $tz : $tz;
	}

	/**
	 * Whether the site still uses WordPress' default timezone (UTC+0, no city).
	 */
	public static function is_default_utc(): bool {
		$string = (string) get_option( 'timezone_string' );
		return ( '' === $string || 'UTC' === $string ) && 0.0 === (float) get_option( 'gmt_offset' );
	}

	/**
	 * Date format of the current locale: German "20.11.2026", otherwise the site's date format.
	 * The site's date format option is not used for German because it often still holds the
	 * English default ("F j, Y") from before the site language was changed.
	 */
	public static function date_format(): string {
		return self::is_german() ? 'd.m.Y' : (string) get_option( 'date_format', 'Y-m-d' );
	}

	/**
	 * Time format of the current locale ("14:05" in German).
	 */
	public static function time_format(): string {
		return self::is_german() ? 'H:i' : (string) get_option( 'time_format', 'H:i' );
	}

	/**
	 * Whether the current (user or site) locale is German.
	 */
	public static function is_german(): bool {
		return 0 === strpos( determine_locale(), 'de' );
	}

	/**
	 * Unix timestamp → date in the current locale, e.g. "20.11.2026".
	 *
	 * @param int $ts Timestamp.
	 */
	public static function date( int $ts ): string {
		return wp_date( self::date_format(), $ts );
	}

	/**
	 * UTC MySQL datetime → site time in the given format (default: site date + time format).
	 *
	 * @param string|null $utc    UTC datetime.
	 * @param string      $format PHP date format ('' = site formats).
	 */
	public static function local( ?string $utc, string $format = '' ): string {
		if ( ! $utc || '0000-00-00 00:00:00' === $utc ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( false === $ts ) {
			return '';
		}
		if ( '' === $format ) {
			$format = self::date_format() . ( self::is_german() ? ', ' : ' ' ) . self::time_format();
		}
		return wp_date( $format, $ts );
	}

	/**
	 * Site time with timezone label, e.g. "20.11.2026 10:18 (Europe/Berlin)".
	 *
	 * @param string|null $utc UTC datetime.
	 */
	public static function local_labeled( ?string $utc ): string {
		$local = self::local( $utc );
		return '' === $local ? '' : $local . ' (' . self::tz_label() . ')';
	}

	/**
	 * Sortable site time for CSV ("2026-11-20 10:18").
	 *
	 * @param string|null $utc UTC datetime.
	 */
	public static function csv( ?string $utc ): string {
		return self::local( $utc, 'Y-m-d H:i' );
	}
}
