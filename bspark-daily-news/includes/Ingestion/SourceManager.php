<?php

namespace DBS\Ingestion;

use DBS\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SourceManager {

	public static function get_source( int $source_id ) {
		return Database::get_row(
			"SELECT * FROM " . Database::get_table( 'sources' ) . " WHERE id = %d",
			array( $source_id )
		);
	}

	public static function get_active_sources(): array {
		return Database::get_results(
			"SELECT * FROM " . Database::get_table( 'sources' ) . " WHERE status = 'active' ORDER BY editorial_priority DESC"
		);
	}

	public static function add_source( array $data ) {
		$now = current_time( 'mysql', 1 );
		$defaults = array(
			'name'                   => '',
			'type'                   => 'rss',
			'endpoint'               => '',
			'site_host'              => parse_url( $data['endpoint'] ?? '', PHP_URL_HOST ) ?? '',
			'source_language'        => 'en',
			'license_policy'         => 'excerpt_allowed',
			'max_excerpt_chars'      => 500,
			'max_excerpt_words'      => 100,
			'store_excerpt'          => 1,
			'store_full_text'        => 0,
			'retention_days'         => 30,
			'attribution_template'   => 'Originally published on {site_name} ({canonical_url})',
			'terms_url'              => '',
			'editorial_priority'     => 50,
			'fetch_interval'         => 3600,
			'max_items_per_fetch'    => 20,
			'max_bytes_per_response' => 2097152,
			'status'                 => 'active',
			'created_at'             => $now,
			'updated_at'             => $now,
		);

		$merged = array_merge( $defaults, $data );
		return Database::insert( 'sources', $merged );
	}

	public static function update_fetch_status( int $source_id, bool $success, int $http_status, ?string $etag = null, ?string $last_modified = null, ?string $error = null ) {
		$now = current_time( 'mysql', 1 );
		$source = self::get_source( $source_id );
		if ( ! $source ) {
			return false;
		}

		$data = array(
			'last_fetched_at'      => $now,
			'last_http_status'     => $http_status,
			'updated_at'           => $now,
		);

		if ( $etag ) {
			$data['last_etag'] = $etag;
		}
		if ( $last_modified ) {
			$data['last_modified_header'] = $last_modified;
		}

		if ( $success ) {
			$data['last_success_at']     = $now;
			$data['consecutive_failures'] = 0;
			$data['last_error']          = null;
		} else {
			$failures = (int) $source->consecutive_failures + 1;
			$data['consecutive_failures'] = $failures;
			$data['last_error']          = $error;

			if ( $failures >= 5 ) {
				$data['status'] = 'paused';
			}
		}

		return Database::update( 'sources', $data, array( 'id' => $source_id ) );
	}
}
