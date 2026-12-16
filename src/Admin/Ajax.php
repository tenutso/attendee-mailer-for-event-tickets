<?php
/**
 * admin-ajax handlers for the compose and message screens.
 */

namespace AttendeeMailer\Admin;

use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Mail\Mailer;
use AttendeeMailer\Mail\MergeTags;
use AttendeeMailer\Messages\Repository;
use AttendeeMailer\Queue\Runner;

defined( 'ABSPATH' ) || exit;

class Ajax {

	public static function register() {
		foreach ( array( 'recipients', 'preview', 'test', 'keepalive' ) as $a ) {
			add_action( 'wp_ajax_amet_' . $a, array( __CLASS__, $a ) );
		}
	}

	/**
	 * Event and filters from the posted compose form.
	 */
	private static function compose_input() {
		check_ajax_referer( 'amet_admin', 'nonce' );
		// All-events reminders preview with a real event's data.
		$event_id = absint( $_POST['event_id'] ?? 0 ) ?: absint( $_POST['preview_event_id'] ?? 0 );
		if ( ! $event_id || ! amet_user_can_message( $event_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot message the attendees of this event.', 'attendee-mailer-for-event-tickets' ) ), 403 );
		}
		list( $filters ) = MessagesPage::posted_filters( $event_id );
		return array( $event_id, $filters );
	}

	/**
	 * Opt-out context of the posted form: the reminder editor sends amet_kind=reminder.
	 */
	private static function posted_context() {
		// phpcs:disable WordPress.Security.NonceVerification -- checked in compose_input().
		return array(
			'type'    => 'reminder' === sanitize_key( wp_unslash( $_POST['amet_kind'] ?? '' ) ) ? 'reminder' : 'message',
			'service' => ! empty( $_POST['service'] ),
		);
		// phpcs:enable WordPress.Security.NonceVerification
	}

	public static function recipients() {
		list( $event_id, $filters ) = self::compose_input();
		$res = Resolver::resolve( $event_id, $filters, self::posted_context() );
		$out = array( 'summary' => $res['summary'] );
		if ( ! empty( $_POST['show'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$out['list'] = array_map( function ( $r ) {
				return array(
					'name'      => $r['name'],
					'email'     => $r['email'],
					'tickets'   => implode( ', ', $r['tickets'] ) . ( $r['ticket_count'] > 1 ? ' (' . $r['ticket_count'] . ')' : '' ),
					'opted_out' => $r['opted_out'],
				);
			}, array_slice( $res['recipients'], 0, 1000 ) );
		}
		wp_send_json_success( $out );
	}

	/**
	 * Build the email for the first sendable recipient (or a sample).
	 */
	private static function build_first( $event_id, $filters ) {
		$res   = Resolver::resolve( $event_id, $filters, self::posted_context() );
		$first = null;
		foreach ( $res['recipients'] as $r ) {
			if ( ! $r['opted_out'] ) {
				$first = $r;
				break;
			}
		}
		$first   = $first ?: MergeTags::sample_recipient();
		$subject = sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$body    = amet_kses_body( wp_unslash( $_POST['amet_body'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- amet_kses_body() is wp_kses() with the post rules.
		$values  = MergeTags::values( $event_id, MergeTags::recipient_context( $first ), 0 );
		// Previews and tests show a real attendee's details, but their unsubscribe link must be
		// for the person testing: clicking it in a test email must not unsubscribe the attendee.
		$values['unsubscribe_link'] = \AttendeeMailer\Optout\Tokens::url( wp_get_current_user()->user_email, $event_id, 0 );
		$context = self::posted_context();
		return Mailer::build( $subject, $body, $values, $event_id, array( 'service' => 'reminder' === $context['type'] && $context['service'] ) );
	}

	public static function preview() {
		list( $event_id, $filters ) = self::compose_input();
		$email = self::build_first( $event_id, $filters );
		wp_send_json_success( array(
			'subject' => $email['subject'],
			'html'    => $email['html'],
		) );
	}

	public static function test() {
		list( $event_id, $filters ) = self::compose_input();
		$email = self::build_first( $event_id, $filters );
		if ( '' === trim( $email['subject'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a subject first.', 'attendee-mailer-for-event-tickets' ) ) );
		}
		/* translators: %s: email subject. */
		$email['subject'] = sprintf( __( '[Test] %s', 'attendee-mailer-for-event-tickets' ), $email['subject'] );
		$to               = wp_get_current_user()->user_email;
		$result           = Mailer::send( $to, $email, array(
			'event_id'   => $event_id,
			'message_id' => 0,
		) );
		if ( true !== $result ) {
			/* translators: %s: error message. */
			wp_send_json_error( array( 'message' => sprintf( __( 'Test failed: %s', 'attendee-mailer-for-event-tickets' ), $result->get_error_message() ) ) );
		}
		/* translators: %s: email address. */
		$sent = Mailer::captures( $to ) ? __( 'Test captured (capture mode) for %s', 'attendee-mailer-for-event-tickets' ) : __( 'Test sent to %s', 'attendee-mailer-for-event-tickets' );
		wp_send_json_success( array( 'message' => sprintf( $sent, $to ) ) );
	}

	public static function keepalive() {
		check_ajax_referer( 'amet_admin', 'nonce' );
		$id  = absint( $_POST['id'] ?? 0 );
		$msg = Repository::get( $id );
		if ( ! $msg || ! amet_user_can_message( $msg->event_id ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( 'sending' === $msg->status ) {
			Runner::run( false );
		}
		$msg    = Repository::get( $id );
		$counts = Repository::refresh_counts( $id );
		$done   = $counts['sent'] + $counts['failed'] + $counts['skipped'];
		wp_send_json_success( array_merge( $counts, array(
			'status'  => $msg->status,
			'badge'   => MessagesPage::status_badge( $msg->status ),
			'active'  => in_array( $msg->status, array( 'scheduled', 'preparing', 'sending' ), true ),
			'percent' => $counts['total'] ? (int) floor( 100 * $done / $counts['total'] ) : 0,
		) ) );
	}
}
