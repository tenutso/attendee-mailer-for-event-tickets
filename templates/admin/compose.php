<?php
/**
 * New / edit message screen.
 *
 * @var int        $event_id
 * @var array      $events    Grouped ticketed posts.
 * @var array|null $resolved  Resolver output for the current filters (or the selection).
 * @var array|null $selection Exact attendee selection (bulk action, or a saved message that has one).
 * @var string     $token     Bulk-action selection token.
 * @var array|null $prefill   Saved or copied message: message_id, status, subject, body, filters, send_at, source.
 * @var array      $filters   Filters to show as ticked.
 */

use AttendeeMailer\Admin\MessagesPage;
use AttendeeMailer\Mail\MergeTags;

defined( 'ABSPATH' ) || exit;

// Included from inside a method, so these variables are local to it.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$labels     = MessagesPage::order_status_labels();
$message_id = (int) ( $prefill['message_id'] ?? 0 );
$status     = $prefill['status'] ?? '';
$send_at    = (int) ( $prefill['send_at'] ?? 0 );
$later      = $send_at > 0;
$when       = $later ? $send_at : amet_now() + HOUR_IN_SECONDS;
?>
<?php if ( 'draft' === $status ) : ?>
	<div class="notice notice-info inline"><p><?php echo wp_kses( __( 'Editing a draft. It will not be sent until you click <strong>Send message</strong>.', 'attendee-mailer-for-event-tickets' ), array( 'strong' => array() ) ); ?></p></div>
<?php elseif ( 'scheduled' === $status ) : ?>
	<div class="notice notice-info inline"><p>
		<?php
		printf(
			/* translators: %s: date and time the message is scheduled for. */
			wp_kses( __( 'Editing a message scheduled for <strong>%s</strong>. Saving keeps it scheduled with your changes; <strong>Save draft</strong> takes it off the schedule.', 'attendee-mailer-for-event-tickets' ), array( 'strong' => array() ) ),
			esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $send_at ) )
		);
		?>
	</p></div>
<?php elseif ( ! empty( $prefill['source'] ) ) : ?>
	<div class="notice notice-info inline"><p>
		<?php
		printf(
			/* translators: 1: subject of the original message, 2: its type. */
			esc_html__( 'Copied from “%1$s” (%2$s). This is a new message; the original is unchanged.', 'attendee-mailer-for-event-tickets' ),
			esc_html( $prefill['source']->subject ),
			esc_html( MessagesPage::type_label( $prefill['source'] ) )
		);
		?>
	</p></div>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="amet-compose" class="amet-compose" data-event="<?php echo (int) $event_id; ?>" data-saved="<?php echo $message_id ? 1 : 0; ?>">
	<?php wp_nonce_field( 'amet_create_message' ); ?>
	<input type="hidden" name="action" value="amet_create_message">
	<input type="hidden" name="selection" value="<?php echo esc_attr( $token ); ?>">
	<input type="hidden" name="message_id" value="<?php echo (int) $message_id; ?>">
	<input type="hidden" name="amet_do" value="" id="amet-do">
	<input type="hidden" name="prev_event_id" value="<?php echo (int) $event_id; ?>">

	<section class="amet-card">
		<h2><?php esc_html_e( '1. Event', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<?php if ( $selection ) : ?>
			<p><strong><?php echo esc_html( get_the_title( $event_id ) ); ?></strong></p>
			<input type="hidden" name="event_id" value="<?php echo (int) $event_id; ?>">
		<?php else : ?>
			<select name="event_id" id="amet-event" class="amet-event-select">
				<option value=""><?php esc_html_e( 'Choose an event…', 'attendee-mailer-for-event-tickets' ); ?></option>
				<?php foreach ( $events as $group => $items ) : ?>
					<optgroup label="<?php echo esc_attr( MessagesPage::group_label( $group ) ); ?>">
						<?php foreach ( $items as $eid => $item ) : ?>
							<option value="<?php echo (int) $eid; ?>" <?php selected( $event_id, $eid ); ?>><?php echo esc_html( $item[0] ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
			<?php if ( ! $events ) : ?>
				<p class="description"><?php esc_html_e( 'No events with tickets or RSVPs were found.', 'attendee-mailer-for-event-tickets' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<?php if ( $event_id && $resolved ) : ?>

	<section class="amet-card">
		<h2><?php esc_html_e( '2. Recipients', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<?php if ( $selection ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: number of attendees. */
					wp_kses( _n( 'Exact selection from the Attendees screen: <strong>%s</strong> attendee. Not going RSVPs in the selection are included.', 'Exact selection from the Attendees screen: <strong>%s</strong> attendees. Not going RSVPs in the selection are included.', count( $selection['ids'] ), 'attendee-mailer-for-event-tickets' ), array( 'strong' => array() ) ),
					(int) count( $selection['ids'] )
				);
				?>
			</p>
		<?php else : ?>
			<div class="amet-filters">
				<?php if ( $resolved['tickets'] ) : ?>
					<fieldset>
						<legend><?php esc_html_e( 'Ticket types', 'attendee-mailer-for-event-tickets' ); ?></legend>
						<?php foreach ( $resolved['tickets'] as $tid => $tname ) : ?>
							<label><input type="checkbox" name="filters[tickets][]" value="<?php echo (int) $tid; ?>" <?php checked( in_array( (int) $tid, $filters['tickets'], true ) ); ?>> <?php echo esc_html( $tname ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Leave all unticked to include every ticket and RSVP.', 'attendee-mailer-for-event-tickets' ); ?></p>
					</fieldset>
				<?php endif; ?>
				<?php if ( $resolved['has_rsvp'] ) : ?>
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
				<?php if ( $resolved['status_counts'] ) : ?>
					<fieldset>
						<legend><?php esc_html_e( 'Order status', 'attendee-mailer-for-event-tickets' ); ?></legend>
						<input type="hidden" name="filters[statuses_shown]" value="1">
						<?php foreach ( $resolved['status_counts'] as $slug => $n ) : ?>
							<label><input type="checkbox" name="filters[statuses][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $filters['statuses'], true ) ); ?>> <?php echo esc_html( $labels[ $slug ] ?? ucfirst( $slug ) ); ?> (<?php echo (int) $n; ?>)</label>
						<?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<p class="amet-summary" id="amet-summary" aria-live="polite"></p>
		<p><button type="button" class="button" id="amet-show-recipients"><?php esc_html_e( 'Show recipients', 'attendee-mailer-for-event-tickets' ); ?></button></p>
		<div id="amet-recipient-list" hidden></div>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '3. Message', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<p>
			<label for="amet-subject"><strong><?php esc_html_e( 'Subject', 'attendee-mailer-for-event-tickets' ); ?></strong></label><br>
			<input type="text" id="amet-subject" name="subject" class="large-text" required value="<?php echo esc_attr( $prefill['subject'] ?? '' ); ?>">
		</p>
		<div class="amet-tags">
			<?php foreach ( MergeTags::groups( $event_id ) as $group => $tags ) : ?>
				<span class="amet-tags__group"><?php echo esc_html( $group ); ?>:</span>
				<?php foreach ( $tags as $tag ) : ?>
					<button type="button" class="button button-small amet-tag" data-tag="{<?php echo esc_attr( $tag ); ?>}">{<?php echo esc_html( $tag ); ?>}</button>
				<?php endforeach; ?>
			<?php endforeach; ?>
			<p class="description">
				<?php
				printf(
					/* translators: 1: example conditional block, 2: tag name suffix. */
					esc_html__( 'Wrap optional content in %1$s to show it only when the tag has a value. Links: use a tag ending in %2$s as the URL.', 'attendee-mailer-for-event-tickets' ),
					'<code>{if:event_venue}…{/if}</code>',
					'<code>_link</code>'
				);
				?>
			</p>
			<p class="description"><?php /* translators: 1: tag syntax, 2: example tag. */ printf( esc_html__( 'Use %1$s to insert one of the event’s custom fields, for example %2$s. Field names ending in _url or _link are treated as links.', 'attendee-mailer-for-event-tickets' ), '<code>{meta:KEY}</code>', '<code>{meta:zoom_url}</code>' ); ?></p>
		</div>
		<?php
		wp_editor( $prefill['body'] ?? '', 'amet_body', array(
			'textarea_name' => 'amet_body',
			'textarea_rows' => 14,
			'media_buttons' => false,
		) );
		?>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '4. Preview', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<p><strong><?php esc_html_e( 'Subject:', 'attendee-mailer-for-event-tickets' ); ?></strong> <span id="amet-preview-subject"></span></p>
		<iframe id="amet-preview" class="amet-preview" sandbox="" title="<?php esc_attr_e( 'Email preview', 'attendee-mailer-for-event-tickets' ); ?>"></iframe>
		<p>
			<button type="button" class="button" id="amet-test"><?php esc_html_e( 'Send a test to me', 'attendee-mailer-for-event-tickets' ); ?></button>
			<span id="amet-test-result" aria-live="polite"></span>
		</p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: the current user's email address. */
				esc_html__( 'The preview and test use the first recipient’s details. Tests go to %s, have “[Test]” in the subject and are not recorded in history.', 'attendee-mailer-for-event-tickets' ),
				esc_html( wp_get_current_user()->user_email )
			);
			?>
		</p>
	</section>

	<section class="amet-card">
		<h2><?php esc_html_e( '5. Send', 'attendee-mailer-for-event-tickets' ); ?></h2>
		<label><input type="radio" name="send_mode" value="now" <?php checked( ! $later ); ?>> <?php esc_html_e( 'Send now', 'attendee-mailer-for-event-tickets' ); ?></label><br>
		<label><input type="radio" name="send_mode" value="later" <?php checked( $later ); ?>> <?php esc_html_e( 'Schedule for later', 'attendee-mailer-for-event-tickets' ); ?></label>
		<span class="amet-schedule">
			<input type="date" name="send_date" value="<?php echo esc_attr( wp_date( 'Y-m-d', $when ) ); ?>">
			<input type="time" name="send_time" value="<?php echo esc_attr( wp_date( 'H:i', $when ) ); ?>">
			<span class="description"><?php echo esc_html( wp_timezone_string() ); ?></span>
		</span>
		<p class="description"><?php esc_html_e( 'Recipients are worked out when sending starts, so a scheduled message also reaches people who register after scheduling.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php if ( defined( 'AMET_MAIL_CAPTURE' ) && AMET_MAIL_CAPTURE ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				if ( \AttendeeMailer\Mail\Mailer::capture_allowlist() ) {
					/* translators: %s: comma-separated email addresses. */
					printf( esc_html__( 'Capture mode is on: emails are written to files, not delivered, except to %s.', 'attendee-mailer-for-event-tickets' ), esc_html( implode( ', ', \AttendeeMailer\Mail\Mailer::capture_allowlist() ) ) );
				} else {
					esc_html_e( 'Capture mode is on: emails are written to files, not delivered.', 'attendee-mailer-for-event-tickets' );
				}
				?>
			</p></div>
		<?php endif; ?>
		<p class="amet-actions">
			<button type="submit" class="button button-primary" name="amet_submit" value="send" id="amet-send"><?php echo 'scheduled' === $status ? esc_html__( 'Save scheduled message', 'attendee-mailer-for-event-tickets' ) : esc_html__( 'Send message', 'attendee-mailer-for-event-tickets' ); ?></button>
			<button type="submit" class="button" name="amet_submit" value="draft" id="amet-save-draft" formnovalidate><?php esc_html_e( 'Save draft', 'attendee-mailer-for-event-tickets' ); ?></button>
			<?php if ( 'draft' === $status ) : ?>
				<a class="amet-delete-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_delete_draft&id=' . $message_id ), 'amet_delete_draft_' . $message_id ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this draft?', 'attendee-mailer-for-event-tickets' ); ?>"><?php esc_html_e( 'Delete draft', 'attendee-mailer-for-event-tickets' ); ?></a>
			<?php endif; ?>
		</p>
	</section>

	<?php elseif ( $message_id ) : ?>
		<p class="amet-actions">
			<button type="submit" class="button" name="amet_submit" value="draft" id="amet-save-draft" formnovalidate><?php esc_html_e( 'Save draft', 'attendee-mailer-for-event-tickets' ); ?></button>
		</p>
	<?php endif; ?>
</form>
