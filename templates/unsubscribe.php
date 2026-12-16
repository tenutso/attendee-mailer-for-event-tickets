<?php
/**
 * Unsubscribe page.
 *
 * @var array|null $data
 * @var string     $done        '', 'reminders', 'event' or 'all'
 * @var bool       $reminder    The link came from an automatic reminder.
 * @var string     $event_title
 * @var string     $email
 * @var string     $token
 * @var bool       $expired
 */

defined( 'ABSPATH' ) || exit;

// Included from inside a method, so these variables are local to it.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$site = get_bloginfo( 'name' );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php /* translators: %s: site name. */ echo esc_html( sprintf( __( 'Email preferences – %s', 'attendee-mailer-for-event-tickets' ), $site ) ); ?></title>
	<?php wp_print_styles( 'amet-unsubscribe' ); ?>
</head>
<body>
	<div class="box">
		<?php if ( ! $data ) : ?>
			<h1><?php esc_html_e( 'This link is not valid', 'attendee-mailer-for-event-tickets' ); ?></h1>
			<p><?php /* translators: %s: site name. */ echo esc_html( sprintf( __( 'The unsubscribe link may be incomplete. Please copy the full link from the email, or contact %s.', 'attendee-mailer-for-event-tickets' ), $site ) ); ?></p>
		<?php elseif ( $done ) : ?>
			<h1><?php esc_html_e( 'You have been unsubscribed', 'attendee-mailer-for-event-tickets' ); ?></h1>
			<p>
				<?php if ( 'all' === $done ) : ?>
					<?php /* translators: 1: email address, 2: site name. */ printf( esc_html__( '%1$s will no longer receive event messages from %2$s.', 'attendee-mailer-for-event-tickets' ), '<strong>' . esc_html( $email ) . '</strong>', esc_html( $site ) ); ?>
				<?php elseif ( 'reminders' === $done ) : ?>
					<?php /* translators: 1: email address, 2: event title. */ printf( esc_html__( '%1$s will no longer receive automatic reminders about %2$s. Other messages about it still arrive.', 'attendee-mailer-for-event-tickets' ), '<strong>' . esc_html( $email ) . '</strong>', esc_html( $event_title ) ); ?>
				<?php else : ?>
					<?php /* translators: 1: email address, 2: event title. */ printf( esc_html__( '%1$s will no longer receive messages about %2$s.', 'attendee-mailer-for-event-tickets' ), '<strong>' . esc_html( $email ) . '</strong>', esc_html( $event_title ) ); ?>
				<?php endif; ?>
			</p>
			<p class="muted"><?php esc_html_e( 'Ticket and order confirmation emails are not affected.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php else : ?>
			<h1><?php esc_html_e( 'Unsubscribe', 'attendee-mailer-for-event-tickets' ); ?></h1>
			<p><?php /* translators: %s: email address. */ printf( esc_html__( 'Stop event messages to %s:', 'attendee-mailer-for-event-tickets' ), '<strong>' . esc_html( $email ) . '</strong>' ); ?></p>
			<?php if ( ! empty( $expired ) ) : ?>
				<p class="muted"><?php esc_html_e( 'This page had expired. Please confirm again.', 'attendee-mailer-for-event-tickets' ); ?></p>
			<?php endif; ?>
			<form method="post">
				<?php wp_nonce_field( 'amet_unsub_' . md5( $token ), 'amet_unsub_nonce', false ); ?>
				<?php if ( $event_title ) : ?>
					<label><input type="radio" name="scope" value="reminders" <?php checked( ! empty( $reminder ) ); ?>> <?php /* translators: %s: event title. */ echo esc_html( sprintf( __( 'Only automatic reminders about %s', 'attendee-mailer-for-event-tickets' ), $event_title ) ); ?></label>
					<label><input type="radio" name="scope" value="event" <?php checked( empty( $reminder ) ); ?>> <?php /* translators: %s: event title. */ echo esc_html( sprintf( __( 'All messages about %s', 'attendee-mailer-for-event-tickets' ), $event_title ) ); ?></label>
				<?php endif; ?>
				<label><input type="radio" name="scope" value="all" <?php checked( ! $event_title ); ?>> <?php /* translators: %s: site name. */ echo esc_html( sprintf( __( 'All event messages from %s', 'attendee-mailer-for-event-tickets' ), $site ) ); ?></label>
				<button type="submit"><?php esc_html_e( 'Unsubscribe', 'attendee-mailer-for-event-tickets' ); ?></button>
			</form>
			<p class="muted"><?php esc_html_e( 'Ticket and order confirmation emails are not affected.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php endif; ?>
	</div>
</body>
</html>
