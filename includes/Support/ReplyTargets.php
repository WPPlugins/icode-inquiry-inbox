<?php
/**
 * Reply targets per segment (e.g. 1 hour for emergencies), falling back to the global target.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Support;

use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reply target helper.
 */
final class ReplyTargets {

	/**
	 * Cache per request.
	 *
	 * @var array<string,int>|null
	 */
	private static ?array $map = null;

	/**
	 * Global reply target in minutes.
	 */
	public static function global(): int {
		return max( 1, (int) Settings::get( 'threshold_minutes' ) );
	}

	/**
	 * Segment slug => minutes, only segments with their own target.
	 *
	 * @return array<string,int>
	 */
	public static function overrides(): array {
		if ( null === self::$map ) {
			self::$map = array();
			foreach ( Presets::get() as $seg ) {
				$m = (int) ( $seg['reply_minutes'] ?? 0 );
				if ( $m > 0 ) {
					self::$map[ (string) $seg['slug'] ] = $m;
				}
			}
		}
		return self::$map;
	}

	/**
	 * Forgets the cache (after saving segments).
	 */
	public static function flush(): void {
		self::$map = null;
	}

	/**
	 * Target for one segment.
	 *
	 * @param string $segment Slug.
	 */
	public static function for_segment( string $segment ): int {
		return self::overrides()[ $segment ] ?? self::global();
	}

	/**
	 * SQL expression for the target in minutes of a row, with its parameters.
	 *
	 * @param string $column Segment column.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public static function sql( string $column = 'segment' ): array {
		$map = self::overrides();
		if ( ! $map ) {
			return array( '%d', array( self::global() ) );
		}
		$sql    = "(CASE {$column}";
		$params = array();
		foreach ( $map as $slug => $m ) {
			$sql     .= ' WHEN %s THEN %d';
			$params[] = $slug;
			$params[] = $m;
		}
		$sql     .= ' ELSE %d END)';
		$params[] = self::global();
		return array( $sql, $params );
	}

	/**
	 * SQL condition "waiting longer than the target" (by created_at), with parameters.
	 *
	 * @param string $created Created column.
	 * @param string $segment Segment column.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public static function overdue_sql( string $created = 'created_at', string $segment = 'segment' ): array {
		list( $target, $params ) = self::sql( $segment );
		return array( "TIMESTAMPDIFF(MINUTE, {$created}, %s) >= {$target}", array_merge( array( gmdate( 'Y-m-d H:i:s' ) ), $params ) );
	}
}
