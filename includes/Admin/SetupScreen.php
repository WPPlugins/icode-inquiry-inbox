<?php
/**
 * One-step setup after activation.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Activator;
use InquiryInbox\Capabilities;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Asks for industry, cookie banner and currency, then sends the user to the inbox.
 */
final class SetupScreen {

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_post_inquiry_inbox_setup', array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * Redirects to the setup screen once after activation.
	 */
	public function maybe_redirect(): void {
		if ( ! get_transient( Activator::REDIRECT_TRANSIENT ) ) {
			return;
		}
		delete_transient( Activator::REDIRECT_TRANSIENT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the bulk activation flag.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( Capabilities::SETTINGS ) || Settings::get( 'setup_done' ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::SETUP_SLUG ) );
		exit;
	}

	/**
	 * Notices: setup reminder and "setup complete".
	 */
	public function notices(): void {
		$screen = get_current_screen();
		if ( ! current_user_can( Capabilities::SETTINGS ) || ! $screen ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['inquiry_inbox_setup'] ) && 'done' === $_GET['inquiry_inbox_setup'] ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html__( 'Inquiry Inbox is ready. New form submissions from Contact Form 7 and WPForms will appear here automatically.', 'icode-inquiry-inbox' )
			);
			return;
		}
		if ( \InquiryInbox\Support\Dates::is_default_utc() && false !== strpos( (string) $screen->id, Menu::SLUG ) ) {
			printf(
				'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Your site timezone is still UTC+0, so received and reply times may look wrong. Choose your city (e.g. Berlin) as timezone.', 'icode-inquiry-inbox' ),
				esc_url( admin_url( 'options-general.php#timezone_string' ) ),
				esc_html__( 'Set the timezone', 'icode-inquiry-inbox' )
			);
		}
		if ( ! Settings::get( 'setup_done' ) && false === strpos( (string) $screen->id, Menu::SETUP_SLUG ) && in_array( $screen->id, array( 'plugins', 'toplevel_page_' . Menu::SLUG ), true ) ) {
			printf(
				'<div class="notice notice-info"><p>%1$s <a class="button button-primary" href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Inquiry Inbox works out of the box. Take 30 seconds to pick your industry and cookie banner setting.', 'icode-inquiry-inbox' ),
				esc_url( admin_url( 'admin.php?page=' . Menu::SETUP_SLUG ) ),
				esc_html__( 'Finish setup', 'icode-inquiry-inbox' )
			);
		}
	}

	/**
	 * Saves the setup form.
	 */
	public function handle(): void {
		if ( ! current_user_can( Capabilities::SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'icode-inquiry-inbox' ), 403 );
		}
		check_admin_referer( 'inquiry_inbox_setup' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by Industries::sanitize().
		$industries = \InquiryInbox\Segmentation\Industries::sanitize( isset( $_POST['industries'] ) ? (array) wp_unslash( $_POST['industries'] ) : array() );
		$industries = $industries ? $industries : array( 'hotel' );
		$consent    = ! isset( $_POST['consent_banner'] ) || 'no' !== $_POST['consent_banner'];
		$currency   = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : 'EUR';

		// First setup: exactly the chosen presets. Later: switch without losing data (hide, never delete).
		if ( ! get_option( Presets::OPTION ) || ( ! Settings::get( 'setup_done' ) && ! self::has_inquiries() ) ) {
			Presets::save( Presets::for_industries( $industries ) );
		}
		Presets::apply_industries( $industries );

		Settings::update(
			array(
				'setup_done'       => true,
				'wait_for_consent' => $consent,
				'currency'         => $currency,
			)
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::SLUG . '&inquiry_inbox_setup=done' ) );
		exit;
	}

	/**
	 * Whether any inquiry was saved yet.
	 */
	private static function has_inquiries(): bool {
		global $wpdb;
		$t = esc_sql( \InquiryInbox\Database\Schema::inquiries() );
		return (bool) $wpdb->get_var( "SELECT id FROM {$t} LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Renders the setup screen.
	 */
	public static function render(): void {
		$s          = Settings::all();
		$active     = \InquiryInbox\Segmentation\Industries::active();
		$consent    = $s['setup_done'] ? ( $s['wait_for_consent'] ? 'yes' : 'no' ) : 'yes';
		$currencies = Settings::currencies();
		?>
		<div class="wrap iib-wrap iib-setup">
			<div class="iib-setup__inner">
			<header class="iib-setup__head">
				<?php echo self::brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup. ?>
				<div>
					<h1 class="iib-page-title"><?php esc_html_e( 'Welcome to Inquiry Inbox', 'icode-inquiry-inbox' ); ?></h1>
					<p class="iib-page-subtitle"><?php esc_html_e( 'Every form submission is now saved in one inbox, sorted and tagged with where it came from. Your forms stay as they are. Three quick questions:', 'icode-inquiry-inbox' ); ?></p>
				</div>
			</header>

			<form class="iib-setup__card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="inquiry_inbox_setup" />
				<?php wp_nonce_field( 'inquiry_inbox_setup' ); ?>

				<fieldset>
					<legend><?php esc_html_e( '1. What kind of business is this?', 'icode-inquiry-inbox' ); ?></legend>
					<p class="iib-setup__hint"><?php esc_html_e( 'Pick one or more – e.g. Hotel and Event location. Each brings its segments, inquiry fields, reply templates (German and English), reply targets and report words. You can change this later without losing anything.', 'icode-inquiry-inbox' ); ?></p>
					<div class="iib-setup__grid">
					<?php foreach ( \InquiryInbox\Segmentation\Industries::all() as $id => $ind ) : ?>
						<label class="iib-choice">
							<input type="checkbox" name="industries[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $active, true ) ); ?> />
							<span><strong><?php echo esc_html( $ind['label'] ); ?></strong>
							<small><?php echo esc_html( \InquiryInbox\Segmentation\Industries::summary( $id ) ); ?></small></span>
						</label>
					<?php endforeach; ?>
					</div>
				</fieldset>

				<fieldset>
					<legend><?php esc_html_e( '2. Does this site use a cookie consent banner?', 'icode-inquiry-inbox' ); ?></legend>
					<label class="iib-choice">
						<input type="radio" name="consent_banner" value="yes" <?php checked( 'yes', $consent ); ?> />
						<span><strong><?php esc_html_e( 'Yes', 'icode-inquiry-inbox' ); ?></strong>
						<small><?php esc_html_e( 'Source tracking waits until the visitor accepts cookies.', 'icode-inquiry-inbox' ); ?></small></span>
					</label>
					<label class="iib-choice">
						<input type="radio" name="consent_banner" value="no" <?php checked( 'no', $consent ); ?> />
						<span><strong><?php esc_html_e( 'No', 'icode-inquiry-inbox' ); ?></strong>
						<small><?php esc_html_e( 'Source tracking starts immediately.', 'icode-inquiry-inbox' ); ?></small></span>
					</label>
					<div class="iib-consent-help" id="iib-consent-help" <?php echo 'yes' === $consent ? '' : 'hidden'; ?>>
						<?php self::consent_instructions(); ?>
					</div>
				</fieldset>

				<fieldset>
					<legend><label for="iib-currency"><?php esc_html_e( '3. Currency for booking values', 'icode-inquiry-inbox' ); ?></label></legend>
					<select id="iib-currency" name="currency">
						<?php foreach ( $currencies as $code ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, $s['currency'] ); ?>><?php echo esc_html( $code ); ?></option>
						<?php endforeach; ?>
					</select>
				</fieldset>

				<p>
					<button type="submit" class="button button-primary iib-setup__submit"><?php esc_html_e( 'Save and open the inbox', 'icode-inquiry-inbox' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'You can change all of this later under Inquiries → Settings.', 'icode-inquiry-inbox' ); ?></p>
			</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Brand mark (colour version) for the setup screen and empty states.
	 */
	public static function brand_mark(): string {
		$file = INQUIRY_INBOX_DIR . 'assets/brand/mark.svg';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		$svg = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		return str_replace( '<svg ', '<svg class="iib-setup__mark" aria-hidden="true" focusable="false" ', $svg );
	}

	/**
	 * Short instructions for connecting a cookie banner (also shown in Settings → Privacy).
	 */
	public static function consent_instructions(): void {
		?>
		<p><strong><?php esc_html_e( 'Connect your banner in one step:', 'icode-inquiry-inbox' ); ?></strong>
		<?php esc_html_e( 'add this line to the code your banner runs when a visitor accepts the Statistics or Marketing category:', 'icode-inquiry-inbox' ); ?></p>
		<code>window.InquiryInbox &amp;&amp; InquiryInbox.grantConsent();</code>
		<p><?php esc_html_e( 'Borlabs Cookie and Real Cookie Banner have an "opt-in code" field for this. For Cookiebot, Complianz and CookieYes, ready-made snippets are in README.md.', 'icode-inquiry-inbox' ); ?></p>
		<p><?php esc_html_e( 'Until consent is given, inquiries are still saved; their source shows as "No data".', 'icode-inquiry-inbox' ); ?></p>
		<?php
	}
}
