<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Security {

	public static function verify_nonce( string $nonce, string $action = 'dbs_action' ): bool {
		return (bool) wp_verify_nonce( $nonce, $action );
	}

	public static function check_capability( string $cap = CapabilityManager::CAP_MANAGE_NEWS ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'bspark-daily-news' ), 403 );
		}
	}

	public static function hash_ip( string $ip_address ): array {
		$salt_version = 'v1';
		$salt = get_option( 'dbs_ip_salt_' . $salt_version );
		if ( ! $salt ) {
			$salt = wp_generate_password( 32, true, true );
			update_option( 'dbs_ip_salt_' . $salt_version, $salt );
		}

		$hash = hash( 'sha256', $ip_address . $salt );
		return array(
			'hash' => $hash,
			'salt_version' => $salt_version,
		);
	}
}
