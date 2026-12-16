<?php
/**
 * Public unsubscribe page (?amet_unsub=TOKEN) and RFC 8058 one-click endpoint.
 *
 * GET only shows a confirmation form, so link scanners and prefetchers cannot unsubscribe anyone.
 */

namespace AttendeeMailer\Optout;

defined( 'ABSPATH' ) || exit;

class Endpoint {

	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'page' ), 1 );
		add_action( 'rest_api_init', function () {
			// RFC 8058 one-click unsubscribe: mail providers POST here with no session or cookies,
			// so the route is public and the encrypted token in the URL is the authorisation.
			register_rest_route( 'amet/v1', '/unsubscribe', array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'one_click' ),
			) );
		} );
	}

	public static function one_click( \WP_REST_Request $request ) {
		$data = Tokens::decode( $request->get_param( 't' ) );
		if ( ! $data ) {
			return new \WP_Error( 'amet_bad_token', __( 'Invalid link.', 'attendee-mailer-for-event-tickets' ), array( 'status' => 400 ) );
		}
		// One-click from a reminder stops that event's reminders; from any other message, all messages about the event.
		Store::add( $data['email'], $data['event_id'], 'one_click', $data['message_id'], self::is_reminder( $data['message_id'] ) && $data['event_id'] ? 'reminders' : 'all' );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Whether the message an unsubscribe link came from is an automatic reminder.
	 */
	private static function is_reminder( $message_id ) {
		$msg = $message_id ? \AttendeeMailer\Messages\Repository::get( (int) $message_id ) : null;
		return $msg && 'reminder' === $msg->type;
	}

	public static function page() {
		if ( ! isset( $_GET['amet_unsub'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['amet_unsub'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$data  = Tokens::decode( $token );
		$done  = '';

		// The encrypted token says whose address this is; the nonce confirms the form was submitted from this page.
		$method  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		$expired = false;
		if ( $data && 'POST' === $method ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['amet_unsub_nonce'] ?? '' ) );
			if ( wp_verify_nonce( $nonce, 'amet_unsub_' . md5( $token ) ) ) {
				$scope = sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );
				$scope = in_array( $scope, array( 'all', 'event', 'reminders' ), true ) ? $scope : 'event';
				if ( ! $data['event_id'] ) {
					$scope = 'all';
				}
				Store::add( $data['email'], 'all' === $scope ? 0 : $data['event_id'], 'link', $data['message_id'], 'reminders' === $scope ? 'reminders' : 'all' );
				$done = $scope;
			} else {
				$expired = true; // Show the form again with a fresh nonce.
			}
		}

		nocache_headers();
		status_header( $data ? 200 : 400 );
		$event_title = $data && $data['event_id'] ? get_the_title( $data['event_id'] ) : '';
		$email       = $data['email'] ?? '';
		$reminder    = $data && self::is_reminder( $data['message_id'] );
		// This page is standalone (no theme, no wp_head), so print only our own stylesheet in its <head>.
		wp_enqueue_style( 'amet-unsubscribe', AMET_URL . 'assets/css/unsubscribe.css', array(), AMET_VERSION );
		include AMET_DIR . 'templates/unsubscribe.php';
		exit;
	}
}
