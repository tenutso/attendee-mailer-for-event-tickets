<?php
/**
 * Add / edit reminder. Uses the compose screen's element ids so compose.js drives
 * the live count, merge tags, preview and test send.
 *
 * @var array      $rule          Reminder (rule array); event_id -1 = not chosen yet, 0 = all events.
 * @var array      $events        Grouped events with tickets.
 * @var int        $preview_event Event whose data fills the preview.
 * @var array|null $resolved      Resolver output for a single-event reminder.
 * @var array      $plans         Plan rows for this reminder.
 */

use AttendeeMailer\Admin\MessagesPage;
use AttendeeMailer\Admin\RemindersPage;
use AttendeeMailer\Mail\MergeTags;
use AttendeeMailer\Reminders\Planner;
use AttendeeMailer\Reminders\Rules;

defined( 'ABSPATH' ) || exit;

// Included from inside a method, so these variables are local to it.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$event_id = (int) $rule['event_id'];
$filters  = $rule['filters'];
$chosen   = $event_id >= 0;
$statuses = $resolved
	? array_unique( array_merge( array_keys( $resolved['status_counts'] ), $filters['statuses'] ) )
	: array_keys( MessagesPage::order_status_labels() );
?>
<p><a href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'reminders' ) ) ); ?>"><?php esc_html_e( '&larr; All reminders', 'attendee-mailer-for-event-tickets' ); ?></a></p>
<h2><?php echo $rule['post_id'] ? /* translators: %s: reminder name. */ esc_html( sprintf( __( 'Edit reminder: %s', 'attendee-mailer-for-event-tickets' ), Rules::label( $rule ) ) ) : esc_html__( 'Add reminder', 'attendee-mailer-for-event-tickets' ); ?></h2>
<?php if ( ! Rules::active() ) : ?>
	<?php Planner::render_inactive_notice(); ?>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="amet-compose" class="amet-compose" data-kind="reminder" data-event="<?php echo (int) $event_id; ?>" data-saved="<?php echo $rule['post_id'] ? 1 : 0; ?>">
	<?php wp_nonce_field( 'amet_save_reminder' ); ?>
	<input type="hidden" name="action" value="amet_save_reminder">
	<input type="hidden" name="reminder_id" value="<?php echo (int) $rule['post_id']; ?>">
	<input type="hidden" name="prev_event_id" value="<?php echo (int) max( 0, $event_id ); ?>">
	<input type="hidden" name="amet_do" value="" id="amet-do">
	<input type="hidden" name="amet_kind" value="reminder">

	<section class="amet-card">
		<h2><?php esc_html_e( '1. Event', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<select name="event_id" id="amet-event" class="amet-event-select">
			<?php if ( ! $chosen ) : ?>
				<option value="" selected><?php esc_html_e( 'Choose an event…', 'attendee-mailer-for-event-tickets' ); ?></option>
			<?php endif; ?>
			<?php if ( current_user_can( 'manage_options' ) || 0 === $event_id ) : ?>
				<option value="0" <?php selected( $event_id, 0 ); ?>><?php esc_html_e( 'All events (site-wide)', 'attendee-mailer-for-event-tickets' ); ?></option>
			<?php endif; ?>
			<?php foreach ( $events as $group => $items ) : ?>
				<optgroup label="<?php echo esc_attr( MessagesPage::group_label( $group ) ); ?>">
					<?php foreach ( $items as $eid => $item ) : ?>
						<option value="<?php echo (int) $eid; ?>" <?php selected( $event_id, $eid ); ?>><?php echo esc_html( $item[0] ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			<?php endforeach; ?>
		</select>
		<?php if ( 0 === $event_id ) : ?>
			<p class="description"><?php esc_html_e( 'Sent for every published event with tickets, unless an event opts out in its “Attendee reminders” box.', 'attendee-mailer-for-event-tickets' ); ?></p>
			<?php
			$scope_choices = RemindersPage::scope_choices();
			$scope_labels  = array(
				'categories' => __( 'Only events in these categories', 'attendee-mailer-for-event-tickets' ),
				'tags'       => __( 'Only events with these tags', 'attendee-mailer-for-event-tickets' ),
				'organizers' => __( 'Only events with these organizers', 'attendee-mailer-for-event-tickets' ),
			);
			?>
			<div class="amet-filters amet-scope">
				<?php foreach ( $scope_labels as $field => $field_label ) : ?>
					<?php if ( $scope_choices[ $field ] || $rule['scope'][ $field ] ) : ?>
						<fieldset>
							<legend><?php echo esc_html( $field_label ); ?></legend>
							<div class="amet-checklist">
								<?php foreach ( $scope_choices[ $field ] as $choice_id => $choice_name ) : ?>
									<label><input type="checkbox" name="scope[<?php echo esc_attr( $field ); ?>][]" value="<?php echo (int) $choice_id; ?>" <?php checked( in_array( (int) $choice_id, $rule['scope'][ $field ], true ) ); ?>> <?php echo esc_html( $choice_name ); ?></label>
								<?php endforeach; ?>
							</div>
						</fieldset>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<p class="description"><?php esc_html_e( 'Leave a list unticked for no limit. When you tick more than one list, an event must match each of them. A category includes its subcategories.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php endif; ?>
	</section>

	<?php if ( $chosen ) : ?>

	<section class="amet-card">
		<h2><?php esc_html_e( '2. When', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<p>
			<label for="amet-label"><?php echo wp_kses( __( '<strong>Name</strong> (shown in lists; optional)', 'attendee-mailer-for-event-tickets' ), array( 'strong' => array() ) ); ?></label><br>
			<input type="text" id="amet-label" name="label" class="regular-text" value="<?php echo esc_attr( $rule['label'] ); ?>" placeholder="<?php echo esc_attr( Rules::describe( $rule ) ); ?>">
		</p>
		<p class="amet-rule__timing">
			<?php echo esc_html_x( 'Send', 'reminder timing: Send [2] [days] [before] the event [starts]', 'attendee-mailer-for-event-tickets' ); ?>
			<input type="number" min="0" max="1000" class="small-text" name="value" value="<?php echo (int) $rule['value']; ?>">
			<select name="unit">
				<?php foreach ( Rules::unit_labels() as $u => $u_label ) : ?>
					<option value="<?php echo esc_attr( $u ); ?>" <?php selected( $rule['unit'], $u ); ?>><?php echo esc_html( $u_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="direction">
				<option value="before" <?php selected( $rule['direction'], 'before' ); ?>><?php echo esc_html_x( 'before', 'reminder timing', 'attendee-mailer-for-event-tickets' ); ?></option>
				<option value="after" <?php selected( $rule['direction'], 'after' ); ?>><?php echo esc_html_x( 'after', 'reminder timing', 'attendee-mailer-for-event-tickets' ); ?></option>
			</select>
			<?php echo esc_html_x( 'the event', 'reminder timing', 'attendee-mailer-for-event-tickets' ); ?>
			<select name="anchor">
				<option value="start" <?php selected( $rule['anchor'], 'start' ); ?>><?php echo esc_html_x( 'starts', 'reminder timing', 'attendee-mailer-for-event-tickets' ); ?></option>
				<option value="end" <?php selected( $rule['anchor'], 'end' ); ?>><?php echo esc_html_x( 'ends', 'reminder timing', 'attendee-mailer-for-event-tickets' ); ?></option>
			</select>
		</p>
		<?php if ( $event_id > 0 && $rule['post_id'] && null !== ( $due = Rules::due( $event_id, $rule ) ) ) : ?>
			<p class="description"><?php /* translators: %s: date and time. */ echo esc_html( sprintf( __( 'For this event: %s.', 'attendee-mailer-for-event-tickets' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $due ) ) ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'A reminder before the start is not sent once the event has started; one during the event is not sent after it ends. A time that has already passed is skipped, not sent late.', 'attendee-mailer-for-event-tickets' ); ?></p>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '3. Recipients', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<div class="amet-filters">
			<?php if ( $resolved && $resolved['tickets'] ) : ?>
				<fieldset>
					<legend><?php esc_html_e( 'Ticket types', 'attendee-mailer-for-event-tickets' ); ?></legend>
					<?php foreach ( $resolved['tickets'] as $tid => $tname ) : ?>
						<label><input type="checkbox" name="filters[tickets][]" value="<?php echo (int) $tid; ?>" <?php checked( in_array( (int) $tid, $filters['tickets'], true ) ); ?>> <?php echo esc_html( $tname ); ?></label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Leave all unticked to include every ticket and RSVP.', 'attendee-mailer-for-event-tickets' ); ?></p>
				</fieldset>
			<?php endif; ?>
			<?php if ( ! $resolved || $resolved['has_rsvp'] ) : ?>
				<fieldset>
					<legend><?php esc_html_e( 'RSVP answer', 'attendee-mailer-for-event-tickets' ); ?></legend>
					<label><input type="radio" name="filters[rsvp]" value="going" <?php checked( $filters['rsvp'], 'going' ); ?>> <?php esc_html_e( 'Going', 'attendee-mailer-for-event-tickets' ); ?></label>
					<label><input type="radio" name="filters[rsvp]" value="not_going" <?php checked( $filters['rsvp'], 'not_going' ); ?>> <?php esc_html_e( 'Not going', 'attendee-mailer-for-event-tickets' ); ?></label>
					<label><input type="radio" name="filters[rsvp]" value="both" <?php checked( $filters['rsvp'], 'both' ); ?>> <?php esc_html_e( 'Both', 'attendee-mailer-for-event-tickets' ); ?></label>
				</fieldset>
			<?php endif; ?>
			<fieldset>
				<legend><?php esc_html_e( 'Check-in', 'attendee-mailer-for-event-tickets' ); ?></legend>
				<label><input type="radio" name="filters[checkin]" value="all" <?php checked( $filters['checkin'], 'all' ); ?>> <?php esc_html_e( 'Everyone', 'attendee-mailer-for-event-tickets' ); ?></label>
				<label><input type="radio" name="filters[checkin]" value="in" <?php checked( $filters['checkin'], 'in' ); ?>> <?php esc_html_e( 'Checked in', 'attendee-mailer-for-event-tickets' ); ?></label>
				<label><input type="radio" name="filters[checkin]" value="out" <?php checked( $filters['checkin'], 'out' ); ?>> <?php esc_html_e( 'Not checked in', 'attendee-mailer-for-event-tickets' ); ?></label>
			</fieldset>
			<?php if ( $statuses ) : ?>
				<fieldset>
					<legend><?php esc_html_e( 'Order status', 'attendee-mailer-for-event-tickets' ); ?></legend>
					<input type="hidden" name="filters[statuses_shown]" value="1">
					<?php foreach ( $statuses as $slug ) : ?>
						<label><input type="checkbox" name="filters[statuses][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $filters['statuses'], true ) ); ?>> <?php echo esc_html( MessagesPage::order_status_labels()[ $slug ] ?? ucfirst( $slug ) ); ?><?php echo $resolved ? ' (' . (int) ( $resolved['status_counts'][ $slug ] ?? 0 ) . ')' : ''; ?></label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
		</div>
		<?php if ( $event_id > 0 ) : ?>
			<p class="amet-summary" id="amet-summary" aria-live="polite"></p>
			<p><button type="button" class="button" id="amet-show-recipients"><?php esc_html_e( 'Show recipients', 'attendee-mailer-for-event-tickets' ); ?></button></p>
			<div id="amet-recipient-list" hidden></div>
			<p class="description"><?php esc_html_e( 'This is who matches today. Recipients are worked out again when the reminder is sent, so later registrations are included.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Recipients are worked out for each event when the reminder is sent.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php endif; ?>
		<p>
			<label><input type="checkbox" name="late" value="1" <?php checked( ! empty( $rule['late'] ) ); ?>> <?php esc_html_e( 'Also send to people who register after this reminder went out (until the event starts)', 'attendee-mailer-for-event-tickets' ); ?></label>
		</p>
		<p class="description"><?php esc_html_e( 'Without this, people who register after the reminder was sent don’t get it. With it, they get it within a few minutes of registering, or of their order being completed. Nobody gets it twice.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<p>
			<label><input type="checkbox" name="service" value="1" <?php checked( ! empty( $rule['service'] ) ); ?>> <?php esc_html_e( 'Service message: also send to people who unsubscribed from all event messages', 'attendee-mailer-for-event-tickets' ); ?></label>
		</p>
		<p class="description"><?php esc_html_e( 'For reminders with access details, such as a meeting link. People who unsubscribed from this event, or from its reminders, still don’t get it. The email always ends with a short note and a link to stop reminders for this event.', 'attendee-mailer-for-event-tickets' ); ?></p>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '4. Message', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<p>
			<label for="amet-subject"><strong><?php esc_html_e( 'Subject', 'attendee-mailer-for-event-tickets' ); ?></strong></label><br>
			<input type="text" id="amet-subject" name="subject" class="large-text" value="<?php echo esc_attr( $rule['subject'] ); ?>">
		</p>
		<div class="amet-tags">
			<?php foreach ( MergeTags::groups( $preview_event ) as $group => $tags ) : ?>
				<span class="amet-tags__group"><?php echo esc_html( $group ); ?>:</span>
				<?php foreach ( $tags as $tag ) : ?>
					<button type="button" class="button button-small amet-tag" data-tag="{<?php echo esc_attr( $tag ); ?>}">{<?php echo esc_html( $tag ); ?>}</button>
				<?php endforeach; ?>
			<?php endforeach; ?>
			<p class="description"><?php /* translators: %s: example conditional block. */ printf( esc_html__( 'Wrap optional content in %s to show it only when the tag has a value.', 'attendee-mailer-for-event-tickets' ), '<code>{if:event_venue}…{/if}</code>' ); ?></p>
			<p class="description"><?php /* translators: 1: tag syntax, 2: example tag. */ printf( esc_html__( 'Use %1$s to insert one of the event’s custom fields, for example %2$s. Field names ending in _url or _link are treated as links.', 'attendee-mailer-for-event-tickets' ), '<code>{meta:KEY}</code>', '<code>{meta:zoom_url}</code>' ); ?></p>
		</div>
		<?php
		wp_editor( $rule['body'], 'amet_body', array(
			'textarea_name' => 'amet_body',
			'textarea_rows' => 14,
			'media_buttons' => false,
		) );
		?>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '5. Preview', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<?php if ( 0 === $event_id && $events ) : ?>
			<p>
				<label for="amet-preview-event"><strong><?php esc_html_e( 'Preview and test with', 'attendee-mailer-for-event-tickets' ); ?></strong></label><br>
				<select name="preview_event_id" id="amet-preview-event">
					<?php foreach ( $events as $group => $items ) : ?>
						<optgroup label="<?php echo esc_attr( MessagesPage::group_label( $group ) ); ?>">
							<?php foreach ( $items as $eid => $item ) : ?>
								<option value="<?php echo (int) $eid; ?>" <?php selected( $preview_event, $eid ); ?>><?php echo esc_html( $item[0] ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="description"><?php esc_html_e( 'The preview and test use this event’s details and its first attendee. Nothing is recorded, and the test goes only to you.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php else : ?>
			<input type="hidden" name="preview_event_id" value="<?php echo (int) $preview_event; ?>">
		<?php endif; ?>
		<p><strong><?php esc_html_e( 'Subject:', 'attendee-mailer-for-event-tickets' ); ?></strong> <span id="amet-preview-subject"></span></p>
		<iframe id="amet-preview" class="amet-preview" sandbox="" title="<?php esc_attr_e( 'Email preview', 'attendee-mailer-for-event-tickets' ); ?>"></iframe>
		<p>
			<button type="button" class="button" id="amet-test"><?php esc_html_e( 'Send a test to me', 'attendee-mailer-for-event-tickets' ); ?></button>
			<span id="amet-test-result" aria-live="polite"></span>
		</p>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '6. Save', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $rule['enabled'] ); ?>> <?php echo wp_kses( __( '<strong>On</strong> — send this reminder when it is due', 'attendee-mailer-for-event-tickets' ), array( 'strong' => array() ) ); ?></label></p>
		<p class="amet-actions">
			<button type="submit" class="button button-primary" name="amet_submit" value="save" id="amet-save-reminder"><?php esc_html_e( 'Save reminder', 'attendee-mailer-for-event-tickets' ); ?></button>
			<?php if ( $rule['post_id'] ) : ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_reminder_duplicate&id=' . $rule['post_id'] ), 'amet_reminder_duplicate_' . $rule['post_id'] ) ); ?>"><?php esc_html_e( 'Duplicate', 'attendee-mailer-for-event-tickets' ); ?></a>
				<a class="amet-delete-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_reminder_delete&id=' . $rule['post_id'] ), 'amet_reminder_delete_' . $rule['post_id'] ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this reminder? Its planned sends are cancelled; sent ones stay in History.', 'attendee-mailer-for-event-tickets' ); ?>"><?php esc_html_e( 'Delete', 'attendee-mailer-for-event-tickets' ); ?></a>
			<?php endif; ?>
		</p>
	</section>

	<?php endif; ?>
</form>

<?php if ( $plans ) : ?>
	<h2><?php esc_html_e( 'Sends', 'attendee-mailer-for-event-tickets' ); ?></h2>
	<table class="widefat striped amet-table">
		<thead><tr><th><?php esc_html_e( 'Event', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Send time', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Status', 'attendee-mailer-for-event-tickets' ); ?></th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $plans as $p ) : ?>
			<tr>
				<td><?php echo esc_html( get_the_title( $p->event_id ) ); ?></td>
				<td><?php echo esc_html( amet_local_time( $p->due_at ) ); ?></td>
				<td><?php echo esc_html( Planner::status_label( $p ) ); ?></td>
				<td>
					<?php if ( $p->message_id ) : ?>
						<a href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'message', 'id' => $p->message_id ) ) ); ?>"><?php esc_html_e( 'Delivery log', 'attendee-mailer-for-event-tickets' ); ?></a>
					<?php endif; ?>
					<?php if ( 'planned' === $p->status ) : ?>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_reminder_skip&id=' . $p->id ), 'amet_reminder_skip_' . $p->id ) ); ?>" data-confirm="<?php esc_attr_e( 'Skip this send? It will not go out for this event date.', 'attendee-mailer-for-event-tickets' ); ?>"><?php esc_html_e( 'Skip', 'attendee-mailer-for-event-tickets' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
