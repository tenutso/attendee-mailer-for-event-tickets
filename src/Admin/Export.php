<?php
/**
 * Delivery log CSV export.
 */

namespace AttendeeMailer\Admin;

use AttendeeMailer\Messages\Repository;

defined( 'ABSPATH' ) || exit;

class Export {

	public static function register() {
		add_action( 'admin_post_amet_export', array( __CLASS__, 'csv' ) );
	}

	/**
	 * Stop spreadsheet apps from running cell content as a formula.
	 */
	public static function cell( $v ) {
		$v = (string) $v;
		return '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $v : $v;
	}

	public static function csv() {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'amet_export_' . $id );
		$msg = Repository::get( $id );
		if ( ! $msg || ! amet_user_can_message( $msg->event_id ) ) {
			wp_die( esc_html__( 'Message not found.', 'attendee-mailer-for-event-tickets' ) );
		}
		$event = html_entity_decode( get_the_title( $msg->event_id ), ENT_QUOTES, 'UTF-8' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="attendee-message-' . $id . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'email', 'name', 'event', 'tickets', 'attendee_ids', 'status', 'attempts', 'error', 'sent_utc' ), ',', '"', '' );
		$page = 1;
		do {
			list( $rows ) = Repository::recipients( $id, '', $page, 500 );
			foreach ( $rows as $r ) {
				$status = 'skipped' === $r->status && $r->skip_reason ? $r->skip_reason : $r->status;
				fputcsv( $out, array_map( array( __CLASS__, 'cell' ), array( $r->email, $r->name, $event, $r->ticket_names, $r->attendee_ids, $status, $r->attempts, $r->last_error, $r->sent_at ) ), ',', '"', '' );
			}
			++$page;
		} while ( count( $rows ) === 500 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
