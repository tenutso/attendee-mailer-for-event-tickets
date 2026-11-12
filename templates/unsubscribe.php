<?php
/**
 * Unsubscribe page.
 *
 * @var array|null $data
 * @var string     $done        '', 'event' or 'all'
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
	<style>
		body{font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f3f4f6;color:#1f2937;margin:0;padding:48px 16px}
		.box{max-width:480px;margin:0 auto;background:#fff;border-radius:8px;padding:32px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
		h1{font-size:22px;margin:0 0 16px}
		label{display:block;margin:10px 0;cursor:pointer}
		button{margin-top:16px;background:#1f2937;color:#fff;border:0;border-radius:6px;padding:10px 18px;font-size:15px;cursor:pointer}
		.muted{color:#6b7280;font-size:14px}
	</style>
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
					<label><input type="radio" name="scope" value="event" checked> <?php /* translators: %s: event title. */ echo esc_html( sprintf( __( 'Only messages about %s', 'attendee-mailer-for-event-tickets' ), $event_title ) ); ?></label>
				<?php endif; ?>
				<label><input type="radio" name="scope" value="all" <?php checked( ! $event_title ); ?>> <?php /* translators: %s: site name. */ echo esc_html( sprintf( __( 'All event messages from %s', 'attendee-mailer-for-event-tickets' ), $site ) ); ?></label>
				<button type="submit"><?php esc_html_e( 'Unsubscribe', 'attendee-mailer-for-event-tickets' ); ?></button>
			</form>
			<p class="muted"><?php esc_html_e( 'Ticket and order confirmation emails are not affected.', 'attendee-mailer-for-event-tickets' ); ?></p>
		<?php endif; ?>
	</div>
</body>
</html>
