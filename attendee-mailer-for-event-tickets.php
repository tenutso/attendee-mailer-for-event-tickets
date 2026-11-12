<?php
/**
 * Plugin Name:       Attendee Mailer for Event Tickets
 * Description:       Email the attendees of Event Tickets events (Tickets Commerce and RSVP): filtered messages, drafts and scheduling, automatic reminders, delivery logs, CSV export and opt-outs.
 * Version:           1.0.0
 * Author:            AmonTech
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  event-tickets
 * Text Domain:       attendee-mailer-for-event-tickets
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'AMET_VERSION', '1.0.0' );
define( 'AMET_DB_VERSION', 1 );
define( 'AMET_FILE', __FILE__ );
define( 'AMET_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMET_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register( function ( $class ) {
	$prefix = 'AttendeeMailer\\';
	if ( 0 !== strpos( $class, $prefix ) ) {
		return;
	}
	$file = AMET_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
	if ( is_readable( $file ) ) {
		require $file;
	}
} );

require_once AMET_DIR . 'src/functions.php';

register_activation_hook( __FILE__, array( 'AttendeeMailer\\Install', 'install' ) );
register_deactivation_hook( __FILE__, array( 'AttendeeMailer\\Install', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'AttendeeMailer\\Plugin', 'boot' ), 20 );
