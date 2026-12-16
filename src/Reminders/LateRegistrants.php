<?php
/**
 * Late registrants: people who register after a reminder went out.
 *
 * A reminder's recipients are worked out when it starts sending, so by default
 * someone who registers later does not get it. For reminders with "Also send to
 * people who register later" on, new matching attendees are added to the same
 * reminder message until the event starts. The message's (message, email) key
 * means nobody gets it twice, and its send-by time still applies.
 */

namespace AttendeeMailer\Reminders;

use AttendeeMailer\Install;
use AttendeeMailer\Messages\Repository;
use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Queue\Runner;
use AttendeeMailer\Queue\Scheduler;

defined( 'ABSPATH' ) || exit;

// Custom tables: direct queries are expected, and their rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class LateRegistrants {

	/** Wait before checking, so a new order has time to be paid and completed. */
	const DELAY = MINUTE_IN_SECONDS;

	public static function register() {
		add_action( 'amet_catch_up', array( __CLASS__, 'catch_up' ) );
		add_action( 'amet_hourly', array( __CLASS__, 'catch_up_all' ) );

		// New attendees (RSVP and Tickets Commerce) and changed RSVP answers.
		add_action( 'tribe_tickets_attendee_repository_create_attendee_for_ticket_after_create', function ( $attendee, $data, $ticket ) {
			if ( is_object( $ticket ) && method_exists( $ticket, 'get_event_id' ) ) {
				self::soon( (int) $ticket->get_event_id() );
			}
		}, 10, 3 );
		add_action( 'tec_tickets_commerce_attendee_after_create', function ( $attendee, $order, $ticket ) {
			if ( is_object( $ticket ) && method_exists( $ticket, 'get_event_id' ) ) {
				self::soon( (int) $ticket->get_event_id() );
			}
		}, 10, 3 );
		add_action( 'event_tickets_rsvp_attendee_created', function ( $attendee_id, $event_id ) {
			self::soon( (int) $event_id );
		}, 10, 2 );
		add_action( 'event_tickets_rsvp_after_attendee_update', function ( $attendee_id ) {
			self::soon( (int) get_post_meta( (int) $attendee_id, '_tribe_rsvp_event', true ) );
		} );
		// A Tickets Commerce order was paid: its attendees now count as confirmed.
		add_action( 'tec_tickets_commerce_order_status_transition', function ( $new_status, $old_status, $post ) {
			if ( ! $post instanceof \WP_Post || ! function_exists( 'tec_tc_get_order' ) ) {
				return;
			}
			$order = tec_tc_get_order( $post );
			foreach ( (array) ( $order->events_in_order ?? array() ) as $event_id ) {
				self::soon( (int) $event_id );
			}
		}, 10, 3 );

		add_action( 'init', function () {
			if ( ! wp_next_scheduled( 'amet_hourly' ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'amet_hourly' );
			}
		} );
	}

	/**
	 * Check an event for late registrants shortly.
	 */
	public static function soon( $event_id ) {
		if ( $event_id > 0 && 'tribe_events' === get_post_type( $event_id ) && self::has_open_reminders( $event_id ) ) {
			Scheduler::schedule_once( 'amet_catch_up', amet_now() + self::DELAY, array( $event_id ) );
		}
	}

	/**
	 * Sent reminders for the event's current date, before it starts.
	 *
	 * @return object[] Plan rows.
	 */
	private static function sent_rows( $event_id ) {
		global $wpdb;
		$start = get_post_meta( $event_id, '_EventStartDateUTC', true );
		if ( ! $start || strtotime( $start . ' UTC' ) <= amet_now() ) {
			return array(); // Only until the event starts.
		}
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE event_id = %d AND event_start_utc = %s AND status = 'done' AND message_id IS NOT NULL",
			Install::table( 'reminders' ),
			$event_id,
			$start
		) );
	}

	private static function has_open_reminders( $event_id ) {
		return Rules::active() && (bool) self::sent_rows( $event_id );
	}

	/**
	 * Add new matching attendees to the event's sent reminders that allow it.
	 *
	 * @return int Recipients added.
	 */
	public static function catch_up( $event_id ) {
		$event_id = (int) $event_id;
		if ( ! Rules::active() || 'publish' !== get_post_status( $event_id ) ) {
			return 0;
		}
		$rows = self::sent_rows( $event_id );
		if ( ! $rows ) {
			return 0;
		}
		$rules = Rules::for_event( $event_id );
		$added = 0;
		foreach ( $rows as $row ) {
			$rule = $rules[ $row->rule_key ] ?? null;
			if ( $rule && $rule['enabled'] && ! empty( $rule['late'] ) ) {
				$added += self::add_recipients( (int) $row->message_id );
			}
		}
		return $added;
	}

	/**
	 * Hourly safety net: every upcoming event with a sent reminder.
	 */
	public static function catch_up_all() {
		global $wpdb;
		if ( ! Rules::active() ) {
			return;
		}
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT event_id FROM %i WHERE status = 'done' AND message_id IS NOT NULL AND event_start_utc > %s",
			Install::table( 'reminders' ),
			amet_mysql_time()
		) );
		foreach ( array_map( 'intval', $ids ) as $id ) {
			self::catch_up( $id );
		}
	}

	/**
	 * Add attendees who now match a message's filters and are not on it yet.
	 *
	 * @return int Recipients added.
	 */
	public static function add_recipients( $message_id ) {
		$msg = Repository::get( $message_id );
		if ( ! $msg || ! in_array( $msg->status, array( 'sending', 'completed' ), true ) ) {
			return 0;
		}
		if ( $msg->expires_at && strtotime( $msg->expires_at . ' UTC' ) <= amet_now() ) {
			return 0;
		}
		$resolved = Resolver::resolve( $msg->event_id, $msg->filters, \AttendeeMailer\Optout\Store::context_for_message( $msg ) );
		Repository::insert_recipients( $message_id, $resolved['recipients'] );
		$counts = Repository::refresh_counts( $message_id );
		$added  = max( 0, (int) $counts['total'] - (int) $msg->total );
		if ( ! $added ) {
			return 0;
		}
		if ( 'completed' === $msg->status ) {
			Repository::transition( $message_id, 'completed', 'sending', array( 'finished_at' => null ) );
		}
		Runner::kick();
		/**
		 * Late registrants were added to a sent reminder.
		 *
		 * @param int $message_id Reminder message.
		 * @param int $added      Number of recipients added (some may be skipped as opted out).
		 */
		do_action( 'amet_late_recipients_added', (int) $message_id, $added );
		return $added;
	}
}
