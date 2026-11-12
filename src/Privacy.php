<?php
/**
 * Tools → Export / Erase Personal Data, and suggested privacy policy text.
 */

namespace AttendeeMailer;

defined( 'ABSPATH' ) || exit;

// Custom tables: direct queries are expected, and their rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Privacy {

	const PER_PAGE = 200;

	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', function ( $exporters ) {
			$exporters['attendee-mailer'] = array(
				'exporter_friendly_name' => __( 'Attendee messages', 'attendee-mailer-for-event-tickets' ),
				'callback'               => array( __CLASS__, 'export' ),
			);
			return $exporters;
		} );
		add_filter( 'wp_privacy_personal_data_erasers', function ( $erasers ) {
			$erasers['attendee-mailer'] = array(
				'eraser_friendly_name' => __( 'Attendee messages', 'attendee-mailer-for-event-tickets' ),
				'callback'             => array( __CLASS__, 'erase' ),
			);
			return $erasers;
		} );
		add_action( 'admin_init', function () {
			if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
				wp_add_privacy_policy_content( __( 'Attendee Mailer for Event Tickets', 'attendee-mailer-for-event-tickets' ), wp_kses_post( wpautop(
					__( 'When you register for an event, we may email you about it: messages from the organisers, reminders before the event and a thank-you or survey afterwards.', 'attendee-mailer-for-event-tickets' ) . "\n\n"
					. __( 'For each email we keep a delivery record with your name, email address, the event, your tickets and whether the email was sent.', 'attendee-mailer-for-event-tickets' ) . "\n\n"
					. __( 'Every message has an unsubscribe link. If you unsubscribe, we keep your email address and a one-way hash of it so we do not email you again. If you ask us to erase your data, the address is deleted but the hash is kept so you stay unsubscribed.', 'attendee-mailer-for-event-tickets' )
				) ) );
			}
		} );
	}

	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$hash   = amet_email_hash( $email );
		$r      = Install::table( 'recipients' );
		$m      = Install::table( 'messages' );
		$offset = ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE;
		$rows   = $wpdb->get_results( $wpdb->prepare(
			'SELECT r.*, m.subject, m.event_id FROM %i r JOIN %i m ON m.id = r.message_id WHERE r.email_hash = %s ORDER BY r.id LIMIT %d OFFSET %d',
			$r,
			$m,
			$hash,
			self::PER_PAGE,
			$offset
		) );
		$items  = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'group_id'    => 'amet-deliveries',
				'group_label' => __( 'Event messages sent to you', 'attendee-mailer-for-event-tickets' ),
				'item_id'     => 'amet-delivery-' . $row->id,
				'data'        => array(
					array( 'name' => __( 'Email', 'attendee-mailer-for-event-tickets' ), 'value' => $row->email ),
					array( 'name' => __( 'Name', 'attendee-mailer-for-event-tickets' ), 'value' => $row->name ),
					array( 'name' => __( 'Event', 'attendee-mailer-for-event-tickets' ), 'value' => get_the_title( $row->event_id ) ),
					array( 'name' => __( 'Subject', 'attendee-mailer-for-event-tickets' ), 'value' => $row->subject ),
					array( 'name' => __( 'Tickets', 'attendee-mailer-for-event-tickets' ), 'value' => $row->ticket_names ),
					array( 'name' => __( 'Status', 'attendee-mailer-for-event-tickets' ), 'value' => $row->status ),
					array( 'name' => __( 'Sent (UTC)', 'attendee-mailer-for-event-tickets' ), 'value' => (string) $row->sent_at ),
				),
			);
		}
		if ( 1 === (int) $page ) {
			$optouts = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email_hash = %s', Install::table( 'optouts' ), $hash ) );
			foreach ( $optouts as $o ) {
				$items[] = array(
					'group_id'    => 'amet-optouts',
					'group_label' => __( 'Event message opt-outs', 'attendee-mailer-for-event-tickets' ),
					'item_id'     => 'amet-optout-' . $o->id,
					'data'        => array(
						array( 'name' => __( 'Email', 'attendee-mailer-for-event-tickets' ), 'value' => (string) $o->email ),
						array( 'name' => __( 'Applies to', 'attendee-mailer-for-event-tickets' ), 'value' => $o->event_id ? get_the_title( $o->event_id ) : __( 'All event messages', 'attendee-mailer-for-event-tickets' ) ),
						array( 'name' => __( 'Date (UTC)', 'attendee-mailer-for-event-tickets' ), 'value' => $o->created_at ),
					),
				);
			}
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Delete delivery records; blank the address in opt-outs but keep the hash so the person stays unsubscribed.
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$hash    = amet_email_hash( $email );
		$deleted = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email_hash = %s', Install::table( 'recipients' ), $hash ) );
		$blanked = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET email = NULL WHERE email_hash = %s AND email IS NOT NULL', Install::table( 'optouts' ), $hash ) );
		return array(
			'items_removed'  => $deleted + $blanked > 0,
			'items_retained' => $blanked > 0,
			'messages'       => $blanked ? array( __( 'A one-way hash of the address is kept so the person stays unsubscribed from event messages.', 'attendee-mailer-for-event-tickets' ) ) : array(),
			'done'           => true,
		);
	}
}
