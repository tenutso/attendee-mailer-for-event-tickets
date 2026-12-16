<?php
/**
 * Events → Messaging Settings: sender, sending speed, unsubscribe footer, the reminders master switch and data options.
 */

namespace AttendeeMailer;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION = 'amet_settings';

	private static $cache = null;

	public static function fields() {
		$fields = array(
			'sender'      => array(
				'title'  => __( 'Sender', 'attendee-mailer-for-event-tickets' ),
				'fields' => array(
					'from_name'  => array( 'label' => __( 'From name', 'attendee-mailer-for-event-tickets' ), 'type' => 'text', 'help' => __( 'Leave empty to keep the site or SMTP plugin default.', 'attendee-mailer-for-event-tickets' ) ),
					'from_email' => array( 'label' => __( 'From email', 'attendee-mailer-for-event-tickets' ), 'type' => 'email', 'help' => __( 'Use an address on this site’s own domain. Leave empty to keep the site or SMTP plugin default.', 'attendee-mailer-for-event-tickets' ) ),
					'reply_to'   => array( 'label' => __( 'Reply-To', 'attendee-mailer-for-event-tickets' ), 'type' => 'email' ),
				),
			),
			'sending'     => array(
				'title'  => __( 'Sending', 'attendee-mailer-for-event-tickets' ),
				'fields' => array(
					'rate'        => array( 'label' => __( 'Emails per minute', 'attendee-mailer-for-event-tickets' ), 'type' => 'number', 'default' => 30, 'min' => 1, 'max' => 1000, 'help' => __( 'Keep this below your host’s or mail provider’s limit.', 'attendee-mailer-for-event-tickets' ) ),
					'batch'       => array( 'label' => __( 'Batch size', 'attendee-mailer-for-event-tickets' ), 'type' => 'number', 'default' => 20, 'min' => 1, 'max' => 500 ),
					'attempts'    => array( 'label' => __( 'Attempts per email', 'attendee-mailer-for-event-tickets' ), 'type' => 'number', 'default' => 3, 'min' => 1, 'max' => 10 ),
					'retry_delay' => array( 'label' => __( 'Retry delay (minutes)', 'attendee-mailer-for-event-tickets' ), 'type' => 'number', 'default' => 10, 'min' => 1, 'max' => 1440 ),
				),
			),
			'design'      => array(
				'title'  => __( 'Email design', 'attendee-mailer-for-event-tickets' ),
				'fields' => array(
					'logo_id'      => array( 'label' => __( 'Header logo', 'attendee-mailer-for-event-tickets' ), 'type' => 'image', 'help' => __( 'Shown centred at the top of every email, linked to your site. Use a PNG or JPG; many email apps don’t show SVG or WebP.', 'attendee-mailer-for-event-tickets' ) ),
					'logo_width'   => array( 'label' => __( 'Logo width (pixels)', 'attendee-mailer-for-event-tickets' ), 'type' => 'number', 'default' => 200, 'min' => 40, 'max' => 600, 'help' => __( 'Upload the image at twice this width so it stays sharp on high-resolution screens.', 'attendee-mailer-for-event-tickets' ) ),
					'accent_color' => array( 'label' => __( 'Accent colour', 'attendee-mailer-for-event-tickets' ), 'type' => 'color', 'help' => __( 'Used for links, buttons and a thin bar across the top of the email. Links use a darker shade when needed to stay readable on white. Leave empty to keep email apps’ default link colour. To make a link a button in the message editor, click in the link and choose Formats → Button.', 'attendee-mailer-for-event-tickets' ) ),
				),
			),
			'unsubscribe' => array(
				'title'  => __( 'Unsubscribe', 'attendee-mailer-for-event-tickets' ),
				'fields' => array(
					'footer_enabled'   => array( 'label' => __( 'Add unsubscribe footer', 'attendee-mailer-for-event-tickets' ), 'type' => 'checkbox', 'default' => 1, 'help' => __( 'Added automatically when the message has no {unsubscribe_link}.', 'attendee-mailer-for-event-tickets' ) ),
					'footer_text'      => array( 'label' => __( 'Footer text', 'attendee-mailer-for-event-tickets' ), 'type' => 'html', 'default' => self::default_footer() ),
					'list_unsubscribe' => array(
						'label'   => __( 'List-Unsubscribe header', 'attendee-mailer-for-event-tickets' ),
						'type'    => 'select',
						'default' => 'auto',
						'options' => array(
							'auto'   => __( 'Automatic (only when mail is sent through SMTP or a mail service)', 'attendee-mailer-for-event-tickets' ),
							'always' => __( 'Always', 'attendee-mailer-for-event-tickets' ),
							'never'  => __( 'Never', 'attendee-mailer-for-event-tickets' ),
						),
						'help'    => __( 'Enables one-click unsubscribe in Gmail, Outlook and Apple Mail. PHP mail() limits header length, so Automatic leaves it out there.', 'attendee-mailer-for-event-tickets' ),
					),
				),
			),
			'reminders'   => array(
				'title'  => __( 'Automatic reminders', 'attendee-mailer-for-event-tickets' ),
				'fields' => array(
					'reminders_active' => array( 'label' => __( 'Send automatic reminders', 'attendee-mailer-for-event-tickets' ), 'type' => 'checkbox', 'default' => 0, 'help' => __( 'Master switch for the reminders under Attendee Messages → Reminders. While off, none are planned or sent. They also stay paused while capture mode is on.', 'attendee-mailer-for-event-tickets' ) ),
				),
			),
		);

		$fields['data'] = array(
			'title'  => __( 'Survey and data', 'attendee-mailer-for-event-tickets' ),
			'fields' => array(
				'survey_link'         => array( 'label' => __( 'Survey link', 'attendee-mailer-for-event-tickets' ), 'type' => 'url', 'help' => __( 'Used by {survey_link}. Each event can override it.', 'attendee-mailer-for-event-tickets' ) ),
				'delete_on_uninstall' => array( 'label' => __( 'Delete data on uninstall', 'attendee-mailer-for-event-tickets' ), 'type' => 'checkbox', 'default' => 0, 'help' => __( 'When the plugin is deleted, remove all messages, delivery logs, reminder plans, opt-outs and settings. Tickets and attendees are never touched.', 'attendee-mailer-for-event-tickets' ) ),
			),
		);

		return $fields;
	}

	/**
	 * Defaults, kept free of translation calls because settings are read before init.
	 */
	const DEFAULTS = array(
		'rate'                => 30,
		'batch'               => 20,
		'attempts'            => 3,
		'retry_delay'         => 10,
		'logo_width'          => 200,
		'footer_enabled'      => 1,
		'list_unsubscribe'    => 'auto',
		'reminders_active'    => 0,
		'delete_on_uninstall' => 0,
	);

	public static function default_footer() {
		/* translators: Default unsubscribe footer. Keep the {event_title} and {unsubscribe_link} tags. */
		return __( 'You are receiving this email because you registered for {event_title}. <a href="{unsubscribe_link}">Unsubscribe</a>.', 'attendee-mailer-for-event-tickets' );
	}

	public static function get( $key ) {
		if ( null === self::$cache ) {
			self::$cache = (array) get_option( self::OPTION, array() );
		}
		if ( array_key_exists( $key, self::$cache ) ) {
			return self::$cache[ $key ];
		}
		if ( 'footer_text' === $key ) {
			return self::default_footer();
		}
		return self::DEFAULTS[ $key ] ?? '';
	}

	public static function flush() {
		self::$cache = null;
	}

	public static function register() {
		add_action( 'admin_menu', function () {
			add_submenu_page( Admin\Menu::parent_slug(), __( 'Messaging Settings', 'attendee-mailer-for-event-tickets' ), __( 'Messaging Settings', 'attendee-mailer-for-event-tickets' ), 'manage_options', 'amet-settings', array( __CLASS__, 'render' ) );
		}, 20 );
		add_action( 'admin_init', function () {
			register_setting( 'amet_settings', self::OPTION, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
		} );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	public static function sanitize( $input ) {
		$out = array();
		foreach ( self::fields() as $section ) {
			foreach ( $section['fields'] as $key => $f ) {
				$v = $input[ $key ] ?? '';
				switch ( $f['type'] ) {
					case 'checkbox':
						$out[ $key ] = empty( $v ) ? 0 : 1;
						break;
					case 'html':
						$out[ $key ] = amet_kses_body( $v );
						break;
					case 'email':
						$out[ $key ] = sanitize_email( $v );
						break;
					case 'url':
						$out[ $key ] = esc_url_raw( $v );
						break;
					case 'image':
						$id          = absint( $v );
						$out[ $key ] = $id && wp_attachment_is_image( $id ) ? $id : 0;
						break;
					case 'color':
						$out[ $key ] = (string) sanitize_hex_color( trim( (string) $v ) );
						break;
					case 'number':
						$n = '' === $v ? (int) ( $f['default'] ?? 0 ) : absint( $v );
						if ( isset( $f['min'] ) ) {
							$n = max( $f['min'], $n );
						}
						if ( isset( $f['max'] ) ) {
							$n = min( $f['max'], $n );
						}
						$out[ $key ] = $n;
						break;
					case 'select':
						$out[ $key ] = isset( $f['options'][ $v ] ) ? $v : ( $f['default'] ?? '' );
						break;
					default:
						$out[ $key ] = sanitize_text_field( $v );
				}
			}
		}
		return $out;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap amet-settings">
			<h1><?php esc_html_e( 'Messaging Settings', 'attendee-mailer-for-event-tickets' ); ?></h1>
			<?php settings_errors(); // Pages outside the Settings menu must show the "Settings saved." notice themselves. ?>
			<?php self::mail_health(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'amet_settings' ); ?>
				<?php foreach ( self::fields() as $skey => $section ) : ?>
					<h2><?php echo esc_html( $section['title'] ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						foreach ( $section['fields'] as $key => $f ) :
							$val  = self::get( $key );
							$name = self::OPTION . '[' . $key . ']';
							$id   = 'amet-' . $key;
							?>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $f['label'] ); ?></label></th>
								<td>
									<?php if ( 'html' === $f['type'] ) : ?>
										<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="<?php echo 3; ?>" class="large-text code"><?php echo esc_textarea( $val ); ?></textarea>
									<?php elseif ( 'select' === $f['type'] ) : ?>
										<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
											<?php foreach ( $f['options'] as $ov => $ol ) : ?>
												<option value="<?php echo esc_attr( $ov ); ?>" <?php selected( $val, $ov ); ?>><?php echo esc_html( $ol ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php elseif ( 'image' === $f['type'] ) : ?>
										<?php $img = $val ? wp_get_attachment_image_url( (int) $val, 'medium' ) : ''; ?>
										<div class="amet-image-field" data-title="<?php esc_attr_e( 'Choose the email logo', 'attendee-mailer-for-event-tickets' ); ?>" data-button="<?php esc_attr_e( 'Use this image', 'attendee-mailer-for-event-tickets' ); ?>">
											<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo $img ? (int) $val : ''; ?>">
											<img class="amet-image-preview" src="<?php echo esc_url( $img ); ?>" alt="" <?php echo $img ? '' : 'hidden'; ?>>
											<p>
												<button type="button" class="button amet-image-choose"><?php esc_html_e( 'Choose image', 'attendee-mailer-for-event-tickets' ); ?></button>
												<button type="button" class="button-link amet-image-remove" <?php echo $img ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'attendee-mailer-for-event-tickets' ); ?></button>
											</p>
										</div>
									<?php elseif ( 'color' === $f['type'] ) : ?>
										<input id="<?php echo esc_attr( $id ); ?>" type="text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $val ); ?>" class="amet-color" maxlength="7" placeholder="#2271b1">
									<?php elseif ( 'checkbox' === $f['type'] ) : ?>
										<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
										<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $val, 1 ); ?>>
									<?php else : ?>
										<input id="<?php echo esc_attr( $id ); ?>" type="<?php echo esc_attr( in_array( $f['type'], array( 'number', 'email', 'url' ), true ) ? $f['type'] : 'text' ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $val ); ?>" class="<?php echo 'number' === $f['type'] ? 'small-text' : 'regular-text'; ?>" <?php echo isset( $f['min'] ) ? 'min="' . (int) $f['min'] . '"' : ''; ?> <?php echo isset( $f['max'] ) ? 'max="' . (int) $f['max'] . '"' : ''; ?>>
									<?php endif; ?>
									<?php if ( ! empty( $f['help'] ) ) : ?>
										<p class="description"><?php echo esc_html( $f['help'] ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
					<?php if ( 'reminders' === $skey ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: link to the Reminders tab. */
								esc_html__( 'Create and edit reminders under %s.', 'attendee-mailer-for-event-tickets' ),
								'<a href="' . esc_url( amet_admin_url( array( 'tab' => 'reminders' ) ) ) . '">' . esc_html__( 'Attendee Messages → Reminders', 'attendee-mailer-for-event-tickets' ) . '</a>'
							);
							?>
						</p>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Explain how the site's mail setup affects these messages.
	 */
	private static function mail_health() {
		$notes  = array();
		$mailer = Mail\Mailer::smtp_mailer();
		if ( defined( 'AMET_MAIL_CAPTURE' ) && AMET_MAIL_CAPTURE ) {
			/* translators: %s: folder path. */
			$note = sprintf( __( 'Capture mode is on (AMET_MAIL_CAPTURE). Attendee messages are written to files in %s and are <strong>not</strong> delivered.', 'attendee-mailer-for-event-tickets' ), esc_html( Mail\Mailer::capture_dir() ) );
			if ( Mail\Mailer::capture_allowlist() ) {
				/* translators: %s: comma-separated email addresses. */
				$note .= ' ' . sprintf( __( 'Except to: %s (AMET_CAPTURE_ALLOW), which are delivered normally.', 'attendee-mailer-for-event-tickets' ), esc_html( implode( ', ', Mail\Mailer::capture_allowlist() ) ) );
			}
			$notes[] = array( 'warning', $note );
		}
		if ( null === $mailer ) {
			$notes[] = array( 'info', __( 'No WP Mail SMTP configuration found. Messages are sent with WordPress’s default mailer.', 'attendee-mailer-for-event-tickets' ) );
		} else {
			if ( 'mail' === $mailer ) {
				$notes[] = array( 'warning', __( 'WP Mail SMTP is set to the default PHP mailer. For bulk attendee messages, an SMTP server or mail service with SPF/DKIM on your domain is strongly recommended.', 'attendee-mailer-for-event-tickets' ) );
			}
			if ( Mail\Mailer::smtp_forces_from() ) {
				$notes[] = array( 'warning', __( 'WP Mail SMTP has “Force From Email” turned on, so the From email set here is ignored. Reply-To still applies.', 'attendee-mailer-for-event-tickets' ) );
			}
			if ( Mail\Mailer::smtp_forces_from( 'from_name_force' ) ) {
				$notes[] = array( 'warning', __( 'WP Mail SMTP has “Force From Name” turned on, so the From name set here is ignored.', 'attendee-mailer-for-event-tickets' ) );
			}
		}
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			$notes[] = array( 'info', __( 'Action Scheduler is not available; WP-Cron is used for background sending.', 'attendee-mailer-for-event-tickets' ) );
		}
		foreach ( $notes as $n ) {
			printf( '<div class="notice notice-%s inline"><p>%s</p></div>', esc_attr( $n[0] ), wp_kses_post( $n[1] ) );
		}
	}
}
