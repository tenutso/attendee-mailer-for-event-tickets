<?php
/**
 * Opt-out list. event_id 0 means "all event messages from this site".
 */

namespace AttendeeMailer\Optout;

use AttendeeMailer\Install;

defined( 'ABSPATH' ) || exit;

// Custom table: direct queries are expected, and its rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Store {

	/** "all": every message from this plugin. "reminders": automatic reminders only. */
	const KINDS = array( 'all', 'reminders' );

	/**
	 * Whether an address is opted out of a message about an event.
	 *
	 * - Messages (sent by hand) honour "all" opt-outs for the event or the whole site.
	 * - Reminders also honour "reminders" opt-outs.
	 * - Service reminders honour only opt-outs for this event, not site-wide ones, so
	 *   registrants still get access details after unsubscribing from general messages.
	 *
	 * @param array $context type ('message' or 'reminder') and service (bool). Empty: a message.
	 */
	public static function is_opted_out( $email, $event_id, $context = array() ) {
		global $wpdb;
		$t       = Install::table( 'optouts' );
		$hash    = amet_email_hash( $email );
		$event   = (int) $event_id;
		$type    = 'reminder' === ( $context['type'] ?? '' ) ? 'reminder' : 'message';
		$service = 'reminder' === $type && ! empty( $context['service'] );
		if ( $service ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE email_hash = %s AND event_id = %d LIMIT 1', $t, $hash, $event ) );
		} elseif ( 'reminder' === $type ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE email_hash = %s AND event_id IN (0, %d) LIMIT 1', $t, $hash, $event ) );
		} else {
			$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE email_hash = %s AND event_id IN (0, %d) AND kind = 'all' LIMIT 1", $t, $hash, $event ) );
		}
		return (bool) apply_filters( 'amet_is_opted_out', (bool) $found, $email, $event_id, array(
			'type'    => $type,
			'service' => $service,
		) );
	}

	/**
	 * Opt-out context for a stored message: reminders, and whether their reminder is a service message.
	 *
	 * @param object $msg Message row.
	 * @return array{type:string,service:bool}
	 */
	public static function context_for_message( $msg ) {
		if ( 'reminder' !== ( $msg->type ?? '' ) ) {
			return array(
				'type'    => 'message',
				'service' => false,
			);
		}
		$rule = preg_match( '/^p(\d+)$/', (string) $msg->rule_key, $m ) ? \AttendeeMailer\Reminders\Rules::get( (int) $m[1] ) : null;
		return array(
			'type'    => 'reminder',
			'service' => ! empty( $rule['service'] ),
		);
	}

	/**
	 * @param string $kind 'all' or 'reminders'.
	 */
	public static function add( $email, $event_id = 0, $source = 'admin', $message_id = null, $kind = 'all' ) {
		global $wpdb;
		if ( ! is_email( $email ) ) {
			return false;
		}
		$kind = in_array( $kind, self::KINDS, true ) ? $kind : 'all';
		$t    = Install::table( 'optouts' );
		return false !== $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (email, email_hash, event_id, kind, source, message_id, created_by, created_at) VALUES (%s, %s, %d, %s, %s, %d, %d, %s)
			ON DUPLICATE KEY UPDATE email = VALUES(email)',
			$t,
			strtolower( trim( $email ) ),
			amet_email_hash( $email ),
			(int) $event_id,
			$kind,
			$source,
			(int) $message_id,
			get_current_user_id(),
			amet_mysql_time()
		) );
	}

	/**
	 * What an opt-out row applies to, for lists and exports.
	 */
	public static function describe( $row ) {
		$event = (int) $row->event_id;
		if ( 'reminders' === ( $row->kind ?? 'all' ) ) {
			/* translators: %s: event title. */
			return $event ? sprintf( __( 'Reminders for %s', 'attendee-mailer-for-event-tickets' ), get_the_title( $event ) ) : __( 'All reminders', 'attendee-mailer-for-event-tickets' );
		}
		return $event ? get_the_title( $event ) : __( 'All event messages', 'attendee-mailer-for-event-tickets' );
	}

	public static function remove( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( Install::table( 'optouts' ), array( 'id' => (int) $id ) );
	}

	public static function query( $search = '', $page = 1, $per_page = 50 ) {
		global $wpdb;
		$t     = Install::table( 'optouts' );
		$offset = ( max( 1, $page ) - 1 ) * $per_page;
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$hash  = amet_email_hash( $search );
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE email LIKE %s OR email_hash = %s', $t, $like, $hash ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email LIKE %s OR email_hash = %s ORDER BY id DESC LIMIT %d OFFSET %d', $t, $like, $hash, $per_page, $offset ) );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $t, $per_page, $offset ) );
		}
		return array( $rows, $total );
	}
}
