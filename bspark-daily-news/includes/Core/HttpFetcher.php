<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HttpFetcher {

	public const MAX_REDIRECTS = 3;

	public static function fetch( string $url, array $args = array() ): array {
		$current_url = $url;
		$redirect_count = 0;
		$start_time = microtime( true );

		$etag          = $args['etag'] ?? null;
		$last_modified = $args['last_modified'] ?? null;
		$max_bytes     = $args['max_bytes'] ?? 2097152; // 2MB

		while ( $redirect_count <= self::MAX_REDIRECTS ) {
			$validation = RedirectValidator::validate_url( $current_url );
			if ( ! $validation['valid'] ) {
				return array(
					'success'        => false,
					'error'          => 'SSRF Validation Error: ' . $validation['reason'],
					'http_status'    => 0,
					'redirect_count' => $redirect_count,
					'duration_ms'    => (int) ( ( microtime( true ) - $start_time ) * 1000 ),
				);
			}

			$headers = array(
				'User-Agent' => 'DailyBsparkNewsAutomator/' . DBS_VERSION . ' (+https://dailybspark.com)',
				'Accept'     => 'application/rss+xml, application/atom+xml, application/xml, text/xml, text/html',
			);

			if ( $etag ) {
				$headers['If-None-Match'] = $etag;
			}
			if ( $last_modified ) {
				$headers['If-Modified-Since'] = $last_modified;
			}

			$wp_args = array(
				'timeout'     => 15,
				'redirection' => 0, // Manual redirection handling for per-hop SSRF validation
				'headers'     => $headers,
				'sslverify'   => ! ( defined( 'DBS_DEV_MODE' ) && DBS_DEV_MODE ),
			);

			$response = wp_remote_get( $current_url, $wp_args );

			if ( is_wp_error( $response ) ) {
				return array(
					'success'        => false,
					'error'          => $response->get_error_message(),
					'http_status'    => 0,
					'redirect_count' => $redirect_count,
					'duration_ms'    => (int) ( ( microtime( true ) - $start_time ) * 1000 ),
				);
			}

			$status_code = (int) wp_remote_retrieve_response_code( $response );
			$response_headers = wp_remote_retrieve_headers( $response );

			if ( in_array( $status_code, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				if ( empty( $location ) ) {
					return array(
						'success'        => false,
						'error'          => 'Redirect missing Location header',
						'http_status'    => $status_code,
						'redirect_count' => $redirect_count,
						'duration_ms'    => (int) ( ( microtime( true ) - $start_time ) * 1000 ),
					);
				}

				// Resolve relative redirect URL against current URL
				$current_url = self::resolve_relative_url( $location, $current_url );
				$redirect_count++;
				continue;
			}

			$body = wp_remote_retrieve_body( $response );
			if ( strlen( $body ) > $max_bytes ) {
				$body = substr( $body, 0, $max_bytes );
			}

			$approved_headers = array();
			$allowed_header_keys = array( 'etag', 'last-modified', 'content-type', 'content-length' );
			foreach ( $response_headers as $hk => $hv ) {
				if ( in_array( strtolower( $hk ), $allowed_header_keys, true ) ) {
					$approved_headers[ strtolower( $hk ) ] = $hv;
				}
			}

			return array(
				'success'               => $status_code >= 200 && $status_code < 300,
				'http_status'           => $status_code,
				'body'                  => $body,
				'headers'               => $approved_headers,
				'etag'                  => $approved_headers['etag'] ?? null,
				'last_modified'         => $approved_headers['last-modified'] ?? null,
				'content_type'          => $approved_headers['content-type'] ?? null,
				'content_length'        => strlen( $body ),
				'redirect_count'        => $redirect_count,
				'duration_ms'           => (int) ( ( microtime( true ) - $start_time ) * 1000 ),
				'final_url'             => $current_url,
			);
		}

		return array(
			'success'        => false,
			'error'          => 'Exceeded maximum redirect limit (3 hops)',
			'http_status'    => 0,
			'redirect_count' => $redirect_count,
			'duration_ms'    => (int) ( ( microtime( true ) - $start_time ) * 1000 ),
		);
	}

	private static function resolve_relative_url( string $url, string $base_url ): string {
		if ( parse_url( $url, PHP_URL_SCHEME ) !== null ) {
			return $url;
		}

		$base_parts = parse_url( $base_url );
		$scheme = $base_parts['scheme'] ?? 'https';
		$host   = $base_parts['host'] ?? '';
		$port   = isset( $base_parts['port'] ) ? ':' . $base_parts['port'] : '';

		if ( str_starts_with( $url, '//' ) ) {
			return $scheme . ':' . $url;
		}

		if ( str_starts_with( $url, '/' ) ) {
			return $scheme . '://' . $host . $port . $url;
		}

		$path = $base_parts['path'] ?? '/';
		$dir  = dirname( $path );
		if ( $dir === '.' || $dir === '/' ) {
			$dir = '';
		}

		return $scheme . '://' . $host . $port . $dir . '/' . $url;
	}
}
