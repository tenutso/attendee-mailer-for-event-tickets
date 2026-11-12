<?php
/**
 * Database access for messages and their delivery rows.
 */

namespace AttendeeMailer\Messages;

use AttendeeMailer\Install;
use AttendeeMailer\Mail\MergeTags;

defined( 'ABSPATH' ) || exit;

// Custom tables: direct queries are expected, and their rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Repository {

	public static function m() {
		return Install::table( 'messages' );
	}

	public static function r() {
		return Install::table( 'recipients' );
	}

	public static function insert( $data ) {
		global $wpdb;
		$data = array_merge( array(
			'type'       => 'manual',
			'status'     => 'scheduled',
			'created_by' => get_current_user_id(),
			'created_at' => amet_mysql_time(),
		), $data );
		if ( isset( $data['filters'] ) && is_array( $data['filters'] ) ) {
			$data['filters'] = wp_json_encode( $data['filters'] );
		}
		$wpdb->insert( self::m(), $data );
		return (int) $wpdb->insert_id;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::m(), $id ) );
		if ( $row ) {
			$row->filters = $row->filters ? (array) json_decode( $row->filters, true ) : array();
		}
		return $row;
	}

	public static function update( $id, $data ) {
		global $wpdb;
		return $wpdb->update( self::m(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Atomically move a message from one status to another. Returns true if this call made the change.
	 */
	public static function transition( $id, $from, $to, $extra = array() ) {
		global $wpdb;
		$set  = array_merge( array( 'status' => $to ), $extra );
		$cols = array();
		$vals = array();
		foreach ( $set as $k => $v ) {
			if ( ! preg_match( '/^[a-z_]+$/', $k ) ) {
				return false;
			}
			if ( null === $v ) {
				$cols[] = "`$k` = NULL";
				continue;
			}
			$cols[] = "`$k` = %s";
			$vals[] = is_array( $v ) ? wp_json_encode( $v ) : $v;
		}
		$from = (array) $from;
		$vals = array_merge( array( self::m() ), $vals, array( (int) $id ), $from );
		$in   = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		// Column names are checked above and backtick-quoted; every value uses a placeholder.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $cols ) . " WHERE id = %d AND status IN ($in)", $vals ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return 1 === (int) $result;
	}

	public static function delete_draft( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::m(), array(
			'id'     => (int) $id,
			'status' => 'draft',
		) );
	}

	/**
	 * Insert delivery rows for resolved recipients.
	 */
	public static function insert_recipients( $message_id, $recipients ) {
		global $wpdb;
		foreach ( array_chunk( $recipients, 200 ) as $chunk ) {
			$place = array();
			$vals  = array();
			foreach ( $chunk as $r ) {
				$place[] = '(%d, %s, %s, %s, %s, %s, %s, %d, %s, %s, %s)';
				array_push(
					$vals,
					$message_id,
					$r['email'],
					amet_email_hash( $r['email'] ),
					$r['name'],
					implode( ',', $r['attendee_ids'] ),
					implode( ',', $r['order_ids'] ),
					implode( ', ', $r['tickets'] ),
					$r['ticket_count'],
					wp_json_encode( MergeTags::recipient_context( $r ) ),
					empty( $r['opted_out'] ) ? 'queued' : 'skipped',
					empty( $r['opted_out'] ) ? null : 'opted_out'
				);
			}
			array_unshift( $vals, self::r() );
			// $place holds only placeholder groups.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare(
				'INSERT IGNORE INTO %i (message_id, email, email_hash, name, attendee_ids, order_ids, ticket_names, ticket_count, context, status, skip_reason) VALUES ' . implode( ', ', $place ),
				$vals
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
	}

	public static function refresh_counts( $message_id ) {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) c FROM %i WHERE message_id = %d GROUP BY status', self::r(), $message_id ), OBJECT_K );
		$c      = function ( $s ) use ( $rows ) {
			return isset( $rows[ $s ] ) ? (int) $rows[ $s ]->c : 0;
		};
		$counts = array(
			'total'   => array_sum( array_map( 'intval', wp_list_pluck( $rows, 'c' ) ) ),
			'sent'    => $c( 'sent' ),
			'failed'  => $c( 'failed' ),
			'skipped' => $c( 'skipped' ),
			'waiting' => $c( 'queued' ) + $c( 'sending' ),
		);
		self::update( $message_id, $counts );
		return $counts;
	}

	/**
	 * Rows ready to send now, across all messages that are sending.
	 */
	public static function ready( $limit ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT r.* FROM %i r JOIN %i m ON m.id = r.message_id
			WHERE m.status = 'sending' AND r.status = 'queued' AND (r.next_attempt_at IS NULL OR r.next_attempt_at <= %s)
			ORDER BY r.message_id, r.id LIMIT %d",
			self::r(),
			self::m(),
			amet_mysql_time(),
			$limit
		) );
	}

	/**
	 * Earliest retry time (UTC MySQL) among queued rows waiting to retry, or null.
	 */
	public static function next_retry() {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT MIN(r.next_attempt_at) FROM %i r JOIN %i m ON m.id = r.message_id WHERE m.status = 'sending' AND r.status = 'queued' AND r.next_attempt_at IS NOT NULL", self::r(), self::m() ) );
	}

	/**
	 * Attempts started in the last minute, for the per-minute limit.
	 */
	public static function attempts_since( $ts ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE sending_at >= %s', self::r(), amet_mysql_time( $ts ) ) );
	}

	public static function oldest_attempt_since( $ts ) {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(sending_at) FROM %i WHERE sending_at >= %s', self::r(), amet_mysql_time( $ts ) ) );
		return $v ? strtotime( $v . ' UTC' ) : null;
	}

	/**
	 * Claim a queued row for sending. Returns false if another process got it first.
	 */
	public static function claim( $row_id ) {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare(
			"UPDATE %i SET status = 'sending', sending_at = %s, attempts = attempts + 1 WHERE id = %d AND status = 'queued'",
			self::r(),
			amet_mysql_time(),
			$row_id
		) );
	}

	public static function update_recipient( $row_id, $data ) {
		global $wpdb;
		return $wpdb->update( self::r(), $data, array( 'id' => (int) $row_id ) );
	}

	/**
	 * A row left in 'sending' means the process died mid-send. Mark it failed rather than risk a duplicate.
	 */
	public static function recover_stuck() {
		global $wpdb;
		return $wpdb->query( $wpdb->prepare(
			"UPDATE %i SET status = 'failed', last_error = %s WHERE status = 'sending' AND sending_at < %s",
			self::r(),
			__( 'Interrupted while sending; not retried to avoid a duplicate.', 'attendee-mailer-for-event-tickets' ),
			amet_mysql_time( amet_now() - 15 * MINUTE_IN_SECONDS )
		) );
	}

	public static function sending_ids() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'sending'", self::m() ) ) );
	}

	public static function recipients( $message_id, $status = '', $page = 1, $per_page = 100 ) {
		global $wpdb;
		$offset = ( max( 1, $page ) - 1 ) * $per_page;
		if ( 'opted_out' === $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE message_id = %d AND skip_reason = 'opted_out'", self::r(), $message_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE message_id = %d AND skip_reason = 'opted_out' ORDER BY id LIMIT %d OFFSET %d", self::r(), $message_id, $per_page, $offset ) );
		} elseif ( $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE message_id = %d AND status = %s', self::r(), $message_id, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE message_id = %d AND status = %s ORDER BY id LIMIT %d OFFSET %d', self::r(), $message_id, $status, $per_page, $offset ) );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE message_id = %d', self::r(), $message_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE message_id = %d ORDER BY id LIMIT %d OFFSET %d', self::r(), $message_id, $per_page, $offset ) );
		}
		return array( $rows, $total );
	}

	public static function query( $event_id = 0, $page = 1, $per_page = 30 ) {
		global $wpdb;
		$offset = ( max( 1, $page ) - 1 ) * $per_page;
		if ( $event_id ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', self::m(), $event_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d ORDER BY COALESCE(started_at, scheduled_at, created_at) DESC, id DESC LIMIT %d OFFSET %d', self::m(), $event_id, $per_page, $offset ) );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::m() ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY COALESCE(started_at, scheduled_at, created_at) DESC, id DESC LIMIT %d OFFSET %d', self::m(), $per_page, $offset ) );
		}
		return array( $rows, $total );
	}

	public static function event_ids() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT event_id FROM %i', self::m() ) ) );
	}
}
