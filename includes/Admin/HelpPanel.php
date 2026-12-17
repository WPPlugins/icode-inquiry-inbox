<?php
/**
 * Help panel in the product bar: agency contact, quick links and partner resources.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A native <details> disclosure: works without JavaScript, keyboard and screen-reader friendly.
 * A few lines of inline script close it with Escape or a click outside.
 */
final class HelpPanel {

	/**
	 * Markup.
	 */
	public static function render(): string {
		/**
		 * Filters who manages this site (shown at the top of the help panel), e.g. an agency.
		 * Null for nobody, or an array with name, logo, color, contact_name, contact_email,
		 * contact_phone and support_url.
		 *
		 * @param array|null $managed_by Contact.
		 */
		$agency = apply_filters( 'inquiry_inbox_managed_by', null );
		$agency = is_array( $agency ) ? $agency + array_fill_keys( array( 'name', 'logo', 'color', 'contact_name', 'contact_email', 'contact_phone', 'support_url' ), '' ) : null;
		$out    = '<details class="iib-help"><summary class="iib-help__toggle" aria-label="' . esc_attr__( 'Help and contact', 'icode-inquiry-inbox' ) . '">'
			. '<svg class="iib-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-2.3-11.5a2.4 2.4 0 0 1 4.6 1c0 1.6-2.3 2.2-2.3 3.5m0 3h.01"/></svg>'
			. '<span>' . esc_html__( 'Help', 'icode-inquiry-inbox' ) . '</span></summary>'
			. '<div class="iib-help__panel">';

		if ( $agency ) {
			$out .= '<section class="iib-help__agency" style="--iib-agency:' . esc_attr( $agency['color'] ) . '" aria-label="' . esc_attr__( 'Your agency', 'icode-inquiry-inbox' ) . '">';
			if ( $agency['logo'] ) {
				$out .= '<img src="' . esc_url( $agency['logo'] ) . '" alt="' . esc_attr( $agency['name'] ) . '" class="iib-help__logo" />';
			}
			/* translators: %s: agency name */
			$out .= '<p class="iib-help__managed">' . esc_html( sprintf( __( 'Managed by %s', 'icode-inquiry-inbox' ), $agency['name'] ) ) . '</p>';
			$out .= '<ul class="iib-help__contact">';
			if ( $agency['contact_name'] ) {
				$out .= '<li>' . esc_html( $agency['contact_name'] ) . '</li>';
			}
			if ( $agency['contact_email'] ) {
				$out .= '<li><a href="' . esc_url( 'mailto:' . $agency['contact_email'] ) . '">' . esc_html( $agency['contact_email'] ) . '</a></li>';
			}
			if ( $agency['contact_phone'] ) {
				$out .= '<li><a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $agency['contact_phone'] ) ) . '">' . esc_html( $agency['contact_phone'] ) . '</a></li>';
			}
			$out .= '</ul>';
			if ( $agency['support_url'] ) {
				$out .= '<a class="button button-primary iib-help__support" href="' . esc_url( $agency['support_url'], array( 'https', 'http', 'mailto' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ask for support', 'icode-inquiry-inbox' ) . '</a>';
			}
			$out .= '</section>';
		}

		$links = array(
			array( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '#forms' ), __( 'Check form plugins', 'icode-inquiry-inbox' ) ),
		);
		if ( current_user_can( 'manage_options' ) ) {
			$links[] = array( admin_url( 'admin.php?page=' . Menu::SETUP_SLUG ), __( 'Open setup again', 'icode-inquiry-inbox' ) );
			$links[] = DemoMode::help_link();
		}

		/**
		 * Filters the quick links of the help panel.
		 *
		 * @param array $links List of array( url, label ).
		 */
		$links = (array) apply_filters( 'inquiry_inbox_help_links', $links );
		$out  .= '<nav class="iib-help__links" aria-label="' . esc_attr__( 'Quick help', 'icode-inquiry-inbox' ) . '"><ul>';
		foreach ( $links as $l ) {
			$out .= '<li><a href="' . esc_url( $l[0] ) . '">' . esc_html( $l[1] ) . '</a></li>';
		}
		$out .= '</ul></nav>';

		/**
		 * Filters extra HTML at the end of the help panel (escaped by the extension).
		 *
		 * @param string $html HTML.
		 */
		$out .= (string) apply_filters( 'inquiry_inbox_help_panel_html', '' );

		$out .= '<p class="iib-help__version">Inquiry Inbox ' . esc_html( INQUIRY_INBOX_VERSION ) . '</p></div></details>';
		return $out;
	}
}
