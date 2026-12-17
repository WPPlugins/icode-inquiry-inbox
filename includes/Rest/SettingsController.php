<?php
/**
 * Settings REST endpoints.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Rest;

use InquiryInbox\Adapters\AdapterRegistry;
use InquiryInbox\Plugin;
use InquiryInbox\Capabilities;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * /inquiry-inbox/v1/settings…
 */
class SettingsController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/reset-segments',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset_segments' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/industries',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'apply_industries' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
			)
		);
	}

	/**
	 * GET /settings.
	 */
	public function show() {
		return rest_ensure_response( self::payload() );
	}

	/**
	 * POST /settings {settings?, segments?}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save( WP_REST_Request $request ) {
		$settings = $request->get_param( 'settings' );
		$segments = $request->get_param( 'segments' );

		// Validate everything first; save nothing unless all of it is valid.
		$errors = array_merge(
			is_array( $settings ) ? Settings::errors( $settings ) : array(),
			is_array( $segments ) ? self::segment_errors( $segments ) : array()
		);

		/**
		 * Filters problems in the other sections of POST /settings (e.g. alerts, teams and
		 * custom fields of Inquiry Inbox Pro). Nothing is saved while there is a problem.
		 *
		 * @param string[]        $errors  Problems.
		 * @param WP_REST_Request $request Request.
		 */
		$errors = array_values( (array) apply_filters( 'inquiry_inbox_settings_section_errors', $errors, $request ) );
		if ( $errors ) {
			$message = 1 === count( $errors )
				? $errors[0]
				/* translators: %d: number of problems */
				: sprintf( _n( 'Nothing was saved. Please fix %d problem.', 'Nothing was saved. Please fix %d problems.', count( $errors ), 'icode-inquiry-inbox' ), count( $errors ) );
			return new \WP_Error(
				'inquiry_inbox_invalid_settings',
				$message,
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}

		if ( is_array( $settings ) ) {
			Settings::update( $settings );
		}
		if ( is_array( $segments ) ) {
			$before_slugs = array_column( Presets::get(), 'slug' );
			$after_slugs  = array_column( Presets::save( $segments ), 'slug' );
			self::move_deleted_segments( array_diff( $before_slugs, $after_slugs ), (array) $request->get_param( 'segment_moves' ), $after_slugs );
		}

		/**
		 * Saves the other sections of POST /settings (after all sections were validated).
		 *
		 * @param WP_REST_Request $request Request.
		 */
		do_action( 'inquiry_inbox_settings_save', $request );
		return rest_ensure_response( self::payload() );
	}

	/**
	 * Inquiries of deleted segments move to the chosen segment (default: Other), each with a
	 * timeline entry. Inquiry fields and alert routing forget the deleted segment.
	 *
	 * @param string[]             $deleted Deleted slugs.
	 * @param array<string,string> $moves   slug => target slug.
	 * @param string[]             $valid   Remaining slugs.
	 */
	public static function move_deleted_segments( array $deleted, array $moves, array $valid ): void {
		global $wpdb;
		$inq  = esc_sql( \InquiryInbox\Database\Schema::inquiries() );
		$ev   = esc_sql( \InquiryInbox\Database\Schema::events() );
		$user = get_current_user_id();
		foreach ( $deleted as $slug ) {
			$target = sanitize_key( (string) ( $moves[ $slug ] ?? 'other' ) );
			$target = in_array( $target, $valid, true ) && 'spam' !== $target ? $target : 'other';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal tables, bulk move.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$ev} (inquiry_id, type, user_id, data_json, created_at) SELECT id, 'segment_changed', %d, %s, %s FROM {$inq} WHERE segment = %s",
					$user,
					wp_json_encode(
						array(
							'from'    => $slug,
							'to'      => $target,
							'deleted' => true,
						)
					),
					gmdate( 'Y-m-d H:i:s' ),
					$slug
				)
			);
			$wpdb->query( $wpdb->prepare( "UPDATE {$inq} SET segment = %s WHERE segment = %s", $target, $slug ) );
			// phpcs:enable
		}
		if ( ! $deleted ) {
			return;
		}

		/**
		 * Fires after segments were deleted and their inquiries moved (extensions forget the slugs).
		 *
		 * @param string[] $deleted Deleted slugs.
		 */
		do_action( 'inquiry_inbox_segments_deleted', $deleted );
		\InquiryInbox\Plugin::instance()->inquiries()->flush_unread_cache();
	}

	/**
	 * Problems in the segment list, named by segment.
	 *
	 * @param array<int,mixed> $segments Raw segments.
	 * @return string[]
	 */
	public static function segment_errors( array $segments ): array {
		$errors = array();
		$labels = array();
		foreach ( array_values( $segments ) as $i => $seg ) {
			if ( ! is_array( $seg ) ) {
				continue;
			}
			$label = trim( sanitize_text_field( (string) ( $seg['label'] ?? '' ) ) );
			if ( '' === $label ) {
				/* translators: %d: position in the list */
				$errors[] = sprintf( __( 'Segment no. %d has no name.', 'icode-inquiry-inbox' ), $i + 1 );
				continue;
			}
			$key = mb_strtolower( $label );
			if ( isset( $labels[ $key ] ) ) {
				/* translators: %s: segment name */
				$errors[] = sprintf( __( 'Two segments are called "%s". Please use different names.', 'icode-inquiry-inbox' ), $label );
			}
			$labels[ $key ] = true;
			$problem        = self::user_problem( absint( $seg['assignee_id'] ?? 0 ) );
			if ( $problem ) {
				/* translators: 1: segment name, 2: problem, e.g. the user "x" has no access to the inbox */
				$errors[] = sprintf( __( 'Segment "%1$s": %2$s', 'icode-inquiry-inbox' ), $label, $problem );
			}
		}
		return $errors;
	}

	/**
	 * POST /settings/reset-segments {industry}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function reset_segments( WP_REST_Request $request ) {
		$industries = self::industries_param( $request );
		Presets::save( Presets::for_industries( $industries ) );
		Presets::apply_industries( $industries );
		return rest_ensure_response( self::payload() );
	}

	/**
	 * POST /settings/industries {industries: string[]}: adds/shows the segments, fields, reply
	 * targets and wording of the chosen industries; segments of others are hidden, never deleted.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function apply_industries( WP_REST_Request $request ) {
		$industries = self::industries_param( $request );
		if ( ! $industries ) {
			return new \WP_Error( 'inquiry_inbox_no_industry', __( 'Pick at least one industry.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$changes = Presets::apply_industries( $industries );
		return rest_ensure_response( array( 'changes' => $changes ) + self::payload() );
	}

	/**
	 * Industries from a request (industries[] or the old single "industry").
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string[]
	 */
	private static function industries_param( WP_REST_Request $request ): array {
		$raw = $request->get_param( 'industries' );
		if ( null === $raw ) {
			$raw = array( (string) $request->get_param( 'industry' ) );
		}
		return \InquiryInbox\Segmentation\Industries::sanitize( $raw );
	}

	/**
	 * Why a user cannot be picked for inquiries, or ''.
	 *
	 * @param int $id User ID (0 = nobody).
	 */
	public static function user_problem( int $id ): string {
		if ( ! $id ) {
			return '';
		}
		$user = get_userdata( $id );
		if ( ! $user ) {
			/* translators: %d: user ID */
			return sprintf( __( 'user #%d does not exist any more.', 'icode-inquiry-inbox' ), $id );
		}
		if ( ! $user->has_cap( Capabilities::VIEW ) ) {
			/* translators: %s: user login */
			return sprintf( __( 'the user "%s" has no access to the inbox.', 'icode-inquiry-inbox' ), $user->user_login );
		}
		return '';
	}

	/**
	 * Settings, segments and everything the settings screen needs.
	 *
	 * @return array<string,mixed>
	 */
	public static function payload(): array {
		$roles = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$roles[] = array(
				'slug'   => $slug,
				'label'  => Capabilities::AGENT_ROLE === $slug ? Capabilities::agent_role_label() : translate_user_role( $role['name'] ),
				'locked' => in_array( $slug, Capabilities::ALWAYS_ROLES, true ),
			);
		}
		$settings = Settings::all();
		// Keep maps as JSON objects even when empty.
		$settings['form_capture'] = (object) $settings['form_capture'];
		$payload                  = array(
			'settings'       => $settings,
			'form_plugins'   => \InquiryInbox\Capture\FormCapture::overview(),
			'health_log'     => \InquiryInbox\Health\HealthService::log_for_ui(),
			'segments'       => Presets::get(),
			'industries'     => \InquiryInbox\Segmentation\Industries::choices(),
			'industry_ids'   => \InquiryInbox\Segmentation\Industries::active(),
			'segment_counts' => (object) self::segment_counts(),
			'roles'          => $roles,
			'assignees'      => self::assignees(),
			'adapters'       => AdapterRegistry::describe(),
			'currencies'     => Settings::currencies(),
			'defaults'       => array(
				'hotel_name' => \InquiryInbox\Notifications\Mailer::site_name(),
				'website'    => home_url( '/' ),
			),
		);

		/**
		 * Filters everything the settings screen loads (GET /settings and every save).
		 *
		 * @param array $payload Payload.
		 */
		return (array) apply_filters( 'inquiry_inbox_settings_payload', $payload );
	}

	/**
	 * Inquiries per segment.
	 *
	 * @return array<string,int>
	 */
	public static function segment_counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT segment, COUNT(*) AS n FROM %i GROUP BY segment', \InquiryInbox\Database\Schema::inquiries() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', array_column( (array) $rows, 'n', 'segment' ) );
	}

	/**
	 * Users who can be assigned.
	 *
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function assignees(): array {
		$users = get_users(
			array(
				'capability' => Capabilities::VIEW,
				'fields'     => array( 'ID', 'display_name' ),
				'orderby'    => 'display_name',
				'number'     => 200,
			)
		);
		return array_map(
			static fn( $u ) => array(
				'id'   => (int) $u->ID,
				'name' => (string) $u->display_name,
			),
			$users
		);
	}
}
