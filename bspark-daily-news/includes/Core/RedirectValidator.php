<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RedirectValidator {

	public static function validate_url( string $url ): array {
		$parts = parse_url( $url );

		if ( ! $parts || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return array(
				'valid'  => false,
				'reason' => 'Invalid URL structure',
			);
		}

		// Reject user credentials
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return array(
				'valid'  => false,
				'reason' => 'URL contains user credentials',
			);
		}

		$scheme = strtolower( $parts['scheme'] );
		$is_dev = defined( 'DBS_DEV_MODE' ) && DBS_DEV_MODE;

		if ( $scheme !== 'https' && ! ( $is_dev && $scheme === 'http' ) ) {
			return array(
				'valid'  => false,
				'reason' => 'Only HTTPS is allowed',
			);
		}

		// Reject trailing dots in hostname
		$host = $parts['host'];
		if ( str_ends_with( $host, '.' ) ) {
			return array(
				'valid'  => false,
				'reason' => 'Trailing dots in hostname are not allowed',
			);
		}

		$port = $parts['port'] ?? ( $scheme === 'https' ? 443 : 80 );
		if ( ! $is_dev && $port !== 443 ) {
			return array(
				'valid'  => false,
				'reason' => 'Only port 443 is allowed in production',
			);
		}

		// Reject alternate numeric IP formats (octal, hex, dword)
		if ( preg_match( '/^(0x[0-9a-f]+|0[0-7]+|[0-9]+)$/i', $host ) ) {
			return array(
				'valid'  => false,
				'reason' => 'Alternate numeric IP formats are forbidden',
			);
		}

		// Resolve DNS records for host
		$ip_list = self::resolve_host( $host );
		if ( empty( $ip_list ) ) {
			return array(
				'valid'  => false,
				'reason' => 'DNS resolution failed',
			);
		}

		foreach ( $ip_list as $ip ) {
			if ( ! self::is_safe_ip( $ip ) ) {
				return array(
					'valid'  => false,
					'reason' => "Target IP address {$ip} is disallowed (SSRF protection)",
				);
			}
		}

		return array(
			'valid' => true,
			'host'  => $host,
			'ips'   => $ip_list,
		);
	}

	public static function resolve_host( string $host ): array {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		$ips = array();
		$records = @dns_get_record( $host, DNS_A + DNS_AAAA );

		if ( $records && is_array( $records ) ) {
			foreach ( $records as $rec ) {
				if ( isset( $rec['ip'] ) ) {
					$ips[] = $rec['ip'];
				} elseif ( isset( $rec['ipv6'] ) ) {
					$ips[] = $rec['ipv6'];
				}
			}
		}

		if ( empty( $ips ) ) {
			$gethost = gethostbyname( $host );
			if ( $gethost !== $host ) {
				$ips[] = $gethost;
			}
		}

		return array_unique( $ips );
	}

	public static function is_safe_ip( string $ip ): bool {
		// Reject IPv4-mapped IPv6
		if ( str_contains( strtolower( $ip ), '::ffff:' ) ) {
			return false;
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			if ( $long === false ) {
				return false;
			}

			// 0.0.0.0/8
			if ( ( $long & 0xFF000000 ) === 0x00000000 ) {
				return false;
			}
			// 10.0.0.0/8
			if ( ( $long & 0xFF000000 ) === 0x0A000000 ) {
				return false;
			}
			// 127.0.0.0/8
			if ( ( $long & 0xFF000000 ) === 0x7F000000 ) {
				return false;
			}
			// 172.16.0.0/12
			if ( ( $long & 0xFFF00000 ) === 0xAC100000 ) {
				return false;
			}
			// 192.168.0.0/16
			if ( ( $long & 0xFFFF0000 ) === 0xC0A80000 ) {
				return false;
			}
			// 169.254.0.0/16
			if ( ( $long & 0xFFFF0000 ) === 0xA9FE0000 ) {
				return false;
			}

			return true;
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$ip_bin = inet_pton( $ip );
			if ( ! $ip_bin ) {
				return false;
			}

			// Loopback ::1
			if ( $ip === '::1' || $ip_bin === inet_pton( '::1' ) ) {
				return false;
			}

			// Unique local fc00::/7
			$first_byte = ord( $ip_bin[0] );
			if ( ( $first_byte & 0xFE ) === 0xFC ) {
				return false;
			}

			// Link-local fe80::/10
			if ( $first_byte === 0xFE && ( ( ord( $ip_bin[1] ) & 0xC0 ) === 0x80 ) ) {
				return false;
			}

			return true;
		}

		return false;
	}
}
