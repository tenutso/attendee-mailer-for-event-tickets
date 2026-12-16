<?php
/**
 * Builds and sends one attendee email through wp_mail().
 */

namespace AttendeeMailer\Mail;

use AttendeeMailer\Optout\Tokens;

defined( 'ABSPATH' ) || exit;

class Mailer {

	/**
	 * Render subject, HTML and plain text for one recipient.
	 *
	 * @param string $subject_tpl Subject with merge tags.
	 * @param string $body_tpl    Body with merge tags.
	 * @param array  $values      Tag values from MergeTags::values().
	 * @param int    $event_id    Event whose custom fields fill {meta:KEY} tags (0: they stay empty).
	 * @param array  $options     service (bool): a service reminder, which always gets a short opt-out note.
	 * @return array{subject:string,html:string,text:string}
	 */
	public static function build( $subject_tpl, $body_tpl, $values, $event_id = 0, $options = array() ) {
		$values = MergeTags::add_meta( $values, $subject_tpl . ' ' . $body_tpl, (int) $event_id );
		$body   = wpautop( (string) $body_tpl );
		if ( ! empty( $options['service'] ) && false === strpos( $body_tpl, 'unsubscribe_link' ) ) {
			// Service reminders reach people who unsubscribed from general messages, so always say how to stop them.
			$note  = __( 'You are getting this reminder because you registered for {event_title}.', 'attendee-mailer-for-event-tickets' );
			$note .= ' <a href="{unsubscribe_link}">' . __( 'Stop reminders for this event', 'attendee-mailer-for-event-tickets' ) . '</a>.';
			$body .= '<div class="amet-footer" style="margin-top:28px;padding-top:12px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;"><p>' . $note . '</p></div>';
		} elseif ( amet_option( 'footer_enabled' ) && false === strpos( $body_tpl, 'unsubscribe_link' ) ) {
			$body .= '<div class="amet-footer" style="margin-top:28px;padding-top:12px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">' . wpautop( (string) amet_option( 'footer_text' ) ) . '</div>';
		}
		$content = MergeTags::render( $body, $values, 'html' );
		$subject = MergeTags::render( $subject_tpl, $values, 'text' );
		$text    = self::to_text( $content );
		$brand   = self::brand();
		$content = self::style_links( $content, $brand );

		ob_start();
		include self::template_path();
		$html = (string) apply_filters( 'amet_email_html', ob_get_clean(), $content, $values );

		return array(
			'subject' => $subject,
			'html'    => $html,
			'text'    => $text,
		);
	}

	/**
	 * The email layout: the theme's attendee-mailer/email-wrapper.php (child theme first) when there is one,
	 * otherwise the plugin's own.
	 */
	public static function template_path() {
		$default = AMET_DIR . 'templates/email-wrapper.php';
		$path    = locate_template( array( 'attendee-mailer/email-wrapper.php' ) );
		$path    = (string) apply_filters( 'amet_email_template', $path ? $path : $default );
		return is_readable( $path ) ? $path : $default;
	}

	/**
	 * Branding from Messaging Settings → Email design, for the layout.
	 *
	 * @return array{logo_url:string,logo_width:int,accent:string,link:string,accent_text:string,button:string,site_name:string,home_url:string}
	 */
	public static function brand() {
		$logo   = (int) amet_option( 'logo_id' );
		$url    = $logo ? wp_get_attachment_image_url( $logo, 'full' ) : '';
		$accent = (string) sanitize_hex_color( (string) amet_option( 'accent_color' ) );
		$button = $accent ? $accent : '#2271b1';
		return array(
			'logo_url'    => $url ? $url : '',
			'logo_width'  => max( 40, min( 600, (int) amet_option( 'logo_width' ) ) ),
			'accent'      => $accent,
			'link'        => $accent ? self::readable_on_white( $accent ) : '',
			'button'      => $button,
			'accent_text' => self::text_on( $button ),
			'site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'home_url'    => home_url( '/' ),
		);
	}

	/**
	 * RGB channels (0–255) of a #rgb or #rrggbb colour; null when it isn't one.
	 */
	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return null;
		}
		return array_map( 'hexdec', str_split( $hex, 2 ) );
	}

	/**
	 * WCAG relative luminance of RGB channels.
	 */
	private static function luminance( $rgb ) {
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c    = $rgb[ $i ] / 255;
			$lum += $w * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		return $lum;
	}

	/**
	 * White or near-black, whichever reads better on the given background colour.
	 */
	public static function text_on( $hex ) {
		$rgb = self::rgb( $hex );
		if ( ! $rgb ) {
			return '#ffffff';
		}
		$lum = self::luminance( $rgb );
		// Contrast against white is 1.05/(L+0.05); against #111827 (L≈0.0123) it is (L+0.05)/0.0623.
		return ( 1.05 / ( $lum + 0.05 ) ) >= ( ( $lum + 0.05 ) / 0.0623 ) ? '#ffffff' : '#111827';
	}

	/**
	 * The colour itself when link text in it is readable on white (WCAG 4.5:1); otherwise the nearest darker shade that is.
	 */
	public static function readable_on_white( $hex ) {
		$rgb = self::rgb( $hex );
		if ( ! $rgb ) {
			return '';
		}
		for ( $i = 0; $i < 40 && 1.05 / ( self::luminance( $rgb ) + 0.05 ) < 4.5; $i++ ) {
			$rgb = array_map(
				function ( $c ) {
					return (int) floor( $c * 0.92 );
				},
				$rgb
			);
		}
		return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
	}

	/**
	 * Inline the accent colour on links and the button look on links with the amet-button class.
	 * Styles already on a link win, because they come after ours.
	 */
	public static function style_links( $html, $brand ) {
		if ( false === stripos( $html, '<a' ) ) {
			return $html;
		}
		$p = new \WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag( 'a' ) ) {
			$own = trim( (string) $p->get_attribute( 'style' ) );
			if ( $p->has_class( 'amet-button' ) ) {
				$p->set_attribute( 'style', 'display:inline-block;padding:10px 22px;border-radius:4px;background:' . $brand['button'] . ';color:' . $brand['accent_text'] . ';font-weight:600;text-decoration:none;' . $own );
			} elseif ( $brand['link'] && '' === $own ) {
				$p->set_attribute( 'style', 'color:' . $brand['link'] . ';' );
			}
		}
		return $p->get_updated_html();
	}

	public static function to_text( $html ) {
		$text = preg_replace_callback( '/<a\s[^>]*href=("|\')(.*?)\1[^>]*>(.*?)<\/a>/is', function ( $m ) {
			$label = trim( wp_strip_all_tags( $m[3] ) );
			$url   = html_entity_decode( $m[2] );
			return $label && $label !== $url ? "$label ($url)" : $url;
		}, $html );
		$text = preg_replace( '/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)[^>]*>/i', "\n", $text );
		$text = preg_replace( '/<li[^>]*>/i', '- ', $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Send a built email.
	 *
	 * @param array $email   Output of build().
	 * @param array $context event_id, message_id (0 for tests).
	 * @return true|\WP_Error
	 */
	public static function send( $to, $email, $context = array() ) {
		$event_id   = (int) ( $context['event_id'] ?? 0 );
		$message_id = (int) ( $context['message_id'] ?? 0 );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$from    = sanitize_email( (string) amet_option( 'from_email' ) );
		$name    = (string) amet_option( 'from_name' );
		if ( $from ) {
			$headers[] = 'From: ' . ( $name ? '"' . str_replace( '"', '', $name ) . '" ' : '' ) . '<' . $from . '>';
		}
		if ( amet_option( 'reply_to' ) ) {
			$headers[] = 'Reply-To: ' . sanitize_email( amet_option( 'reply_to' ) );
		}
		if ( self::use_list_unsubscribe() ) {
			$headers[] = 'List-Unsubscribe: <' . Tokens::one_click_url( $to, $event_id, $message_id ) . '>';
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		$headers = (array) apply_filters( 'amet_email_headers', $headers, $to, $context );

		$error    = null;
		$on_fail  = function ( $e ) use ( &$error ) {
			$error = $e;
		};
		$alt      = function ( $phpmailer ) use ( $email ) {
			$phpmailer->AltBody = $email['text']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		};
		$set_name = function () use ( $name ) {
			return $name;
		};
		$capture  = function ( $return, $atts ) use ( $email ) {
			// Respect an earlier short-circuit, e.g. a test forcing a failure.
			return null !== $return ? $return : self::capture( $atts, $email['text'] );
		};

		add_action( 'wp_mail_failed', $on_fail );
		add_action( 'phpmailer_init', $alt );
		if ( $name && ! $from ) {
			add_filter( 'wp_mail_from_name', $set_name, 99 );
		}
		if ( self::captures( $to ) ) {
			add_filter( 'pre_wp_mail', $capture, PHP_INT_MAX, 2 );
		}

		$ok = wp_mail( $to, $email['subject'], $email['html'], $headers );

		remove_action( 'wp_mail_failed', $on_fail );
		remove_action( 'phpmailer_init', $alt );
		remove_filter( 'wp_mail_from_name', $set_name, 99 );
		remove_filter( 'pre_wp_mail', $capture, PHP_INT_MAX );

		if ( $ok ) {
			return true;
		}
		return $error instanceof \WP_Error ? $error : new \WP_Error( 'amet_mail_failed', __( 'wp_mail() returned false.', 'attendee-mailer-for-event-tickets' ) );
	}

	public static function capture_mode() {
		return defined( 'AMET_MAIL_CAPTURE' ) && AMET_MAIL_CAPTURE;
	}

	/**
	 * Addresses still delivered in capture mode, from AMET_CAPTURE_ALLOW (comma separated).
	 *
	 * @return string[] Lowercased addresses.
	 */
	public static function capture_allowlist() {
		if ( ! defined( 'AMET_CAPTURE_ALLOW' ) ) {
			return array();
		}
		return array_values( array_filter( array_map( function ( $e ) {
			return strtolower( trim( $e ) );
		}, explode( ',', (string) AMET_CAPTURE_ALLOW ) ), 'is_email' ) );
	}

	/**
	 * Whether an email to this address is captured instead of delivered.
	 */
	public static function captures( $to ) {
		return self::capture_mode() && ! in_array( strtolower( trim( (string) $to ) ), self::capture_allowlist(), true );
	}

	/**
	 * Where captured emails go. Set AMET_CAPTURE_DIR to a folder outside the web root
	 * where possible; the default is an unguessable folder in uploads, because some
	 * web servers (nginx) ignore .htaccess and the files hold attendee details.
	 */
	public static function capture_dir() {
		if ( defined( 'AMET_CAPTURE_DIR' ) ) {
			return untrailingslashit( AMET_CAPTURE_DIR );
		}
		$key = get_option( 'amet_capture_key' );
		if ( ! $key ) {
			$key = wp_generate_password( 20, false );
			update_option( 'amet_capture_key', $key, false );
		}
		return trailingslashit( wp_upload_dir()['basedir'] ) . 'attendee-mailer-capture-' . $key;
	}

	/**
	 * Capture mode: write the email to capture_dir() instead of sending it.
	 */
	private static function capture( $atts, $text ) {
		$dir = self::capture_dir();
		if ( ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return false;
			}
			// Belt and braces for Apache; the folder name itself is the protection elsewhere.
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$to       = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : $atts['to'];
		$boundary = 'amet-' . wp_generate_password( 16, false );
		$eml      = 'To: ' . $to . "\r\n"
			. 'Subject: ' . $atts['subject'] . "\r\n"
			. 'Date: ' . gmdate( 'r' ) . "\r\n"
			. implode( "\r\n", array_filter( (array) $atts['headers'], function ( $h ) {
				return 0 !== stripos( $h, 'Content-Type' );
			} ) ) . "\r\n"
			. "MIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n"
			. "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $text . "\r\n"
			. "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . $atts['message'] . "\r\n"
			. "--$boundary--\r\n";
		$file     = sprintf( '%s/%s-%s.eml', $dir, gmdate( 'Ymd-His' ), substr( md5( $to . microtime() ), 0, 8 ) );
		return false !== file_put_contents( $file, $eml ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * WP Mail SMTP mailer slug ('mail', 'smtp', 'sendgrid', …) or null when the plugin is absent.
	 */
	public static function smtp_mailer() {
		if ( ! class_exists( '\WPMailSMTP\Options' ) ) {
			return null;
		}
		return (string) \WPMailSMTP\Options::init()->get( 'mail', 'mailer' );
	}

	public static function smtp_forces_from( $key = 'from_email_force' ) {
		return class_exists( '\WPMailSMTP\Options' ) && (bool) \WPMailSMTP\Options::init()->get( 'mail', $key );
	}

	private static function use_list_unsubscribe() {
		$mode = amet_option( 'list_unsubscribe' );
		if ( 'always' === $mode ) {
			return true;
		}
		if ( 'never' === $mode ) {
			return false;
		}
		$mailer = self::smtp_mailer();
		return null !== $mailer && 'mail' !== $mailer;
	}
}
