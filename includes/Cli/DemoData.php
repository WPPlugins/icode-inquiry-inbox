<?php
/**
 * Realistic fake inquiries for demos, screenshots and load tests.
 *
 * Every person is invented: names from a small list, addresses at example.com and phone
 * numbers from the fictional +49 30 555 range. Rows are flagged with is_demo = 1 so they can
 * be removed without touching real inquiries.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Cli;

use InquiryInbox\Database\Schema;
use InquiryInbox\Plugin;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Settings;
use InquiryInbox\Status;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk insert/delete into the plugin's own tables.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names are internal; values are prepared.
// phpcs:disable WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded, reproducible demo data; not security relevant.

/**
 * Generates and deletes demo inquiries.
 */
class DemoData {

	private const FIRST = array( 'Anna', 'Lukas', 'Sophie', 'Jonas', 'Marie', 'Felix', 'Laura', 'Paul', 'Lena', 'Max', 'Emma', 'Leon', 'Mia', 'Noah', 'Hannah', 'Elias', 'Ivana', 'Marko', 'Sarah', 'David', 'Julia', 'Tom', 'Clara', 'Ben' );

	private const LAST = array( 'Testić', 'Mustermann', 'Beispiel', 'Probst', 'Demo', 'Muster', 'Testmann', 'Probe', 'Exempel', 'Fiktiv', 'Sample', 'Testova' );

	/**
	 * Per segment: share (%), forms, guests range, value range, typical lead time (days), messages.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function profiles(): array {
		return array(
			'room_booking'    => array(
				'share'    => 42,
				'forms'    => array( array( 'cf7', 'demo-1', 'Zimmeranfrage' ), array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'guests'   => array( 1, 4 ),
				'value'    => array( 180, 1400 ),
				'lead'     => array( 5, 120 ),
				'nights'   => array( 1, 7 ),
				'win'      => 38,
				'landing'  => array( '/zimmer/', '/angebote/sommer/', '/' ),
				'messages' => array(
					'Wir möchten ein Doppelzimmer für {n} Nächte buchen. Ist ein Zimmer mit Seeblick frei?',
					'Haben Sie vom {a} bis {d} noch ein Familienzimmer frei? Wir sind zwei Erwachsene und zwei Kinder.',
					'Hello, do you have a double room available from {a} for {n} nights? Breakfast included?',
					'Bitte um ein Angebot für ein Einzelzimmer, Anreise {a}. Parkplatz benötigt.',
				),
			),
			'restaurant'      => array(
				'share'    => 14,
				'forms'    => array( array( 'wpforms', 'demo-3', 'Tischreservierung' ), array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'guests'   => array( 2, 12 ),
				'value'    => array( 60, 900 ),
				'lead'     => array( 1, 30 ),
				'win'      => 55,
				'landing'  => array( '/restaurant/', '/' ),
				'messages' => array(
					'Wir möchten am {a} einen Tisch für {g} Personen um 19 Uhr reservieren.',
					'Geburtstagsessen für {g} Personen am {a}, haben Sie ein vegetarisches Menü?',
					'Table for {g} on {a}, 8 pm, if possible on the terrace.',
				),
			),
			'group_mice'      => array(
				'share'    => 10,
				'forms'    => array( array( 'wpforms', 'demo-4', 'Tagungsanfrage' ), array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'guests'   => array( 12, 120 ),
				'value'    => array( 2500, 18000 ),
				'lead'     => array( 20, 200 ),
				'nights'   => array( 1, 3 ),
				'win'      => 30,
				'landing'  => array( '/tagungen/', '/gruppen/' ),
				'messages' => array(
					'Wir planen eine Tagung für {g} Personen mit {n} Übernachtungen ab {a}. Bitte senden Sie uns ein Angebot inkl. Tagungspauschale.',
					'Gruppenreise mit {g} Teilnehmern, Anreise {a}. Können Sie Halbpension anbieten?',
					'Corporate offsite for {g} people, {n} nights from {a}, meeting room with projector needed.',
				),
			),
			'wedding_event'   => array(
				'share'    => 8,
				'forms'    => array( array( 'wpforms', '10', 'Hochzeitsanfrage' ), array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'guests'   => array( 30, 160 ),
				'value'    => array( 6000, 32000 ),
				'lead'     => array( 90, 420 ),
				'win'      => 28,
				'landing'  => array( '/hochzeit/', '/feiern/' ),
				'messages' => array(
					'Wir möchten am {a} mit etwa {g} Gästen bei Ihnen heiraten. Ist der Termin noch frei?',
					'Anfrage für unsere Hochzeitsfeier am {a}, ca. {g} Gäste, mit Übernachtung für die Familie.',
					'We are planning our wedding on {a} with about {g} guests. Could you send us your packages?',
				),
			),
			'job_application' => array(
				'share'    => 5,
				'forms'    => array( array( 'cf7', 'demo-5', 'Bewerbung' ), array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'win'      => 0,
				'landing'  => array( '/karriere/' ),
				'messages' => array(
					'Hiermit bewerbe ich mich als Rezeptionistin ab {a}. Lebenslauf folgt per E-Mail.',
					'Ich interessiere mich für die Ausbildung zum Koch und möchte mich bewerben.',
					'I would like to apply for the summer job as a waiter.',
				),
			),
			'complaint'       => array(
				'share'    => 3,
				'forms'    => array( array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'win'      => 0,
				'landing'  => array( '/' ),
				'messages' => array(
					'Leider war unser Zimmer bei der Ankunft nicht gereinigt. Ich bin sehr enttäuscht und bitte um Rückmeldung.',
					'Beschwerde: Die Rechnung enthält eine doppelte Buchung der Minibar.',
				),
			),
			'other'           => array(
				'share'    => 12,
				'forms'    => array( array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'win'      => 5,
				'value'    => array( 50, 300 ),
				'landing'  => array( '/', '/kontakt/' ),
				'messages' => array(
					'Haben Sie Gutscheine für ein Wellness-Wochenende?',
					'Ist Ihr Hotel barrierefrei erreichbar?',
					'Can I bring my dog?',
				),
			),
			'spam'            => array(
				'share'    => 6,
				'forms'    => array( array( 'cf7', 'demo-2', 'Kontakt' ) ),
				'win'      => 0,
				'landing'  => array( '/' ),
				'messages' => array( 'Get more SEO traffic now! Best backlinks cheap.', 'Crypto investment opportunity 300% guaranteed.' ),
			),
		);
	}

	/**
	 * Channel mix (%), with campaigns for paid traffic.
	 *
	 * @return array<string,array{share:int,campaigns?:string[],source?:string,medium?:string,referrer?:string}>
	 */
	private static function channels(): array {
		return array(
			'organic_search' => array(
				'share'    => 31,
				'referrer' => 'https://www.google.com/',
			),
			'paid_search'    => array(
				'share'     => 19,
				'source'    => 'google',
				'medium'    => 'cpc',
				'campaigns' => array( 'brand', 'hochzeit', 'tagungen-b2b', 'sommer-angebot' ),
			),
			'direct'         => array( 'share' => 18 ),
			'organic_social' => array(
				'share'    => 7,
				'referrer' => 'https://www.instagram.com/',
			),
			'paid_social'    => array(
				'share'     => 6,
				'source'    => 'facebook',
				'medium'    => 'paid_social',
				'campaigns' => array( 'hochzeit-reels', 'fruehling' ),
			),
			'email'          => array(
				'share'     => 6,
				'source'    => 'newsletter',
				'medium'    => 'email',
				'campaigns' => array( 'newsletter-mai', 'newsletter-herbst' ),
			),
			'referral'       => array(
				'share'    => 9,
				'referrer' => 'https://www.stadt-tourismus.example/',
			),
			'other'          => array( 'share' => 4 ),
		);
	}

	/**
	 * Creates $count inquiries spread over the last $months months. Returns the number created.
	 *
	 * @param int           $count    Number of inquiries.
	 * @param int           $months   Months back.
	 * @param int           $seed     Random seed (same seed → same data).
	 * @param callable|null $progress Called with the number done after each batch.
	 */
	public static function create( int $count, int $months = 18, int $seed = 0, ?callable $progress = null ): int {
		global $wpdb;
		mt_srand( $seed ? $seed : (int) ( microtime( true ) * 1000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- reproducible demo data with --seed.

		$profiles = self::profiles();
		$known    = array_column( Presets::get(), 'slug' );
		$profiles = array_intersect_key( $profiles, array_flip( $known ) );
		$channels = self::channels();
		$users    = get_users(
			array(
				'capability' => 'inquiry_inbox_view_inquiries',
				'fields'     => 'ID',
				'number'     => 10,
			)
		);
		$users    = array_map( 'intval', $users );
		$currency = (string) Settings::get( 'currency' );
		$now      = time();
		$start    = $now - $months * 30 * DAY_IN_SECONDS;
		$tz       = wp_timezone();
		$done     = 0;
		// Always a few fresh, unanswered inquiries so "Needs reply" has something to show.
		$recent = min( $count, max( 5, (int) round( $count * 0.02 ) ) );

		$inq_table = esc_sql( Schema::inquiries() );
		$ev_table  = esc_sql( Schema::events() );

		while ( $done < $count ) {
			$batch = min( 100, $count - $done );
			for ( $i = 0; $i < $batch; $i++ ) {
				$slug    = self::pick( array_map( static fn( $p ) => $p['share'], $profiles ) );
				$p       = $profiles[ $slug ];
				$channel = self::pick( array_map( static fn( $c ) => $c['share'], $channels ) );
				$c       = $channels[ $channel ];
				$fresh   = $done + $i < $recent && 'spam' !== $slug;
				$created = $fresh ? $now - mt_rand( 10 * MINUTE_IN_SECONDS, 30 * HOUR_IN_SECONDS ) : self::created_time( $start, $now, $tz );
				$age_h   = ( $now - $created ) / HOUR_IN_SECONDS;
				$form    = $p['forms'][ mt_rand( 0, count( $p['forms'] ) - 1 ) ];
				$first   = self::FIRST[ mt_rand( 0, count( self::FIRST ) - 1 ) ];
				$last    = self::LAST[ mt_rand( 0, count( self::LAST ) - 1 ) ];
				$email   = strtolower( remove_accents( $first . '.' . $last ) ) . mt_rand( 1, 999 ) . '@example.com';

				$guests  = isset( $p['guests'] ) ? mt_rand( $p['guests'][0], $p['guests'][1] ) : null;
				$arrival = null;
				$depart  = null;
				if ( isset( $p['lead'] ) ) {
					$arrival = gmdate( 'Y-m-d', $created + mt_rand( $p['lead'][0], $p['lead'][1] ) * DAY_IN_SECONDS );
					if ( isset( $p['nights'] ) ) {
						$depart = gmdate( 'Y-m-d', strtotime( $arrival ) + mt_rand( $p['nights'][0], $p['nights'][1] ) * DAY_IN_SECONDS );
					}
				}
				$nights  = $depart ? (int) round( ( strtotime( $depart ) - strtotime( $arrival ) ) / DAY_IN_SECONDS ) : 2;
				$message = strtr(
					$p['messages'][ mt_rand( 0, count( $p['messages'] ) - 1 ) ],
					array(
						'{a}' => $arrival ? wp_date( 'd.m.Y', strtotime( $arrival ) ) : '',
						'{d}' => $depart ? wp_date( 'd.m.Y', strtotime( $depart ) ) : '',
						'{n}' => (string) $nights,
						'{g}' => (string) ( $guests ?? 2 ),
					)
				);

				// Lifecycle: response time, offer, outcome. Recent inquiries are more often still open.
				$status      = Status::NEW;
				$first_reply = null;
				$offer_at    = null;
				$value       = null;
				$assignee    = $users && mt_rand( 1, 100 ) <= 70 ? $users[ mt_rand( 0, count( $users ) - 1 ) ] : 0;
				$events      = array();
				$events[]    = array(
					'created',
					0,
					$created,
					array(
						'form'         => $form[2],
						'segment'      => $slug,
						'segment_rule' => array( 'type' => 'demo' ),
					),
				);

				if ( 'spam' === $slug ) {
					$status = Status::SPAM;
				} elseif ( ! $fresh ) {
					$reply_min = (int) round( exp( log( 90 ) + self::gauss() * 1.3 ) ); // Median 1.5 h, long tail.
					if ( $age_h > 24 * 7 && $age_h * 60 > $reply_min && mt_rand( 1, 100 ) > 97 ) {
						// A few old inquiries never got an answer and were closed as lost.
						$status   = Status::LOST;
						$events[] = array(
							'status_changed',
							$assignee,
							$created + 7 * DAY_IN_SECONDS,
							array(
								'from' => 'new',
								'to'   => 'lost',
							),
						);
					} elseif ( $age_h * 60 > $reply_min && ( $age_h > 24 * 7 || mt_rand( 1, 100 ) <= ( $age_h < 48 ? 55 : 90 ) ) ) {
						$first_reply = $created + $reply_min * MINUTE_IN_SECONDS;
						$status      = Status::IN_PROGRESS;
						$events[]    = array( 'reply_sent', $assignee, $first_reply, array( 'template' => $slug ) );
						$events[]    = array(
							'status_changed',
							$assignee,
							$first_reply,
							array(
								'from' => 'new',
								'to'   => 'in_progress',
							),
						);
						if ( in_array( $slug, array( 'room_booking', 'group_mice', 'wedding_event', 'restaurant', 'other' ), true ) && mt_rand( 1, 100 ) <= 70 ) {
							$offer_at = $first_reply + mt_rand( 0, 3 * DAY_IN_SECONDS );
							if ( $offer_at < $now ) {
								$status   = Status::OFFER_SENT;
								$events[] = array(
									'status_changed',
									$assignee,
									$offer_at,
									array(
										'from' => 'in_progress',
										'to'   => 'offer_sent',
									),
								);
								$close_at = $offer_at + mt_rand( 1, 21 ) * DAY_IN_SECONDS;
								if ( $close_at < $now ) {
									$won    = mt_rand( 1, 100 ) <= (int) ( $p['win'] * 1.6 );
									$status = $won ? Status::WON : Status::LOST;
									if ( $won && isset( $p['value'] ) ) {
										$value = round( mt_rand( $p['value'][0] * 100, $p['value'][1] * 100 ) / 100, -1 );
									}
									$events[] = array(
										'status_changed',
										$assignee,
										$close_at,
										array_filter(
											array(
												'from'     => 'offer_sent',
												'to'       => $status,
												'value'    => $value,
												'currency' => $value ? $currency : null,
											)
										),
									);
								}
							} else {
								$offer_at = null;
							}
						} elseif ( $age_h > 24 * 14 && mt_rand( 1, 100 ) <= 60 ) {
							$status   = Status::LOST;
							$events[] = array(
								'status_changed',
								$assignee,
								$first_reply + DAY_IN_SECONDS,
								array(
									'from' => 'in_progress',
									'to'   => 'lost',
								),
							);
						}
					}
				}

				$campaign = isset( $c['campaigns'] ) ? $c['campaigns'][ mt_rand( 0, count( $c['campaigns'] ) - 1 ) ] : '';
				if ( 'paid_search' === $channel && 'wedding_event' === $slug ) {
					$campaign = 'hochzeit';
				}
				$landing = home_url( $p['landing'][ mt_rand( 0, count( $p['landing'] ) - 1 ) ] );
				$touch   = array_filter(
					array(
						'utm_source'   => $c['source'] ?? '',
						'utm_medium'   => $c['medium'] ?? '',
						'utm_campaign' => $campaign,
						'referrer'     => $c['referrer'] ?? '',
						'landing_page' => $landing,
						'gclid'        => 'paid_search' === $channel ? 'DEMO' . strtoupper( wp_generate_password( 10, false ) ) : '',
						'timestamp'    => $created - mt_rand( 60, 3 * DAY_IN_SECONDS ),
					)
				);

				$wpdb->insert(
					$inq_table,
					array(
						'created_at'       => gmdate( 'Y-m-d H:i:s', $created ),
						'updated_at'       => gmdate( 'Y-m-d H:i:s', $created ),
						'form_plugin'      => $form[0],
						'form_id'          => $form[1],
						'form_name'        => $form[2],
						'name'             => $first . ' ' . $last,
						'email'            => $email,
						'phone'            => mt_rand( 1, 100 ) <= 60 ? '+49 30 555' . mt_rand( 1000, 9999 ) : '',
						'message'          => $message,
						'arrival_date'     => $arrival,
						'departure_date'   => $depart,
						'guests'           => $guests,
						'fields_json'      => '[]',
						'segment'          => $slug,
						'status'           => $status,
						'assignee_id'      => $assignee,
						'value'            => $value,
						'currency'         => $currency,
						'first_touch_json' => wp_json_encode( $touch, JSON_UNESCAPED_SLASHES ),
						'last_touch_json'  => wp_json_encode( $touch, JSON_UNESCAPED_SLASHES ),
						'channel'          => $channel,
						'first_channel'    => mt_rand( 1, 100 ) <= 85 ? $channel : 'organic_search',
						'campaign'         => $campaign,
						'landing_page'     => $landing,
						'gclid'            => $touch['gclid'] ?? '',
						'first_reply_at'   => $first_reply ? gmdate( 'Y-m-d H:i:s', $first_reply ) : null,
						'is_read'          => $age_h > 24 || $first_reply ? 1 : (int) ( mt_rand( 1, 100 ) <= 30 ),
						'offer_sent_at'    => $offer_at ? gmdate( 'Y-m-d H:i:s', $offer_at ) : null,
						'is_demo'          => 1,
					)
				);
				$id = (int) $wpdb->insert_id;
				if ( ! $id ) {
					continue;
				}
				foreach ( $events as $e ) {
					$wpdb->insert(
						$ev_table,
						array(
							'inquiry_id' => $id,
							'type'       => $e[0],
							'user_id'    => $e[1],
							'data_json'  => wp_json_encode( $e[3] ),
							'created_at' => gmdate( 'Y-m-d H:i:s', min( $now, $e[2] ) ),
						),
						array( '%d', '%s', '%d', '%s', '%s' )
					);
				}
			}
			$done += $batch;
			if ( $progress ) {
				$progress( $done );
			}
		}
		Plugin::instance()->inquiries()->flush_unread_cache();
		return $done;
	}

	/**
	 * Deletes all demo inquiries and their events. Returns the number deleted.
	 */
	public static function delete(): int {
		global $wpdb;
		$inq   = esc_sql( Schema::inquiries() );
		$ev    = esc_sql( Schema::events() );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$inq} WHERE is_demo = 1" );
		$wpdb->query( "DELETE e FROM {$ev} e INNER JOIN {$inq} i ON i.id = e.inquiry_id WHERE i.is_demo = 1" );
		$wpdb->query( "DELETE FROM {$inq} WHERE is_demo = 1" );
		Plugin::instance()->inquiries()->flush_unread_cache();
		return $count;
	}

	/**
	 * Weighted random key.
	 *
	 * @param array<string,int> $weights Weights.
	 */
	private static function pick( array $weights ): string {
		$r = mt_rand( 1, max( 1, array_sum( $weights ) ) );
		foreach ( $weights as $key => $w ) {
			$r -= $w;
			if ( $r <= 0 ) {
				return (string) $key;
			}
		}
		return (string) array_key_first( $weights );
	}

	/**
	 * Standard normal random number (Box-Muller).
	 */
	private static function gauss(): float {
		$u = max( 1e-9, mt_rand() / mt_getrandmax() );
		$v = mt_rand() / mt_getrandmax();
		return sqrt( -2 * log( $u ) ) * cos( 2 * M_PI * $v );
	}

	/**
	 * Random creation time with growth over time, spring/early-summer season, weekdays and
	 * office/evening hours in the site timezone.
	 *
	 * @param int           $start Start (Unix).
	 * @param int           $end   End (Unix).
	 * @param \DateTimeZone $tz    Site timezone.
	 */
	private static function created_time( int $start, int $end, \DateTimeZone $tz ): int {
		for ( $try = 0; $try < 50; $try++ ) {
			// Growth: later dates are more likely.
			$t      = $start + (int) ( ( $end - $start ) * ( ( mt_rand() / mt_getrandmax() ) ** 0.75 ) );
			$d      = ( new \DateTimeImmutable( '@' . $t ) )->setTimezone( $tz );
			$month  = (int) $d->format( 'n' );
			$season = array(
				1 => 0.7,
				0.8,
				1.0,
				1.2,
				1.3,
				1.2,
				1.0,
				0.9,
				1.0,
				0.9,
				0.8,
				0.6,
			)[ $month ];
			$dow    = (int) $d->format( 'N' );
			$week   = $dow >= 6 ? 0.6 : 1.0;
			if ( mt_rand() / mt_getrandmax() <= $season * $week / 1.3 ) {
				$hour = (int) self::pick(
					array(
						'7'  => 2,
						'8'  => 5,
						'9'  => 8,
						'10' => 9,
						'11' => 9,
						'12' => 7,
						'13' => 7,
						'14' => 8,
						'15' => 8,
						'16' => 7,
						'17' => 6,
						'18' => 5,
						'19' => 6,
						'20' => 6,
						'21' => 5,
						'22' => 3,
						'23' => 1,
						'0'  => 1,
					)
				);
				$ts   = $d->setTime( $hour, mt_rand( 0, 59 ), mt_rand( 0, 59 ) )->getTimestamp();
				return min( $end - 60, $ts );
			}
		}
		return $end - mt_rand( 60, DAY_IN_SECONDS );
	}
}
