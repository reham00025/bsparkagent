<?php

namespace DBS\Publishing;

use DBS\Core\Database;
use DBS\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PostPublisher {

	public static function create_draft_post( int $article_id ): array {
		$articles_table    = Database::get_table( 'articles' );
		$enrichments_table = Database::get_table( 'enrichments' );

		$article = Database::get_row( "SELECT * FROM {$articles_table} WHERE id = %d", array( $article_id ) );
		if ( ! $article ) {
			return array( 'success' => false, 'error' => 'Article not found' );
		}

		// Assert approval boundary
		try {
			ApprovalGuard::assert_approved( $article_id, (int) $article->approval_version );
		} catch ( \Exception $e ) {
			Logger::log( 'ERROR', 'PostPublisher', $e->getMessage() );
			return array( 'success' => false, 'error' => $e->getMessage() );
		}

		$enrichment = Database::get_row(
			"SELECT * FROM {$enrichments_table} WHERE article_id = %d ORDER BY id DESC LIMIT 1",
			array( $article_id )
		);

		$data = $enrichment ? json_decode( $enrichment->structured_output_json, true ) : array();

		$headline  = $data['headline'] ?? $article->title_raw;
		$summary   = $data['summary'] ?? $article->excerpt_raw;
		$body_html = $data['body_html'] ?? $article->content_raw;

		$attribution_html = AttributionEngine::generate_attribution_html(
			(int) $article->source_id,
			$article->canonical_url,
			$article->author_raw ?? ''
		);

		$full_post_content = $body_html . "\n\n" . $attribution_html;

		$post_arr = array(
			'post_title'   => sanitize_text_field( $headline ),
			'post_excerpt' => sanitize_textarea_field( $summary ),
			'post_content' => wp_kses_post( $full_post_content ),
			'post_status'  => 'draft', // Strictly draft in MVP!
			'post_type'    => 'post',
			'post_author'  => (int) $article->approved_by,
		);

		if ( ! empty( $article->wp_post_id ) && get_post( $article->wp_post_id ) ) {
			$post_arr['ID'] = $article->wp_post_id;
			$wp_post_id = wp_update_post( $post_arr );
		} else {
			$wp_post_id = wp_insert_post( $post_arr );
		}

		if ( is_wp_error( $wp_post_id ) || ! $wp_post_id ) {
			return array(
				'success' => false,
				'error'   => is_wp_error( $wp_post_id ) ? $wp_post_id->get_error_message() : 'Post creation failed',
			);
		}

		// Update post meta
		update_post_meta( $wp_post_id, '_dbs_article_id', $article_id );
		update_post_meta( $wp_post_id, '_dbs_source_id', $article->source_id );
		update_post_meta( $wp_post_id, '_dbs_canonical_url', esc_url_raw( $article->canonical_url ) );
		update_post_meta( $wp_post_id, '_dbs_approval_version', $article->approval_version );

		// Update article table
		Database::update(
			'articles',
			array(
				'wp_post_id' => $wp_post_id,
				'updated_at' => current_time( 'mysql', 1 ),
			),
			array( 'id' => $article_id )
		);

		return array(
			'success'    => true,
			'wp_post_id' => $wp_post_id,
		);
	}
}
