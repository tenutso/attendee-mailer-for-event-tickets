<?php
/**
 * Plans, moves, skips and sends automatic reminders.
 *
 * One row per (event, rule, event start) in amet_reminders, so each reminder is sent once per event date
 * and a postponed event gets fresh reminders for its new date.
 */

namespace AttendeeMailer\Reminders;

use AttendeeMailer\Admin\MessagesPage;
use AttendeeMailer\Install;
use AttendeeMailer\Messages\Composer;
use AttendeeMailer\Queue\Scheduler;
use AttendeeMailer\Settings;

defined( 'ABSPATH' ) || exit;

// Custom table: direct queries are expected, and its rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Planner {

	/** Why a reminder was not sent. */
	public static function skip_reasons() {
		return array(
			'time_passed'  => __( 'Time had already passed when planned', 'attendee-mailer-for-event-tickets' ),
			'manual'       => __( 'Skipped by an editor', 'attendee-mailer-for-event-tickets' ),
			'filtered'     => __( 'Skipped by a site filter', 'attendee-mailer-for-event-tickets' ),
			'date_changed' => __( 'Event date changed', 'attendee-mailer-for-event-tickets' ),
			'disabled'     => __( 'Turned off', 'attendee-mailer-for-event-tickets' ),
			'removed'      => __( 'Reminder deleted or moved to another event', 'attendee-mailer-for-event-tickets' ),
			'event_opt_out' => __( 'Event skips all-events reminders', 'attendee-mailer-for-event-tickets' ),
			'out_of_scope' => __( 'Event no longer matches the reminder’s categories, tags or organizers', 'attendee-mailer-for-event-tickets' ),
			'unpublished'  => __( 'Event not published', 'attendee-mailer-for-event-tickets' ),
			'no_tickets'   => __( 'Event has no tickets', 'attendee-mailer-for-event-tickets' ),
		);
	}

	private static $dirty = array();

	public static function register() {
		add_action( 'amet_reminder_due', array( __CLASS__, 'due' ) );
		add_action( 'amet_daily', array( __CLASS__, 'plan_all' ) );
		add_action( 'admin_post_amet_reminder_skip', array( __CLASS__, 'handle_skip' ) );

		add_action( 'tec_events_custom_tables_v1_after_save_occurrences', array( __CLASS__, 'dirty' ) );
		add_action( 'transition_post_status', function ( $new, $old, $post ) {
			if ( 'tribe_events' === $post->post_type && $new !== $old ) {
				self::dirty( $post->ID );
			}
		}, 10, 3 );
		add_action( 'before_delete_post', function ( $post_id ) {
			if ( 'tribe_events' === get_post_type( $post_id ) ) {
				self::dirty( $post_id );
			}
		} );
		// Categories and tags decide which scoped all-events reminders apply.
		add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
			if ( in_array( $taxonomy, array( 'tribe_events_cat', 'post_tag' ), true ) && 'tribe_events' === get_post_type( $object_id ) ) {
				$new = array_map( 'intval', (array) $tt_ids );
				$old = array_map( 'intval', (array) $old_tt_ids );
				sort( $new );
				sort( $old );
				if ( $new !== $old ) {
					self::dirty( $object_id );
				}
			}
		}, 10, 6 );
		// The Events Calendar saves organizers by deleting and re-adding _EventOrganizerID rows.
		add_action( 'deleted_post_meta', function ( $meta_ids, $object_id, $key ) {
			if ( '_EventOrganizerID' === $key ) {
				self::dirty( $object_id );
			}
		}, 10, 3 );
		foreach ( array( 'added_post_meta', 'updated_post_meta' ) as $hook ) {
			add_action( $hook, function ( $meta_id, $object_id, $key, $value ) {
				if ( in_array( $key, array( '_EventStartDateUTC', '_EventEndDateUTC', '_EventOrganizerID' ), true ) ) {
					self::dirty( $object_id );
				} elseif ( in_array( $key, array( '_tec_tickets_commerce_event', '_tribe_rsvp_for_event' ), true ) && 'tribe_events' === get_post_type( (int) $value ) ) {
					self::dirty( (int) $value ); // A ticket was added to an event.
				}
			}, 10, 4 );
		}
		// Settings saved, e.g. the master switch (add_option fires instead on the very first save).
		foreach ( array( 'update_option_', 'add_option_' ) as $prefix ) {
			add_action( $prefix . Settings::OPTION, function () {
				Settings::flush();
				self::plan_all();
			} );
		}

		add_action( 'init', function () {
			if ( ! wp_next_scheduled( 'amet_daily' ) ) {
				wp_schedule_event( strtotime( 'tomorrow 04:00 UTC' ), 'daily', 'amet_daily' );
			}
		} );
	}

	public static function dirty( $post_id ) {
		if ( ! self::$dirty ) {
			add_action( 'shutdown', array( __CLASS__, 'flush_dirty' ) );
		}
		self::$dirty[ (int) $post_id ] = true;
	}

	public static function flush_dirty() {
		foreach ( array_keys( self::$dirty ) as $id ) {
			self::plan( $id );
		}
		self::$dirty = array();
	}

	private static function t() {
		return Install::table( 'reminders' );
	}

	private static function rows( $event_id, $status = '' ) {
		global $wpdb;
		if ( $status ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d AND status = %s ORDER BY event_start_utc DESC, due_at', self::t(), $event_id, $status ) );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d ORDER BY event_start_utc DESC, due_at', self::t(), $event_id ) );
	}

	private static function set( $row_id, $data ) {
		global $wpdb;
		$data['updated_at'] = amet_mysql_time();
		$wpdb->update( self::t(), $data, array( 'id' => (int) $row_id ) );
	}

	private static function cancel_planned( $event_id, $reason ) {
		foreach ( self::rows( $event_id, 'planned' ) as $row ) {
			Scheduler::unschedule( 'amet_reminder_due', array( (int) $row->id ) );
			self::set( $row->id, array(
				'status'      => 'cancelled',
				'skip_reason' => $reason,
			) );
		}
	}

	private static function has_tickets( $event_id ) {
		return class_exists( 'Tribe__Tickets__Tickets' ) && ! empty( \Tribe__Tickets__Tickets::get_event_tickets( $event_id ) );
	}

	/**
	 * Bring an event's reminder plans in line with its dates, status and rules.
	 */
	public static function plan( $event_id ) {
		global $wpdb;
		$event_id = (int) $event_id;
		$post     = get_post( $event_id );
		if ( $post && 'tribe_events' !== $post->post_type ) {
			return;
		}
		if ( ! $post || 'publish' !== $post->post_status ) {
			self::cancel_planned( $event_id, 'unpublished' );
			return;
		}
		if ( ! Rules::active() ) {
			self::cancel_planned( $event_id, 'disabled' );
			return;
		}
		$start = get_post_meta( $event_id, '_EventStartDateUTC', true );
		$end   = get_post_meta( $event_id, '_EventEndDateUTC', true );
		if ( ! $start || ! $end || strtotime( $end . ' UTC' ) < amet_now() - DAY_IN_SECONDS * 30 ) {
			return; // Reminders are not planned for long-ended events.
		}
		if ( ! self::has_tickets( $event_id ) ) {
			self::cancel_planned( $event_id, 'no_tickets' );
			return;
		}

		// Plans for an earlier start date belong to a date that no longer exists.
		foreach ( self::rows( $event_id, 'planned' ) as $row ) {
			if ( $row->event_start_utc !== $start ) {
				Scheduler::unschedule( 'amet_reminder_due', array( (int) $row->id ) );
				self::set( $row->id, array(
					'status'      => 'cancelled',
					'skip_reason' => 'date_changed',
				) );
				do_action( 'amet_reminder_rescheduled', $event_id, $row->rule_key, $row->event_start_utc, $start );
			}
		}

		$now   = amet_now();
		$rules = Rules::for_event( $event_id );
		// Current rules, plus rules that still have plans for this date (they may have been removed).
		$keys = array_unique( array_merge(
			array_map( 'strval', array_keys( $rules ) ),
			$wpdb->get_col( $wpdb->prepare( "SELECT rule_key FROM %i WHERE event_id = %d AND event_start_utc = %s AND status = 'planned'", self::t(), $event_id, $start ) )
		) );
		foreach ( $keys as $rk ) {
			$rule     = $rules[ $rk ] ?? null;
			$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d AND rule_key = %s AND event_start_utc = %s', self::t(), $event_id, $rk, $start ) );

			if ( ! $rule || ! $rule['enabled'] ) {
				if ( $existing && 'planned' === $existing->status ) {
					Scheduler::unschedule( 'amet_reminder_due', array( (int) $existing->id ) );
					self::set( $existing->id, array(
						'status'      => 'cancelled',
						'skip_reason' => $rule ? 'disabled' : self::missing_reason( $event_id, $rk ),
					) );
				}
				continue;
			}
			// Sent, or skipped by an editor: never plan again for this date.
			if ( $existing && ( 'done' === $existing->status || ( 'skipped' === $existing->status && 'manual' === $existing->skip_reason ) ) ) {
				continue;
			}

			$due = Rules::due( $event_id, $rule );
			if ( null === $due ) {
				continue;
			}
			// Too late if the time has passed, or it would fall after the rule's send-by limit.
			$expires = Rules::expires( $event_id, $rule );
			$late    = $due <= $now || ( null !== $expires && $due >= $expires );

			if ( $late ) {
				if ( $existing && 'planned' === $existing->status && strtotime( $existing->due_at . ' UTC' ) <= $now ) {
					continue; // Already due; the scheduled action will run it.
				}
				$data = array(
					'status'      => 'skipped',
					'skip_reason' => 'time_passed',
					'due_at'      => amet_mysql_time( $due ),
				);
				if ( $existing ) {
					Scheduler::unschedule( 'amet_reminder_due', array( (int) $existing->id ) );
					if ( 'skipped' !== $existing->status ) {
						self::set( $existing->id, $data );
					}
				} else {
					self::insert( $event_id, $rk, $start, $data );
				}
				continue;
			}

			$data = array(
				'status'      => 'planned',
				'skip_reason' => null,
				'due_at'      => amet_mysql_time( $due ),
			);
			if ( $existing ) {
				if ( 'planned' === $existing->status && $existing->due_at === $data['due_at'] && Scheduler::has( 'amet_reminder_due', array( (int) $existing->id ) ) ) {
					continue;
				}
				Scheduler::unschedule( 'amet_reminder_due', array( (int) $existing->id ) );
				self::set( $existing->id, $data );
				$row_id = (int) $existing->id;
			} else {
				$row_id = self::insert( $event_id, $rk, $start, $data );
			}
			Scheduler::schedule( 'amet_reminder_due', $due, array( $row_id ) );
		}
	}

	private static function insert( $event_id, $rk, $start, $data ) {
		global $wpdb;
		$wpdb->insert( self::t(), array_merge( array(
			'event_id'        => $event_id,
			'rule_key'        => $rk,
			'event_start_utc' => $start,
			'updated_at'      => amet_mysql_time(),
		), $data ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Daily safety net for events imported or changed without the usual screens.
	 */
	public static function plan_all() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_EventEndDateUTC'
			WHERE p.post_type = 'tribe_events' AND p.post_status = 'publish' AND m.meta_value >= %s",
			amet_mysql_time( amet_now() - DAY_IN_SECONDS * 30 )
		) );
		// Also catch events with planned rows that were unpublished.
		$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT event_id FROM %i WHERE status = 'planned'", self::t() ) ) );
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			self::plan( $id );
		}
	}

	/**
	 * A reminder is due: re-check everything, then create and start the message.
	 */
	public static function due( $row_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::t(), $row_id ) );
		if ( ! $row || 'planned' !== $row->status ) {
			return;
		}
		$event_id = (int) $row->event_id;
		if ( 'publish' !== get_post_status( $event_id ) || get_post_meta( $event_id, '_EventStartDateUTC', true ) !== $row->event_start_utc || ! Rules::active() ) {
			self::plan( $event_id );
			return;
		}
		$rules = Rules::for_event( $event_id );
		$rule  = $rules[ $row->rule_key ] ?? null;
		if ( ! $rule || ! $rule['enabled'] ) {
			self::plan( $event_id );
			return;
		}
		$due = Rules::due( $event_id, $rule );
		if ( $due > amet_now() + 60 ) {
			self::plan( $event_id ); // Timing changed; plan() reschedules.
			return;
		}
		$expires = Rules::expires( $event_id, $rule );
		if ( null !== $expires && $expires <= amet_now() ) {
			self::set( $row->id, array(
				'status'      => 'skipped',
				'skip_reason' => 'time_passed',
			) );
			return;
		}
		$skip = apply_filters( 'amet_reminder_skip', false, $event_id, $row->rule_key, $rule );
		if ( $skip ) {
			self::set( $row->id, array(
				'status'      => 'skipped',
				'skip_reason' => 'filtered',
			) );
			return;
		}

		// Claim the row before creating the message so a duplicate run cannot send twice.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'done', updated_at = %s WHERE id = %d AND status = 'planned'", self::t(), amet_mysql_time(), $row->id ) );
		if ( 1 !== (int) $claimed ) {
			return;
		}
		$message_id = Composer::create( array(
			'type'       => 'reminder',
			'rule_key'   => $row->rule_key,
			'expires_at' => $expires,
			'event_id' => $event_id,
			'subject'  => $rule['subject'],
			'body'     => $rule['body'],
			'filters'    => array_merge( $rule['filters'], array( 'attendee_ids' => array() ) ),
		) );
		self::set( $row->id, array( 'message_id' => is_wp_error( $message_id ) ? null : (int) $message_id ) );
	}

	public static function upcoming( $limit = 200 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'planned' ORDER BY due_at LIMIT %d", self::t(), $limit ) );
	}

	public static function for_event( $event_id ) {
		return self::rows( $event_id );
	}

	public static function status_label( $row ) {
		$labels = array(
			'planned'   => __( 'Planned', 'attendee-mailer-for-event-tickets' ),
			'done'      => __( 'Sent', 'attendee-mailer-for-event-tickets' ),
			'skipped'   => __( 'Skipped', 'attendee-mailer-for-event-tickets' ),
			'cancelled' => __( 'Cancelled', 'attendee-mailer-for-event-tickets' ),
		);
		$label  = $labels[ $row->status ] ?? $row->status;
		if ( $row->skip_reason ) {
			$label .= ' — ' . ( self::skip_reasons()[ $row->skip_reason ] ?? $row->skip_reason );
		}
		return $label;
	}

	/**
	 * Why a reminder with plans no longer applies to an event.
	 */
	private static function missing_reason( $event_id, $rule_key ) {
		if ( preg_match( '/^p(\d+)$/', $rule_key, $m ) ) {
			$rule = Rules::get( (int) $m[1] );
			if ( $rule && 0 === $rule['event_id'] ) {
				if ( Rules::skips_global( $event_id ) ) {
					return 'event_opt_out';
				}
				if ( ! Rules::in_scope( $rule, $event_id ) ) {
					return 'out_of_scope';
				}
			}
		}
		return 'removed';
	}

	/**
	 * Re-plan everything a reminder touches after it is saved, switched or deleted.
	 */
	public static function plan_for_reminder( $event_id ) {
		$event_id ? self::plan( (int) $event_id ) : self::plan_all();
	}

	public static function rule_label( $event_id, $rk ) {
		return Rules::label_for( $event_id, $rk );
	}

	/**
	 * Why nothing is being sent, when reminders are not active.
	 */
	public static function render_inactive_notice() {
		if ( \AttendeeMailer\Mail\Mailer::capture_mode() && amet_option( 'reminders_active' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Automatic reminders are paused while capture mode (AMET_MAIL_CAPTURE) is on. They will be planned when capture mode is removed.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Automatic reminders are turned off, so none are planned or sent.', 'attendee-mailer-for-event-tickets' ) . ' ';
		if ( current_user_can( 'manage_options' ) ) {
			printf(
				/* translators: %s: link to the settings page. */
				esc_html__( 'Turn them on in %s.', 'attendee-mailer-for-event-tickets' ),
				'<a href="' . esc_url( add_query_arg( 'page', 'amet-settings', admin_url( \AttendeeMailer\Admin\Menu::parent_slug() ) ) ) . '">' . esc_html__( 'Messaging Settings', 'attendee-mailer-for-event-tickets' ) . '</a>'
			);
		}
		echo '</p></div>';
	}

	public static function render_upcoming() {
		if ( ! Rules::active() ) {
			self::render_inactive_notice();
		}
		$rows = self::upcoming();
		?>
		<table class="widefat striped amet-table">
			<thead><tr><th><?php esc_html_e( 'Event', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Reminder', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Subject', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Send time', 'attendee-mailer-for-event-tickets' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No reminders are planned.', 'attendee-mailer-for-event-tickets' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $rows as $r ) :
				if ( ! amet_user_can_message( $r->event_id ) ) {
					continue;
				}
				$rule = Rules::for_event( $r->event_id )[ $r->rule_key ] ?? null;
				?>
				<tr>
					<td><a href="<?php echo esc_url( get_edit_post_link( $r->event_id ) ); ?>"><?php echo esc_html( get_the_title( $r->event_id ) ); ?></a></td>
					<td><?php echo esc_html( self::rule_label( $r->event_id, $r->rule_key ) ); ?></td>
					<td><?php echo esc_html( $rule['subject'] ?? '' ); ?></td>
					<td><?php echo esc_html( amet_local_time( $r->due_at ) ); ?></td>
					<td><a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_reminder_skip&id=' . $r->id ), 'amet_reminder_skip_' . $r->id ) ); ?>" data-confirm="<?php esc_attr_e( 'Skip this reminder? It will not be sent for this event date.', 'attendee-mailer-for-event-tickets' ); ?>"><?php esc_html_e( 'Skip', 'attendee-mailer-for-event-tickets' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	public static function handle_skip() {
		global $wpdb;
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'amet_reminder_skip_' . $id );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::t(), $id ) );
		if ( ! $row || ! amet_user_can_message( $row->event_id ) ) {
			wp_die( esc_html__( 'Reminder not found.', 'attendee-mailer-for-event-tickets' ) );
		}
		if ( 'planned' === $row->status ) {
			Scheduler::unschedule( 'amet_reminder_due', array( (int) $row->id ) );
			self::set( $row->id, array(
				'status'      => 'skipped',
				'skip_reason' => 'manual',
			) );
		}
		$back = wp_get_referer() ?: amet_admin_url( array( 'tab' => 'upcoming' ) );
		wp_safe_redirect( add_query_arg( 'amet_notice', 'skipped', $back ) );
		exit;
	}
}
