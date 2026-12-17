<?php
/**
 * "Update to 1.0": guided check after moving from Inquiry Inbox 0.x.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Capabilities;
use InquiryInbox\Database\PrefixMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Inquiry Inbox 0.x was one plugin; 1.0 is Inquiry Inbox (free) plus Inquiry Inbox Pro. The data
 * moves automatically (PrefixMigration). This screen shows what moved, which features of this
 * site now belong to Pro, and – with Pro – the licence and scheduled events. Nothing is deleted,
 * with or without Pro. Also available as "wp inquiry-inbox migrate --status".
 */
final class MigrationScreen {

	public const SLUG = 'inquiry-inbox-migration';

	public const ACK_OPTION = 'inquiry_inbox_migration_ack';

	/**
	 * Hooks.
	 */
	public static function register_hooks(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_head', array( self::class, 'hide_item' ) );
		add_action( 'admin_post_inquiry_inbox_migration_done', array( self::class, 'done' ) );
	}

	/**
	 * Whether this site came from 0.x and the check was not confirmed yet.
	 */
	public static function pending(): bool {
		return is_array( get_option( PrefixMigration::REPORT_OPTION ) ) && ! get_option( self::ACK_OPTION );
	}

	/**
	 * Hidden page.
	 */
	public static function menu(): void {
		Menu::$hooks['migration'] = (string) add_submenu_page( Menu::SLUG, __( 'Update to Inquiry Inbox 1.0', 'icode-inquiry-inbox' ), __( 'Update to 1.0', 'icode-inquiry-inbox' ), Capabilities::SETTINGS, self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Out of the menu.
	 */
	public static function hide_item(): void {
		remove_submenu_page( Menu::SLUG, self::SLUG );
	}

	/**
	 * Features of 0.x that belong to Inquiry Inbox Pro and are in use on this site (from the
	 * data alone, so this works without Pro).
	 *
	 * @return string[] Descriptions.
	 */
	public static function pro_features_in_use(): array {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off schema check on an admin screen.
		$exists = static fn( string $t ) => $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
		$count  = static function ( string $t ) use ( $wpdb, $exists ): int {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
			return $exists( $t ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) ) : 0;
		};
		$push   = $count( $wpdb->prefix . 'inquiry_inbox_push_subscriptions' );
		if ( $push ) {
			/* translators: %d: number of devices */
			$out[] = sprintf( _n( 'Phone alerts on %d device', 'Phone alerts on %d devices', $push, 'icode-inquiry-inbox' ), $push );
		}
		$alerts = get_option( 'inquiry_inbox_alerts' );
		if ( is_array( $alerts ) && ( ! empty( $alerts['slack_url'] ) || ! empty( $alerts['teams_url'] ) || ! empty( $alerts['telegram']['token'] ) ) ) {
			$out[] = __( 'Slack, Teams or Telegram alerts', 'icode-inquiry-inbox' );
		}
		if ( get_option( 'inquiry_inbox_esc_policies' ) || get_option( 'inquiry_inbox_teams' ) ) {
			$out[] = __( 'Escalation steps and teams', 'icode-inquiry-inbox' );
		}
		$fields = get_option( 'inquiry_inbox_custom_fields' );
		if ( is_array( $fields ) && $fields ) {
			$out[] = __( 'Own inquiry fields', 'icode-inquiry-inbox' );
		}
		if ( get_option( 'inquiry_inbox_form_mappings' ) ) {
			$out[] = __( 'Field mapping of forms', 'icode-inquiry-inbox' );
		}
		$conn = get_option( 'inquiry_inbox_connections' );
		if ( is_array( $conn ) && ( ! empty( $conn['universal']['enabled'] ) || ! empty( $conn['inbound']['enabled'] ) ) ) {
			$out[] = __( 'Universal capture or inbound webhook', 'icode-inquiry-inbox' );
		}
		$settings = get_option( 'inquiry_inbox_settings' );
		if ( is_array( $settings ) && ! empty( $settings['webhook_url'] ) ) {
			$out[] = __( 'Webhook for new inquiries', 'icode-inquiry-inbox' );
		}
		$agency = get_option( 'inquiry_inbox_agency' );
		if ( ( is_array( $agency ) && ! empty( $agency['enabled'] ) ) || get_option( 'inquiry_inbox_agency_links' ) || get_option( 'inquiry_inbox_agency_sites' ) ) {
			$out[] = __( 'Agency features (agency mode, client overview, connections)', 'icode-inquiry-inbox' );
		}
		return $out;
	}

	/**
	 * Steps of the check.
	 *
	 * @return array<int,array{state:string,title:string,text:string}> state: ok|todo|info.
	 */
	public static function steps(): array {
		$report = get_option( PrefixMigration::REPORT_OPTION );
		$report = is_array( $report ) ? $report : array();
		$rows   = array();
		foreach ( (array) ( $report['counts'] ?? array() ) as $table => $n ) {
			$rows[] = $table . ': ' . number_format_i18n( (int) $n );
		}
		$steps    = array();
		$steps[]  = array(
			'state' => 'conflict' === ( $report['status'] ?? '' ) ? 'todo' : 'ok',
			'title' => __( 'Data moved to the 1.0 names', 'icode-inquiry-inbox' ),
			'text'  => 'conflict' === ( $report['status'] ?? '' )
				? __( 'Some tables existed twice; the old ones were kept and nothing was deleted. Please contact support.', 'icode-inquiry-inbox' )
				/* translators: %s: list of tables with rows */
				: sprintf( __( 'Inquiries, timeline, settings, users, roles and scheduled events were moved without copying. Rows: %s.', 'icode-inquiry-inbox' ), implode( ', ', $rows ) ),
		);
		$pro      = did_action( 'inquiry_inbox_pro_loaded' ) > 0;
		$features = self::pro_features_in_use();
		if ( $features ) {
			$steps[] = array(
				'state' => $pro ? 'ok' : 'todo',
				'title' => $pro ? __( 'Inquiry Inbox Pro is active', 'icode-inquiry-inbox' ) : __( 'Install Inquiry Inbox Pro to keep these features', 'icode-inquiry-inbox' ),
				/* translators: %s: list of features */
				'text'  => sprintf( __( 'This site uses: %s. The settings and data are kept either way.', 'icode-inquiry-inbox' ), implode( ', ', $features ) ),
			);
		} else {
			$steps[] = array(
				'state' => 'ok',
				'title' => __( 'No Pro features in use', 'icode-inquiry-inbox' ),
				'text'  => __( 'Everything this site uses is part of the free Inquiry Inbox.', 'icode-inquiry-inbox' ),
			);
		}
		$steps[] = array(
			'state' => wp_next_scheduled( 'inquiry_inbox_health_daily' ) ? 'ok' : 'todo',
			'title' => __( 'Scheduled checks', 'icode-inquiry-inbox' ),
			'text'  => wp_next_scheduled( 'inquiry_inbox_health_daily' ) ? __( 'The daily health check of the form plugins is scheduled.', 'icode-inquiry-inbox' ) : __( 'The daily health check is not scheduled yet; it is added on the next page load.', 'icode-inquiry-inbox' ),
		);

		/**
		 * Filters the steps of the 1.0 update check (Inquiry Inbox Pro adds licence and alerts).
		 *
		 * @param array $steps Steps: state (ok|todo|info), title, text.
		 */
		return array_values( (array) apply_filters( 'inquiry_inbox_migration_steps', $steps ) );
	}

	/**
	 * Notice link (Inquiry Inbox screens).
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Page.
	 */
	public static function render(): void {
		echo '<div class="wrap iib-wrap iib-migration"><h1>' . esc_html__( 'Update to Inquiry Inbox 1.0', 'icode-inquiry-inbox' ) . '</h1>';
		echo '<p>' . esc_html__( 'Inquiry Inbox is now two plugins: the free Inquiry Inbox (inbox, all form plugins, segments, replies, privacy) and Inquiry Inbox Pro (team, alerts, escalation, reports, custom fields, webhooks, agency tools). Your data stays where it is.', 'icode-inquiry-inbox' ) . '</p><ol class="iib-migration__steps">';
		foreach ( self::steps() as $s ) {
			$label = array(
				'ok'   => __( 'Done', 'icode-inquiry-inbox' ),
				'todo' => __( 'To do', 'icode-inquiry-inbox' ),
				'info' => __( 'Note', 'icode-inquiry-inbox' ),
			)[ $s['state'] ] ?? '';
			printf(
				'<li class="iib-migration__step is-%1$s"><span class="iib-chip">%2$s</span> <strong>%3$s</strong><p>%4$s</p></li>',
				esc_attr( $s['state'] ),
				esc_html( $label ),
				esc_html( $s['title'] ),
				esc_html( $s['text'] )
			);
		}
		echo '</ol><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'inquiry_inbox_migration_done' );
		echo '<input type="hidden" name="action" value="inquiry_inbox_migration_done" />';
		submit_button( __( 'Checked – hide this notice', 'icode-inquiry-inbox' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . Menu::SLUG ) ) . '">' . esc_html__( 'Open inbox', 'icode-inquiry-inbox' ) . '</a></form>';
		echo '<p class="description">' . esc_html__( 'Command line: wp inquiry-inbox migrate --status', 'icode-inquiry-inbox' ) . '</p></div>';
	}

	/**
	 * Confirms the check.
	 */
	public static function done(): void {
		if ( ! current_user_can( Capabilities::SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'icode-inquiry-inbox' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'inquiry_inbox_migration_done' );
		update_option( self::ACK_OPTION, gmdate( 'Y-m-d H:i:s' ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::SLUG ) );
		exit;
	}
}
