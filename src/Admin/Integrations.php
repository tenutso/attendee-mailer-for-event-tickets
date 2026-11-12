<?php
/**
 * Entry points inside Event Tickets screens: row action, attendees header link and bulk action.
 */

namespace AttendeeMailer\Admin;

defined( 'ABSPATH' ) || exit;

class Integrations {

	const BULK_ACTION = 'amet_email_selected';

	public static function register() {
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 20, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 20, 2 );
		add_filter( 'tribe_tickets_attendees_event_action_links', array( __CLASS__, 'attendees_link' ), 10, 2 );
		add_filter( 'tribe_events_tickets_attendees_table_bulk_actions', array( __CLASS__, 'bulk_actions' ) );
		// ET's own bulk hook runs mid-render, too late to redirect, so catch the request early.
		add_action( 'admin_init', array( __CLASS__, 'handle_bulk' ) );
	}

	private static function has_tickets( $post_id ) {
		return class_exists( 'Tribe__Tickets__Tickets' ) && ! empty( \Tribe__Tickets__Tickets::get_event_tickets( $post_id ) );
	}

	public static function row_action( $actions, $post ) {
		if ( ! class_exists( 'Tribe__Tickets__Main' ) || ! in_array( $post->post_type, (array) \Tribe__Tickets__Main::instance()->post_types(), true ) ) {
			return $actions;
		}
		if ( ! amet_user_can_message( $post->ID ) || ! self::has_tickets( $post->ID ) ) {
			return $actions;
		}
		$actions['amet_message'] = sprintf( '<a href="%s">%s</a>', esc_url( amet_admin_url( array( 'tab' => 'new', 'event_id' => $post->ID ) ) ), esc_html__( 'Message attendees', 'attendee-mailer-for-event-tickets' ) );
		return $actions;
	}

	public static function attendees_link( $links, $event_id ) {
		$event_id = $event_id instanceof \WP_Post ? $event_id->ID : (int) $event_id;
		if ( $event_id && amet_user_can_message( $event_id ) ) {
			$links[] = '<a href="' . esc_url( amet_admin_url( array( 'tab' => 'new', 'event_id' => $event_id ) ) ) . '">' . esc_html__( 'Message attendees', 'attendee-mailer-for-event-tickets' ) . '</a>';
		}
		return $links;
	}

	public static function bulk_actions( $actions ) {
		if ( current_user_can( amet_capability() ) ) {
			$actions[ self::BULK_ACTION ] = __( 'Email selected attendees', 'attendee-mailer-for-event-tickets' );
		}
		return $actions;
	}

	public static function handle_bulk() {
		// phpcs:disable WordPress.Security.NonceVerification -- verified below once we know it is our action.
		$page   = sanitize_key( $_REQUEST['page'] ?? '' );
		$action = sanitize_key( $_POST['action'] ?? '' );
		if ( self::BULK_ACTION !== $action || '-1' === $action ) {
			$action = sanitize_key( $_POST['action2'] ?? '' );
		}
		if ( self::BULK_ACTION !== $action || ! in_array( $page, array( 'tickets-attendees', 'tickets-commerce-attendees', 'tec-tickets-attendees' ), true ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification
		check_admin_referer( 'bulk-attendees' );

		$ids = array();
		foreach ( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['attendee'] ?? array() ) ) as $item ) {
			$ids[] = absint( strtok( (string) $item, '|' ) );
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( ! $ids ) {
			return;
		}

		$event_ids = array();
		foreach ( $ids as $id ) {
			$eid = (int) get_post_meta( $id, '_tec_tickets_commerce_event', true ) ?: (int) get_post_meta( $id, '_tribe_rsvp_event', true );
			if ( $eid ) {
				$event_ids[ $eid ] = true;
			}
		}
		if ( 1 !== count( $event_ids ) ) {
			wp_die( esc_html__( 'Select attendees of a single event to email them together.', 'attendee-mailer-for-event-tickets' ), esc_html__( 'Email selected attendees', 'attendee-mailer-for-event-tickets' ), array( 'back_link' => true ) );
		}
		$event_id = (int) key( $event_ids );
		if ( ! amet_user_can_message( $event_id ) ) {
			wp_die( esc_html__( 'You cannot message the attendees of this event.', 'attendee-mailer-for-event-tickets' ) );
		}

		$token = strtolower( wp_generate_password( 20, false ) );
		set_transient( 'amet_selection_' . $token, array(
			'user'     => get_current_user_id(),
			'event_id' => $event_id,
			'ids'      => $ids,
		), HOUR_IN_SECONDS );
		wp_safe_redirect( amet_admin_url( array( 'tab' => 'new', 'selection' => $token ) ) );
		exit;
	}
}
