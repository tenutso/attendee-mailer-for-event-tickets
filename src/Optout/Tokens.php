<?php
/**
 * Unsubscribe tokens: the email address is encrypted (AES-256-GCM), never visible in the link.
 * Falls back to an HMAC-signed payload if OpenSSL is unavailable.
 */

namespace AttendeeMailer\Optout;

defined( 'ABSPATH' ) || exit;

class Tokens {

	const CIPHER = 'aes-256-gcm';

	private static function key() {
		return hash_hmac( 'sha256', 'amet-unsubscribe', (string) get_option( 'amet_secret' ), true );
	}

	private static function b64e( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	private static function b64d( $s ) {
		return base64_decode( strtr( $s, '-_', '+/' ), true );
	}

	/**
	 * @param string $email
	 * @param int    $event_id
	 * @param int    $message_id
	 */
	public static function encode( $email, $event_id, $message_id = 0 ) {
		$payload = wp_json_encode( array( 'e' => strtolower( trim( $email ) ), 'ev' => (int) $event_id, 'm' => (int) $message_id ) );
		if ( function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			$iv  = random_bytes( 12 );
			$tag = '';
			$ct  = openssl_encrypt( $payload, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );
			return self::b64e( "\x01" . $iv . $tag . $ct );
		}
		return self::b64e( "\x02" . $payload ) . '.' . self::b64e( hash_hmac( 'sha256', $payload, self::key(), true ) );
	}

	/**
	 * @return array{email:string,event_id:int,message_id:int}|null
	 */
	public static function decode( $token ) {
		$token = (string) $token;
		if ( false !== strpos( $token, '.' ) ) {
			list( $p, $sig ) = explode( '.', $token, 2 );
			$raw = self::b64d( $p );
			$sig = self::b64d( $sig );
			if ( ! $raw || "\x02" !== $raw[0] || ! $sig ) {
				return null;
			}
			$payload = substr( $raw, 1 );
			if ( ! hash_equals( hash_hmac( 'sha256', $payload, self::key(), true ), $sig ) ) {
				return null;
			}
		} else {
			$raw = self::b64d( $token );
			if ( ! $raw || strlen( $raw ) < 30 || "\x01" !== $raw[0] || ! function_exists( 'openssl_decrypt' ) ) {
				return null;
			}
			$payload = openssl_decrypt( substr( $raw, 29 ), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr( $raw, 1, 12 ), substr( $raw, 13, 16 ) );
			if ( false === $payload ) {
				return null;
			}
		}
		$d = json_decode( $payload, true );
		if ( empty( $d['e'] ) || ! is_email( $d['e'] ) ) {
			return null;
		}
		return array(
			'email'      => $d['e'],
			'event_id'   => (int) ( $d['ev'] ?? 0 ),
			'message_id' => (int) ( $d['m'] ?? 0 ),
		);
	}

	public static function url( $email, $event_id, $message_id = 0 ) {
		return add_query_arg( 'amet_unsub', self::encode( $email, $event_id, $message_id ), home_url( '/' ) );
	}

	public static function one_click_url( $email, $event_id, $message_id = 0 ) {
		return add_query_arg( 't', self::encode( $email, $event_id, $message_id ), rest_url( 'amet/v1/unsubscribe' ) );
	}
}
