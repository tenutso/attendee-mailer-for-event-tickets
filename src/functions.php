<?php
/**
 * Small procedural helpers shared across the plugin.
 */

defined( 'ABSPATH' ) || exit;

use AttendeeMailer\Settings;

/**
 * Read one plugin setting, falling back to its declared default.
 */
function amet_option( $key ) {
	return Settings::get( $key );
}

/**
 * Current UTC timestamp. Filterable so scheduling can be tested.
 */
function amet_now() {
	return (int) apply_filters( 'amet_now', time() );
}

/**
 * MySQL UTC datetime for a timestamp (defaults to now).
 */
function amet_mysql_time( $ts = null ) {
	return gmdate( 'Y-m-d H:i:s', null === $ts ? amet_now() : (int) $ts );
}

/**
 * Format a UTC MySQL datetime in the site time zone.
 */
function amet_local_time( $mysql_utc, $format = '' ) {
	if ( empty( $mysql_utc ) ) {
		return '';
	}
	$format = $format ?: get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	return wp_date( $format, strtotime( $mysql_utc . ' UTC' ) );
}

/**
 * Keyed hash of a normalised email: stable, and kept after a GDPR erase.
 */
function amet_email_hash( $email ) {
	return hash_hmac( 'sha256', strtolower( trim( (string) $email ) ), (string) get_option( 'amet_secret' ) );
}

function amet_capability() {
	return apply_filters( 'amet_capability', 'edit_others_posts' );
}

/**
 * Whether a user may message the attendees of an event.
 */
function amet_user_can_message( $event_id, $user_id = 0 ) {
	$user_id = $user_id ?: get_current_user_id();
	$can     = user_can( $user_id, amet_capability() );
	if ( $can && $event_id ) {
		$can = user_can( $user_id, 'edit_post', $event_id );
		if ( $can && function_exists( 'tribe' ) ) {
			$can = (bool) tribe( 'tickets.attendees' )->user_can_manage_attendees( $user_id, $event_id );
		}
	}
	return (bool) apply_filters( 'amet_user_can_message', $can, $event_id, $user_id );
}

function amet_admin_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'amet-messages' ), $args ), admin_url( \AttendeeMailer\Admin\Menu::parent_slug() ) );
}

/**
 * Clean a message body like wp_kses_post(), keeping {meta:KEY} tags in links.
 *
 * Kses reads "{meta:" in an href as an unknown URL protocol and strips it, so this
 * adds it to the allowed protocols for this call only. Everything else, including
 * javascript: links, is cleaned exactly as wp_kses_post() does.
 */
function amet_kses_body( $html ) {
	return wp_kses( (string) $html, 'post', array_merge( wp_allowed_protocols(), array( '{meta', '%7bmeta' ) ) );
}
