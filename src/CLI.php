<?php
/**
 * wp attendee-mailer … — inspect recipients, run the queue, manage reminders and opt-outs.
 */

namespace AttendeeMailer;

use AttendeeMailer\Attendees\Normalizer;
use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Mail\Mailer;
use AttendeeMailer\Mail\MergeTags;
use AttendeeMailer\Messages\Repository;
use AttendeeMailer\Optout\Store;
use AttendeeMailer\Optout\Tokens;
use AttendeeMailer\Queue\Runner;
use AttendeeMailer\Reminders\Planner;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

class CLI {

	/**
	 * List an event's attendees as the plugin sees them, plus the recipient summary.
	 *
	 * ## OPTIONS
	 *
	 * <event>
	 * : Event (post) ID.
	 *
	 * [--rsvp=<rsvp>]
	 * : going, not_going or both.
	 *
	 * [--checkin=<checkin>]
	 * : all, in or out.
	 *
	 * [--statuses=<list>]
	 * : Comma-separated order statuses. Default: completed.
	 *
	 * [--format=<format>]
	 * : table, csv, json or count.
	 */
	public function attendees( $args, $assoc ) {
		$event   = (int) $args[0];
		$filters = array(
			'rsvp'    => $assoc['rsvp'] ?? 'going',
			'checkin' => $assoc['checkin'] ?? 'all',
		);
		if ( isset( $assoc['statuses'] ) ) {
			$filters['statuses'] = explode( ',', $assoc['statuses'] );
		}
		$rows = Normalizer::for_event( $event );
		$fmt  = $assoc['format'] ?? 'table';
		if ( $rows && 'count' !== $fmt ) {
			$rows = array_map( function ( $r ) {
				$r['going']      = null === $r['going'] ? '' : ( $r['going'] ? 'yes' : 'no' );
				$r['checked_in'] = $r['checked_in'] ? 'yes' : 'no';
				return $r;
			}, $rows );
			WP_CLI\Utils\format_items( $fmt, $rows, array( 'attendee_id', 'email', 'name', 'ticket_name', 'order_id', 'order_status', 'kind', 'going', 'checked_in' ) );
		}
		$res = Resolver::resolve( $event, $filters );
		WP_CLI::log( sprintf(
			'Attendees: %d · matched: %d · duplicates merged: %d · opted out: %d · invalid email: %d · will receive: %d',
			count( $rows ),
			$res['summary']['matched'],
			$res['summary']['duplicates'],
			$res['summary']['opted_out'],
			$res['summary']['invalid'],
			$res['summary']['sendable']
		) );
	}

	/**
	 * Send a test email for an event to one address, using the first recipient's data.
	 *
	 * ## OPTIONS
	 *
	 * <event>
	 * : Event ID.
	 *
	 * --to=<email>
	 * : Address to send to.
	 *
	 * [--subject=<subject>]
	 * : Subject. Defaults to the event's first reminder.
	 *
	 * [--body-file=<file>]
	 * : HTML body. Defaults to the event's first reminder.
	 */
	public function send_test( $args, $assoc ) {
		$event = (int) $args[0];
		$res   = Resolver::resolve( $event, array() );
		$first = $res['recipients'][0] ?? MergeTags::sample_recipient();
		$rule  = current( \AttendeeMailer\Reminders\Rules::for_event( $event ) ) ?: array(
			'subject' => 'Test: {event_title}',
			'body'    => '<p>Hi {attendee_first_name}, this is a test for {event_title} on {event_date}.</p>',
		);
		$body  = isset( $assoc['body-file'] ) ? file_get_contents( $assoc['body-file'] ) : $rule['body']; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$email = Mailer::build( $assoc['subject'] ?? $rule['subject'], $body, array_merge( MergeTags::values( $event, MergeTags::recipient_context( $first ), 0 ), array( 'unsubscribe_link' => \AttendeeMailer\Optout\Tokens::url( $assoc['to'], $event, 0 ) ) ), $event );
		$email['subject'] = '[Test] ' . $email['subject'];
		$result           = Mailer::send( $assoc['to'], $email, array( 'event_id' => $event ) );
		true === $result ? WP_CLI::success( ( Mailer::captures( $assoc['to'] ) ? 'Captured: ' : 'Sent: ' ) . $email['subject'] ) : WP_CLI::error( $result->get_error_message() );
	}

	/**
	 * Run the sending queue once now.
	 *
	 * [--force]
	 * : Take over the lock even if another run holds it.
	 *
	 * [--long]
	 * : Keep sending batches (respecting the per-minute limit) like the cron run does.
	 */
	public function run( $args, $assoc ) {
		$n = Runner::run( isset( $assoc['long'] ), isset( $assoc['force'] ) );
		WP_CLI::success( "$n email(s) attempted." );
	}

	/**
	 * Show a message's status and counters.
	 *
	 * <id>
	 * : Message ID.
	 */
	public function status( $args ) {
		$id  = (int) $args[0];
		$msg = Repository::get( $id );
		if ( ! $msg ) {
			WP_CLI::error( 'Message not found.' );
		}
		$c = Repository::refresh_counts( $id );
		WP_CLI::log( sprintf( '#%d [%s] %s — %s', $id, $msg->status, $msg->subject, get_the_title( $msg->event_id ) ) );
		WP_CLI::log( sprintf( 'total %d · sent %d · waiting %d · failed %d · skipped %d', $c['total'], $c['sent'], $c['waiting'], $c['failed'], $c['skipped'] ) );
	}

	/**
	 * Plan or list automatic reminders.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : plan or list.
	 *
	 * [<event>]
	 * : Event ID. Without it, plan covers all upcoming events and list shows all planned reminders.
	 */
	public function reminders( $args ) {
		$action = $args[0] ?? 'list';
		$event  = (int) ( $args[1] ?? 0 );
		if ( 'plan' === $action ) {
			$event ? Planner::plan( $event ) : Planner::plan_all();
			WP_CLI::success( 'Planned.' );
			return;
		}
		$rows = $event ? Planner::for_event( $event ) : Planner::upcoming();
		$rows = array_map( function ( $r ) {
			return array(
				'id'      => $r->id,
				'event'   => $r->event_id . ' ' . get_the_title( $r->event_id ),
				'rule'    => $r->rule_key,
				'due'     => amet_local_time( $r->due_at, 'Y-m-d H:i' ),
				'status'  => $r->status,
				'reason'  => $r->skip_reason,
				'message' => $r->message_id,
			);
		}, $rows );
		$rows ? WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'event', 'rule', 'due', 'status', 'reason', 'message' ) ) : WP_CLI::log( 'No reminders.' );
	}

	/**
	 * Encode or decode an unsubscribe token.
	 *
	 * <action>
	 * : encode or decode.
	 *
	 * <value>
	 * : Email (encode) or token (decode).
	 *
	 * [--event=<id>]
	 * : Event ID when encoding.
	 */
	public function token( $args, $assoc ) {
		if ( 'encode' === $args[0] ) {
			WP_CLI::log( Tokens::url( $args[1], (int) ( $assoc['event'] ?? 0 ) ) );
			return;
		}
		$d = Tokens::decode( $args[1] );
		$d ? WP_CLI::log( wp_json_encode( $d ) ) : WP_CLI::error( 'Invalid token.' );
	}

	/**
	 * Manage opt-outs.
	 *
	 * <action>
	 * : add, remove or list.
	 *
	 * [<value>]
	 * : Email (add) or opt-out ID (remove).
	 *
	 * [--event=<id>]
	 * : Limit an added opt-out to one event (default: all events).
	 *
	 * [--reminders]
	 * : Opt out of automatic reminders only (default: all messages).
	 */
	public function optout( $args, $assoc ) {
		switch ( $args[0] ) {
			case 'add':
				Store::add( $args[1], (int) ( $assoc['event'] ?? 0 ), 'cli', null, empty( $assoc['reminders'] ) ? 'all' : 'reminders' ) ? WP_CLI::success( 'Added.' ) : WP_CLI::error( 'Invalid email.' );
				break;
			case 'remove':
				Store::remove( (int) $args[1] ) ? WP_CLI::success( 'Removed.' ) : WP_CLI::error( 'Not found.' );
				break;
			default:
				list( $rows ) = Store::query( '', 1, 500 );
				$rows ? WP_CLI\Utils\format_items( 'table', array_map( 'get_object_vars', $rows ), array( 'id', 'email', 'event_id', 'kind', 'source', 'created_at' ) ) : WP_CLI::log( 'No opt-outs.' );
		}
	}
}
