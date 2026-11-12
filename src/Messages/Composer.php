<?php
/**
 * Creates, edits, cancels and resends messages.
 *
 * Drafts (status 'draft') are never touched by the sending engine. Drafts and scheduled
 * messages can be edited until sending starts.
 */

namespace AttendeeMailer\Messages;

use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Queue\Runner;
use AttendeeMailer\Queue\Scheduler;

defined( 'ABSPATH' ) || exit;

// Custom tables: direct queries are expected, and their rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Composer {

	const EDITABLE = array( 'draft', 'scheduled' );

	/**
	 * Create a message and send or schedule it (used by reminders).
	 *
	 * @param array $args event_id, subject, body, filters, type, rule_key, send_at (UTC timestamp or 0 for now).
	 * @return int|\WP_Error Message ID.
	 */
	public static function create( $args ) {
		return self::save( $args );
	}

	/**
	 * Create or update a message.
	 *
	 * @param array $args  As create(), plus 'draft' => true to save without sending.
	 * @param int   $id    Existing draft or scheduled message to update; 0 for a new one.
	 * @return int|\WP_Error Message ID.
	 */
	public static function save( $args, $id = 0 ) {
		$event_id = (int) ( $args['event_id'] ?? 0 );
		$subject  = trim( (string) ( $args['subject'] ?? '' ) );
		$body     = (string) ( $args['body'] ?? '' );
		$send_at  = (int) ( $args['send_at'] ?? 0 );
		$type     = $args['type'] ?? 'manual';
		$draft    = ! empty( $args['draft'] );
		$existing = null;

		if ( $id ) {
			$existing = Repository::get( $id );
			if ( ! $existing || ! amet_user_can_message( $existing->event_id ) ) {
				return new \WP_Error( 'amet_missing', __( 'Message not found.', 'attendee-mailer-for-event-tickets' ) );
			}
			if ( ! in_array( $existing->status, self::EDITABLE, true ) ) {
				return new \WP_Error( 'amet_locked', __( 'This message has already started sending and can no longer be changed.', 'attendee-mailer-for-event-tickets' ) );
			}
			$type = $existing->type;
		}

		if ( ! $event_id || ! get_post( $event_id ) ) {
			return new \WP_Error( 'amet_event', __( 'Choose an event.', 'attendee-mailer-for-event-tickets' ) );
		}
		if ( 'reminder' !== $type && ! amet_user_can_message( $event_id ) ) {
			return new \WP_Error( 'amet_cap', __( 'You cannot message the attendees of this event.', 'attendee-mailer-for-event-tickets' ) );
		}
		$now = amet_now();
		if ( ! $draft ) {
			if ( '' === $subject || '' === trim( wp_strip_all_tags( $body ) ) ) {
				return new \WP_Error( 'amet_empty', __( 'Enter a subject and a message.', 'attendee-mailer-for-event-tickets' ) );
			}
			if ( $send_at && $send_at < $now - 60 ) {
				return new \WP_Error( 'amet_past', __( 'The scheduled time is in the past.', 'attendee-mailer-for-event-tickets' ) );
			}
		}

		$data = array(
			'type'         => $type,
			'event_id'     => $event_id,
			'subject'      => $subject,
			'body'         => $body,
			'filters'      => wp_json_encode( Resolver::sanitize_filters( $args['filters'] ?? array() ) ),
			'status'       => $draft ? 'draft' : 'scheduled',
			'scheduled_at' => $draft ? null : amet_mysql_time( max( $send_at, $now ) ),
		);

		if ( $existing ) {
			Scheduler::unschedule( 'amet_start_message', array( (int) $id ) );
			// Guarded update: fails if sending started while the message was being edited.
			if ( ! Repository::transition( $id, self::EDITABLE, $data['status'], array_diff_key( $data, array( 'status' => 1 ) ) ) ) {
				return new \WP_Error( 'amet_locked', __( 'This message started sending while you were editing it, so your changes were not saved.', 'attendee-mailer-for-event-tickets' ) );
			}
		} else {
			$data['rule_key']   = $args['rule_key'] ?? null;
			$data['expires_at'] = empty( $args['expires_at'] ) ? null : amet_mysql_time( $args['expires_at'] );
			$id               = Repository::insert( $data );
			if ( ! $id ) {
				return new \WP_Error( 'amet_db', __( 'The message could not be saved.', 'attendee-mailer-for-event-tickets' ) );
			}
		}

		if ( $draft ) {
			return $id;
		}
		if ( ! $existing || 'draft' === $existing->status ) {
			do_action( 'amet_message_created', $id, $args );
		}
		if ( $send_at > $now + 30 ) {
			Scheduler::schedule( 'amet_start_message', $send_at, array( $id ) );
		} else {
			Runner::start( $id );
		}
		return $id;
	}

	public static function cancel( $id ) {
		global $wpdb;
		$msg = Repository::get( $id );
		if ( ! $msg || ! in_array( $msg->status, array( 'scheduled', 'preparing', 'sending' ), true ) ) {
			return false;
		}
		Repository::update( $id, array(
			'status'      => 'cancelled',
			'finished_at' => amet_mysql_time(),
		) );
		Scheduler::unschedule( 'amet_start_message', array( (int) $id ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'skipped', skip_reason = 'cancelled' WHERE message_id = %d AND status = 'queued'", Repository::r(), $id ) );
		Repository::refresh_counts( $id );
		return true;
	}

	public static function resend_failed( $id ) {
		global $wpdb;
		$msg = Repository::get( $id );
		if ( ! $msg || ! in_array( $msg->status, array( 'sending', 'completed', 'cancelled' ), true ) ) {
			return 0;
		}
		$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, next_attempt_at = NULL, last_error = NULL WHERE message_id = %d AND status = 'failed'", Repository::r(), $id ) );
		if ( $n ) {
			Repository::update( $id, array(
				'status'      => 'sending',
				'finished_at' => null,
			) );
			Repository::refresh_counts( $id );
			Runner::kick();
		}
		return $n;
	}
}
