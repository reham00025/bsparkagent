<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Logger {

	public static function log( string $level, string $component, string $message, array $context = array(), string $correlation_id = '' ) {
		if ( empty( $correlation_id ) ) {
			$correlation_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0x0fff ) | 0x4000, mt_rand( 0, 0x3fff ) | 0x8000, mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ) );
		}

		$redacted_context = self::redact_secrets( $context );

		Database::insert(
			'logs',
			array(
				'level'          => strtoupper( $level ),
				'component'      => sanitize_text_field( $component ),
				'correlation_id' => $correlation_id,
				'message'        => sanitize_text_field( $message ),
				'context_json'   => wp_json_encode( $redacted_context ),
				'created_at'     => current_time( 'mysql', 1 ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	public static function redact_secrets( array $data ): array {
		$sensitive_keys = array( 'api_key', 'apikey', 'secret', 'password', 'token', 'auth', 'authorization' );
		$clean = array();

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) ) {
				$lower_key = strtolower( $key );
				foreach ( $sensitive_keys as $sensitive ) {
					if ( str_contains( $lower_key, $sensitive ) ) {
						$clean[ $key ] = '[REDACTED]';
						continue 2;
					}
				}
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = self::redact_secrets( $value );
			} else {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}
}
