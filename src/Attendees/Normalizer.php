<?php
/**
 * Turns Event Tickets attendee arrays (Tickets Commerce, RSVP V1 and V2) into uniform rows.
 *
 * Gotchas verified against Event Tickets 5.30:
 * - get_event_attendees_by_args() with per_page = -1 returns ONE row; leave per_page out to get all.
 * - Its 'by' => ['id' => [...]] argument also matches only the first ID.
 * - Tickets Commerce `order_status` is a translated label, so the slug is read from the order post status.
 * - RSVP V2 attendees are tec_tc_attendee posts with ticket_type 'tc-rsvp'; going unless meta says 'no'.
 */

namespace AttendeeMailer\Attendees;

defined( 'ABSPATH' ) || exit;

class Normalizer {

	const RSVP_V2_STATUS_META = '_tec_tickets_commerce_rsvp_status';

	/**
	 * All supported attendees of an event, optionally limited to attendee IDs.
	 *
	 * @return array[]
	 */
	public static function for_event( $event_id, $attendee_ids = array() ) {
		if ( ! class_exists( 'Tribe__Tickets__Tickets' ) ) {
			return array();
		}
		$data = \Tribe__Tickets__Tickets::get_event_attendees_by_args( (int) $event_id );
		$raw  = $data['attendees'] ?? array();
		// ET's 'by' => ['id' => [...]] spreads the array and matches only the first ID, so filter here.
		if ( $attendee_ids ) {
			$wanted = array_flip( array_map( 'intval', $attendee_ids ) );
			$raw    = array_filter( $raw, function ( $a ) use ( $wanted ) {
				return isset( $wanted[ (int) ( $a['attendee_id'] ?? 0 ) ] );
			} );
		}

		// Read every order's post status in one query.
		$order_ids = array();
		foreach ( $raw as $a ) {
			if ( 'tec_tc_attendee' === ( $a['post_type'] ?? '' ) && ! empty( $a['order_id'] ) ) {
				$order_ids[] = (int) $a['order_id'];
			}
		}
		$order_status = self::order_statuses( $order_ids );

		$rows = array();
		foreach ( $raw as $a ) {
			$row = self::normalize( $a, $order_status );
			if ( $row ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * All ticket and RSVP types of an event, whether or not they have attendees yet.
	 *
	 * @return array<int,array{name:string,kind:string}> Keyed by ticket ID; kind is 'ticket' or 'rsvp'.
	 */
	public static function ticket_types( $event_id ) {
		$out = array();
		foreach ( get_posts( array(
			'post_type'      => array( 'tec_tc_ticket', 'tribe_rsvp_tickets' ),
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'ID'         => 'ASC',
			),
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only runs when an edit screen is opened.
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => '_tec_tickets_commerce_event',
					'value' => (int) $event_id,
				),
				array(
					'key'   => '_tribe_rsvp_for_event',
					'value' => (int) $event_id,
				),
			),
		) ) as $t ) {
			$rsvp                = 'tribe_rsvp_tickets' === $t->post_type || 'tc-rsvp' === get_post_meta( $t->ID, '_type', true );
			$out[ (int) $t->ID ] = array(
				'name' => $t->post_title,
				'kind' => $rsvp ? 'rsvp' : 'ticket',
			);
		}
		return $out;
	}

	private static function order_statuses( $order_ids ) {
		global $wpdb;
		$order_ids = array_unique( array_filter( $order_ids ) );
		if ( ! $order_ids ) {
			return array();
		}
		$order_ids    = array_map( 'intval', $order_ids );
		$placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );
		// One query for every order's status; only %d placeholders are interpolated.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE ID IN ($placeholders)", $order_ids ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r->ID ] = preg_replace( '/^tec-tc-/', '', $r->post_status );
		}
		return $out;
	}

	private static function normalize( $a, $order_status ) {
		$post_type = $a['post_type'] ?? get_post_type( $a['attendee_id'] ?? 0 );
		$id        = (int) ( $a['attendee_id'] ?? 0 );

		if ( 'tec_tc_attendee' === $post_type ) {
			$kind     = 'tc-rsvp' === ( $a['ticket_type'] ?? '' ) ? 'rsvp' : 'ticket';
			$status   = $order_status[ (int) ( $a['order_id'] ?? 0 ) ] ?? 'unknown';
			$going    = 'rsvp' === $kind ? 'no' !== get_post_meta( $id, self::RSVP_V2_STATUS_META, true ) : null;
			$provider = 'rsvp' === $kind ? 'rsvp' : 'tc';
		} elseif ( 'tribe_rsvp_attendees' === $post_type ) {
			$kind     = 'rsvp';
			$status   = 'completed';
			$going    = 'yes' === ( $a['order_status'] ?? get_post_meta( $id, '_tribe_rsvp_status', true ) );
			$provider = 'rsvp';
		} else {
			// WooCommerce, EDD and other providers are out of scope.
			return null;
		}

		$email = trim( (string) ( $a['holder_email'] ?? '' ) );
		if ( '' === $email ) {
			$email = trim( (string) ( $a['purchaser_email'] ?? '' ) );
		}
		$name = trim( (string) ( $a['holder_name'] ?? '' ) );
		if ( '' === $name ) {
			$name = trim( (string) ( $a['purchaser_name'] ?? '' ) );
		}

		return array(
			'attendee_id'  => $id,
			'event_id'     => (int) ( $a['event_id'] ?? 0 ),
			'email'        => $email,
			'name'         => $name,
			'ticket_id'    => (int) ( $a['product_id'] ?? 0 ),
			'ticket_name'  => (string) ( $a['ticket'] ?? $a['ticket_name'] ?? '' ),
			'order_id'     => (int) ( $a['order_id'] ?? 0 ),
			'order_status' => $status,
			'kind'         => $kind,
			'going'        => $going,
			'checked_in'   => ! empty( $a['check_in'] ),
			'provider'     => $provider,
		);
	}
}
