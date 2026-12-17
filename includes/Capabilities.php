<?php
/**
 * Capabilities and the "Inquiry Agent" role.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

defined( 'ABSPATH' ) || exit;

/**
 * Registers custom capabilities and keeps role access in sync with settings.
 */
final class Capabilities {

	public const VIEW     = 'inquiry_inbox_view_inquiries';
	public const MANAGE   = 'inquiry_inbox_manage_inquiries';
	public const SETTINGS = 'inquiry_inbox_manage_settings';

	public const AGENT_ROLE = 'inquiry_inbox_agent';

	/**
	 * Roles that always have inbox access and cannot be toggled in settings.
	 */
	public const ALWAYS_ROLES = array( 'administrator', self::AGENT_ROLE );

	/**
	 * Adds capabilities to administrators and creates the Inquiry Agent role.
	 */
	public static function install(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::VIEW );
			$admin->add_cap( self::MANAGE );
			$admin->add_cap( self::SETTINGS );
		}

		if ( ! get_role( self::AGENT_ROLE ) ) {
			// "read" is required by WordPress to log in to wp-admin; no content editing caps.
			add_role(
				self::AGENT_ROLE,
				'Inquiry Agent',
				array(
					'read'       => true,
					self::VIEW   => true,
					self::MANAGE => true,
				)
			);
		}

		self::sync_access_roles( (array) Settings::get( 'access_roles' ) );
	}

	/**
	 * Removes all plugin capabilities and the agent role (used by uninstall).
	 */
	public static function uninstall(): void {
		foreach ( array_keys( wp_roles()->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->remove_cap( self::VIEW );
				$role->remove_cap( self::MANAGE );
				$role->remove_cap( self::SETTINGS );
			}
		}
		remove_role( self::AGENT_ROLE );
	}

	/**
	 * Grants view + manage to the selected extra roles and removes them from all others.
	 *
	 * @param string[] $roles Extra role slugs from the "Roles with inbox access" setting.
	 */
	public static function sync_access_roles( array $roles ): void {
		foreach ( wp_roles()->roles as $role_name => $unused ) {
			if ( in_array( $role_name, self::ALWAYS_ROLES, true ) ) {
				continue;
			}
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			if ( in_array( $role_name, $roles, true ) ) {
				$role->add_cap( self::VIEW );
				$role->add_cap( self::MANAGE );
			} else {
				$role->remove_cap( self::VIEW );
				$role->remove_cap( self::MANAGE );
			}
		}

		/**
		 * Fires after inbox access was granted to or removed from roles.
		 */
		do_action( 'inquiry_inbox_access_roles_changed' );
	}

	/**
	 * Hooks: translated role name, agents land in the inbox after login.
	 */
	public function register_hooks(): void {
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
		add_action( 'admin_init', array( $this, 'redirect_agent_dashboard' ) );
		add_filter( 'gettext_with_context_default', array( $this, 'translate_role_name' ), 10, 3 );
	}

	/**
	 * Role names are translated with the "User role" context in the default domain; translate ours.
	 *
	 * @param string $translation Translation.
	 * @param string $text        Original.
	 * @param string $context     Context.
	 */
	public function translate_role_name( $translation, $text, $context ) {
		if ( 'User role' === $context && 'Inquiry Agent' === $text ) {
			return self::agent_role_label();
		}
		return $translation;
	}

	/**
	 * Sends Inquiry Agents straight to the inbox after logging in.
	 *
	 * @param string             $redirect_to Default target.
	 * @param string             $requested   Requested target.
	 * @param \WP_User|\WP_Error $user       User.
	 */
	public function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof \WP_User && self::is_agent_only( $user ) && ( '' === $requested || admin_url() === $requested ) ) {
			return admin_url( 'admin.php?page=inquiry-inbox' );
		}
		return $redirect_to;
	}

	/**
	 * Agents have nothing to do on the WP dashboard; send them to the inbox.
	 */
	public function redirect_agent_dashboard(): void {
		global $pagenow;
		if ( 'index.php' !== $pagenow || wp_doing_ajax() || ! empty( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$user = wp_get_current_user();
		if ( self::is_agent_only( $user ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=inquiry-inbox' ) );
			exit;
		}
	}

	/**
	 * Whether the user's only role is Inquiry Agent.
	 *
	 * @param \WP_User $user User.
	 */
	private static function is_agent_only( \WP_User $user ): bool {
		return array( self::AGENT_ROLE ) === array_values( (array) $user->roles );
	}

	/**
	 * Translated display name for the agent role (role names are stored untranslated).
	 */
	public static function agent_role_label(): string {
		return __( 'Inquiry Agent', 'icode-inquiry-inbox' );
	}
}
