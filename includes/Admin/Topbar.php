<?php
/**
 * Product bar at the top of every plugin page.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Notifications\ReplyService;
use InquiryInbox\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered so it shows without layout shift: plugin mark, name, hotel name, form status,
 * "needs reply" bell and the current user's initials. No external resources.
 */
final class Topbar {

	/**
	 * Initials of a display name ("Petra Test" → "PT").
	 *
	 * @param string $name Name.
	 */
	public static function initials( string $name ): string {
		$parts = preg_split( '/[\s\-_.@]+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $parts ) {
			return '?';
		}
		$first = mb_substr( $parts[0], 0, 1 );
		$last  = count( $parts ) > 1 ? mb_substr( $parts[ count( $parts ) - 1 ], 0, 1 ) : '';
		return mb_strtoupper( $first . $last );
	}

	/**
	 * Inline stroke icon.
	 *
	 * @param string $d Path data (24×24).
	 */
	private static function icon( string $d ): string {
		return '<svg class="iib-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $d ) . '"/></svg>';
	}

	/**
	 * Prints the bar.
	 */
	public static function render(): void {
		$user    = wp_get_current_user();
		$forms   = Assets::form_links();
		$waiting = Plugin::instance()->reports()->unanswered();
		$inbox   = admin_url( 'admin.php?page=' . Menu::SLUG );

		if ( $forms ) {
			$names  = wp_list_pluck( $forms, 'label' );
			$labels = implode( ', ', $names );
			$short  = count( $names ) > 2
				? sprintf(
					/* translators: 1: two plugin names, 2: number of further plugins */
					__( '%1$s and %2$d more', 'icode-inquiry-inbox' ),
					implode( ', ', array_slice( $names, 0, 2 ) ),
					count( $names ) - 2
				)
				: $labels;
			$forms_html  = '<span class="iib-topbar__forms is-ok" title="' . esc_attr( $labels ) . '">' . self::icon( 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-3.5-9 2.5 2.5 4.5-5' );
			$forms_html .= '<span>' . esc_html(
				sprintf(
					/* translators: %s: form plugin names, e.g. "WPForms, Contact Form 7" */
					__( 'Forms connected: %s', 'icode-inquiry-inbox' ),
					$short
				)
			) . '</span></span>';
		} else {
			$forms_html  = '<a class="iib-topbar__forms is-warning" href="' . esc_url( admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG . '#forms' ) ) . '">' . self::icon( 'M12 9v4m0 4h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z' );
			$forms_html .= '<span>' . esc_html__( 'No form plugin found', 'icode-inquiry-inbox' ) . '</span></a>';
		}

		$bell_label = $waiting
			? sprintf(
				/* translators: %d: number of inquiries */
				_n( '%d inquiry needs a reply', '%d inquiries need a reply', $waiting, 'icode-inquiry-inbox' ),
				$waiting
			)
			: __( 'No inquiry needs a reply', 'icode-inquiry-inbox' );

		printf(
			'<header class="iib-topbar"><a class="iib-topbar__brand" href="%1$s"><img src="%2$s" width="32" height="32" alt="" /><span>Inquiry Inbox</span></a><span class="iib-topbar__hotel">%3$s</span><span class="iib-topbar__spacer"></span>%4$s%11$s<a class="iib-topbar__bell" href="%5$s" aria-label="%6$s" title="%6$s">%7$s%8$s</a><span class="iib-avatar iib-avatar--me" title="%9$s" aria-hidden="true">%10$s</span></header>',
			esc_url( $inbox ),
			esc_url( INQUIRY_INBOX_URL . 'assets/brand/mark.svg' ),
			esc_html( ReplyService::hotel_name() ),
			$forms_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			esc_url( add_query_arg( 'view', 'needs_reply', $inbox ) ),
			esc_attr( $bell_label ),
			self::icon( 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9Zm4.3 13a1.94 1.94 0 0 0 3.4 0' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
			$waiting ? '<span class="iib-topbar__badge">' . esc_html( number_format_i18n( min( $waiting, 99 ) ) . ( $waiting > 99 ? '+' : '' ) ) . '</span>' : '',
			esc_attr( $user->display_name ),
			esc_html( self::initials( (string) $user->display_name ) ),
			( DemoMode::on() ? '<a class="iib-topbar__demo" href="' . esc_url( DemoMode::url( false ) ) . '" title="' . esc_attr__( 'End demo mode (removes the sample data)', 'icode-inquiry-inbox' ) . '">' . esc_html__( 'Demo mode', 'icode-inquiry-inbox' ) . '</a>' : '' ) . HelpPanel::render() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in HelpPanel.
		);
	}
}
