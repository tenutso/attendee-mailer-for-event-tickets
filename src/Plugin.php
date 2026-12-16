<?php
/**
 * Wires everything together once Event Tickets is loaded.
 */

namespace AttendeeMailer;

defined( 'ABSPATH' ) || exit;

class Plugin {

	public static function boot() {
		if ( ! class_exists( 'Tribe__Tickets__Main' ) ) {
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-error"><p>' . wp_kses( __( '<strong>Attendee Mailer for Event Tickets</strong> needs the Event Tickets plugin to be active.', 'attendee-mailer-for-event-tickets' ), array( 'strong' => array() ) ) . '</p></div>';
			} );
			return;
		}
		Install::maybe_upgrade();

		Settings::register();
		Queue\Runner::register();
		Optout\Endpoint::register();
		Reminders\Rules::register();
		Reminders\Planner::register();
		Reminders\LateRegistrants::register();
		Privacy::register();

		if ( is_admin() ) {
			Admin\Menu::register();
			Admin\Editor::register();
			Admin\MessagesPage::register();
			Admin\RemindersPage::register();
			Admin\Ajax::register();
			Admin\Export::register();
			Admin\Integrations::register();
			Reminders\Metabox::register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'attendee-mailer', CLI::class );
		}
	}
}
