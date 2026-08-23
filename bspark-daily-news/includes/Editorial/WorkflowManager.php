<?php

namespace DBS\Editorial;

use DBS\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WorkflowManager {

	public static function approve_article( int $article_id, int $user_id ): array {
		$articles_table = Database::get_table( 'articles' );
		$article = Database::get_row( "SELECT * FROM {$articles_table} WHERE id = %d", array( $article_id ) );

		if ( ! $article ) {
			return array(
				'success' => false,
				'error'   => 'Article not found',
			);
		}

		$new_approval_version = (int) $article->approval_version + 1;
		$now = current_time( 'mysql', 1 );

		Database::update(
			'articles',
			array(
				'editorial_status' => 'approved',
				'approval_version' => $new_approval_version,
				'approved_by'      => $user_id,
				'approved_at'      => $now,
				'updated_at'       => $now,
			),
			array( 'id' => $article_id )
		);

		Database::insert(
			'events',
			array(
				'event_version'  => '1.0',
				'event_type'     => 'article_approved',
				'article_id'     => $article_id,
				'source_id'      => $article->source_id,
				'actor_type'     => 'user',
				'user_id'        => $user_id,
				'previous_state' => $article->editorial_status,
				'new_state'      => 'approved',
				'details_json'   => wp_json_encode( array( 'approval_version' => $new_approval_version ) ),
				'created_at'     => $now,
			)
		);

		return array(
			'success'          => true,
			'approval_version' => $new_approval_version,
		);
	}

	public static function reject_article( int $article_id, string $reason, int $user_id ): array {
		$articles_table = Database::get_table( 'articles' );
		$article = Database::get_row( "SELECT * FROM {$articles_table} WHERE id = %d", array( $article_id ) );

		if ( ! $article ) {
			return array(
				'success' => false,
				'error'   => 'Article not found',
			);
		}

		$now = current_time( 'mysql', 1 );

		Database::update(
			'articles',
			array(
				'editorial_status' => 'rejected',
				'rejection_reason' => sanitize_text_field( $reason ),
				'updated_at'       => $now,
			),
			array( 'id' => $article_id )
		);

		Database::insert(
			'events',
			array(
				'event_version'  => '1.0',
				'event_type'     => 'article_rejected',
				'article_id'     => $article_id,
				'source_id'      => $article->source_id,
				'actor_type'     => 'user',
				'user_id'        => $user_id,
				'previous_state' => $article->editorial_status,
				'new_state'      => 'rejected',
				'details_json'   => wp_json_encode( array( 'reason' => $reason ) ),
				'created_at'     => $now,
			)
		);

		return array(
			'success' => true,
		);
	}
}
