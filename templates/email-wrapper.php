<?php
/**
 * HTML email layout.
 *
 * To change it, copy this file to yourtheme/attendee-mailer/email-wrapper.php (a child theme's copy wins).
 * Keep $content unescaped: it is the rendered message, with merge tag values already escaped.
 * The amet_email_template filter can point to another file; amet_email_html filters the finished HTML.
 *
 * @var string $content Rendered body (merge tags already applied, links styled).
 * @var string $subject
 * @var array  $brand   logo_url, logo_width, accent ('' when not set), link (accent darkened if needed to read on white),
 *                      button (background), accent_text (text on button), site_name, home_url.
 */

defined( 'ABSPATH' ) || exit;

// Included from inside a method, so these variables are local to it.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?><!doctype html>
<html>
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $subject ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;">
		<tr>
			<td align="center" style="padding:24px 12px;">
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:6px;<?php echo ! empty( $brand['accent'] ) ? 'border-top:4px solid ' . esc_attr( $brand['accent'] ) . ';' : ''; ?>">
					<?php if ( ! empty( $brand['logo_url'] ) ) : ?>
						<tr>
							<td align="center" style="padding:28px 32px 0;">
								<a href="<?php echo esc_url( $brand['home_url'] ); ?>" style="text-decoration:none;"><img src="<?php echo esc_url( $brand['logo_url'] ); ?>" width="<?php echo (int) $brand['logo_width']; ?>" alt="<?php echo esc_attr( $brand['site_name'] ); ?>" style="display:block;width:<?php echo (int) $brand['logo_width']; ?>px;max-width:100%;height:auto;border:0;"></a>
							</td>
						</tr>
					<?php endif; ?>
					<tr>
						<td style="padding:28px 32px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;">
							<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- merge values are escaped by MergeTags::render(). ?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
