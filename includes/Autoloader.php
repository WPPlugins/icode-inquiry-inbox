<?php
/**
 * PSR-4 style autoloader for the InquiryInbox namespace.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

defined( 'ABSPATH' ) || exit;

/**
 * Maps InquiryInbox\Foo\Bar to includes/Foo/Bar.php.
 */
final class Autoloader {

	private const PREFIX = 'InquiryInbox\\';

	/**
	 * Registers the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Loads a class file if it belongs to this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
