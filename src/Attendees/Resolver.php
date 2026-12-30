<?php
/**
 * Applies a message's recipient filters, merges duplicate addresses and flags opt-outs.
 */

namespace AttendeeMailer\Attendees;

use AttendeeMailer\Optout\Store;

defined( 'ABSPATH' ) || exit;

class Resolver {

	public static function default_filters() {
		return array(
			'tickets'      => array(),
			'rsvp'         => 'going',
			'checkin'      => 'all',
			'statuses'     => self::valid_statuses(),
			'attendee_ids' => array(),
		);
	}

	/**
	 * Order statuses that count as confirmed.
	 */
	public static function valid_statuses() {
		return (array) apply_filters( 'amet_valid_order_statuses', array( 'completed' ) );
	}

	public static function sanitize_filters( $in ) {
		$f = self::default_filters();
		if ( isset( $in['tickets'] ) ) {
			$f['tickets'] = array_values( array_filter( array_map( 'absint', (array) $in['tickets'] ) ) );
		}
		if ( isset( $in['rsvp'] ) && in_array( $in['rsvp'], array( 'going', 'not_going', 'both' ), true ) ) {
			$f['rsvp'] = $in['rsvp'];
		}
		if ( isset( $in['checkin'] ) && in_array( $in['checkin'], array( 'all', 'in', 'out' ), true ) ) {
			$f['checkin'] = $in['checkin'];
		}
		if ( isset( $in['statuses'] ) ) {
			$f['statuses'] = array_values( array_filter( array_map( 'sanitize_key', (array) $in['statuses'] ) ) );
		}
		if ( ! empty( $in['attendee_ids'] ) ) {
			$f['attendee_ids'] = array_values( array_filter( array_map( 'absint', (array) $in['attendee_ids'] ) ) );
		}
		return $f;
	}

	/**
	 * Add to a resolve() result the choices an edit form must offer besides those found on current
	 * attendees: every ticket type of the event, and whatever is saved in the filters. A saved choice
	 * missing from the form would be dropped on the next save, and the email would go to more people.
	 *
	 * @param array $resolved resolve() result.
	 * @param array $filters  Saved filters.
	 */
	public static function with_form_choices( $event_id, $resolved, $filters ) {
		$filters     = self::sanitize_filters( $filters );
		$tickets     = array();
		$has_tickets = false;
		foreach ( Normalizer::ticket_types( $event_id ) as $id => $type ) {
			$tickets[ $id ] = $type['name'];
			if ( 'rsvp' === $type['kind'] ) {
				$resolved['has_rsvp'] = true;
			} else {
				$has_tickets = true;
			}
		}
		$tickets += $resolved['tickets']; // Deleted types that still have attendees.
		foreach ( $filters['tickets'] as $id ) {
			if ( ! isset( $tickets[ $id ] ) ) {
				/* translators: %d: ticket ID. */
				$tickets[ $id ] = sprintf( __( 'Ticket #%d (no longer available)', 'attendee-mailer-for-event-tickets' ), $id );
			}
		}
		$resolved['tickets'] = $tickets;

		if ( 'going' !== $filters['rsvp'] ) {
			$resolved['has_rsvp'] = true;
		}
		$valid = self::valid_statuses();
		if ( $has_tickets || $filters['statuses'] !== $valid ) {
			$resolved['status_counts'] += array_fill_keys( array_merge( $valid, $filters['statuses'] ), 0 );
		}
		return $resolved;
	}

	/**
	 * @return array{
	 *   recipients: array[], summary: array, status_counts: array, tickets: array, has_rsvp: bool
	 * }
	 */
	/**
	 * @param array $context Opt-out context (see Store::is_opted_out()); empty for a message.
	 */
	public static function resolve( $event_id, $filters, $context = array() ) {
		$filters  = self::sanitize_filters( $filters );
		$selected = ! empty( $filters['attendee_ids'] );
		$all      = Normalizer::for_event( $event_id, $selected ? $filters['attendee_ids'] : array() );

		$status_counts = array();
		$tickets       = array();
		$has_rsvp      = false;
		foreach ( $all as $row ) {
			if ( 'ticket' === $row['kind'] ) {
				$status_counts[ $row['order_status'] ] = ( $status_counts[ $row['order_status'] ] ?? 0 ) + 1;
			} else {
				$has_rsvp = true;
			}
			if ( $row['ticket_id'] ) {
				$tickets[ $row['ticket_id'] ] = $row['ticket_name'];
			}
		}

		$matched = array_values( array_filter( $all, function ( $row ) use ( $filters, $selected ) {
			// An exact selection (bulk action) bypasses the filters, including Not going RSVPs.
			if ( $selected ) {
				return true;
			}
			if ( $filters['tickets'] && ! in_array( $row['ticket_id'], $filters['tickets'], true ) ) {
				return false;
			}
			if ( 'rsvp' === $row['kind'] ) {
				if ( 'going' === $filters['rsvp'] && ! $row['going'] ) {
					return false;
				}
				if ( 'not_going' === $filters['rsvp'] && $row['going'] ) {
					return false;
				}
			} elseif ( ! in_array( $row['order_status'], $filters['statuses'], true ) ) {
				return false;
			}
			if ( 'in' === $filters['checkin'] && ! $row['checked_in'] ) {
				return false;
			}
			if ( 'out' === $filters['checkin'] && $row['checked_in'] ) {
				return false;
			}
			return true;
		} ) );
		$matched = (array) apply_filters( 'amet_matching_attendees', $matched, $event_id, $filters );

		$groups  = array();
		$invalid = 0;
		foreach ( $matched as $row ) {
			if ( ! is_email( $row['email'] ) ) {
				++$invalid;
				continue;
			}
			$key = strtolower( $row['email'] );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'email'        => $row['email'],
					'name'         => $row['name'],
					'attendee_ids' => array(),
					'order_ids'    => array(),
					'tickets'      => array(),
					'ticket_count' => 0,
				);
			}
			$g                 = &$groups[ $key ];
			$g['attendee_ids'][] = $row['attendee_id'];
			if ( $row['order_id'] ) {
				$g['order_ids'][ $row['order_id'] ] = $row['order_id'];
			}
			if ( '' !== $row['ticket_name'] ) {
				$g['tickets'][ $row['ticket_name'] ] = $row['ticket_name'];
			}
			++$g['ticket_count'];
			if ( '' === $g['name'] ) {
				$g['name'] = $row['name'];
			}
			unset( $g );
		}

		$opted_out  = 0;
		$recipients = array();
		foreach ( $groups as $g ) {
			$g['order_ids'] = array_values( $g['order_ids'] );
			$g['tickets']   = array_values( $g['tickets'] );
			$g['opted_out'] = Store::is_opted_out( $g['email'], $event_id, $context );
			if ( $g['opted_out'] ) {
				++$opted_out;
			}
			$recipients[] = $g;
		}

		return array(
			'recipients'    => $recipients,
			'summary'       => array(
				'matched'    => count( $matched ),
				'duplicates' => count( $matched ) - $invalid - count( $groups ),
				'opted_out'  => $opted_out,
				'invalid'    => $invalid,
				'sendable'   => count( $recipients ) - $opted_out,
			),
			'status_counts' => $status_counts,
			'tickets'       => $tickets,
			'has_rsvp'      => $has_rsvp,
		);
	}
}
