<?php
/**
 * Cleans up after users who are deleted or lose inbox access.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Capabilities;
use InquiryInbox\Database\Schema;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only the internal table name is interpolated.

/**
 * When a user is deleted, removed from the site or loses inquiry_inbox_view_inquiries:
 *  - removed as default assignee from every segment,
 *  - removed from the alert team and as escalation person,
 *  - their open inquiries (New, In progress, Offer sent) become Unassigned, with a timeline entry,
 *  - an admin notice tells administrators what changed.
 */
class UserCleanup {

	public const NOTICE_OPTION = 'inquiry_inbox_user_cleanup_notices';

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
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries Inquiries.
	 * @param EventRepository   $events    Events.
	 */
	public function __construct( InquiryRepository $inquiries, EventRepository $events ) {
		$this->inquiries = $inquiries;
		$this->events    = $events;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		// "delete_user" fires before the user is gone, so the name is still available for the log.
		add_action( 'delete_user', array( $this, 'on_deleted' ) );
		add_action( 'remove_user_from_blog', array( $this, 'on_deleted' ) );
		foreach ( array( 'set_user_role', 'remove_user_role', 'profile_update' ) as $hook ) {
			add_action( $hook, array( $this, 'on_changed' ) );
		}
		add_action( 'inquiry_inbox_access_roles_changed', array( $this, 'check_everyone' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * User deleted or removed from this site.
	 *
	 * @param int $user_id User.
	 */
	public function on_deleted( $user_id ): void {
		$this->cleanup( (int) $user_id, 'deleted' );
	}

	/**
	 * Roles changed: clean up only if the user lost inbox access.
	 *
	 * @param int $user_id User.
	 */
	public function on_changed( $user_id ): void {
		clean_user_cache( (int) $user_id );
		$user = get_userdata( (int) $user_id );
		if ( $user && ! $user->has_cap( Capabilities::VIEW ) ) {
			$this->cleanup( (int) $user_id, 'access' );
		}
	}

	/**
	 * After role-level access changes: check everyone the plugin references.
	 */
	public function check_everyone(): void {
		global $wpdb;
		$ids = array_map( static fn( $s ) => (int) $s['assignee_id'], Presets::get() );

		/**
		 * Filters the user IDs that settings refer to (checked when access changes).
		 *
		 * @param int[] $ids User IDs.
		 */
		$ids   = array_map( 'intval', (array) apply_filters( 'inquiry_inbox_referenced_users', $ids ) );
		$open  = array( Status::NEW, Status::IN_PROGRESS, Status::OFFER_SENT );
		$table = esc_sql( Schema::inquiries() );
		$ids   = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT assignee_id FROM {$table} WHERE assignee_id > 0 AND status IN (%s, %s, %s)", $open[0], $open[1], $open[2] ) ) ) );
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				$this->cleanup( $id, 'deleted' );
			} elseif ( ! $user->has_cap( Capabilities::VIEW ) ) {
				$this->cleanup( $id, 'access' );
			}
		}
	}

	/**
	 * Removes a user from segments, alert settings and open inquiries.
	 *
	 * @param int    $user_id User.
	 * @param string $reason  "deleted" or "access".
	 * @return array{segments:string[],inquiries:int,alerts:bool}
	 */
	public function cleanup( int $user_id, string $reason ): array {
		global $wpdb;
		$user = get_userdata( $user_id );
		$name = $user ? (string) $user->display_name : '#' . $user_id;

		// Segments.
		$segments = Presets::get();
		$changed  = array();
		foreach ( $segments as &$seg ) {
			if ( (int) $seg['assignee_id'] === $user_id ) {
				$seg['assignee_id'] = 0;
				$changed[]          = (string) $seg['label'];
			}
		}
		unset( $seg );
		if ( $changed ) {
			Presets::save( $segments );
		}

		/**
		 * Lets extensions remove a user who was deleted or lost access from their settings.
		 *
		 * @param bool   $changed Whether alert settings changed.
		 * @param int    $user_id User.
		 * @param string $reason  "deleted" or "access".
		 */
		$alerts = (bool) apply_filters( 'inquiry_inbox_cleanup_user', false, $user_id, $reason );

		// Open inquiries.
		$open  = array( Status::NEW, Status::IN_PROGRESS, Status::OFFER_SENT );
		$table = esc_sql( Schema::inquiries() );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE assignee_id = %d AND status IN (%s, %s, %s)", $user_id, $open[0], $open[1], $open[2] ) ) );
		foreach ( $ids as $id ) {
			$this->inquiries->update( $id, array( 'assignee_id' => 0 ) );
			$this->events->add(
				$id,
				EventRepository::ASSIGNED,
				0,
				array(
					'from'      => $user_id,
					'to'        => 0,
					'from_name' => $name,
					'reason'    => 'deleted' === $reason ? 'user_deleted' : 'access_removed',
				)
			);
		}

		$result = array(
			'segments'  => $changed,
			'inquiries' => count( $ids ),
			'alerts'    => $alerts,
		);
		if ( $changed || $ids || $alerts ) {
			$notices   = (array) get_option( self::NOTICE_OPTION, array() );
			$notices[] = $result + array(
				'name'   => $name,
				'reason' => $reason,
			);
			update_option( self::NOTICE_OPTION, array_slice( $notices, -10 ), false );
		}
		return $result;
	}

	/**
	 * Shows what was cleaned up (once).
	 */
	public function notices(): void {
		if ( ! current_user_can( Capabilities::SETTINGS ) ) {
			return;
		}
		$notices = (array) get_option( self::NOTICE_OPTION, array() );
		if ( ! $notices ) {
			return;
		}
		delete_option( self::NOTICE_OPTION );
		foreach ( $notices as $n ) {
			$parts = array();
			if ( ! empty( $n['inquiries'] ) ) {
				/* translators: %d: number of inquiries */
				$parts[] = sprintf( _n( '%d open inquiry is now unassigned', '%d open inquiries are now unassigned', (int) $n['inquiries'], 'icode-inquiry-inbox' ), (int) $n['inquiries'] );
			}
			if ( ! empty( $n['segments'] ) ) {
				/* translators: %s: segment names */
				$parts[] = sprintf( __( 'removed as default assignee of: %s', 'icode-inquiry-inbox' ), implode( ', ', (array) $n['segments'] ) );
			}
			if ( ! empty( $n['alerts'] ) ) {
				$parts[] = __( 'removed from the alert team / escalation', 'icode-inquiry-inbox' );
			}
			$head = 'deleted' === $n['reason']
				/* translators: %s: user name */
				? sprintf( __( 'Inquiry Inbox: %s was deleted.', 'icode-inquiry-inbox' ), $n['name'] )
				/* translators: %s: user name */
				: sprintf( __( 'Inquiry Inbox: %s no longer has access to the inbox.', 'icode-inquiry-inbox' ), $n['name'] );
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s. <a href="%3$s">%4$s</a></p></div>',
				esc_html( $head ),
				esc_html( ucfirst( implode( '; ', $parts ) ) ),
				esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '&view=all&assignee=none' ) ),
				esc_html__( 'Show unassigned inquiries', 'icode-inquiry-inbox' )
			);
		}
	}
}
