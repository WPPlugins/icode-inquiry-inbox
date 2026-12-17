<?php
/**
 * Admin assets.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Attribution\ChannelClassifier;
use InquiryInbox\Plugin;
use InquiryInbox\Capabilities;
use InquiryInbox\Rest\SettingsController;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the built React apps on the plugin screens.
 */
final class Assets {

	/**
	 * Version of the JavaScript extension API (window.inquiryInbox and its hooks).
	 */
	public const API_VERSION = 1;

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Marks the plugin's own screens (background colour, no footer).
	 *
	 * @param string $classes Classes.
	 */
	public function body_class( $classes ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->id, array_values( Menu::$hooks ), true ) ) {
			$classes .= ' iib-screen';
		}
		return (string) $classes;
	}

	/**
	 * Enqueues the right app for the current screen.
	 *
	 * @param string $hook Page hook suffix.
	 */
	public function enqueue( string $hook ): void {
		$map = array(
			'inbox'    => 'inbox',
			'settings' => 'settings',
		);
		if ( 'index.php' === $hook ) {
			wp_enqueue_style( 'inquiry-inbox-dashboard-widget', INQUIRY_INBOX_URL . 'assets/css/dashboard-widget.css', array(), INQUIRY_INBOX_VERSION );
			return;
		}
		foreach ( $map as $key => $entry ) {
			if ( isset( Menu::$hooks[ $key ] ) && Menu::$hooks[ $key ] === $hook ) {
				$this->enqueue_app( $entry );
				// Help panel in the top bar.
				wp_enqueue_script( 'inquiry-inbox-help-panel', INQUIRY_INBOX_URL . 'assets/js/help-panel.js', array(), INQUIRY_INBOX_VERSION, true );
				return;
			}
		}
		// The setup screen is plain PHP but shares the design tokens and components.
		if ( in_array( $hook, array( Menu::$hooks['setup'] ?? '-', Menu::$hooks['migration'] ?? '-' ), true ) && is_readable( INQUIRY_INBOX_DIR . 'build/settings.css' ) ) {
			wp_enqueue_style( 'inquiry-inbox-setup', INQUIRY_INBOX_URL . 'build/settings.css', array(), INQUIRY_INBOX_VERSION );
			wp_enqueue_style( 'inquiry-inbox-setup-screen', INQUIRY_INBOX_URL . 'assets/css/setup.css', array( 'inquiry-inbox-setup' ), INQUIRY_INBOX_VERSION );
			wp_enqueue_script( 'inquiry-inbox-setup-screen', INQUIRY_INBOX_URL . 'assets/js/setup.js', array(), INQUIRY_INBOX_VERSION, true );
		}
	}

	/**
	 * Enqueues one build entry with its generated dependencies.
	 *
	 * @param string $entry Entry name (build/{entry}.js).
	 */
	private function enqueue_app( string $entry ): void {
		$asset_file = INQUIRY_INBOX_DIR . 'build/' . $entry . '.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-date', 'wp-url' ),
			'version'      => INQUIRY_INBOX_VERSION,
		);
		$handle     = 'inquiry-inbox-' . $entry;

		if ( 'settings' === $entry ) {
			wp_enqueue_media();
		}
		self::register_shared();

		/**
		 * Filters extra script handles an admin app depends on. Extensions register their scripts
		 * (depending on "inquiry-inbox-shared") and add them here, so their hooks are in place
		 * before the app renders.
		 *
		 * @param string[] $handles Script handles.
		 * @param string   $entry   App: inbox or settings.
		 */
		$extra = (array) apply_filters( 'inquiry_inbox_app_script_dependencies', array(), $entry );
		wp_enqueue_script( $handle, INQUIRY_INBOX_URL . 'build/' . $entry . '.js', array_values( array_unique( array_merge( $asset['dependencies'], array( 'inquiry-inbox-shared' ), $extra ) ) ), $asset['version'], true );
		wp_set_script_translations( $handle, 'icode-inquiry-inbox' );

		wp_enqueue_style( 'wp-components' );
		if ( is_readable( INQUIRY_INBOX_DIR . 'build/' . $entry . '.css' ) ) {
			wp_enqueue_style( $handle, INQUIRY_INBOX_URL . 'build/' . $entry . '.css', array( 'wp-components' ), $asset['version'] );
		}
	}

	/**
	 * Registers the shared library (window.inquiryInbox: components, API helpers and the hooks
	 * extensions use). Also used by extension apps such as the reports of Inquiry Inbox Pro.
	 */
	public static function register_shared(): void {
		if ( wp_script_is( 'inquiry-inbox-shared', 'registered' ) ) {
			return;
		}
		$asset_file = INQUIRY_INBOX_DIR . 'build/shared.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-hooks' ),
			'version'      => INQUIRY_INBOX_VERSION,
		);
		wp_register_script( 'inquiry-inbox-shared', INQUIRY_INBOX_URL . 'build/shared.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'inquiry-inbox-shared', 'icode-inquiry-inbox' );
		wp_add_inline_script( 'inquiry-inbox-shared', 'window.inquiryInboxData=' . wp_json_encode( self::app_data() ) . ';', 'before' );
	}

	/**
	 * Bootstrap data for all apps.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		$user     = wp_get_current_user();
		$segments = array_map(
			static fn( $s ) => array(
				'slug'   => $s['slug'],
				'label'  => $s['label'],
				'color'  => $s['color'],
				'hidden' => ! empty( $s['hidden'] ),
				'target' => \InquiryInbox\Support\ReplyTargets::for_segment( (string) $s['slug'] ),
			),
			Presets::get()
		);

		return array(
			'apiVersion'   => self::API_VERSION,
			'pro'          => false,
			'upsell'       => Upsell::data(),
			'migration'    => MigrationScreen::pending() && current_user_can( Capabilities::SETTINGS ) ? MigrationScreen::url() : '',
			'reportsUrl'   => isset( Menu::$hooks['reports'] ) ? admin_url( 'admin.php?page=' . Menu::REPORTS_SLUG ) : '',
			'siteName'     => \InquiryInbox\Notifications\Mailer::site_name(),
			'statuses'     => Status::labels(),
			'channels'     => ChannelClassifier::labels(),
			'segments'     => $segments,
			'assignees'    => SettingsController::assignees(),
			'currentUser'  => array(
				'id'          => (int) $user->ID,
				'name'        => (string) $user->display_name,
				'email'       => (string) $user->user_email,
				'canManage'   => current_user_can( Capabilities::MANAGE ),
				'canSettings' => current_user_can( Capabilities::SETTINGS ),
			),
			'threshold'    => (int) Settings::get( 'threshold_minutes' ),
			'currency'     => (string) Settings::get( 'currency' ),
			'vocab'        => \InquiryInbox\Segmentation\Industries::vocab(),
			'industries'   => \InquiryInbox\Segmentation\Industries::active(),
			'currencies'   => Settings::currencies(),
			// Raw URL for JS: wp_nonce_url() would HTML-escape "&" to "&amp;" and break the nonce parameter.
			'exportUrl'    => add_query_arg( '_wpnonce', wp_create_nonce( 'inquiry_inbox_export' ), admin_url( 'admin-post.php?action=inquiry_inbox_export' ) ),
			'urls'         => array(
				'inbox'    => admin_url( 'admin.php?page=' . Menu::SLUG ),
				'reports'  => isset( Menu::$hooks['reports'] ) ? admin_url( 'admin.php?page=' . Menu::REPORTS_SLUG ) : '',
				'settings' => admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG ),
				'newUser'  => admin_url( 'user-new.php' ),
			),
			// Dates and numbers follow the site language (de_DE → 20.11.2026, 850,00 €), not the user's UI language.
			'locale'       => str_replace( '_', '-', (string) preg_replace( '/_formal$/', '', (string) get_locale() ) ),
			'forms'        => self::form_links(),
			'siteLang'     => \InquiryInbox\Segmentation\Presets::site_lang(),
			'savedViews'   => \InquiryInbox\Rest\ViewsController::views(),
			'prefs'        => \InquiryInbox\Rest\ViewsController::prefs(),
			'timezone'     => wp_timezone_string(),
			'followupDays' => (int) Settings::get( 'followup_days' ),
			'forms_list'   => self::forms_list(),
			'customFields' => array(),
			'csvDelimiter' => CsvExport::delimiter(),
			'brand'        => array( 'mark' => INQUIRY_INBOX_URL . 'assets/brand/mark.svg' ),
			'hotelName'    => \InquiryInbox\Notifications\ReplyService::hotel_name(),
		);
	}

	/**
	 * Bootstrap data with the additions of extensions.
	 *
	 * @return array<string,mixed>
	 */
	public static function app_data(): array {
		/**
		 * Filters the bootstrap data of the admin apps (window.inquiryInboxData).
		 *
		 * @param array $data Data.
		 */
		return (array) apply_filters( 'inquiry_inbox_app_data', self::data() );
	}

	/**
	 * Forms that have sent inquiries, for the Form filter ("cf7:5" => "Kontakt (Contact Form 7)").
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	private static function forms_list(): array {
		$out = array();
		foreach ( Plugin::instance()->inquiries()->distinct_forms() as $form ) {
			$name  = '' !== $form['form_name'] ? $form['form_name'] : '#' . $form['form_id'];
			$out[] = array(
				'value' => $form['form_plugin'] . ':' . $form['form_id'],
				'label' => $name,
				'via'   => \InquiryInbox\Adapters\AdapterRegistry::label_for( $form['form_plugin'] ),
			);
		}
		return $out;
	}

	/**
	 * Admin links to the form lists of active form plugins (empty inbox state).
	 *
	 * @return array<int,array{id:string,label:string,url:string}>
	 */
	public static function form_links(): array {
		$urls = array(
			'cf7'          => admin_url( 'admin.php?page=wpcf7' ),
			'wpforms'      => admin_url( 'admin.php?page=wpforms-overview' ),
			'elementor'    => admin_url( 'edit.php?post_type=elementor_library' ),
			'gravityforms' => admin_url( 'admin.php?page=gf_edit_forms' ),
			'fluentforms'  => admin_url( 'admin.php?page=fluent_forms' ),
			'forminator'   => admin_url( 'admin.php?page=forminator-cform' ),
			'ninjaforms'   => admin_url( 'admin.php?page=ninja-forms' ),
			'metform'      => admin_url( 'edit.php?post_type=metform-form' ),
			'sureforms'    => admin_url( 'edit.php?post_type=sureforms_form' ),
			'formidable'   => admin_url( 'admin.php?page=formidable' ),
			'everestforms' => admin_url( 'admin.php?page=evf-builder' ),
		);
		$out  = array();
		foreach ( \InquiryInbox\Adapters\AdapterRegistry::describe() as $adapter ) {
			if ( $adapter['available'] && isset( $urls[ $adapter['id'] ] ) ) {
				$out[] = array(
					'id'    => $adapter['id'],
					'label' => $adapter['label'],
					'url'   => $urls[ $adapter['id'] ],
				);
			}
		}
		return $out;
	}
}
