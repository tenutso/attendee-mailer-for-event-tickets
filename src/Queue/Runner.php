<?php
/**
 * Sending engine.
 *
 * Message:   scheduled → preparing (recipients resolved now) → sending → completed
 *            (cancelled at any point before completion; failed if preparing errors)
 * Recipient: queued → sending → sent
 *                             → queued (retry after delay) → … → failed after the last attempt
 *            skipped (opted out, cancelled, event started)
 *
 * One global runner holds a lock, so the per-minute limit applies site-wide.
 * The site's system cron runs every 5 minutes through WP-CLI, so a CLI run keeps
 * sending batches (pausing for the limit) for up to RUN_SECONDS before handing over.
 */

namespace AttendeeMailer\Queue;

use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Mail\Mailer;
use AttendeeMailer\Mail\MergeTags;
use AttendeeMailer\Messages\Repository;
use AttendeeMailer\Optout\Store;

defined( 'ABSPATH' ) || exit;

class Runner {

	const LOCK        = 'amet_lock';
	const LOCK_TTL    = 120;
	const RUN_SECONDS = 240;

	public static function register() {
		add_action( 'amet_start_message', array( __CLASS__, 'start' ) );
		add_action( 'amet_run_queue', array( __CLASS__, 'run_background' ) );
	}

	/**
	 * Resolve recipients and begin sending.
	 */
	public static function start( $id ) {
		$id = (int) $id;
		if ( ! Repository::transition( $id, 'scheduled', 'preparing', array( 'started_at' => amet_mysql_time() ) ) ) {
			return false;
		}
		$msg = Repository::get( $id );
		try {
			$resolved = Resolver::resolve( $msg->event_id, $msg->filters, Store::context_for_message( $msg ) );
			Repository::insert_recipients( $id, $resolved['recipients'] );
		} catch ( \Throwable $e ) {
			Repository::update( $id, array(
				'status'      => 'failed',
				'finished_at' => amet_mysql_time(),
			) );
			return false;
		}
		Repository::transition( $id, 'preparing', 'sending' );
		$counts = Repository::refresh_counts( $id );
		if ( 0 === $counts['waiting'] ) {
			self::finish( $id );
		} else {
			self::kick();
		}
		return true;
	}

	/**
	 * Make sure a background run is coming.
	 */
	public static function kick( $delay = 0 ) {
		Scheduler::schedule_once( 'amet_run_queue', amet_now() + $delay );
	}

	public static function run_background() {
		self::run( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * @param bool $long Keep going across batches (CLI/cron) instead of one batch (web keep-alive).
	 * @return int Emails attempted.
	 */
	public static function run( $long = false, $force = false ) {
		$lock = self::lock( $force );
		if ( ! $lock ) {
			return 0;
		}
		Repository::recover_stuck();

		$started = time();
		$done    = 0;
		$touched = array();
		$rate    = max( 1, (int) amet_option( 'rate' ) );
		$batch   = max( 1, (int) amet_option( 'batch' ) );

		while ( true ) {
			$budget = min( $batch, $rate - Repository::attempts_since( amet_now() - 60 ) );
			if ( $budget <= 0 ) {
				if ( ! $long ) {
					break;
				}
				$oldest = Repository::oldest_attempt_since( amet_now() - 60 );
				$wait   = max( 1, ( $oldest ? $oldest + 61 : amet_now() + 5 ) - amet_now() );
				if ( time() - $started + $wait > self::RUN_SECONDS ) {
					break;
				}
				sleep( $wait );
				$lock = self::extend_lock( $lock );
				continue;
			}

			$rows = Repository::ready( $budget );
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				if ( self::process( $row ) ) {
					++$done;
				}
				$touched[ (int) $row->message_id ] = true;
			}
			$lock = self::extend_lock( $lock );
			foreach ( array_keys( $touched ) as $mid ) {
				Repository::refresh_counts( $mid );
			}
			if ( ! $long || time() - $started > self::RUN_SECONDS ) {
				break;
			}
		}

		foreach ( Repository::sending_ids() as $mid ) {
			$counts = Repository::refresh_counts( $mid );
			if ( 0 === $counts['waiting'] ) {
				self::finish( $mid );
			}
		}
		self::schedule_next();
		self::unlock( $lock );
		return $done;
	}

	private static function process( $row ) {
		static $messages = array();
		static $contexts = array();
		$mid = (int) $row->message_id;
		if ( ! isset( $messages[ $mid ] ) ) {
			$messages[ $mid ] = Repository::get( $mid );
			$contexts[ $mid ] = Store::context_for_message( $messages[ $mid ] );
		}
		$msg = $messages[ $mid ];

		if ( Store::is_opted_out( $row->email, $msg->event_id, $contexts[ $mid ] ) ) {
			Repository::update_recipient( $row->id, array(
				'status'      => 'skipped',
				'skip_reason' => 'opted_out',
			) );
			return false;
		}
		// A reminder still waiting past its send-by time (e.g. the event has started) is no longer useful.
		if ( $msg->expires_at && strtotime( $msg->expires_at . ' UTC' ) <= amet_now() ) {
			Repository::update_recipient( $row->id, array(
				'status'      => 'skipped',
				'skip_reason' => 'event_started',
			) );
			return false;
		}
		if ( ! Repository::claim( $row->id ) ) {
			return false;
		}

		$context = (array) json_decode( (string) $row->context, true );
		$values  = MergeTags::values( $msg->event_id, $context, $mid );
		$email   = Mailer::build( $msg->subject, $msg->body, $values, (int) $msg->event_id, array( 'service' => $contexts[ $mid ]['service'] ) );
		$result  = Mailer::send( $row->email, $email, array(
			'event_id'   => (int) $msg->event_id,
			'message_id' => $mid,
		) );

		if ( true === $result ) {
			Repository::update_recipient( $row->id, array(
				'status'     => 'sent',
				'sent_at'    => amet_mysql_time(),
				'last_error' => null,
			) );
			return true;
		}

		$attempts = (int) $row->attempts + 1;
		if ( $attempts < (int) amet_option( 'attempts' ) ) {
			Repository::update_recipient( $row->id, array(
				'status'          => 'queued',
				'next_attempt_at' => amet_mysql_time( amet_now() + MINUTE_IN_SECONDS * (int) amet_option( 'retry_delay' ) ),
				'last_error'      => $result->get_error_message(),
			) );
		} else {
			Repository::update_recipient( $row->id, array(
				'status'     => 'failed',
				'last_error' => $result->get_error_message(),
			) );
		}
		return true;
	}

	private static function finish( $id ) {
		if ( Repository::transition( $id, 'sending', 'completed', array( 'finished_at' => amet_mysql_time() ) ) ) {
			do_action( 'amet_message_finished', (int) $id );
		}
	}

	private static function schedule_next() {
		if ( Repository::ready( 1 ) ) {
			self::kick( 60 );
			return;
		}
		$retry = Repository::next_retry();
		if ( $retry ) {
			self::kick( max( 0, strtotime( $retry . ' UTC' ) - amet_now() ) );
		}
	}

	/*
	 * Lock stored directly in wp_options (bypassing the object cache) so concurrent
	 * cron, Action Scheduler and keep-alive requests cannot both send.
	 */
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	private static function lock( $force = false ) {
		global $wpdb;
		$until = time() + self::LOCK_TTL;
		if ( $force ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		}
		$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK, $until ) );
		if ( ! $got ) {
			$got = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $until, self::LOCK, time() ) );
		}
		return $got ? $until : false;
	}

	private static function extend_lock( $lock ) {
		global $wpdb;
		$until = time() + self::LOCK_TTL;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $until, self::LOCK, $lock ) );
		return $until;
	}

	private static function unlock( $lock ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $lock ) );
	}
}
