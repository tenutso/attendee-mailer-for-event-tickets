<?php
/**
 * HTML email layout. Change with the amet_email_html filter.
 *
 * @var string $content Rendered body (merge tags already applied).
 * @var string $subject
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
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:6px;">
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
