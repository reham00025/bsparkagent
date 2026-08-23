<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MigrationManager {

	public const CURRENT_VERSION = '1.0.0';
	public const OPTION_NAME     = 'dbs_schema_version';

	public static function migrate() {
		$installed = get_option( self::OPTION_NAME, '0.0.0' );

		if ( version_compare( $installed, self::CURRENT_VERSION, '<' ) ) {
			self::create_tables();
			update_option( self::OPTION_NAME, self::CURRENT_VERSION );
		}
	}

	public static function get_installed_version() {
		return get_option( self::OPTION_NAME, '0.0.0' );
	}

	private static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$table_sources          = $wpdb->prefix . 'dbs_sources';
		$table_source_documents = $wpdb->prefix . 'dbs_source_documents';
		$table_articles         = $wpdb->prefix . 'dbs_articles';
		$table_enrichments      = $wpdb->prefix . 'dbs_enrichments';
		$table_claims           = $wpdb->prefix . 'dbs_claims';
		$table_jobs             = $wpdb->prefix . 'dbs_jobs';
		$table_events           = $wpdb->prefix . 'dbs_events';
		$table_logs             = $wpdb->prefix . 'dbs_logs';

		$sql = array();

		// 1. Sources Registry & Policies
		$sql[] = "CREATE TABLE {$table_sources} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			name VARCHAR(191) NOT NULL,
			type VARCHAR(50) DEFAULT 'rss',
			endpoint VARCHAR(2048) NOT NULL,
			site_host VARCHAR(191) NOT NULL,
			source_language VARCHAR(10) DEFAULT 'en',
			license_policy ENUM('metadata_only', 'excerpt_allowed', 'full_text_allowed', 'licensed_api', 'do_not_republish') DEFAULT 'excerpt_allowed',
			max_excerpt_chars INT UNSIGNED DEFAULT 500,
			max_excerpt_words INT UNSIGNED DEFAULT 100,
			store_excerpt TINYINT(1) DEFAULT 1,
			store_full_text TINYINT(1) DEFAULT 0,
			retention_days INT UNSIGNED DEFAULT 30,
			attribution_template TEXT,
			terms_url VARCHAR(2048),
			editorial_priority TINYINT UNSIGNED DEFAULT 50,
			fetch_interval INT UNSIGNED DEFAULT 3600,
			max_items_per_fetch SMALLINT UNSIGNED DEFAULT 20,
			max_bytes_per_response INT UNSIGNED DEFAULT 2097152,
			status ENUM('active', 'paused', 'blocked') DEFAULT 'active',
			last_fetched_at DATETIME NULL,
			last_success_at DATETIME NULL,
			last_http_status INT NULL,
			consecutive_failures TINYINT UNSIGNED DEFAULT 0,
			last_etag VARCHAR(191) NULL,
			last_modified_header VARCHAR(191) NULL,
			last_error TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			INDEX idx_status (status),
			INDEX idx_fetch (last_fetched_at, fetch_interval)
		) {$charset_collate};";

		// 2. Source Documents Archive
		$sql[] = "CREATE TABLE {$table_source_documents} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			source_id BIGINT UNSIGNED NOT NULL,
			document_url VARCHAR(2048) NOT NULL,
			url_hash CHAR(64) NOT NULL,
			content_hash CHAR(64) NOT NULL,
			storage_mode ENUM('metadata_only', 'excerpt_only', 'full_text') NOT NULL,
			http_status INT,
			approved_headers_json TEXT,
			permitted_content LONGTEXT NULL,
			content_type VARCHAR(100) NULL,
			content_length INT UNSIGNED DEFAULT 0,
			fetch_duration_ms INT UNSIGNED DEFAULT 0,
			redirect_count TINYINT UNSIGNED DEFAULT 0,
			etag VARCHAR(191) NULL,
			last_modified VARCHAR(191) NULL,
			parser_version VARCHAR(20) NOT NULL,
			fetched_at DATETIME NOT NULL,
			retention_expires_at DATETIME NULL,
			deletion_completed_at DATETIME NULL,
			INDEX idx_source_id (source_id),
			INDEX idx_retention (retention_expires_at),
			UNIQUE KEY uk_source_url_content (source_id, url_hash, content_hash)
		) {$charset_collate};";

		// 3. Normalized Articles & Provenance
		$sql[] = "CREATE TABLE {$table_articles} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			source_id BIGINT UNSIGNED NOT NULL,
			source_document_id BIGINT UNSIGNED NULL,
			external_guid VARCHAR(255) NULL,
			canonical_url VARCHAR(2048) NOT NULL,
			url_hash CHAR(64) NOT NULL,
			title_raw VARCHAR(500) NOT NULL,
			title_normalized_hash CHAR(64) NOT NULL,
			excerpt_raw TEXT NULL,
			content_raw LONGTEXT NULL,
			author_raw VARCHAR(191) NULL,
			published_at_source DATETIME NULL,
			content_fingerprint CHAR(64) NOT NULL,
			story_cluster_key CHAR(64) NULL,
			duplicate_of_id BIGINT UNSIGNED NULL,
			pipeline_status ENUM('ingested', 'processing', 'enriched', 'failed') DEFAULT 'ingested',
			editorial_status ENUM('needs_review', 'approved', 'rejected', 'reprocessing', 'taken_down') DEFAULT 'needs_review',
			rejection_reason VARCHAR(100) NULL,
			approval_version INT UNSIGNED DEFAULT 0,
			approved_by BIGINT UNSIGNED NULL,
			approved_at DATETIME NULL,
			wp_post_id BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			INDEX idx_source_id (source_id),
			INDEX idx_url_hash (url_hash),
			UNIQUE KEY uk_source_guid (source_id, external_guid),
			UNIQUE KEY uk_source_url (source_id, url_hash),
			INDEX idx_cluster (story_cluster_key),
			INDEX idx_pipeline (pipeline_status),
			INDEX idx_editorial (editorial_status),
			INDEX idx_wp_post (wp_post_id)
		) {$charset_collate};";

		// 4. Immutable AI Enrichment Records
		$sql[] = "CREATE TABLE {$table_enrichments} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			article_id BIGINT UNSIGNED NOT NULL,
			request_id VARCHAR(64) NOT NULL,
			model_name VARCHAR(100) NOT NULL,
			prompt_version VARCHAR(50) NOT NULL,
			schema_version VARCHAR(50) NOT NULL,
			input_hash CHAR(64) NOT NULL,
			output_hash CHAR(64) NOT NULL,
			structured_output_json LONGTEXT NOT NULL,
			generation_config_json TEXT NULL,
			token_usage_json TEXT NULL,
			latency_ms INT UNSIGNED DEFAULT 0,
			provider_status VARCHAR(50) DEFAULT 'success',
			failure_code VARCHAR(50) NULL,
			semantic_validation_status ENUM('valid', 'invalid', 'flagged') DEFAULT 'valid',
			evidence_validation_status ENUM('verified', 'unverified', 'flagged') DEFAULT 'unverified',
			risk_level ENUM('low', 'medium', 'high') DEFAULT 'low',
			requires_editor_review TINYINT(1) DEFAULT 1,
			created_by VARCHAR(50) DEFAULT 'system',
			created_at DATETIME NOT NULL,
			INDEX idx_article (article_id)
		) {$charset_collate};";

		// 5. Queryable Claims & Independent Grounding Evidence
		$sql[] = "CREATE TABLE {$table_claims} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			article_id BIGINT UNSIGNED NOT NULL,
			enrichment_id BIGINT UNSIGNED NOT NULL,
			source_document_id BIGINT UNSIGNED NULL,
			claim_id VARCHAR(50) NOT NULL,
			claim_text TEXT NOT NULL,
			claim_hash CHAR(64) NOT NULL,
			evidence_excerpt TEXT NULL,
			evidence_excerpt_hash CHAR(64) NULL,
			evidence_start_offset INT DEFAULT -1,
			evidence_end_offset INT DEFAULT -1,
			evidence_context_before VARCHAR(255) NULL,
			evidence_context_after VARCHAR(255) NULL,
			evidence_match_score TINYINT UNSIGNED DEFAULT 0,
			source_url VARCHAR(2048) NOT NULL,
			source_fetched_at DATETIME NULL,
			evidence_match_status ENUM('exact_match', 'normalized_match', 'partial_match', 'not_found', 'needs_review') DEFAULT 'needs_review',
			verification_status ENUM('verified_from_source', 'inferred', 'opinion', 'unverified') DEFAULT 'unverified',
			risk_flags_json TEXT NULL,
			requires_human_confirmation TINYINT(1) DEFAULT 0,
			reviewed_by BIGINT UNSIGNED NULL,
			reviewed_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			INDEX idx_article (article_id),
			INDEX idx_match_status (evidence_match_status),
			INDEX idx_verification (verification_status)
		) {$charset_collate};";

		// 6. Background Queue Ledger & Leases
		$sql[] = "CREATE TABLE {$table_jobs} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			job_type VARCHAR(100) NOT NULL,
			dedupe_key CHAR(64) NOT NULL,
			idempotency_key CHAR(64) NOT NULL,
			action_id BIGINT UNSIGNED NULL,
			action_group VARCHAR(100) DEFAULT 'dbs_news',
			article_id BIGINT UNSIGNED NULL,
			source_id BIGINT UNSIGNED NULL,
			priority TINYINT UNSIGNED DEFAULT 50,
			payload_json LONGTEXT NULL,
			status ENUM('pending', 'running', 'completed', 'failed', 'dead_letter') DEFAULT 'pending',
			attempts TINYINT UNSIGNED DEFAULT 0,
			max_attempts TINYINT UNSIGNED DEFAULT 3,
			available_at DATETIME NOT NULL,
			started_at DATETIME NULL,
			finished_at DATETIME NULL,
			locked_until DATETIME NULL,
			worker_id VARCHAR(100) NULL,
			last_retry_at DATETIME NULL,
			last_error_code VARCHAR(50) NULL,
			last_error_message TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			UNIQUE KEY uk_job_type_dedupe (job_type, dedupe_key),
			INDEX idx_status_available (status, available_at),
			INDEX idx_action_id (action_id)
		) {$charset_collate};";

		// 7. Audit Event Stream
		$sql[] = "CREATE TABLE {$table_events} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			event_version VARCHAR(20) DEFAULT '1.0',
			event_type VARCHAR(100) NOT NULL,
			request_id VARCHAR(64) NULL,
			article_id BIGINT UNSIGNED NULL,
			source_id BIGINT UNSIGNED NULL,
			actor_type ENUM('system', 'user', 'cron') DEFAULT 'system',
			user_id BIGINT UNSIGNED NULL,
			previous_state VARCHAR(50) NULL,
			new_state VARCHAR(50) NULL,
			details_json LONGTEXT NULL,
			ip_hash CHAR(64) NULL,
			ip_hash_salt_version VARCHAR(20) NULL,
			retention_expires_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			INDEX idx_event_type (event_type),
			INDEX idx_article (article_id),
			INDEX idx_created (created_at)
		) {$charset_collate};";

		// 8. Diagnostic Logs
		$sql[] = "CREATE TABLE {$table_logs} (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			level VARCHAR(20) NOT NULL,
			component VARCHAR(100) NOT NULL,
			correlation_id VARCHAR(64) NOT NULL,
			message TEXT NOT NULL,
			context_json LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			INDEX idx_correlation (correlation_id),
			INDEX idx_level (level),
			INDEX idx_created (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( $sql as $query ) {
			dbDelta( $query );
		}
	}
}
