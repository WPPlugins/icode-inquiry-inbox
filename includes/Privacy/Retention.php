<?php
/**
 * Data retention.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Privacy;

use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Daily: deletes closed inquiries (Booked/Won, Lost, Spam) not changed for N days.
 */
class Retention {

	public const HOOK = 'inquiry_inbox_retention_cleanup';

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
	 * Schedules the daily event.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ), 20 );
	}

	/**
	 * Deletes expired inquiries; returns how many were removed.
	 */
	public function run(): int {
		$days = (int) Settings::get( 'retention_days' );
		if ( $days < 1 ) {
			return 0;
		}
		$before  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$removed = 0;
		// Up to 10 × 200 per run keeps the cron request short.
		for ( $i = 0; $i < 10; $i++ ) {
			$ids = $this->inquiries->closed_before( $before, 200 );
			foreach ( $ids as $id ) {
				$this->events->delete_for_inquiry( $id );
				$this->inquiries->delete( $id );
				++$removed;
			}
			if ( count( $ids ) < 200 ) {
				break;
			}
		}
		return $removed;
	}
}
