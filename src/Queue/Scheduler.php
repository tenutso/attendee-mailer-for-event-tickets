<?php
/**
 * Background jobs through Action Scheduler (bundled with Event Tickets), or WP-Cron when unavailable.
 */

namespace AttendeeMailer\Queue;

defined( 'ABSPATH' ) || exit;

class Scheduler {

	const GROUP = 'amet';

	const HOOKS = array( 'amet_start_message', 'amet_run_queue', 'amet_reminder_due', 'amet_catch_up' );

	private static function has_as() {
		return function_exists( 'as_schedule_single_action' );
	}

	public static function schedule( $hook, $ts, $args = array() ) {
		if ( self::has_as() ) {
			return as_schedule_single_action( (int) $ts, $hook, $args, self::GROUP );
		}
		return wp_schedule_single_event( (int) $ts, $hook, $args );
	}

	/**
	 * Schedule unless a pending action with the same hook and args already exists.
	 */
	public static function schedule_once( $hook, $ts, $args = array() ) {
		if ( self::has( $hook, $args ) ) {
			return false;
		}
		return self::schedule( $hook, $ts, $args );
	}

	/**
	 * Whether a *pending* run exists. as_has_scheduled_action() also counts the action that is
	 * currently running, which would stop a running queue from scheduling its own follow-up.
	 */
	public static function has( $hook, $args = array() ) {
		if ( self::has_as() ) {
			return is_int( as_next_scheduled_action( $hook, $args, self::GROUP ) );
		}
		return (bool) wp_next_scheduled( $hook, $args );
	}

	public static function unschedule( $hook, $args = array() ) {
		if ( self::has_as() ) {
			as_unschedule_all_actions( $hook, $args, self::GROUP );
		}
		wp_clear_scheduled_hook( $hook, $args );
	}

	public static function unschedule_all() {
		if ( self::has_as() ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
		foreach ( self::HOOKS as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}
}
