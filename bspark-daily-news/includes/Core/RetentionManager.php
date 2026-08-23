<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RetentionManager {

	public static function purge_expired_records() {
		global $wpdb;

		$now = current_time( 'mysql', 1 );

		// Purge expired source documents
		$doc_table = Database::get_table( 'source_documents' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$doc_table} SET permitted_content = NULL, deletion_completed_at = %s WHERE retention_expires_at IS NOT NULL AND retention_expires_at <= %s AND deletion_completed_at IS NULL",
				$now,
				$now
			)
		);

		// Purge old diagnostic logs (older than 30 days)
		$log_table = Database::get_table( 'logs' );
		$cutoff = date( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$log_table} WHERE created_at <= %s",
				$cutoff
			)
		);
	}
}
