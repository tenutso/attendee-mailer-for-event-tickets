<?php
/**
 * Events → Attendee Messages: history, new message, single message, upcoming reminders and opt-outs.
 */

namespace AttendeeMailer\Admin;

use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Messages\Composer;
use AttendeeMailer\Messages\Repository;
use AttendeeMailer\Optout\Store;
use AttendeeMailer\Reminders\Planner;

defined( 'ABSPATH' ) || exit;

class MessagesPage {

	/** Message and recipient statuses. */
	public static function status_labels() {
		return array(
			'draft'     => __( 'Draft', 'attendee-mailer-for-event-tickets' ),
			'scheduled' => __( 'Scheduled', 'attendee-mailer-for-event-tickets' ),
			'preparing' => __( 'Preparing', 'attendee-mailer-for-event-tickets' ),
			'sending'   => __( 'Sending', 'attendee-mailer-for-event-tickets' ),
			'completed' => __( 'Completed', 'attendee-mailer-for-event-tickets' ),
			'cancelled' => __( 'Cancelled', 'attendee-mailer-for-event-tickets' ),
			'failed'    => __( 'Failed', 'attendee-mailer-for-event-tickets' ),
			'queued'    => __( 'Waiting', 'attendee-mailer-for-event-tickets' ),
			'sent'      => __( 'Sent', 'attendee-mailer-for-event-tickets' ),
			'skipped'   => __( 'Skipped', 'attendee-mailer-for-event-tickets' ),
		);
	}

	/** Why a recipient was skipped. */
	public static function skip_labels() {
		return array(
			'opted_out'     => __( 'Opted out', 'attendee-mailer-for-event-tickets' ),
			'cancelled'     => __( 'Cancelled', 'attendee-mailer-for-event-tickets' ),
			'event_started' => __( 'Event already started', 'attendee-mailer-for-event-tickets' ),
		);
	}

	/** Tickets Commerce order statuses. */
	public static function order_status_labels() {
		return array(
			'completed'     => __( 'Completed', 'attendee-mailer-for-event-tickets' ),
			'pending'       => __( 'Pending', 'attendee-mailer-for-event-tickets' ),
			'approved'      => __( 'Approved', 'attendee-mailer-for-event-tickets' ),
			'action-req'    => __( 'Action required', 'attendee-mailer-for-event-tickets' ),
			'created'       => __( 'Created', 'attendee-mailer-for-event-tickets' ),
			'not-completed' => __( 'Not completed', 'attendee-mailer-for-event-tickets' ),
			'denied'        => __( 'Denied', 'attendee-mailer-for-event-tickets' ),
			'unknown'       => __( 'Unknown', 'attendee-mailer-for-event-tickets' ),
		);
	}

	/** Message types. */
	public static function type_labels() {
		return array(
			'manual'   => __( 'Message', 'attendee-mailer-for-event-tickets' ),
			'bulk'     => __( 'Message (selected)', 'attendee-mailer-for-event-tickets' ),
			'reminder' => __( 'Reminder', 'attendee-mailer-for-event-tickets' ),
		);
	}

	public static function register() {
		add_action( 'admin_post_amet_create_message', array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_amet_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_amet_resend', array( __CLASS__, 'handle_resend' ) );
		add_action( 'admin_post_amet_delete_draft', array( __CLASS__, 'handle_delete_draft' ) );
		add_action( 'admin_post_amet_optout_add', array( __CLASS__, 'handle_optout_add' ) );
		add_action( 'admin_post_amet_optout_remove', array( __CLASS__, 'handle_optout_remove' ) );
	}

	public static function render() {
		if ( ! current_user_can( amet_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'attendee-mailer-for-event-tickets' ) );
		}
		$tab = sanitize_key( $_GET['tab'] ?? 'history' ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="wrap amet-wrap">';
		if ( 'message' === $tab ) {
			self::render_message( absint( $_GET['id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
			echo '</div>';
			return;
		}
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Attendee Messages', 'attendee-mailer-for-event-tickets' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( amet_admin_url( array( 'tab' => 'new' ) ) ) . '">' . esc_html__( 'New message', 'attendee-mailer-for-event-tickets' ) . '</a>';
		echo '<hr class="wp-header-end">';
		self::notices();

		$tabs = array(
			'history'   => __( 'History', 'attendee-mailer-for-event-tickets' ),
			'new'       => __( 'New message', 'attendee-mailer-for-event-tickets' ),
			'reminders' => __( 'Reminders', 'attendee-mailer-for-event-tickets' ),
			'upcoming'  => __( 'Upcoming sends', 'attendee-mailer-for-event-tickets' ),
			'optouts'   => __( 'Opt-outs', 'attendee-mailer-for-event-tickets' ),
		);
		$active = 'reminder' === $tab ? 'reminders' : $tab;
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a class="nav-tab %s" href="%s">%s</a>', $k === $active ? 'nav-tab-active' : '', esc_url( amet_admin_url( array( 'tab' => $k ) ) ), esc_html( $label ) );
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'new':
				self::render_compose();
				break;
			case 'reminders':
				RemindersPage::render_list();
				break;
			case 'reminder':
				RemindersPage::render_edit();
				break;
			case 'upcoming':
				Planner::render_upcoming();
				break;
			case 'optouts':
				self::render_optouts();
				break;
			default:
				self::render_history();
		}
		echo '</div>';
	}

	private static function notices() {
		$map = array(
			'cancelled'     => array( 'success', __( 'Message cancelled. Unsent emails will not be sent.', 'attendee-mailer-for-event-tickets' ) ),
			'resent'        => array( 'success', __( 'Failed emails were queued again.', 'attendee-mailer-for-event-tickets' ) ),
			'optout_added'  => array( 'success', __( 'Address added to the opt-out list.', 'attendee-mailer-for-event-tickets' ) ),
			'optout_remove' => array( 'success', __( 'Opt-out removed.', 'attendee-mailer-for-event-tickets' ) ),
			'skipped'       => array( 'success', __( 'Reminder skipped.', 'attendee-mailer-for-event-tickets' ) ),
			'draft_saved'   => array( 'success', __( 'Draft saved.', 'attendee-mailer-for-event-tickets' ) ),
			'draft_deleted' => array( 'success', __( 'Draft deleted.', 'attendee-mailer-for-event-tickets' ) ),
			'reminder_saved'   => array( 'success', __( 'Reminder saved.', 'attendee-mailer-for-event-tickets' ) ),
			'reminder_on'      => array( 'success', __( 'Reminder turned on.', 'attendee-mailer-for-event-tickets' ) ),
			'reminder_off'     => array( 'success', __( 'Reminder turned off. Its planned sends are cancelled.', 'attendee-mailer-for-event-tickets' ) ),
			'reminder_copied'  => array( 'success', __( 'Reminder duplicated. The copy is off until you turn it on.', 'attendee-mailer-for-event-tickets' ) ),
			'reminder_deleted' => array( 'success', __( 'Reminder deleted.', 'attendee-mailer-for-event-tickets' ) ),
		);
		$key = sanitize_key( $_GET['amet_notice'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $map[ $key ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $map[ $key ][0] ), esc_html( $map[ $key ][1] ) );
		}
		if ( ! empty( $_GET['amet_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$err = get_transient( 'amet_error_' . get_current_user_id() );
			delete_transient( 'amet_error_' . get_current_user_id() );
			if ( $err ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $err ) );
			}
		}
	}

	/**
	 * Posts that have Tickets Commerce tickets or RSVPs, split into upcoming and past.
	 */
	public static function ticketed_posts() {
		global $wpdb;
		$ids = wp_cache_get( 'amet_ticketed_posts' );
		if ( false === $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- one query across all ticket posts; cached below.
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} t ON t.ID = pm.post_id
				WHERE pm.meta_key IN (%s, %s) AND t.post_status <> 'trash'",
				'_tec_tickets_commerce_event',
				'_tribe_rsvp_for_event'
			) );
			wp_cache_set( 'amet_ticketed_posts', $ids, '', MINUTE_IN_SECONDS );
		}
		$out = array(
			'Upcoming' => array(),
			'Past'     => array(),
			'Pages'    => array(),
		);
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status || ! amet_user_can_message( $id ) ) {
				continue;
			}
			$end = get_post_meta( $id, '_EventEndDateUTC', true );
			if ( 'tribe_events' === $post->post_type && $end ) {
				$start = get_post_meta( $id, '_EventStartDateUTC', true );
				$label = $post->post_title . ' — ' . amet_local_time( $start, get_option( 'date_format' ) );
				$group = strtotime( $end . ' UTC' ) < amet_now() ? 'Past' : 'Upcoming';
				$out[ $group ][ $id ] = array( $label, $start );
			} else {
				$out['Pages'][ $id ] = array( $post->post_title, '' );
			}
		}
		uasort( $out['Upcoming'], fn( $a, $b ) => strcmp( $a[1], $b[1] ) );
		uasort( $out['Past'], fn( $a, $b ) => strcmp( $b[1], $a[1] ) );
		return array_filter( $out );
	}

	/** Label for a ticketed_posts() group key. */
	public static function group_label( $group ) {
		$labels = array(
			'Upcoming' => __( 'Upcoming', 'attendee-mailer-for-event-tickets' ),
			'Past'     => __( 'Past', 'attendee-mailer-for-event-tickets' ),
			'Pages'    => __( 'Pages', 'attendee-mailer-for-event-tickets' ),
		);
		return $labels[ $group ] ?? $group;
	}

	public static function selection( $token ) {
		$data = get_transient( 'amet_selection_' . sanitize_key( $token ) );
		if ( ! $data || (int) $data['user'] !== get_current_user_id() ) {
			return null;
		}
		return $data;
	}

	/**
	 * Recipient filters from a posted compose form. An attendee selection (bulk action
	 * token, or a saved draft/scheduled message that has one) replaces the filters.
	 *
	 * @return array{0: array, 1: string} Filters and message type.
	 */
	public static function posted_filters( $event_id ) {
		// phpcs:disable WordPress.Security.NonceVerification -- callers verify the nonce.
		$token = sanitize_key( $_POST['selection'] ?? '' );
		if ( $token ) {
			$sel = self::selection( $token );
			return array( array( 'attendee_ids' => $sel && (int) $sel['event_id'] === (int) $event_id ? $sel['ids'] : array( 0 ) ), 'bulk' );
		}
		$message_id = absint( $_POST['message_id'] ?? 0 );
		if ( $message_id ) {
			$msg = Repository::get( $message_id );
			if ( $msg && ! empty( $msg->filters['attendee_ids'] ) && (int) $msg->event_id === (int) $event_id ) {
				return array( array( 'attendee_ids' => $msg->filters['attendee_ids'] ), 'bulk' );
			}
		}
		// Each filter is sanitized by Resolver::sanitize_filters().
		$posted                  = (array) wp_unslash( $_POST['filters'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$filters                 = Resolver::sanitize_filters( $posted );
		$filters['attendee_ids'] = array();
		// The status boxes were shown but none ticked: that means no statuses, not the default.
		if ( ! empty( $posted['statuses_shown'] ) && empty( $posted['statuses'] ) ) {
			$filters['statuses'] = array();
		}
		// phpcs:enable WordPress.Security.NonceVerification
		return array( $filters, 'manual' );
	}

	private static function render_compose() {
		// phpcs:disable WordPress.Security.NonceVerification
		$selection  = null;
		$prefill    = null;
		$token      = sanitize_key( $_GET['selection'] ?? '' );
		$message_id = absint( $_GET['message_id'] ?? 0 );
		$source_id  = absint( $_GET['duplicate'] ?? 0 );
		$event_id   = absint( $_GET['event_id'] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification

		if ( $token ) {
			$selection = self::selection( $token );
			if ( ! $selection ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'That attendee selection has expired. Select the attendees again.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
				return;
			}
			$event_id = (int) $selection['event_id'];
		} elseif ( $message_id || $source_id ) {
			$msg = Repository::get( $message_id ?: $source_id );
			if ( ! $msg || ! amet_user_can_message( $msg->event_id ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Message not found.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
				return;
			}
			if ( $message_id && ! in_array( $msg->status, Composer::EDITABLE, true ) ) {
				printf(
					'<div class="notice notice-warning"><p>%s</p></div>',
					sprintf(
						/* translators: %s: link to copy the message. */
						esc_html__( 'This message has already started sending and can no longer be changed. %s instead.', 'attendee-mailer-for-event-tickets' ),
						'<a href="' . esc_url( amet_admin_url( array( 'tab' => 'new', 'duplicate' => $msg->id ) ) ) . '">' . esc_html__( 'Use it as a new message', 'attendee-mailer-for-event-tickets' ) . '</a>'
					)
				);
				return;
			}
			$event_id = $event_id ?: (int) $msg->event_id;
			$filters  = $msg->filters;
			if ( (int) $msg->event_id !== $event_id ) {
				$filters['tickets'] = array(); // Ticket choices belong to the saved event.
			}
			// A copied attendee selection belongs to the original message only.
			if ( $source_id ) {
				$filters['attendee_ids'] = array();
			}
			if ( $message_id && ! empty( $filters['attendee_ids'] ) && (int) $msg->event_id === $event_id ) {
				$selection = array(
					'event_id' => $event_id,
					'ids'      => $filters['attendee_ids'],
				);
			}
			$prefill = array(
				'message_id' => $message_id,
				'status'     => $message_id ? $msg->status : '',
				'subject'    => $msg->subject,
				'body'       => $msg->body,
				'filters'    => Resolver::sanitize_filters( $filters ),
				'send_at'    => $message_id && 'scheduled' === $msg->status ? strtotime( $msg->scheduled_at . ' UTC' ) : 0,
				'source'     => $source_id ? $msg : null,
			);
		}

		if ( $event_id && ! amet_user_can_message( $event_id ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'You cannot message the attendees of this event.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
			return;
		}
		$events   = self::ticketed_posts();
		$filters  = $prefill['filters'] ?? Resolver::default_filters();
		$resolved = $event_id ? Resolver::resolve( $event_id, $selection ? array( 'attendee_ids' => $selection['ids'] ) : $filters ) : null;
		if ( $resolved && ! $selection ) {
			$resolved = Resolver::with_form_choices( $event_id, $resolved, $filters );
		}
		include AMET_DIR . 'templates/admin/compose.php';
	}

	public static function handle_create() {
		check_admin_referer( 'amet_create_message' );
		$event_id   = absint( $_POST['event_id'] ?? 0 );
		$message_id = absint( $_POST['message_id'] ?? 0 );
		// The Save draft button, or the script saving before switching events.
		$draft      = in_array( 'draft', array( $_POST['amet_submit'] ?? '', $_POST['amet_do'] ?? '' ), true );
		$token      = sanitize_key( $_POST['selection'] ?? '' );
		$retry      = $message_id ? array( 'tab' => 'new', 'message_id' => $message_id ) : array( 'tab' => 'new', 'event_id' => $event_id );

		if ( $token && ! self::selection( $token ) ) {
			self::back( array( 'tab' => 'new' ), __( 'That attendee selection has expired.', 'attendee-mailer-for-event-tickets' ) );
		}
		list( $filters, $type ) = self::posted_filters( $event_id );

		// The event was switched: ticket choices belonged to the old event.
		if ( absint( $_POST['prev_event_id'] ?? 0 ) !== $event_id ) {
			$filters['tickets'] = array();
		}

		$send_at = 0;
		if ( ! $draft && 'later' === sanitize_key( wp_unslash( $_POST['send_mode'] ?? '' ) ) ) {
			$local = sanitize_text_field( wp_unslash( $_POST['send_date'] ?? '' ) ) . ' ' . sanitize_text_field( wp_unslash( $_POST['send_time'] ?? '' ) );
			$dt    = \DateTime::createFromFormat( 'Y-m-d H:i', trim( $local ), wp_timezone() );
			if ( ! $dt ) {
				self::back( $retry, __( 'Enter a valid date and time for the scheduled message.', 'attendee-mailer-for-event-tickets' ) );
			}
			$send_at = $dt->getTimestamp();
		}

		$id = Composer::save( array(
			'type'     => $type,
			'event_id' => $event_id,
			'subject'  => sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ),
			'body'     => amet_kses_body( wp_unslash( $_POST['amet_body'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- amet_kses_body() is wp_kses() with the post rules.
			'filters'  => $filters,
			'send_at'  => $send_at,
			'draft'    => $draft,
		), $message_id );
		if ( is_wp_error( $id ) ) {
			self::back( $retry, $id->get_error_message() );
		}
		if ( $token ) {
			delete_transient( 'amet_selection_' . $token );
		}
		if ( $draft ) {
			self::back( array( 'tab' => 'new', 'message_id' => $id ), '', 'draft_saved' );
		}
		wp_safe_redirect( amet_admin_url( array( 'tab' => 'message', 'id' => $id ) ) );
		exit;
	}

	public static function handle_delete_draft() {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'amet_delete_draft_' . $id );
		self::message_or_die( $id );
		Repository::delete_draft( $id );
		self::back( array( 'tab' => 'history' ), '', 'draft_deleted' );
	}

	private static function back( $args, $error = '', $notice = '' ) {
		if ( $error ) {
			// Keep the text server-side so a crafted link cannot show an arbitrary admin notice.
			set_transient( 'amet_error_' . get_current_user_id(), $error, 5 * MINUTE_IN_SECONDS );
			$args['amet_error'] = 1;
		}
		if ( $notice ) {
			$args['amet_notice'] = $notice;
		}
		wp_safe_redirect( amet_admin_url( $args ) );
		exit;
	}

	private static function message_or_die( $id ) {
		$msg = Repository::get( $id );
		if ( ! $msg || ! amet_user_can_message( $msg->event_id ) ) {
			wp_die( esc_html__( 'Message not found.', 'attendee-mailer-for-event-tickets' ) );
		}
		return $msg;
	}

	public static function handle_cancel() {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'amet_cancel_' . $id );
		self::message_or_die( $id );
		Composer::cancel( $id );
		self::back( array( 'tab' => 'message', 'id' => $id ), '', 'cancelled' );
	}

	public static function handle_resend() {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'amet_resend_' . $id );
		self::message_or_die( $id );
		Composer::resend_failed( $id );
		self::back( array( 'tab' => 'message', 'id' => $id ), '', 'resent' );
	}

	private static function render_message( $id ) {
		$msg = Repository::get( $id );
		if ( ! $msg || ! amet_user_can_message( $msg->event_id ) ) {
			echo '<h1>' . esc_html__( 'Message not found', 'attendee-mailer-for-event-tickets' ) . '</h1>';
			return;
		}
		$status = sanitize_key( $_GET['status'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$paged  = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		list( $rows, $total ) = Repository::recipients( $id, $status, $paged, 100 );
		include AMET_DIR . 'templates/admin/message.php';
	}

	private static function render_history() {
		$event_id = absint( $_GET['event_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		list( $rows, $total ) = Repository::query( $event_id, $paged, 30 );
		$events               = array_filter( Repository::event_ids(), 'amet_user_can_message' );
		?>
		<form method="get" class="amet-filterbar">
			<input type="hidden" name="post_type" value="tribe_events">
			<input type="hidden" name="page" value="amet-messages">
			<input type="hidden" name="tab" value="history">
			<select name="event_id">
				<option value="0"><?php esc_html_e( 'All events', 'attendee-mailer-for-event-tickets' ); ?></option>
				<?php foreach ( $events as $eid ) : ?>
					<option value="<?php echo (int) $eid; ?>" <?php selected( $event_id, $eid ); ?>><?php echo esc_html( get_the_title( $eid ) ?: '#' . $eid ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'attendee-mailer-for-event-tickets' ), 'secondary', '', false ); ?>
		</form>
		<table class="widefat striped amet-table">
			<thead><tr><th><?php esc_html_e( 'Subject', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Event', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Type', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Status', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Time', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Delivered', 'attendee-mailer-for-event-tickets' ); ?></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="6"><?php /* translators: %s: link to the New message tab. */ printf( esc_html__( 'No messages yet. %s.', 'attendee-mailer-for-event-tickets' ), '<a href="' . esc_url( amet_admin_url( array( 'tab' => 'new' ) ) ) . '">' . esc_html__( 'Send the first one', 'attendee-mailer-for-event-tickets' ) . '</a>' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $rows as $m ) :
				if ( ! amet_user_can_message( $m->event_id ) ) {
					continue;
				}
				$link = 'draft' === $m->status
					? amet_admin_url( array( 'tab' => 'new', 'message_id' => $m->id ) )
					: amet_admin_url( array( 'tab' => 'message', 'id' => $m->id ) );
				?>
				<tr>
					<td><a href="<?php echo esc_url( $link ); ?>"><strong><?php echo esc_html( '' !== $m->subject ? $m->subject : __( '(no subject)', 'attendee-mailer-for-event-tickets' ) ); ?></strong></a></td>
					<td><?php echo esc_html( get_the_title( $m->event_id ) ); ?></td>
					<td><?php echo esc_html( self::type_label( $m ) ); ?></td>
					<td><?php echo self::status_badge( $m->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td><?php echo esc_html( amet_local_time( $m->started_at ?: ( $m->scheduled_at ?: $m->created_at ) ) ); ?></td>
					<td><?php echo (int) $m->sent; ?> / <?php echo (int) $m->total; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::pagination( $total, 30, $paged );
	}

	public static function type_label( $m ) {
		if ( 'reminder' === $m->type ) {
			/* translators: %s: reminder name. */
			return sprintf( __( 'Reminder: %s', 'attendee-mailer-for-event-tickets' ), \AttendeeMailer\Reminders\Rules::label_for( $m->event_id, $m->rule_key ) );
		}
		return self::type_labels()[ $m->type ] ?? $m->type;
	}

	public static function status_badge( $status, $skip_reason = '' ) {
		$label = 'skipped' === $status && $skip_reason ? ( self::skip_labels()[ $skip_reason ] ?? __( 'Skipped', 'attendee-mailer-for-event-tickets' ) ) : ( self::status_labels()[ $status ] ?? $status );
		return sprintf( '<span class="amet-badge amet-badge--%s">%s</span>', esc_attr( $status ), esc_html( $label ) );
	}

	public static function pagination( $total, $per_page, $paged ) {
		$pages = (int) ceil( $total / $per_page );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post( paginate_links( array(
			'base'    => add_query_arg( 'paged', '%#%' ),
			'format'  => '',
			'current' => $paged,
			'total'   => $pages,
		) ) );
		echo '</div></div>';
	}

	private static function render_optouts() {
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$paged  = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		list( $rows, $total ) = Store::query( $search, $paged, 50 );
		?>
		<div class="amet-columns">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="amet-card">
				<h2><?php esc_html_e( 'Add an address', 'attendee-mailer-for-event-tickets' ); ?></h2>
				<?php wp_nonce_field( 'amet_optout_add' ); ?>
				<input type="hidden" name="action" value="amet_optout_add">
				<p><input type="email" name="email" required class="regular-text" placeholder="<?php esc_attr_e( 'name@example.com', 'attendee-mailer-for-event-tickets' ); ?>"></p>
				<p>
					<select name="event_id">
						<option value="0"><?php esc_html_e( 'All event messages', 'attendee-mailer-for-event-tickets' ); ?></option>
						<?php foreach ( self::ticketed_posts() as $group => $items ) : ?>
							<optgroup label="<?php echo esc_attr( self::group_label( $group ) ); ?>">
								<?php foreach ( $items as $eid => $item ) : ?>
									<option value="<?php echo (int) $eid; ?>"><?php /* translators: %s: event title. */ echo esc_html( sprintf( __( 'Only: %s', 'attendee-mailer-for-event-tickets' ), $item[0] ) ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
					</select>
				</p>
				<p><label><input type="checkbox" name="kind" value="reminders"> <?php esc_html_e( 'Automatic reminders only', 'attendee-mailer-for-event-tickets' ); ?></label></p>
				<?php submit_button( __( 'Add opt-out', 'attendee-mailer-for-event-tickets' ), 'secondary', '', false ); ?>
			</form>
		</div>
		<form method="get" class="amet-filterbar">
			<input type="hidden" name="post_type" value="tribe_events">
			<input type="hidden" name="page" value="amet-messages">
			<input type="hidden" name="tab" value="optouts">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search email', 'attendee-mailer-for-event-tickets' ); ?>">
			<?php submit_button( __( 'Search', 'attendee-mailer-for-event-tickets' ), 'secondary', '', false ); ?>
		</form>
		<table class="widefat striped amet-table">
			<thead><tr><th><?php esc_html_e( 'Email', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Applies to', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Source', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Date', 'attendee-mailer-for-event-tickets' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No opt-outs.', 'attendee-mailer-for-event-tickets' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $o ) : ?>
				<tr>
					<td><?php echo $o->email ? esc_html( $o->email ) : '<em>' . esc_html__( 'Erased (hash kept)', 'attendee-mailer-for-event-tickets' ) . '</em>'; ?></td>
					<td><?php echo esc_html( Store::describe( $o ) ); ?></td>
					<td><?php echo esc_html( self::source_label( $o->source ) ); ?></td>
					<td><?php echo esc_html( amet_local_time( $o->created_at ) ); ?></td>
					<td><a class="amet-confirm" data-confirm="<?php esc_attr_e( 'Remove this opt-out? The person may receive messages again.', 'attendee-mailer-for-event-tickets' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_optout_remove&id=' . $o->id ), 'amet_optout_remove_' . $o->id ) ); ?>"><?php esc_html_e( 'Remove', 'attendee-mailer-for-event-tickets' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::pagination( $total, 50, $paged );
	}

	private static function source_label( $source ) {
		$labels = array(
			'admin'     => __( 'Added by an editor', 'attendee-mailer-for-event-tickets' ),
			'link'      => __( 'Unsubscribe link', 'attendee-mailer-for-event-tickets' ),
			'one_click' => __( 'One-click unsubscribe', 'attendee-mailer-for-event-tickets' ),
			'cli'       => __( 'Added with WP-CLI', 'attendee-mailer-for-event-tickets' ),
		);
		return $labels[ $source ] ?? ucwords( str_replace( '_', ' ', $source ) );
	}

	public static function handle_optout_add() {
		check_admin_referer( 'amet_optout_add' );
		if ( ! current_user_can( amet_capability() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'attendee-mailer-for-event-tickets' ) );
		}
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			self::back( array( 'tab' => 'optouts' ), __( 'Enter a valid email address.', 'attendee-mailer-for-event-tickets' ) );
		}
		Store::add( $email, absint( $_POST['event_id'] ?? 0 ), 'admin', null, 'reminders' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ) ? 'reminders' : 'all' );
		self::back( array( 'tab' => 'optouts' ), '', 'optout_added' );
	}

	public static function handle_optout_remove() {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'amet_optout_remove_' . $id );
		if ( ! current_user_can( amet_capability() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'attendee-mailer-for-event-tickets' ) );
		}
		Store::remove( $id );
		self::back( array( 'tab' => 'optouts' ), '', 'optout_remove' );
	}
}
