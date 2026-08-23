<?php

namespace DBS\Ingestion;

use DBS\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Deduplicator {

	public static function check_duplicate( int $source_id, ?string $guid, string $canonical_url, string $title, string $content ): array {
		$url_hash = Normalizer::hash_url( $canonical_url );
		$title_hash = Normalizer::hash_title( $title );
		$content_hash = Normalizer::hash_content( $content );

		$articles_table = Database::get_table( 'articles' );

		// 1. Check GUID match within source
		if ( ! empty( $guid ) ) {
			$existing_guid = Database::get_row(
				"SELECT id, editorial_status FROM {$articles_table} WHERE source_id = %d AND external_guid = %s",
				array( $source_id, $guid )
			);
			if ( $existing_guid ) {
				return array(
					'is_duplicate' => true,
					'duplicate_id' => $existing_guid->id,
					'reason'       => 'guid_match',
					'cluster_key'  => $title_hash,
				);
			}
		}

		// 2. Check URL hash within source
		$existing_url = Database::get_row(
			"SELECT id, editorial_status FROM {$articles_table} WHERE source_id = %d AND url_hash = %s",
			array( $source_id, $url_hash )
		);
		if ( $existing_url ) {
			return array(
				'is_duplicate' => true,
				'duplicate_id' => $existing_url->id,
				'reason'       => 'url_match',
				'cluster_key'  => $title_hash,
			);
		}

		// 3. Check Title Normalized Hash across any active source
		$existing_title = Database::get_row(
			"SELECT id, editorial_status FROM {$articles_table} WHERE title_normalized_hash = %s",
			array( $title_hash )
		);
		if ( $existing_title ) {
			return array(
				'is_duplicate' => true,
				'duplicate_id' => $existing_title->id,
				'reason'       => 'title_match',
				'cluster_key'  => $title_hash,
			);
		}

		return array(
			'is_duplicate' => false,
			'duplicate_id' => null,
			'reason'       => null,
			'cluster_key'  => $title_hash,
		);
	}
}
