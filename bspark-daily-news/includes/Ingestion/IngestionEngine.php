<?php

namespace DBS\Ingestion;

use DBS\Core\Database;
use DBS\Core\HttpFetcher;
use DBS\Core\Logger;
use DBS\AI\GeminiClient;
use DBS\AI\EvidenceMatcher;
use DBS\AI\RiskClassifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IngestionEngine {

	public static function process_source( int $source_id ): array {
		$source = SourceManager::get_source( $source_id );
		if ( ! $source || $source->status === 'blocked' ) {
			return array( 'success' => false, 'error' => 'Source unavailable or blocked' );
		}

		// Fetch feed with SSRF protection
		$fetch_res = HttpFetcher::fetch( $source->endpoint, array(
			'etag'          => $source->last_etag,
			'last_modified' => $source->last_modified_header,
			'max_bytes'     => $source->max_bytes_per_response,
		) );

		SourceManager::update_fetch_status(
			$source_id,
			$fetch_res['success'],
			$fetch_res['http_status'],
			$fetch_res['etag'] ?? null,
			$fetch_res['last_modified'] ?? null,
			$fetch_res['error'] ?? null
		);

		if ( ! $fetch_res['success'] || empty( $fetch_res['body'] ) ) {
			return array( 'success' => false, 'error' => $fetch_res['error'] ?? 'HTTP fetch failed' );
		}

		$parsed = RssParser::parse( $fetch_res['body'] );
		if ( ! $parsed['success'] || empty( $parsed['items'] ) ) {
			return array( 'success' => false, 'error' => $parsed['error'] ?? 'No feed items found' );
		}

		$now = current_time( 'mysql', 1 );
		$processed_count = 0;
		$max_items = (int) $source->max_items_per_fetch;

		foreach ( array_slice( $parsed['items'], 0, $max_items ) as $item ) {
			$canonical_url = Normalizer::canonicalize_url( $item['canonical_url'] ?? $item['guid'] );
			$url_hash      = Normalizer::hash_url( $canonical_url );
			$title_raw     = $item['title'];
			$title_hash    = Normalizer::hash_title( $title_raw );
			$content_hash  = Normalizer::hash_content( $item['content'] ?? $item['excerpt'] );

			// Check licensing policy
			$policy_res = FeedPolicyEnforcer::enforce_policy( $source, $item['excerpt'], $item['content'] );
			if ( ! $policy_res['allowed'] ) {
				continue;
			}

			// Check deduplication
			$dedupe = Deduplicator::check_duplicate( $source_id, $item['guid'], $canonical_url, $title_raw, $item['content'] );
			if ( $dedupe['is_duplicate'] ) {
				continue;
			}

			// Store source document archive
			$retention_days = (int) ( $source->retention_days ?? 30 );
			$expires_at     = date( 'Y-m-d H:i:s', strtotime( "+{$retention_days} days" ) );

			$doc_id = Database::insert(
				'source_documents',
				array(
					'source_id'            => $source_id,
					'document_url'         => $canonical_url,
					'url_hash'             => $url_hash,
					'content_hash'         => $content_hash,
					'storage_mode'         => $policy_res['storage_mode'],
					'http_status'          => $fetch_res['http_status'],
					'approved_headers_json'=> wp_json_encode( $fetch_res['headers'] ?? array() ),
					'permitted_content'    => $policy_res['permitted_excerpt'] ?? $policy_res['permitted_content'],
					'content_type'         => $fetch_res['content_type'] ?? 'text/xml',
					'content_length'       => strlen( $fetch_res['body'] ),
					'fetch_duration_ms'    => $fetch_res['duration_ms'] ?? 0,
					'redirect_count'       => $fetch_res['redirect_count'] ?? 0,
					'etag'                 => $fetch_res['etag'] ?? null,
					'last_modified'        => $fetch_res['last_modified'] ?? null,
					'parser_version'       => '1.0.0',
					'fetched_at'           => $now,
					'retention_expires_at' => $expires_at,
				)
			);

			// Insert normalized article record
			$article_id = Database::insert(
				'articles',
				array(
					'source_id'             => $source_id,
					'source_document_id'    => $doc_id,
					'external_guid'         => $item['guid'],
					'canonical_url'         => $canonical_url,
					'url_hash'              => $url_hash,
					'title_raw'             => $title_raw,
					'title_normalized_hash' => $title_hash,
					'excerpt_raw'           => $policy_res['permitted_excerpt'],
					'content_raw'           => $policy_res['permitted_content'],
					'author_raw'            => $item['author'],
					'published_at_source'   => $item['published_at'],
					'content_fingerprint'   => $content_hash,
					'story_cluster_key'     => $dedupe['cluster_key'],
					'pipeline_status'       => 'ingested',
					'editorial_status'      => 'needs_review',
					'created_at'            => $now,
					'updated_at'            => $now,
				)
			);

			if ( ! $article_id ) {
				continue;
			}

			// Perform AI enrichment if permitted content is available
			$permitted_text = $policy_res['permitted_excerpt'] ?? $policy_res['permitted_content'];
			if ( ! empty( $permitted_text ) ) {
				self::enrich_article( $article_id, $doc_id, $title_raw, $permitted_text, $canonical_url );
			}

			$processed_count++;
		}

		return array(
			'success'         => true,
			'processed_count' => $processed_count,
		);
	}

	public static function enrich_article( int $article_id, ?int $doc_id, string $title, string $permitted_text, string $canonical_url ) {
		$ai_res = GeminiClient::generate_structured_draft( $title, $permitted_text, $canonical_url );
		$now = current_time( 'mysql', 1 );

		if ( ! $ai_res['success'] ) {
			Database::update(
				'articles',
				array( 'pipeline_status' => 'failed', 'updated_at' => $now ),
				array( 'id' => $article_id )
			);
			Logger::log( 'ERROR', 'IngestionEngine', "AI enrichment failed for article {$article_id}: " . ( $ai_res['error'] ?? 'Unknown error' ) );
			return false;
		}

		$draft = $ai_res['data'];
		$input_hash  = hash( 'sha256', $permitted_text );
		$output_hash = hash( 'sha256', $ai_res['raw_output_json'] );

		$enrichment_id = Database::insert(
			'enrichments',
			array(
				'article_id'                 => $article_id,
				'request_id'                 => wp_generate_uuid4(),
				'model_name'                 => $ai_res['model'] ?? 'gemini-1.5-flash',
				'prompt_version'             => '1.0',
				'schema_version'             => '1.0',
				'input_hash'                 => $input_hash,
				'output_hash'                => $output_hash,
				'structured_output_json'     => $ai_res['raw_output_json'],
				'generation_config_json'     => wp_json_encode( array( 'temperature' => 0.2 ) ),
				'token_usage_json'           => wp_json_encode( $ai_res['token_usage'] ?? array() ),
				'latency_ms'                 => $ai_res['latency_ms'] ?? 0,
				'provider_status'            => 'success',
				'semantic_validation_status' => 'valid',
				'requires_editor_review'     => 1,
				'created_by'                 => 'system',
				'created_at'                 => $now,
			)
		);

		// Process and match extracted claims
		if ( ! empty( $draft['claims'] ) && is_array( $draft['claims'] ) ) {
			foreach ( $draft['claims'] as $c ) {
				$claim_text = $c['claim_text'];
				$evidence   = $c['evidence_excerpt'];

				$match_res = EvidenceMatcher::verify_claim( $evidence, $permitted_text );
				$risk_res  = RiskClassifier::classify_claim( $claim_text );

				Database::insert(
					'claims',
					array(
						'article_id'                  => $article_id,
						'enrichment_id'               => $enrichment_id,
						'source_document_id'         => $doc_id,
						'claim_id'                    => $c['claim_id'],
						'claim_text'                  => $claim_text,
						'claim_hash'                  => hash( 'sha256', $claim_text ),
						'evidence_excerpt'            => $evidence,
						'evidence_excerpt_hash'       => hash( 'sha256', $evidence ),
						'evidence_start_offset'       => $match_res['start_offset'],
						'evidence_end_offset'         => $match_res['end_offset'],
						'evidence_match_score'        => $match_res['match_score'],
						'source_url'                  => $canonical_url,
						'source_fetched_at'           => $now,
						'evidence_match_status'       => $match_res['match_status'],
						'verification_status'         => $match_res['verification_status'],
						'risk_flags_json'             => wp_json_encode( $risk_res['flags'] ),
						'requires_human_confirmation' => ( $match_res['requires_editor'] || $risk_res['requires_editor'] ) ? 1 : 0,
						'created_at'                  => $now,
					)
				);
			}
		}

		Database::update(
			'articles',
			array(
				'pipeline_status'  => 'enriched',
				'editorial_status' => 'needs_review',
				'updated_at'       => $now,
			),
			array( 'id' => $article_id )
		);

		return true;
	}
}
