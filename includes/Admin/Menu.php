<?php
/**
 * Admin menu.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Capabilities;
use InquiryInbox\Repository\InquiryRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Top-level "Inquiries" menu with an unread badge, plus Reports, Settings and the hidden setup page.
 */
final class Menu {

	public const SLUG          = 'inquiry-inbox';
	public const REPORTS_SLUG  = 'inquiry-inbox-reports';
	public const SETTINGS_SLUG = 'inquiry-inbox-settings';
	public const SETUP_SLUG    = 'inquiry-inbox-setup';

	/**
	 * Inquiries.
	 *
	 * @var InquiryRepository
	 */
	private InquiryRepository $inquiries;

	/**
	 * Page hook suffixes, used by Assets.
	 *
	 * @var array<string,string>
	 */
	public static array $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries Inquiries.
	 */
	public function __construct( InquiryRepository $inquiries ) {
		$this->inquiries = $inquiries;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register' ) );
		add_action( 'admin_head', array( $this, 'hide_setup_item' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( INQUIRY_INBOX_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Registers pages.
	 */
	public function register(): void {
		$unread = current_user_can( Capabilities::VIEW ) ? $this->inquiries->count_unread() : 0;
		$badge  = $unread ? sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $unread, number_format_i18n( $unread ) ) : '';

		self::$hooks['inbox'] = (string) add_menu_page(
			__( 'Inquiries', 'icode-inquiry-inbox' ),
			__( 'Inquiries', 'icode-inquiry-inbox' ) . $badge,
			Capabilities::VIEW,
			self::SLUG,
			array( $this, 'render_inbox' ),
			self::menu_icon(),
			26
		);

		add_submenu_page( self::SLUG, __( 'Inquiries', 'icode-inquiry-inbox' ), __( 'Inquiries', 'icode-inquiry-inbox' ), Capabilities::VIEW, self::SLUG, array( $this, 'render_inbox' ) );

		/**
		 * Fires between "Inquiries" and "Settings" in the admin menu, for extension pages.
		 * Store the page hook in Menu::$hooks[ key ] so the screen gets the Inquiry Inbox layout.
		 *
		 * @param string $parent Parent menu slug.
		 */
		do_action( 'inquiry_inbox_admin_menu', self::SLUG );

		self::$hooks['settings'] = (string) add_submenu_page( self::SLUG, __( 'Inquiry Inbox settings', 'icode-inquiry-inbox' ), __( 'Settings', 'icode-inquiry-inbox' ), Capabilities::SETTINGS, self::SETTINGS_SLUG, array( $this, 'render_settings' ) );

		self::$hooks['setup'] = (string) add_submenu_page( self::SLUG, __( 'Set up Inquiry Inbox', 'icode-inquiry-inbox' ), __( 'Setup', 'icode-inquiry-inbox' ), Capabilities::SETTINGS, self::SETUP_SLUG, array( SetupScreen::class, 'render' ) );
	}

	/**
	 * Keeps the setup page reachable but out of the menu.
	 */
	public function hide_setup_item(): void {
		remove_submenu_page( self::SLUG, self::SETUP_SLUG );
	}

	/**
	 * "Inbox | Settings" links on the plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ), esc_html__( 'Inbox', 'icode-inquiry-inbox' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ), esc_html__( 'Settings', 'icode-inquiry-inbox' ) )
		);
		return $links;
	}

	/**
	 * Inbox mount point.
	 */
	public function render_inbox(): void {
		self::mount( 'iib-inbox-root', __( 'Inquiries', 'icode-inquiry-inbox' ) );
	}

	/**
	 * Mount point with the Inquiry Inbox top bar, for extension pages.
	 *
	 * @param string $id    Element ID.
	 * @param string $title Page title.
	 */
	public static function render_app( string $id, string $title ): void {
		self::mount( $id, $title );
	}

	/**
	 * Settings mount point.
	 */
	public function render_settings(): void {
		self::mount( 'iib-settings-root', __( 'Inquiry Inbox settings', 'icode-inquiry-inbox' ) );
	}

	/**
	 * Monochrome menu icon as a data URI. wp-admin's svg-painter repaints the single path in the
	 * admin colour scheme, like the dashicons.
	 */
	public static function menu_icon(): string {
		$file = INQUIRY_INBOX_DIR . 'assets/brand/menu.svg';
		if ( ! is_readable( $file ) ) {
			return 'dashicons-email-alt';
		}
		return 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- WordPress expects a base64 data URI for SVG menu icons; local file.
	}

	/**
	 * Outputs a React mount point with a no-JS fallback.
	 *
	 * @param string $id    Element ID.
	 * @param string $title Page title.
	 */
	private static function mount( string $id, string $title ): void {
		echo '<div class="wrap iib-wrap">';
		Topbar::render();
		printf(
			'<h1 class="screen-reader-text">%1$s</h1><hr class="wp-header-end" /><div id="%2$s" class="iib-root"><p class="iib-loading">%3$s</p></div><noscript><div class="notice notice-error"><p>%4$s</p></div></noscript></div>',
			esc_html( $title ),
			esc_attr( $id ),
			esc_html__( 'Loading…', 'icode-inquiry-inbox' ),
			esc_html__( 'Inquiry Inbox needs JavaScript.', 'icode-inquiry-inbox' )
		);
	}
}
