<?php
/**
 * Saved inbox views and list preferences, per user.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Rest;

use InquiryInbox\Repository\InquiryQuery;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * /inquiry-inbox/v1/views…
 */
class ViewsController extends BaseController {

	public const META_VIEWS = 'inquiry_inbox_saved_views';

	public const META_PREFS = 'inquiry_inbox_inbox_prefs';

	private const MAX_VIEWS = 30;

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/views',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_view' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => array( $this, 'can_view' ),
					'args'                => array(
						'id'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'name'   => array(
							'type'     => 'string',
							'required' => true,
						),
						'params' => array(
							'type'    => 'object',
							'default' => array(),
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/views/(?P<id>[a-z0-9]{1,20})',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'destroy' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/views/prefs',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_prefs' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
	}

	/**
	 * Saved views of the current user.
	 *
	 * @return array<int,array{id:string,name:string,params:array<string,string>}>
	 */
	public static function views(): array {
		$views = get_user_meta( get_current_user_id(), self::META_VIEWS, true );
		return is_array( $views ) ? array_values( $views ) : array();
	}

	/**
	 * List preferences of the current user.
	 *
	 * @return array{density:string,sort:array<string,string>,group:string}
	 */
	public static function prefs(): array {
		$prefs = get_user_meta( get_current_user_id(), self::META_PREFS, true );
		$prefs = is_array( $prefs ) ? $prefs : array();
		return array(
			'density' => in_array( $prefs['density'] ?? '', array( 'compact', 'comfortable' ), true ) ? $prefs['density'] : 'comfortable',
			'group'   => in_array( $prefs['group'] ?? '', InquiryQuery::GROUPS, true ) ? $prefs['group'] : 'date',
			'upsell'  => empty( $prefs['upsell'] ) ? '' : 'hidden',
		);
	}

	/**
	 * GET /views.
	 */
	public function index() {
		return rest_ensure_response(
			array(
				'views' => self::views(),
				'prefs' => self::prefs(),
			)
		);
	}

	/**
	 * POST /views: create or rename/update a saved view.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save( WP_REST_Request $request ) {
		$name = trim( sanitize_text_field( (string) $request->get_param( 'name' ) ) );
		if ( '' === $name ) {
			return new \WP_Error( 'inquiry_inbox_view_name', __( 'Please give the view a name.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$name   = mb_substr( $name, 0, 40 );
		$params = self::sanitize_params( (array) $request->get_param( 'params' ) );
		$views  = self::views();
		$id     = sanitize_key( (string) $request->get_param( 'id' ) );

		foreach ( $views as $view ) {
			if ( $view['id'] !== $id && 0 === strcasecmp( $view['name'], $name ) ) {
				/* translators: %s: view name */
				return new \WP_Error( 'inquiry_inbox_view_exists', sprintf( __( 'A view called "%s" already exists.', 'icode-inquiry-inbox' ), $name ), array( 'status' => 400 ) );
			}
		}

		$found = false;
		foreach ( $views as &$view ) {
			if ( '' !== $id && $view['id'] === $id ) {
				$view  = array(
					'id'     => $id,
					'name'   => $name,
					'params' => $params,
				);
				$found = true;
			}
		}
		unset( $view );
		if ( ! $found ) {
			if ( count( $views ) >= self::MAX_VIEWS ) {
				return new \WP_Error( 'inquiry_inbox_view_limit', __( 'You have reached the maximum of 30 saved views.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
			}
			$id      = strtolower( wp_generate_password( 8, false ) );
			$views[] = array(
				'id'     => $id,
				'name'   => $name,
				'params' => $params,
			);
		}
		update_user_meta( get_current_user_id(), self::META_VIEWS, $views );
		return rest_ensure_response(
			array(
				'id'    => $id,
				'views' => $views,
			)
		);
	}

	/**
	 * DELETE /views/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function destroy( WP_REST_Request $request ) {
		$id    = (string) $request['id'];
		$views = array_values( array_filter( self::views(), static fn( $v ) => $v['id'] !== $id ) );
		update_user_meta( get_current_user_id(), self::META_VIEWS, $views );
		return rest_ensure_response( array( 'views' => $views ) );
	}

	/**
	 * POST /views/prefs: density and grouping.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_prefs( WP_REST_Request $request ) {
		$prefs = array_merge( self::prefs(), array_intersect_key( (array) $request->get_json_params(), array_flip( array( 'density', 'group', 'upsell' ) ) ) );
		update_user_meta( get_current_user_id(), self::META_PREFS, $prefs );
		return rest_ensure_response( self::prefs() );
	}

	/**
	 * Keeps only known filter keys as short strings.
	 *
	 * @param array<string,mixed> $params Params.
	 * @return array<string,string>
	 */
	public static function sanitize_params( array $params ): array {
		$out = array();
		foreach ( InquiryQuery::PARAM_KEYS as $key ) {
			if ( isset( $params[ $key ] ) && is_scalar( $params[ $key ] ) && '' !== (string) $params[ $key ] ) {
				$out[ $key ] = mb_substr( sanitize_text_field( (string) $params[ $key ] ), 0, 500 );
			}
		}
		// Custom inquiry field filters (cf_<key>).
		foreach ( $params as $key => $value ) {
			if ( preg_match( '/^cf_[a-z0-9_]{1,40}$/', (string) $key ) && is_scalar( $value ) && '' !== (string) $value ) {
				$out[ $key ] = mb_substr( sanitize_text_field( (string) $value ), 0, 200 );
			}
		}
		return $out;
	}
}
