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
		$groups = array(
			__( 'Attendee', 'attendee-mailer-for-event-tickets' )         => array( 'attendee_name', 'attendee_first_name', 'attendee_email' ),
			__( 'Ticket and order', 'attendee-mailer-for-event-tickets' ) => array( 'ticket_name', 'ticket_count', 'order_id' ),
			__( 'Event', 'attendee-mailer-for-event-tickets' )            => array( 'event_title', 'event_date', 'event_time', 'event_end_date', 'event_end_time', 'event_timezone', 'event_venue' ),
			__( 'Links', 'attendee-mailer-for-event-tickets' )            => array( 'event_link', 'my_tickets_link', 'add_to_calendar_link', 'google_calendar_link', 'unsubscribe_link', 'survey_link' ),
			__( 'Site', 'attendee-mailer-for-event-tickets' )             => array( 'site_name' ),
		);
		if ( self::has_virtual_events() ) {
			$groups[ __( 'Online event', 'attendee-mailer-for-event-tickets' ) ] = array( 'virtual_url', 'virtual_button_text' );
		}
		return $groups;
	}

	/**
	 * Whether virtual events are available (The Events Calendar Pro, or the older Virtual Events add-on).
	 */
	public static function has_virtual_events() {
		return defined( 'EVENTS_CALENDAR_PRO_FILE' ) || class_exists( 'Tribe__Events__Pro__Main' ) || class_exists( 'Tribe\\Events\\Virtual\\Plugin' );
	}

	/**
	 * Online meeting link and button text of a virtual event; empty when the event is not virtual.
	 *
	 * @return array{virtual_url:string,virtual_button_text:string}
	 */
	public static function virtual_context( $event_id ) {
		$url  = '';
		$text = '';
		$is   = false;
		if ( function_exists( 'tribe_get_event' ) ) {
			$event = tribe_get_event( $event_id );
			if ( $event && ! empty( $event->virtual ) ) {
				$is = true;
				// The video link, or the join link of a connected meeting service.
				foreach ( array( 'virtual_url', 'zoom_join_url', 'webex_join_url', 'microsoft_join_url', 'google_join_url' ) as $prop ) {
					if ( ! empty( $event->$prop ) && is_string( $event->$prop ) ) {
						$url = $event->$prop;
						break;
					}
				}
				$text = isset( $event->virtual_linked_button_text ) && is_string( $event->virtual_linked_button_text ) ? $event->virtual_linked_button_text : '';
			}
		}
		// Without the decorated event (e.g. data imported from Pro), read the stored fields.
		if ( ! $is && in_array( strtolower( (string) get_post_meta( $event_id, '_tribe_events_is_virtual', true ) ), array( '1', 'yes', 'true', 'on' ), true ) ) {
			$url  = (string) get_post_meta( $event_id, '_tribe_events_virtual_url', true );
			$text = (string) get_post_meta( $event_id, '_tribe_events_virtual_linked_button_text', true );
		}
		return array(
			'virtual_url'         => $url,
			'virtual_button_text' => '' !== $url ? $text : '',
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
			'event_end_date'  => $is_event ? tribe_get_end_date( $event_id, false, get_option( 'date_format' ) ) : '',
			'event_end_time'  => $is_event && ! tribe_event_is_all_day( $event_id ) ? tribe_get_end_date( $event_id, false, get_option( 'time_format' ) ) : '',
			'event_timezone'  => $is_event && ! tribe_event_is_all_day( $event_id ) ? self::timezone_abbr( $event_id ) : '',
			'event_venue'     => $venue,
			'event_link'      => (string) get_permalink( $event_id ),
			'my_tickets_link' => $my_tickets,
			'survey_link'     => (string) $survey,
			'site_name'       => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		) + self::calendar_links( $event_id, $is_event ) + self::virtual_context( $event_id );
		return self::$event_cache[ $event_id ];
	}

	/**
	 * Abbreviation (e.g. "EST") of the timezone the event's times are shown in: the event's own,
	 * or the site's when The Events Calendar is set to show every event in the site timezone.
	 */
	private static function timezone_abbr( $event_id ) {
		if ( ! class_exists( 'Tribe__Events__Timezones' ) ) {
			return '';
		}
		if ( \Tribe__Events__Timezones::is_mode( 'site' ) ) {
			$start = get_post_meta( $event_id, '_EventStartDateUTC', true );
			return $start ? wp_date( 'T', strtotime( $start . ' UTC' ) ) : '';
		}
		return (string) \Tribe__Events__Timezones::get_event_timezone_abbr( $event_id );
	}

	/**
	 * The Events Calendar's own export links for one event: an .ics file (Apple Calendar, Outlook,
	 * Google Calendar import) and an "add to Google Calendar" page.
	 *
	 * @return array{add_to_calendar_link:string,google_calendar_link:string}
	 */
	private static function calendar_links( $event_id, $is_event ) {
		$out = array(
			'add_to_calendar_link' => '',
			'google_calendar_link' => '',
		);
		if ( ! $is_event ) {
			return $out;
		}
		// The post ID argument exists since The Events Calendar 6.1.1; before that the function only reads the loop.
		$out['add_to_calendar_link'] = function_exists( 'tribe_get_single_ical_link' ) && class_exists( 'Tribe__Events__Main' ) && version_compare( \Tribe__Events__Main::VERSION, '6.1.1', '>=' )
			? (string) tribe_get_single_ical_link( $event_id )
			: add_query_arg( 'ical', 1, get_permalink( $event_id ) );
		if ( function_exists( 'tribe_get_gcal_link' ) ) {
			try {
				$out['google_calendar_link'] = (string) tribe_get_gcal_link( $event_id );
			} catch ( \Throwable $e ) {
				$out['google_calendar_link'] = '';
			}
		}
		return $out;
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
	 * Whether a tag holds a URL: tags ending in _link, {virtual_url}, and {meta:…} tags ending in _url or _link.
	 */
	public static function is_url_tag( $tag ) {
		$tag = (string) $tag;
		if ( str_ends_with( $tag, '_link' ) || 'virtual_url' === $tag ) {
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
