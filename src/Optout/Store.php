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

	public static function is_opted_out( $email, $event_id ) {
		global $wpdb;
		$t     = Install::table( 'optouts' );
		$found = (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT 1 FROM %i WHERE email_hash = %s AND event_id IN (0, %d) LIMIT 1',
			$t,
			amet_email_hash( $email ),
			(int) $event_id
		) );
		return (bool) apply_filters( 'amet_is_opted_out', $found, $email, $event_id );
	}

	public static function add( $email, $event_id = 0, $source = 'admin', $message_id = null ) {
		global $wpdb;
		if ( ! is_email( $email ) ) {
			return false;
		}
		$t = Install::table( 'optouts' );
		return false !== $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (email, email_hash, event_id, source, message_id, created_by, created_at) VALUES (%s, %s, %d, %s, %d, %d, %s)
			ON DUPLICATE KEY UPDATE email = VALUES(email)',
			$t,
			strtolower( trim( $email ) ),
			amet_email_hash( $email ),
			(int) $event_id,
			$source,
			(int) $message_id,
			get_current_user_id(),
			amet_mysql_time()
		) );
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
