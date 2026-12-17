<?php
/**
 * Inquiries REST endpoints.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Rest;

use InquiryInbox\Notifications\ReplyService;
use InquiryInbox\Notifications\ReplyState;
use InquiryInbox\Plugin;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryQuery;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Status;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * /inquiry-inbox/v1/inquiries…
 */
class InquiriesController extends BaseController {

	/**
	 * Inquiries.
	 *
	 * @var InquiryRepository
	 */
	private InquiryRepository $inquiries;

	/**
	 * Events.
	 *
	 * @var EventRepository
	 */
	private EventRepository $events;

	/**
	 * Replies.
	 *
	 * @var ReplyService
	 */
	private ReplyService $replies;

	/**
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries Inquiries.
	 * @param EventRepository   $events    Events.
	 * @param ReplyService      $replies   Replies.
	 */
	public function __construct( InquiryRepository $inquiries, EventRepository $events, ReplyService $replies ) {
		$this->inquiries = $inquiries;
		$this->events    = $events;
		$this->replies   = $replies;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/inquiries',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_view' ),
					'args'                => $this->list_args(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/inquiries/bulk',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'ids'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
					'action' => array(
						'type'     => 'string',
						'enum'     => array( 'assign', 'status', 'segment', 'read', 'unread', 'spam', 'not_spam' ),
						'required' => true,
					),
					'value'  => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/inquiries/summary',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'summary' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/inquiries/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_view' ),
					'args'                => $this->id_arg(),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->id_arg(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'destroy' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->id_arg(),
				),
			)
		);

		$actions = array(
			'notes'        => 'add_note',
			'reply'        => 'reply',
			'mark-replied' => 'mark_replied',
			'not-spam'     => 'not_spam',
		);
		foreach ( $actions as $path => $method ) {
			register_rest_route(
				self::NAMESPACE,
				'/inquiries/(?P<id>\d+)/' . $path,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $method ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->id_arg(),
				)
			);
		}
	}

	/**
	 * List args (also used by CSV export).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function list_args(): array {
		$str  = array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		);
		$args = array();
		foreach ( InquiryQuery::PARAM_KEYS as $key ) {
			$args[ $key ] = $str;
		}
		$args['view']['default']          = 'needs_reply';
		$args['channel_field']['default'] = 'channel';
		$args['page']                     = array(
			'type'              => 'integer',
			'default'           => 1,
			'sanitize_callback' => 'absint',
		);
		$args['per_page']                 = array(
			'type'              => 'integer',
			'default'           => InquiryQuery::PER_PAGE,
			'sanitize_callback' => 'absint',
		);
		return $args;
	}

	/**
	 * Converts request params to repository args ("me" → current user).
	 *
	 * @param WP_REST_Request|array<string,mixed> $request Request or params.
	 * @return array<string,mixed>
	 */
	public static function query_args( $request ): array {
		$params = $request instanceof WP_REST_Request ? $request->get_params() : (array) $request;
		return InquiryRepository::normalize_args( $params );
	}

	/**
	 * GET /inquiries.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ) {
		$args   = self::query_args( $request );
		$result = $this->inquiries->query( $args );
		$facets = InquiryQuery::facets( $args );
		$counts = $this->inquiries->view_counts();

		return rest_ensure_response(
			array(
				'items'  => Formatter::with_custom( array_map( array( Formatter::class, 'item' ), $result['items'] ) ),
				'total'  => $facets['total'],
				'pages'  => (int) ceil( $facets['total'] / $args['per_page'] ),
				'page'   => $args['page'],
				'sort'   => $args['sort'],
				'group'  => $args['group'],
				'facets' => $facets['facets'],
				'dates'  => $facets['dates'],
				'counts' => $counts,
				'unread' => $counts['unread'],
			)
		);
	}

	/**
	 * POST /inquiries: an inquiry taken by phone, at the desk or from a direct email.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ) {
		$id = Plugin::instance()->inquiry_service()->create_manual( (array) $request->get_json_params(), get_current_user_id() );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = rest_ensure_response( $this->detail( (array) $this->inquiries->find( $id ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET /inquiries/summary: KPI row of the inbox header.
	 */
	public function summary() {
		return rest_ensure_response( Plugin::instance()->reports()->kpis() );
	}

	/**
	 * POST /inquiries/bulk: one action for many inquiries. Each item goes through the same
	 * validation, timeline events and hooks as a single change.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function bulk( WP_REST_Request $request ) {
		$ids    = array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ) ) ), 0, 500 );
		$action = (string) $request->get_param( 'action' );
		$value  = sanitize_text_field( (string) $request->get_param( 'value' ) );
		if ( ! $ids ) {
			return new \WP_Error( 'inquiry_inbox_no_selection', __( 'No inquiries selected.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}

		$patch = array();
		switch ( $action ) {
			case 'assign':
				$patch['assignee_id'] = 'me' === $value ? get_current_user_id() : absint( $value );
				break;
			case 'status':
				$patch['status'] = $value;
				break;
			case 'segment':
				$patch['segment'] = $value;
				break;
			case 'read':
			case 'unread':
				$patch['is_read'] = 'read' === $action;
				break;
			case 'spam':
				$patch['status'] = Status::SPAM;
				break;
		}

		$done   = 0;
		$errors = array();
		foreach ( $ids as $id ) {
			$sub = new WP_REST_Request( 'not_spam' === $action ? 'POST' : 'PATCH', '/' . self::NAMESPACE . '/inquiries/' . $id );
			$sub->set_url_params( array( 'id' => $id ) );
			foreach ( $patch as $key => $val ) {
				$sub->set_param( $key, $val );
			}
			$res = 'not_spam' === $action ? $this->not_spam( $sub ) : $this->update( $sub );
			if ( is_wp_error( $res ) ) {
				$errors[ $res->get_error_message() ] = ( $errors[ $res->get_error_message() ] ?? 0 ) + 1;
				continue;
			}
			++$done;
		}
		if ( ! $done && $errors ) {
			return new \WP_Error( 'inquiry_inbox_bulk_failed', (string) array_key_first( $errors ), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'updated' => $done,
				'failed'  => array_sum( $errors ),
				'errors'  => array_keys( $errors ),
			)
		);
	}

	/**
	 * GET /inquiries/{id}. Marks the inquiry as read unless ?mark_read=0.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = $this->inquiries->find( $id );
		if ( ! $row ) {
			return $this->not_found();
		}
		if ( '0' !== (string) $request->get_param( 'mark_read' ) ) {
			if ( ! (int) $row['is_read'] ) {
				$this->inquiries->update( $id, array( 'is_read' => 1 ) );
			}
			/**
			 * Fires when a user opens an inquiry. Opening is not a reply: the reply clock keeps
			 * running.
			 *
			 * @param int $id      Inquiry ID.
			 * @param int $user_id User.
			 */
			do_action( 'inquiry_inbox_inquiry_viewed', $id, get_current_user_id() );
			$row = (array) $this->inquiries->find( $id );
		}
		return rest_ensure_response( $this->detail( $row ) );
	}

	/**
	 * PATCH /inquiries/{id}: status, segment, assignee_id, value, currency, is_read.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = $this->inquiries->find( $id );
		if ( ! $row ) {
			return $this->not_found();
		}
		$user    = get_current_user_id();
		$changes = array();

		// Status (+ optional value on Booked/Won).
		if ( null !== $request->get_param( 'status' ) ) {
			$status = sanitize_key( (string) $request->get_param( 'status' ) );
			if ( ! Status::is_valid( $status ) ) {
				return new \WP_Error( 'inquiry_inbox_invalid_status', __( 'Invalid status.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
			}
			if ( $status !== $row['status'] ) {
				$changes['status'] = $status;
				// Sending an offer is a reply, even if it was sent outside WordPress.
				if ( Status::OFFER_SENT === $status && empty( $row['offer_sent_at'] ) ) {
					$changes['offer_sent_at'] = InquiryRepository::now();
				}
				if ( Status::OFFER_SENT === $status && empty( $row['first_reply_at'] ) ) {
					$changes['first_reply_at'] = InquiryRepository::now();
				}
			}
		}

		$value_param = $request->get_param( 'value' );
		if ( null !== $value_param ) {
			if ( '' === $value_param ) {
				$changes['value'] = null;
			} else {
				$value = (float) str_replace( ',', '.', (string) $value_param );
				if ( $value < 0 || $value > 9999999999 ) {
					return new \WP_Error( 'inquiry_inbox_invalid_value', __( 'Please enter a valid amount.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
				}
				$changes['value'] = round( $value, 2 );
			}
		}
		if ( null !== $request->get_param( 'currency' ) ) {
			$currency = strtoupper( sanitize_text_field( (string) $request->get_param( 'currency' ) ) );
			if ( preg_match( '/^[A-Z]{3}$/', $currency ) ) {
				$changes['currency'] = $currency;
			}
		}

		if ( null !== $request->get_param( 'segment' ) ) {
			$segment = sanitize_key( (string) $request->get_param( 'segment' ) );
			if ( ! array_key_exists( $segment, Presets::labels() ) ) {
				return new \WP_Error( 'inquiry_inbox_invalid_segment', __( 'Invalid segment.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
			}
			if ( $segment !== $row['segment'] ) {
				$changes['segment'] = $segment;
			}
		}

		if ( null !== $request->get_param( 'assignee_id' ) ) {
			$assignee = absint( $request->get_param( 'assignee_id' ) );
			if ( $assignee && ! user_can( $assignee, 'inquiry_inbox_view_inquiries' ) ) {
				return new \WP_Error( 'inquiry_inbox_invalid_assignee', __( 'This user has no access to the inbox.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
			}
			if ( (int) $row['assignee_id'] !== $assignee ) {
				$changes['assignee_id'] = $assignee;
			}
		}

		if ( null !== $request->get_param( 'is_read' ) ) {
			$changes['is_read'] = rest_sanitize_boolean( $request->get_param( 'is_read' ) ) ? 1 : 0;
		}

		/**
		 * Lets extensions handle their own fields of PATCH /inquiries/{id} (e.g. priority and
		 * custom inquiry fields of Inquiry Inbox Pro). Return true when something changed.
		 *
		 * @param bool            $changed Whether an extension changed something.
		 * @param int             $id      Inquiry ID.
		 * @param WP_REST_Request $request Request.
		 * @param array           $row     Row before the change.
		 * @param int             $user    Acting user.
		 */
		$extension = (bool) apply_filters( 'inquiry_inbox_rest_update_inquiry', false, $id, $request, $row, $user );

		if ( ! $changes ) {
			return rest_ensure_response( $this->detail( $extension ? (array) $this->inquiries->find( $id ) : $row ) );
		}

		if ( $changes ) {
			$this->inquiries->update( $id, $changes );
		}

		if ( isset( $changes['status'] ) ) {
			$data = array(
				'from' => $row['status'],
				'to'   => $changes['status'],
			);
			if ( Status::WON === $changes['status'] && isset( $changes['value'] ) ) {
				$data['value']    = $changes['value'];
				$data['currency'] = $changes['currency'] ?? $row['currency'];
			}
			$this->events->add( $id, EventRepository::STATUS_CHANGED, $user, $data );
		} elseif ( array_key_exists( 'value', $changes ) ) {
			$this->events->add(
				$id,
				EventRepository::STATUS_CHANGED,
				$user,
				array(
					'from'     => $row['status'],
					'to'       => $row['status'],
					'value'    => $changes['value'],
					'currency' => $changes['currency'] ?? $row['currency'],
				)
			);
		}
		if ( isset( $changes['segment'] ) ) {
			/**
			 * Fires after staff moved an inquiry to another segment.
			 *
			 * @param int    $id   Inquiry ID.
			 * @param string $from Old segment.
			 * @param string $to   New segment.
			 */
			do_action( 'inquiry_inbox_segment_changed', $id, (string) $row['segment'], (string) $changes['segment'] );
			$this->events->add(
				$id,
				EventRepository::SEGMENT_CHANGED,
				$user,
				array(
					'from' => $row['segment'],
					'to'   => $changes['segment'],
				)
			);
		}
		if ( isset( $changes['assignee_id'] ) ) {
			$this->events->add(
				$id,
				EventRepository::ASSIGNED,
				$user,
				array(
					'from'      => (int) $row['assignee_id'],
					'to'        => $changes['assignee_id'],
					'to_name'   => Formatter::user_name( $changes['assignee_id'] ),
					'from_name' => Formatter::user_name( (int) $row['assignee_id'] ),
				)
			);
		}

		$updated = (array) $this->inquiries->find( $id );

		if ( isset( $changes['status'] ) ) {
			/**
			 * Fires after a status change.
			 *
			 * @param int    $id   Inquiry ID.
			 * @param string $from Old status.
			 * @param string $to   New status.
			 * @param array  $row  Updated row.
			 */
			do_action( 'inquiry_inbox_status_changed', $id, $row['status'], $changes['status'], $updated );
		}
		if ( ! empty( $changes['assignee_id'] ) && $changes['assignee_id'] !== $user ) {
			/**
			 * Fires when an inquiry is assigned to someone else than the acting user.
			 *
			 * @param int   $id       Inquiry ID.
			 * @param array $row      Updated row.
			 * @param int   $assignee New assignee.
			 * @param int   $by       Acting user.
			 */
			do_action( 'inquiry_inbox_inquiry_assigned', $id, $updated, $changes['assignee_id'], $user );
		}

		return rest_ensure_response( $this->detail( $updated ) );
	}

	/**
	 * DELETE /inquiries/{id}: permanent delete.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function destroy( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->inquiries->find( $id ) ) {
			return $this->not_found();
		}
		$this->events->delete_for_inquiry( $id );
		$this->inquiries->delete( $id );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /inquiries/{id}/notes {note}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add_note( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = $this->inquiries->find( $id );
		if ( ! $row ) {
			return $this->not_found();
		}
		$note = trim( sanitize_textarea_field( (string) $request->get_param( 'note' ) ) );
		if ( '' === $note ) {
			return new \WP_Error( 'inquiry_inbox_empty_note', __( 'The note is empty.', 'icode-inquiry-inbox' ), array( 'status' => 400 ) );
		}
		$this->events->add( $id, EventRepository::NOTE, get_current_user_id(), array( 'note' => mb_substr( $note, 0, 5000 ) ) );
		$this->inquiries->update( $id, array() );
		return rest_ensure_response( $this->detail( (array) $this->inquiries->find( $id ) ) );
	}

	/**
	 * POST /inquiries/{id}/reply {subject, body, template}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function reply( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = $this->inquiries->find( $id );
		if ( ! $row ) {
			return $this->not_found();
		}
		$result = $this->replies->send(
			$row,
			sanitize_text_field( (string) $request->get_param( 'subject' ) ),
			sanitize_textarea_field( (string) $request->get_param( 'body' ) ),
			wp_get_current_user(),
			sanitize_key( (string) $request->get_param( 'template' ) ),
			sanitize_text_field( (string) $request->get_param( 'language' ) )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $this->detail( $result ) );
	}

	/**
	 * POST /inquiries/{id}/mark-replied: for replies sent by phone or from an email client.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function mark_replied( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = $this->inquiries->find( $id );
		if ( ! $row ) {
			return $this->not_found();
		}
		$changes = array();
		if ( empty( $row['first_reply_at'] ) ) {
			$changes['first_reply_at'] = InquiryRepository::now();
		}
		if ( Status::NEW === $row['status'] ) {
			$changes['status'] = Status::IN_PROGRESS;
		}
		$channel = sanitize_key( (string) $request->get_param( 'via' ) );
		$this->inquiries->update( $id, $changes );
		ReplyState::replied( $id );
		$this->events->add( $id, EventRepository::MARKED_REPLIED, get_current_user_id(), array_filter( array( 'via' => $channel ) ) );
		if ( isset( $changes['status'] ) ) {
			$this->events->add(
				$id,
				EventRepository::STATUS_CHANGED,
				get_current_user_id(),
				array(
					'from' => $row['status'],
					'to'   => $changes['status'],
				)
			);
		}
		return rest_ensure_response( $this->detail( (array) $this->inquiries->find( $id ) ) );
	}

	/**
	 * POST /inquiries/{id}/not-spam: status back to New and segmentation re-run.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function not_spam( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = $this->inquiries->find( $id );
		if ( ! $row ) {
			return $this->not_found();
		}
		if ( Status::SPAM !== $row['status'] ) {
			return rest_ensure_response( $this->detail( $row ) );
		}
		$segment = Plugin::instance()->inquiry_service()->resegment( $row );
		$this->inquiries->update(
			$id,
			array(
				'status'      => Status::NEW,
				'segment'     => $segment['slug'],
				'assignee_id' => $segment['assignee_id'] ? $segment['assignee_id'] : (int) $row['assignee_id'],
				'is_read'     => 1,
			)
		);
		$user = get_current_user_id();
		$this->events->add(
			$id,
			EventRepository::STATUS_CHANGED,
			$user,
			array(
				'from' => $row['status'],
				'to'   => Status::NEW,
			)
		);
		if ( $segment['slug'] !== $row['segment'] ) {
			$this->events->add(
				$id,
				EventRepository::SEGMENT_CHANGED,
				$user,
				array(
					'from' => $row['segment'],
					'to'   => $segment['slug'],
				)
			);
		}
		return rest_ensure_response( $this->detail( (array) $this->inquiries->find( $id ) ) );
	}

	/**
	 * Detail payload incl. rendered reply templates.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private function detail( array $row ): array {
		$out                   = Formatter::detail( $row, $this->events->for_inquiry( (int) $row['id'] ) );
		$out['templates']      = $this->replies->templates_for( $row, wp_get_current_user() );
		$out['guest_language'] = ReplyService::guest_language( $row );
		return $out;
	}
}
