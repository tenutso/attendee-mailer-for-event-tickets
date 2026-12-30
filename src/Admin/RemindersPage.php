<?php
/**
 * Attendee Messages → Reminders: list, edit, duplicate, switch on/off and delete reminders.
 */

namespace AttendeeMailer\Admin;

use AttendeeMailer\Attendees\Resolver;
use AttendeeMailer\Reminders\Planner;
use AttendeeMailer\Reminders\Rules;

defined( 'ABSPATH' ) || exit;

// Custom tables: direct queries are expected, and their rows are not cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching


class RemindersPage {

	public static function register() {
		add_action( 'admin_post_amet_save_reminder', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_amet_reminder_toggle', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_amet_reminder_duplicate', array( __CLASS__, 'handle_duplicate' ) );
		add_action( 'admin_post_amet_reminder_delete', array( __CLASS__, 'handle_delete' ) );
	}

	/**
	 * Events a reminder can target: TEC events with tickets (reminders need event dates).
	 */
	public static function events() {
		$groups = MessagesPage::ticketed_posts();
		unset( $groups['Pages'] );
		return $groups;
	}

	/**
	 * Next planned send time (UTC MySQL) per rule key.
	 */
	private static function next_sends() {
		global $wpdb;
		$t = \AttendeeMailer\Install::table( 'reminders' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT rule_key, MIN(due_at) next_due, COUNT(*) n FROM %i WHERE status = 'planned' GROUP BY rule_key", $t ), OBJECT_K );
	}

	private static function action_url( $action, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . '&id=' . $id ), $action . '_' . $id );
	}

	public static function render_list() {
		$filter = sanitize_key( $_GET['for'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'all' === $filter ) {
			$rules = Rules::query( 0 );
		} elseif ( ctype_digit( $filter ) && $filter ) {
			$rules = Rules::query( (int) $filter );
		} else {
			$rules = Rules::query();
		}
		$rules = array_filter( $rules, fn( $r ) => ! $r['event_id'] || amet_user_can_message( $r['event_id'] ) );
		uasort( $rules, function ( $a, $b ) {
			return array( $a['event_id'] ? 1 : 0, get_the_title( $a['event_id'] ), Rules::label( $a ) ) <=> array( $b['event_id'] ? 1 : 0, get_the_title( $b['event_id'] ), Rules::label( $b ) );
		} );
		$next = self::next_sends();

		if ( ! Rules::active() ) {
			Planner::render_inactive_notice();
		}
		self::render_code_notice( ctype_digit( $filter ) && $filter ? (int) $filter : 0 );
		?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'reminder' ) ) ); ?>"><?php esc_html_e( '+ Add reminder', 'attendee-mailer-for-event-tickets' ); ?></a>
		</p>
		<form method="get" class="amet-filterbar">
			<input type="hidden" name="post_type" value="tribe_events">
			<input type="hidden" name="page" value="amet-messages">
			<input type="hidden" name="tab" value="reminders">
			<select name="for">
				<option value=""><?php esc_html_e( 'All reminders', 'attendee-mailer-for-event-tickets' ); ?></option>
				<option value="all" <?php selected( $filter, 'all' ); ?>><?php esc_html_e( 'All-events reminders', 'attendee-mailer-for-event-tickets' ); ?></option>
				<?php foreach ( self::events() as $group => $items ) : ?>
					<optgroup label="<?php echo esc_attr( MessagesPage::group_label( $group ) ); ?>">
						<?php foreach ( $items as $eid => $item ) : ?>
							<option value="<?php echo (int) $eid; ?>" <?php selected( $filter, (string) $eid ); ?>><?php echo esc_html( $item[0] ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'attendee-mailer-for-event-tickets' ), 'secondary', '', false ); ?>
		</form>
		<table class="widefat striped amet-table">
			<thead><tr><th><?php esc_html_e( 'Reminder', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Event', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'When', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Recipients', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Status', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Next send', 'attendee-mailer-for-event-tickets' ); ?></th></tr></thead>
			<tbody>
			<?php if ( ! $rules ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No reminders yet.', 'attendee-mailer-for-event-tickets' ); ?> <a href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'reminder' ) ) ); ?>"><?php esc_html_e( 'Add the first one', 'attendee-mailer-for-event-tickets' ); ?></a>.</td></tr>
			<?php endif; ?>
			<?php
			foreach ( $rules as $r ) :
				$can  = Rules::user_can_edit( $r['event_id'] );
				$edit = amet_admin_url( array( 'tab' => 'reminder', 'id' => $r['post_id'] ) );
				$n    = $next[ $r['id'] ] ?? null;
				?>
				<tr>
					<td>
						<strong><?php echo $can ? '<a href="' . esc_url( $edit ) . '">' . esc_html( Rules::label( $r ) ) . '</a>' : esc_html( Rules::label( $r ) ); ?></strong>
						<?php if ( $r['subject'] ) : ?>
							<br><span class="description"><?php echo esc_html( $r['subject'] ); ?></span>
						<?php endif; ?>
						<?php if ( $can ) : ?>
							<div class="row-actions">
								<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'attendee-mailer-for-event-tickets' ); ?></a> |
								<a href="<?php echo esc_url( self::action_url( 'amet_reminder_duplicate', $r['post_id'] ) ); ?>"><?php esc_html_e( 'Duplicate', 'attendee-mailer-for-event-tickets' ); ?></a> |
								<a href="<?php echo esc_url( self::action_url( 'amet_reminder_toggle', $r['post_id'] ) ); ?>"><?php echo $r['enabled'] ? esc_html__( 'Turn off', 'attendee-mailer-for-event-tickets' ) : esc_html__( 'Turn on', 'attendee-mailer-for-event-tickets' ); ?></a> |
								<a class="amet-delete-link" href="<?php echo esc_url( self::action_url( 'amet_reminder_delete', $r['post_id'] ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this reminder? Its planned sends are cancelled; sent ones stay in History.', 'attendee-mailer-for-event-tickets' ); ?>"><?php esc_html_e( 'Delete', 'attendee-mailer-for-event-tickets' ); ?></a>
							</div>
						<?php endif; ?>
					</td>
					<td><?php echo $r['event_id'] ? esc_html( get_the_title( $r['event_id'] ) ) : '<em>' . esc_html( Rules::describe_scope( $r ) ) . '</em>'; ?></td>
					<td><?php echo esc_html( Rules::describe( $r ) ); ?></td>
					<td><?php echo esc_html( Rules::describe_recipients( $r ) ); ?></td>
					<td><?php echo $r['enabled'] ? '<span class="amet-badge amet-badge--sent">' . esc_html__( 'On', 'attendee-mailer-for-event-tickets' ) . '</span>' : '<span class="amet-badge">' . esc_html__( 'Off', 'attendee-mailer-for-event-tickets' ) . '</span>'; ?></td>
					<td>
						<?php if ( $n ) : ?>
							<?php echo esc_html( amet_local_time( $n->next_due ) ); ?>
							<?php if ( $n->n > 1 ) : ?>
								<br><span class="description"><?php /* translators: %d: number of further planned sends. */ echo esc_html( sprintf( __( '+%d more', 'attendee-mailer-for-event-tickets' ), (int) $n->n - 1 ) ); ?></span>
							<?php endif; ?>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	public static function render_edit() {
		// phpcs:disable WordPress.Security.NonceVerification
		$id       = absint( $_GET['id'] ?? 0 );
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : null;
		// phpcs:enable WordPress.Security.NonceVerification
		$rule = $id ? Rules::get( $id ) : null;
		if ( $id && ! $rule ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Reminder not found.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
			return;
		}
		if ( ! $rule ) {
			$rule = array(
				'id'        => '',
				'post_id'   => 0,
				'label'     => '',
				'enabled'   => true,
				'event_id'  => 0,
				'filters'   => Resolver::default_filters(),
				'value'     => 1,
				'unit'      => 'days',
				'direction' => 'before',
				'anchor'    => 'start',
				'subject'   => '',
				'body'      => '',
				'scope'     => Rules::sanitize_scope( array() ),
				'late'      => false,
				'service'   => false,
			);
		}
		if ( $id && ! Rules::user_can_edit( $rule['event_id'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'You cannot edit this reminder.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
			return;
		}
		// An event_id in the URL picks (or switches) the target before the first save.
		if ( null !== $event_id ) {
			if ( $event_id !== (int) $rule['event_id'] ) {
				$rule['filters']['tickets'] = array(); // Ticket choices belong to the saved event.
			}
			$rule['event_id'] = $event_id;
		}
		if ( ! $id && null === $event_id ) {
			$rule['event_id'] = -1; // A new reminder starts by choosing its event (or all events).
		}
		if ( $rule['event_id'] > 0 && ! amet_user_can_message( $rule['event_id'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'You cannot add reminders for this event.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
			return;
		}

		$events        = self::events();
		$preview_event = $rule['event_id'] > 0 ? $rule['event_id'] : self::preview_event( $events, $rule );
		$resolved      = $rule['event_id'] > 0 ? Resolver::with_form_choices( $rule['event_id'], Resolver::resolve( $rule['event_id'], $rule['filters'] ), $rule['filters'] ) : null;
		$plans         = $id ? self::plans( $rule ) : array();
		include AMET_DIR . 'templates/admin/reminder.php';
	}

	/**
	 * Warn when custom code changes which reminders apply: for one event, or for any upcoming event.
	 */
	private static function render_code_notice( $event_id ) {
		if ( ! has_filter( 'amet_event_reminder_rules' ) ) {
			return;
		}
		if ( $event_id ) {
			Rules::render_code_notice( $event_id );
			return;
		}
		$changed = array();
		foreach ( array_keys( self::events()['Upcoming'] ?? array() ) as $eid ) {
			if ( Rules::code_changes( $eid ) ) {
				$changed[ $eid ] = get_the_title( $eid );
			}
		}
		if ( ! $changed ) {
			return;
		}
		$links = array();
		foreach ( array_slice( $changed, 0, 10, true ) as $eid => $title ) {
			$links[] = '<a href="' . esc_url( amet_admin_url( array( 'tab' => 'reminders', 'for' => $eid ) ) ) . '">' . esc_html( $title ) . '</a>';
		}
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Rules for some events are modified by custom code.', 'attendee-mailer-for-event-tickets' ) . '</strong> ';
		/* translators: %s: filter name. */
		echo esc_html( sprintf( __( 'A theme or plugin uses the %s filter, so “All events (site-wide)” may not mean every event. Affected upcoming events:', 'attendee-mailer-for-event-tickets' ), 'amet_event_reminder_rules' ) );
		echo ' ' . wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => array() ) ) );
		if ( count( $changed ) > 10 ) {
			/* translators: %d: number of further events. */
			echo ' ' . esc_html( sprintf( __( 'and %d more.', 'attendee-mailer-for-event-tickets' ), count( $changed ) - 10 ) );
		}
		echo '</p></div>';
	}

	/**
	 * Choices for the scope of an all-events reminder.
	 *
	 * @return array{categories:array<int,string>,tags:array<int,string>,organizers:array<int,string>}
	 */
	public static function scope_choices() {
		$terms = function ( $taxonomy ) {
			$out   = array();
			$found = get_terms( array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 500,
			) );
			foreach ( is_array( $found ) ? $found : array() as $t ) {
				$out[ (int) $t->term_id ] = $t->name;
			}
			return $out;
		};
		$organizers = array();
		foreach ( get_posts( array(
			'post_type'      => 'tribe_organizer',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		) ) as $o ) {
			$organizers[ (int) $o->ID ] = get_the_title( $o );
		}
		return array(
			'categories' => $terms( 'tribe_events_cat' ),
			'tags'       => $terms( 'post_tag' ),
			'organizers' => $organizers,
		);
	}

	/**
	 * Event whose data fills the preview of an all-events reminder: the next upcoming one in the
	 * reminder's scope, else the latest; else any event.
	 */
	private static function preview_event( $events, $rule ) {
		foreach ( array( true, false ) as $scoped ) {
			foreach ( array( 'Upcoming', 'Past' ) as $g ) {
				foreach ( array_keys( $events[ $g ] ?? array() ) as $eid ) {
					if ( ! $scoped || Rules::in_scope( $rule, $eid ) ) {
						return (int) $eid;
					}
				}
			}
		}
		return 0;
	}

	private static function plans( $rule ) {
		global $wpdb;
		$t = \AttendeeMailer\Install::table( 'reminders' );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE rule_key = %s ORDER BY due_at DESC LIMIT 50', $t, $rule['id'] ) );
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

	public static function handle_save() {
		check_admin_referer( 'amet_save_reminder' );
		$id       = absint( $_POST['reminder_id'] ?? 0 );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		$old      = $id ? Rules::get( $id ) : null;
		if ( $id && ( ! $old || ! Rules::user_can_edit( $old['event_id'] ) ) ) {
			wp_die( esc_html__( 'You cannot edit this reminder.', 'attendee-mailer-for-event-tickets' ) );
		}
		if ( ! Rules::user_can_edit( $event_id ) ) {
			self::back( array( 'tab' => 'reminder', 'id' => $id ), $event_id ? __( 'You cannot add reminders for that event.', 'attendee-mailer-for-event-tickets' ) : __( 'Only administrators can create reminders for all events.', 'attendee-mailer-for-event-tickets' ) );
		}

		list( $filters ) = MessagesPage::posted_filters( $event_id );
		if ( absint( $_POST['prev_event_id'] ?? 0 ) !== $event_id ) {
			$filters['tickets'] = array(); // Ticket choices belonged to the previous event.
		}
		$data = array(
			'label'     => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
			'enabled'   => ! empty( $_POST['enabled'] ),
			'late'      => ! empty( $_POST['late'] ),
			'service'   => ! empty( $_POST['service'] ),
			'event_id'  => $event_id,
			'filters'   => $filters,
			'value'     => absint( $_POST['value'] ?? 0 ),
			'unit'      => sanitize_key( $_POST['unit'] ?? '' ),
			'direction' => sanitize_key( $_POST['direction'] ?? '' ),
			'anchor'    => sanitize_key( $_POST['anchor'] ?? '' ),
			'subject'   => sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ),
			'body'      => amet_kses_body( wp_unslash( $_POST['amet_body'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- amet_kses_body() is wp_kses() with the post rules.
			'scope'     => Rules::sanitize_scope( map_deep( wp_unslash( $_POST['scope'] ?? array() ), 'absint' ) ),
		);

		$warning = '';
		$saved   = Rules::save( $data, $id );
		if ( is_wp_error( $saved ) && 'amet_empty' === $saved->get_error_code() ) {
			// Keep what was typed: save it switched off.
			$data['enabled'] = false;
			$saved           = Rules::save( $data, $id );
			$warning         = __( 'Saved, but switched off: a reminder needs a subject and a message before it can be on.', 'attendee-mailer-for-event-tickets' );
		}
		if ( is_wp_error( $saved ) ) {
			self::back( array( 'tab' => 'reminder', 'id' => $id ), $saved->get_error_message() );
		}

		Planner::plan_for_reminder( $event_id );
		if ( $old && $old['event_id'] !== $event_id ) {
			Planner::plan_for_reminder( $old['event_id'] );
		}
		self::back( array( 'tab' => 'reminder', 'id' => $saved ), $warning, $warning ? '' : 'reminder_saved' );
	}

	private static function rule_or_die( $action ) {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( $action . '_' . $id );
		$rule = Rules::get( $id );
		if ( ! $rule || ! Rules::user_can_edit( $rule['event_id'] ) ) {
			wp_die( esc_html__( 'Reminder not found.', 'attendee-mailer-for-event-tickets' ) );
		}
		return $rule;
	}

	public static function handle_toggle() {
		$rule = self::rule_or_die( 'amet_reminder_toggle' );
		$data = array_merge( $rule, array( 'enabled' => ! $rule['enabled'] ) );
		$res  = Rules::save( $data, $rule['post_id'] );
		if ( is_wp_error( $res ) ) {
			self::back( array( 'tab' => 'reminders' ), $res->get_error_message() );
		}
		Planner::plan_for_reminder( $rule['event_id'] );
		self::back( array( 'tab' => 'reminders' ), '', $rule['enabled'] ? 'reminder_off' : 'reminder_on' );
	}

	public static function handle_duplicate() {
		$rule = self::rule_or_die( 'amet_reminder_duplicate' );
		$copy = Rules::save( array_merge( $rule, array(
			/* translators: %s: reminder name. */
			'label'   => sprintf( __( 'Copy of %s', 'attendee-mailer-for-event-tickets' ), Rules::label( $rule ) ),
			'enabled' => false,
		) ) );
		if ( is_wp_error( $copy ) ) {
			self::back( array( 'tab' => 'reminders' ), $copy->get_error_message() );
		}
		self::back( array( 'tab' => 'reminder', 'id' => $copy ), '', 'reminder_copied' );
	}

	public static function handle_delete() {
		$rule = self::rule_or_die( 'amet_reminder_delete' );
		wp_trash_post( $rule['post_id'] );
		Planner::plan_for_reminder( $rule['event_id'] );
		self::back( array( 'tab' => 'reminders' ), '', 'reminder_deleted' );
	}
}
