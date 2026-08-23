<?php

namespace DBS\Ingestion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Normalizer {

	public static function canonicalize_url( string $url ): string {
		$url = trim( $url );
		$parts = parse_url( $url );

		if ( ! $parts || empty( $parts['host'] ) ) {
			return $url;
		}

		$scheme = strtolower( $parts['scheme'] ?? 'https' );
		$host   = strtolower( $parts['host'] );
		$path   = $parts['path'] ?? '/';

		// Strip tracking parameters (utm_*, ref, source, etc.)
		$query_str = '';
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query_params );
			$clean_params = array();
			foreach ( $query_params as $k => $v ) {
				if ( ! str_starts_with( strtolower( $k ), 'utm_' ) && ! in_array( strtolower( $k ), array( 'ref', 'source', 'fbclid', 'gclid' ), true ) ) {
					$clean_params[ $k ] = $v;
				}
			}
			if ( ! empty( $clean_params ) ) {
				$query_str = '?' . http_build_query( $clean_params );
			}
		}

		return $scheme . '://' . $host . rtrim( $path, '/' ) . $query_str;
	}

	public static function normalize_title( string $title ): string {
		$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$title = mb_strtolower( $title, 'UTF-8' );
		$title = preg_replace( '/[^\p{L}\p{N}\s]/u', '', $title );
		return trim( preg_replace( '/\s+/u', ' ', $title ) );
	}

	public static function hash_url( string $url ): string {
		return hash( 'sha256', self::canonicalize_url( $url ) );
	}

	public static function hash_title( string $title ): string {
		return hash( 'sha256', self::normalize_title( $title ) );
	}

	public static function hash_content( string $content ): string {
		$clean = preg_replace( '/\s+/u', ' ', mb_strtolower( strip_tags( $content ), 'UTF-8' ) );
		return hash( 'sha256', trim( $clean ) );
	}
}
