<?php
/**
 * Single message: progress, actions and delivery log.
 *
 * @var object $msg
 * @var string $status Log filter.
 * @var int    $paged
 * @var array  $rows
 * @var int    $total
 */

use AttendeeMailer\Admin\MessagesPage;

defined( 'ABSPATH' ) || exit;

// Included from inside a method, so these variables are local to it.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$base    = array( 'tab' => 'message', 'id' => $msg->id );
$done    = (int) $msg->sent + (int) $msg->failed + (int) $msg->skipped;
$percent = $msg->total ? (int) floor( 100 * $done / $msg->total ) : ( 'completed' === $msg->status ? 100 : 0 );
$active  = in_array( $msg->status, array( 'scheduled', 'preparing', 'sending' ), true );
$filters = array(
	''          => __( 'All', 'attendee-mailer-for-event-tickets' ),
	'sent'      => __( 'Sent', 'attendee-mailer-for-event-tickets' ),
	'queued'    => __( 'Waiting', 'attendee-mailer-for-event-tickets' ),
	'failed'    => __( 'Failed', 'attendee-mailer-for-event-tickets' ),
	'skipped'   => __( 'Skipped', 'attendee-mailer-for-event-tickets' ),
	'opted_out' => __( 'Opted out', 'attendee-mailer-for-event-tickets' ),
);
?>
<p><a href="<?php echo esc_url( amet_admin_url() ); ?>"><?php esc_html_e( '&larr; Attendee Messages', 'attendee-mailer-for-event-tickets' ); ?></a></p>
<h1><?php echo esc_html( $msg->subject ); ?></h1>
<?php
$notice = sanitize_key( $_GET['amet_notice'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
if ( 'cancelled' === $notice ) {
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Message cancelled. Unsent emails will not be sent.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
} elseif ( 'resent' === $notice ) {
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Failed emails were queued again.', 'attendee-mailer-for-event-tickets' ) . '</p></div>';
}
?>
<div class="amet-card amet-message" id="amet-message" data-id="<?php echo (int) $msg->id; ?>" data-active="<?php echo $active ? 1 : 0; ?>">
	<p class="amet-meta">
		<?php echo esc_html( MessagesPage::type_label( $msg ) ); ?> ·
		<a href="<?php echo esc_url( get_edit_post_link( $msg->event_id ) ); ?>"><?php echo esc_html( get_the_title( $msg->event_id ) ); ?></a> ·
		<span id="amet-status"><?php echo MessagesPage::status_badge( $msg->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span> ·
		<?php
		if ( 'draft' === $msg->status ) {
			/* translators: %s: date and time. */
			printf( esc_html__( 'Saved %s', 'attendee-mailer-for-event-tickets' ), esc_html( amet_local_time( $msg->created_at ) ) );
		} elseif ( 'scheduled' === $msg->status ) {
			/* translators: %s: date and time. */
			printf( esc_html__( 'Scheduled for %s', 'attendee-mailer-for-event-tickets' ), esc_html( amet_local_time( $msg->scheduled_at ) ) );
		} else {
			/* translators: %s: date and time. */
			printf( esc_html__( 'Started %s', 'attendee-mailer-for-event-tickets' ), esc_html( amet_local_time( $msg->started_at ) ) );
		}
		$amet_user = $msg->created_by ? get_userdata( $msg->created_by ) : null;
		if ( $amet_user ) {
			/* translators: %s: user display name. */
			echo ' · ' . sprintf( esc_html__( 'by %s', 'attendee-mailer-for-event-tickets' ), esc_html( $amet_user->display_name ) );
		}
		?>
	</p>
	<div class="amet-counters">
		<div><strong data-count="sent"><?php echo (int) $msg->sent; ?></strong><span><?php esc_html_e( 'Sent', 'attendee-mailer-for-event-tickets' ); ?></span></div>
		<div><strong data-count="waiting"><?php echo (int) $msg->waiting; ?></strong><span><?php esc_html_e( 'Waiting', 'attendee-mailer-for-event-tickets' ); ?></span></div>
		<div><strong data-count="failed"><?php echo (int) $msg->failed; ?></strong><span><?php esc_html_e( 'Failed', 'attendee-mailer-for-event-tickets' ); ?></span></div>
		<div><strong data-count="skipped"><?php echo (int) $msg->skipped; ?></strong><span><?php esc_html_e( 'Skipped', 'attendee-mailer-for-event-tickets' ); ?></span></div>
		<div><strong data-count="total"><?php echo (int) $msg->total; ?></strong><span><?php esc_html_e( 'Total', 'attendee-mailer-for-event-tickets' ); ?></span></div>
	</div>
	<div class="amet-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $percent; ?>"><span style="width:<?php echo (int) $percent; ?>%"></span></div>
	<p class="amet-actions">
		<?php if ( in_array( $msg->status, array( 'draft', 'scheduled' ), true ) ) : ?>
			<a class="button button-primary" href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'new', 'message_id' => $msg->id ) ) ); ?>"><?php echo 'draft' === $msg->status ? esc_html__( 'Edit draft', 'attendee-mailer-for-event-tickets' ) : esc_html__( 'Edit message', 'attendee-mailer-for-event-tickets' ); ?></a>
		<?php endif; ?>
		<a class="button" href="<?php echo esc_url( amet_admin_url( array( 'tab' => 'new', 'duplicate' => $msg->id ) ) ); ?>"><?php esc_html_e( 'Use as new message', 'attendee-mailer-for-event-tickets' ); ?></a>
		<?php if ( 'draft' === $msg->status ) : ?>
			<a class="button amet-confirm" data-confirm="<?php esc_attr_e( 'Delete this draft?', 'attendee-mailer-for-event-tickets' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_delete_draft&id=' . $msg->id ), 'amet_delete_draft_' . $msg->id ) ); ?>"><?php esc_html_e( 'Delete draft', 'attendee-mailer-for-event-tickets' ); ?></a>
		<?php endif; ?>
		<?php if ( $active ) : ?>
			<a class="button amet-confirm" data-confirm="<?php esc_attr_e( 'Cancel this message? Emails already sent are not affected.', 'attendee-mailer-for-event-tickets' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_cancel&id=' . $msg->id ), 'amet_cancel_' . $msg->id ) ); ?>"><?php esc_html_e( 'Cancel message', 'attendee-mailer-for-event-tickets' ); ?></a>
		<?php endif; ?>
		<?php if ( (int) $msg->failed > 0 && 'scheduled' !== $msg->status ) : ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_resend&id=' . $msg->id ), 'amet_resend_' . $msg->id ) ); ?>"><?php esc_html_e( 'Resend failed emails', 'attendee-mailer-for-event-tickets' ); ?></a>
		<?php endif; ?>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amet_export&id=' . $msg->id ), 'amet_export_' . $msg->id ) ); ?>"><?php esc_html_e( 'Export CSV', 'attendee-mailer-for-event-tickets' ); ?></a>
		<?php if ( $active ) : ?>
			<span class="description"><?php esc_html_e( 'Sending continues in the background. While this page is open it also keeps sending.', 'attendee-mailer-for-event-tickets' ); ?></span>
		<?php endif; ?>
	</p>
	<details>
		<summary><?php esc_html_e( 'Message content', 'attendee-mailer-for-event-tickets' ); ?></summary>
		<div class="amet-body-preview"><?php echo wp_kses_post( wpautop( $msg->body ) ); ?></div>
	</details>
</div>

<h2><?php esc_html_e( 'Delivery log', 'attendee-mailer-for-event-tickets' ); ?></h2>
<ul class="subsubsub">
	<?php
	$links = array();
	foreach ( $filters as $k => $label ) {
		$links[] = sprintf( '<li><a href="%s" class="%s">%s</a></li>', esc_url( amet_admin_url( array_merge( $base, array( 'status' => $k ) ) ) ), $k === $status ? 'current' : '', esc_html( $label ) );
	}
	echo implode( ' | ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput
	?>
</ul>
<table class="widefat striped amet-table">
	<thead><tr><th><?php esc_html_e( 'Email', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Name', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Tickets', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Status', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Attempts', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Error', 'attendee-mailer-for-event-tickets' ); ?></th><th><?php esc_html_e( 'Sent', 'attendee-mailer-for-event-tickets' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $rows ) : ?>
		<tr><td colspan="7"><?php echo in_array( $msg->status, array( 'draft', 'scheduled' ), true ) ? esc_html__( 'Recipients are worked out when sending starts.', 'attendee-mailer-for-event-tickets' ) : esc_html__( 'No recipients in this view.', 'attendee-mailer-for-event-tickets' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $rows as $r ) : ?>
		<tr>
			<td><?php echo esc_html( $r->email ?: __( '(erased)', 'attendee-mailer-for-event-tickets' ) ); ?></td>
			<td><?php echo esc_html( $r->name ); ?></td>
			<td><?php echo esc_html( $r->ticket_names ); ?><?php echo $r->ticket_count > 1 ? ' (' . (int) $r->ticket_count . ')' : ''; ?></td>
			<td><?php echo MessagesPage::status_badge( $r->status, $r->skip_reason ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
			<td><?php echo (int) $r->attempts; ?></td>
			<td><?php echo esc_html( $r->last_error ); ?><?php echo 'queued' === $r->status && $r->next_attempt_at ? '<br><small>' . esc_html( sprintf( /* translators: %s: time. */ __( 'Retry at %s', 'attendee-mailer-for-event-tickets' ), amet_local_time( $r->next_attempt_at, get_option( 'time_format' ) ) ) ) . '</small>' : ''; ?></td>
			<td><?php echo esc_html( amet_local_time( $r->sent_at ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php MessagesPage::pagination( $total, 100, $paged ); ?>
