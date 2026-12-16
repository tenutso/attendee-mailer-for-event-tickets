<?php
/**
 * Merge tags, {if:tag}…{/if} blocks and escaping.
 */

namespace AttendeeMailer\Mail;

use AttendeeMailer\Optout\Tokens;

defined( 'ABSPATH' ) || exit;

class MergeTags {

	private static $event_cache = array();

	/** Pattern of a tag name inside braces: a plain tag, or meta:KEY for an event custom field. */
	const TAG = '[a-z0-9_]+|meta:[A-Za-z0-9_\-]+';

	/**
	 * Tag groups shown above the editor.
	 *
	 * @param int $event_id Event used to find extra tags added through the amet_merge_tags filter (0 for none).
	 */
	public static function groups( $event_id = 0 ) {
		$groups = self::builtin_groups();
		$custom = $event_id ? self::custom_tags( $event_id, $groups ) : array();
		if ( $custom ) {
			$groups[ __( 'Custom', 'attendee-mailer-for-event-tickets' ) ] = $custom;
		}
		return $groups;
	}

	/**
	 * Tags added by the amet_merge_tags filter, worked out with a sample recipient.
	 *
	 * @return string[]
	 */
	private static function custom_tags( $event_id, $groups ) {
		$known  = array_merge( array( 'unsubscribe_link' ), ...array_values( $groups ) );
		$values = self::values( $event_id, self::recipient_context( self::sample_recipient() ), 0 );
		$out    = array();
		foreach ( array_keys( $values ) as $tag ) {
			$tag = (string) $tag;
			// {meta:KEY} tags are explained under the picker rather than listed.
			if ( ! in_array( $tag, $known, true ) && preg_match( '/^[a-z0-9_]+$/', $tag ) ) {
				$out[] = $tag;
			}
		}
		return $out;
	}

	private static function builtin_groups() {
		return array(
			__( 'Attendee', 'attendee-mailer-for-event-tickets' )         => array( 'attendee_name', 'attendee_first_name', 'attendee_email' ),
			__( 'Ticket and order', 'attendee-mailer-for-event-tickets' ) => array( 'ticket_name', 'ticket_count', 'order_id' ),
			__( 'Event', 'attendee-mailer-for-event-tickets' )            => array( 'event_title', 'event_date', 'event_time', 'event_venue' ),
			__( 'Links', 'attendee-mailer-for-event-tickets' )            => array( 'event_link', 'my_tickets_link', 'unsubscribe_link', 'survey_link' ),
			__( 'Site', 'attendee-mailer-for-event-tickets' )             => array( 'site_name' ),
		);
	}

	/**
	 * Recipient part of the context, stored with each delivery row.
	 */
	public static function recipient_context( $r ) {
		$name  = trim( (string) $r['name'] );
		$first = $name ? strtok( $name, ' ' ) : '';
		return array(
			'attendee_name'       => $name,
			'attendee_first_name' => $first,
			'attendee_email'      => $r['email'],
			'ticket_name'         => implode( ', ', $r['tickets'] ),
			'ticket_count'        => (string) $r['ticket_count'],
			'order_id'            => implode( ', ', $r['order_ids'] ),
		);
	}

	public static function event_context( $event_id ) {
		$event_id = (int) $event_id;
		if ( isset( self::$event_cache[ $event_id ] ) ) {
			return self::$event_cache[ $event_id ];
		}
		$is_event = 'tribe_events' === get_post_type( $event_id ) && function_exists( 'tribe_get_start_date' );
		$venue    = '';
		if ( $is_event && function_exists( 'tribe_get_venue_id' ) && tribe_get_venue_id( $event_id ) ) {
			$venue = implode( ', ', array_filter( array_map( 'trim', array(
				tribe_get_venue( $event_id ),
				tribe_get_address( $event_id ),
				tribe_get_city( $event_id ),
			) ) ) );
		}
		$my_tickets = '';
		if ( function_exists( 'tribe' ) ) {
			try {
				$my_tickets = (string) tribe( 'tickets.tickets-view' )->get_tickets_page_url( $event_id );
			} catch ( \Throwable $e ) {
				$my_tickets = '';
			}
		}
		$survey = get_post_meta( $event_id, '_amet_survey_link', true ) ?: amet_option( 'survey_link' );

		self::$event_cache[ $event_id ] = array(
			'event_title'     => html_entity_decode( get_the_title( $event_id ), ENT_QUOTES, 'UTF-8' ),
			'event_date'      => $is_event ? tribe_get_start_date( $event_id, false, get_option( 'date_format' ) ) : '',
			'event_time'      => $is_event && ! tribe_event_is_all_day( $event_id ) ? tribe_get_start_date( $event_id, false, get_option( 'time_format' ) ) : '',
			'event_venue'     => $venue,
			'event_link'      => (string) get_permalink( $event_id ),
			'my_tickets_link' => $my_tickets,
			'survey_link'     => (string) $survey,
			'site_name'       => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		);
		return self::$event_cache[ $event_id ];
	}

	public static function flush_event( $event_id ) {
		unset( self::$event_cache[ (int) $event_id ] );
	}

	/**
	 * Full tag map for one recipient of one message.
	 *
	 * @param array $recipient_context Output of recipient_context().
	 */
	public static function values( $event_id, $recipient_context, $message_id = 0 ) {
		$values                     = array_merge( self::event_context( $event_id ), $recipient_context );
		$values['unsubscribe_link'] = Tokens::url( $recipient_context['attendee_email'], $event_id, $message_id );
		return (array) apply_filters( 'amet_merge_tags', $values, $recipient_context, $event_id, $message_id );
	}

	/**
	 * Add values for the {meta:KEY} tags a template uses, read from the event's custom fields.
	 *
	 * Keys starting with "_" are private to plugins and stay empty unless the
	 * amet_allowed_meta_key filter allows them. Arrays and objects stay empty.
	 *
	 * @param array  $values   Tag values.
	 * @param string $template Subject and body.
	 * @param int    $event_id Event to read; 0 leaves the tags empty.
	 * @return array
	 */
	public static function add_meta( $values, $template, $event_id ) {
		if ( false === stripos( (string) $template, 'meta:' ) ) {
			return $values;
		}
		preg_match_all( '/(?:\{|%7B)(?:if:)?meta:([A-Za-z0-9_\-]+)(?:\}|%7D)/i', (string) $template, $m );
		foreach ( array_unique( $m[1] ) as $key ) {
			$tag = 'meta:' . $key;
			if ( isset( $values[ $tag ] ) ) {
				continue; // Set by the amet_merge_tags filter.
			}
			$allowed = $event_id && (bool) apply_filters( 'amet_allowed_meta_key', 0 !== strpos( $key, '_' ), $key, $event_id );
			$value   = $allowed ? get_post_meta( $event_id, $key, true ) : '';
			$values[ $tag ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $values;
	}

	/**
	 * Whether a tag holds a URL: tags ending in _link, and {meta:…} tags ending in _url or _link.
	 */
	public static function is_url_tag( $tag ) {
		$tag = (string) $tag;
		if ( str_ends_with( $tag, '_link' ) ) {
			return true;
		}
		return 0 === strpos( $tag, 'meta:' ) && str_ends_with( $tag, '_url' );
	}

	/**
	 * @param string $mode 'html' (escaped body) or 'text' (subject: raw, single line).
	 */
	public static function render( $template, $values, $mode = 'html' ) {
		$template = preg_replace_callback( '/\{if:(' . self::TAG . ')\}(.*?)\{\/if\}/s', function ( $m ) use ( $values ) {
			return isset( $values[ $m[1] ] ) && '' !== trim( (string) $values[ $m[1] ] ) ? $m[2] : '';
		}, (string) $template );

		$map = array();
		foreach ( $values as $tag => $v ) {
			$v = (string) $v;
			if ( 'html' === $mode ) {
				$v = self::is_url_tag( $tag ) ? esc_url( $v ) : esc_html( $v );
			} else {
				$v = trim( preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( $v ) ) );
			}
			$map[ '{' . $tag . '}' ] = $v;
			// TinyMCE can URL-encode braces inside href attributes (and kses lowercases "%7B" before "meta:").
			$map[ '%7B' . $tag . '%7D' ] = $v;
			$map[ '%7b' . $tag . '%7D' ] = $v;
			$map[ '%7b' . $tag . '%7d' ] = $v;
		}
		return strtr( $template, $map );
	}

	/**
	 * Sample recipient used for previews when the event has no attendees.
	 */
	public static function sample_recipient() {
		$user = wp_get_current_user();
		return array(
			'email'        => $user->user_email ?: get_option( 'admin_email' ),
			'name'         => __( 'Alex Sample', 'attendee-mailer-for-event-tickets' ),
			'tickets'      => array( __( 'General admission', 'attendee-mailer-for-event-tickets' ) ),
			'ticket_count' => 1,
			'order_ids'    => array( 1234 ),
			'attendee_ids' => array(),
		);
	}
}
