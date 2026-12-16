<?php
/**
 * Events → Attendee Messages, plus admin assets.
 */

namespace AttendeeMailer\Admin;

defined( 'ABSPATH' ) || exit;

class Menu {

	public static function parent_slug() {
		return post_type_exists( 'tribe_events' ) ? 'edit.php?post_type=tribe_events' : 'tec-tickets';
	}

	public static function register() {
		add_action( 'admin_menu', function () {
			add_submenu_page( self::parent_slug(), __( 'Attendee Messages', 'attendee-mailer-for-event-tickets' ), __( 'Attendee Messages', 'attendee-mailer-for-event-tickets' ), amet_capability(), 'amet-messages', array( MessagesPage::class, 'render' ) );
		}, 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Asset version from the file's modification time, so browsers pick up every change.
	 */
	private static function ver( $path ) {
		$mtime = @filemtime( AMET_DIR . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $mtime ? AMET_VERSION . '.' . $mtime : AMET_VERSION;
	}

	public static function assets() {
		$page   = sanitize_key( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$event  = $screen && 'post' === $screen->base && 'tribe_events' === $screen->post_type;
		if ( 'amet-messages' !== $page && 'amet-settings' !== $page && ! $event ) {
			return;
		}
		wp_enqueue_style( 'amet-admin', AMET_URL . 'assets/css/admin.css', array(), self::ver( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'amet-admin', AMET_URL . 'assets/js/admin.js', array(), self::ver( 'assets/js/admin.js' ), true );
		if ( $event ) {
			return;
		}
		if ( 'amet-settings' === $page ) {
			wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'amet-settings', AMET_URL . 'assets/js/settings.js', array( 'jquery', 'wp-color-picker' ), self::ver( 'assets/js/settings.js' ), true );
			return;
		}
		$view = sanitize_key( $_GET['tab'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$cfg  = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'amet_admin' ),
		);
		if ( 'new' === $view || 'reminder' === $view ) {
			wp_enqueue_script( 'amet-compose', AMET_URL . 'assets/js/compose.js', array( 'wp-i18n' ), self::ver( 'assets/js/compose.js' ), true );
			wp_set_script_translations( 'amet-compose', 'attendee-mailer-for-event-tickets', AMET_DIR . 'languages' );
			wp_localize_script( 'amet-compose', 'AMET', $cfg );
		}
		if ( 'message' === $view ) {
			wp_enqueue_script( 'amet-message', AMET_URL . 'assets/js/message.js', array(), self::ver( 'assets/js/message.js' ), true );
			wp_localize_script( 'amet-message', 'AMET', $cfg );
		}
	}
}
