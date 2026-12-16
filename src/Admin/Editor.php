<?php
/**
 * The message editor (wp_editor id amet_body): a Formats menu with "Button", which turns a link into a button.
 */

namespace AttendeeMailer\Admin;

use AttendeeMailer\Mail\Mailer;

defined( 'ABSPATH' ) || exit;

class Editor {

	const ID = 'amet_body';

	public static function register() {
		add_filter( 'mce_buttons_2', array( __CLASS__, 'buttons' ), 10, 2 );
		add_filter( 'tiny_mce_before_init', array( __CLASS__, 'init' ), 10, 2 );
	}

	public static function buttons( $buttons, $editor_id ) {
		if ( self::ID === $editor_id && ! in_array( 'styleselect', $buttons, true ) ) {
			array_unshift( $buttons, 'styleselect' );
		}
		return $buttons;
	}

	public static function init( $init, $editor_id ) {
		if ( self::ID !== $editor_id ) {
			return $init;
		}
		$init['style_formats']       = wp_json_encode(
			array(
				array(
					'title'    => __( 'Button', 'attendee-mailer-for-event-tickets' ),
					'selector' => 'a',
					'classes'  => 'amet-button',
				),
			)
		);
		$init['style_formats_merge'] = false;

		// Show buttons and links in the editor roughly as the email will. No double quotes: WordPress wraps this value in them.
		$brand                 = Mailer::brand();
		$css                   = '.amet-button{display:inline-block;padding:10px 22px;border-radius:4px;background:' . $brand['button'] . ';color:' . $brand['accent_text'] . ';font-weight:600;text-decoration:none;}';
		$css                  .= $brand['link'] ? 'a{color:' . $brand['link'] . ';}' : '';
		$init['content_style'] = trim( ( $init['content_style'] ?? '' ) . ' ' . $css );
		return $init;
	}
}
