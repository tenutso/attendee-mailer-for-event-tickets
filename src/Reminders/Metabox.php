<?php
/**
 * "Attendee reminders" box on the event edit screen: which reminders apply, and their send history.
 * Reminders themselves are edited under Events → Attendee Messages → Reminders.
 */

namespace AttendeeMailer\Reminders;

defined( 'ABSPATH' ) || exit;

class Metabox {

	public static function register() {
		add_action( 'add_meta_boxes_tribe_events', function ( $post ) {
			if ( amet_user_can_message( $post->ID ) ) {
				add_meta_box( 'amet-reminders', __( 'Attendee reminders', 'attendee-mailer-for-event-tickets' ), array( __CLASS__, 'render' ), 'tribe_events', 'normal', 'default' );
			}
		} );
		add_action( 'save_post_tribe_events', array( __CLASS__, 'save' ), 20, 2 );
	}

	public static function render( $post ) {
		$own    = Rules::query( $post->ID );
		$global = Rules::query( 0 );
		$skip   = Rules::skips_global( $post->ID );
		wp_nonce_field( 'amet_reminders_' . $post->ID, 'amet_reminders_nonce' );
		?>
		<div class="amet-metabox">
			<?php if ( ! Rules::active() ) : ?>
				<p class="description">
					<?php
					echo wp_kses(
						\AttendeeMailer\Mail\Mailer::capture_mode()
							? __( '<strong>Automatic reminders are not active site-wide</strong> (Events → Messaging Settings, or capture mode is on). Nothing below is sent until they are.', 'attendee-mailer-for-event-tickets' )
							: __( '<strong>Automatic reminders are not active site-wide</strong> (Events → Messaging Settings). Nothing below is sent until they are.', 'attendee-mailer-for-event-tickets' ),
						array( 'strong' => array() )
					);
					?>
				</p>
			<?php endif; ?>

			<?php Rules::render_code_notice( $post->ID ); ?>

			<h4><?php esc_html_e( 'Reminders for this event', 'attendee-mailer-for-event-tickets' ); ?></h4>
			<?php self::rule_list( $own, __( 'None yet.', 'attendee-mailer-for-event-tickets' ) ); ?>
			<p><a class="button" href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'reminder', 'event_id' => $post->ID ) ) ); ?>"><?php esc_html_e( '+ Add reminder for this event', 'attendee-mailer-for-event-tickets' ); ?></a></p>

			<h4><?php esc_html_e( 'All-events reminders', 'attendee-mailer-for-event-tickets' ); ?></h4>
			<?php self::rule_list( $global, __( 'None.', 'attendee-mailer-for-event-tickets' ), $post->ID ); ?>
			<?php if ( $global ) : ?>
				<p><label><input type="checkbox" name="amet_skip_global" value="1" <?php checked( $skip ); ?>> <?php esc_html_e( 'Don’t send all-events reminders for this event', 'attendee-mailer-for-event-tickets' ); ?></label></p>
			<?php else : ?>
				<input type="hidden" name="amet_skip_global" value="<?php echo $skip ? 1 : 0; ?>">
			<?php endif; ?>

			<p>
				<label for="amet-survey"><strong><?php esc_html_e( 'Survey link', 'attendee-mailer-for-event-tickets' ); ?></strong> <?php /* translators: %s: merge tag. */ printf( esc_html__( '(for %s)', 'attendee-mailer-for-event-tickets' ), '{survey_link}' ); ?></label>
				<input type="url" id="amet-survey" name="amet_survey_link" class="widefat" value="<?php echo esc_attr( get_post_meta( $post->ID, '_amet_survey_link', true ) ); ?>" placeholder="<?php echo esc_attr( amet_option( 'survey_link' ) ?: 'https://' ); ?>">
			</p>

			<?php $rows = Planner::for_event( $post->ID ); ?>
			<?php if ( $rows ) : ?>
				<h4><?php esc_html_e( 'Planned and past sends', 'attendee-mailer-for-event-tickets' ); ?></h4>
				<table class="widefat striped amet-table">
					<thead><tr><th><?php esc_html_e( 'Reminder', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Send time', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Status', 'attendee-mailer-for-event-tickets' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><?php echo esc_html( Planner::rule_label( $post->ID, $r->rule_key ) ); ?></td>
							<td><?php echo esc_html( amet_local_time( $r->due_at ) ); ?></td>
							<td><?php echo esc_html( Planner::status_label( $r ) ); ?></td>
							<td>
								<?php if ( $r->message_id ) : ?>
									<a href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'message', 'id' => $r->message_id ) ) ); ?>"><?php esc_html_e( 'Delivery log', 'attendee-mailer-for-event-tickets' ); ?></a>
								<?php endif; ?>
								<?php if ( 'planned' === $r->status ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_reminder_skip&id=' . $r->id ), 'amet_reminder_skip_' . $r->id ) ); ?>" data-confirm="<?php esc_attr_e( 'Skip this send? It will not go out for this event date.', 'attendee-mailer-for-event-tickets' ); ?>"><?php esc_html_e( 'Skip', 'attendee-mailer-for-event-tickets' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'new', 'event_id' => $post->ID ) ) ); ?>"><?php esc_html_e( 'Message attendees now &rarr;', 'attendee-mailer-for-event-tickets' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * @param int $event_id For all-events reminders: mark those outside their scope for this event.
	 */
	private static function rule_list( $rules, $empty, $event_id = 0 ) {
		if ( ! $rules ) {
			echo '<p class="description">' . esc_html( $empty ) . '</p>';
			return;
		}
		echo '<ul class="amet-metabox__summary">';
		foreach ( $rules as $r ) {
			$label = esc_html( Rules::label( $r ) );
			if ( Rules::user_can_edit( $r['event_id'] ) ) {
				$label = '<a href="' . esc_url( amet_admin_url( array( 'tab' => 'reminder', 'id' => $r['post_id'] ) ) ) . '">' . $label . '</a>';
			}
			$timing = '' !== $r['label'] ? ' — ' . Rules::describe( $r ) : '';
			$note   = $r['enabled'] ? '' : ' <em>' . esc_html__( '(off)', 'attendee-mailer-for-event-tickets' ) . '</em>';
			if ( $event_id && Rules::has_scope( $r ) ) {
				$note .= Rules::in_scope( $r, $event_id )
					? ' <em>(' . esc_html( Rules::describe_scope( $r ) ) . ')</em>'
					/* translators: %s: where the reminder applies, e.g. "All events in: Behind the Mic". */
					: ' <em>' . esc_html( sprintf( __( '(not for this event: %s)', 'attendee-mailer-for-event-tickets' ), Rules::describe_scope( $r ) ) ) . '</em>';
			}
			printf(
				'<li>%s%s · %s%s</li>',
				$label, // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
				esc_html( $timing ),
				esc_html( Rules::describe_recipients( $r ) ),
				$note // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			);
		}
		echo '</ul>';
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['amet_reminders_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['amet_reminders_nonce'] ), 'amet_reminders_' . $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! amet_user_can_message( $post_id ) ) {
			return;
		}
		if ( empty( $_POST['amet_skip_global'] ) ) {
			delete_post_meta( $post_id, Rules::SKIP_GLOBAL );
		} else {
			update_post_meta( $post_id, Rules::SKIP_GLOBAL, 1 );
		}
		$survey = esc_url_raw( wp_unslash( $_POST['amet_survey_link'] ?? '' ) );
		if ( $survey ) {
			update_post_meta( $post_id, '_amet_survey_link', $survey );
		} else {
			delete_post_meta( $post_id, '_amet_survey_link' );
		}
		Planner::dirty( $post_id );
	}
}
