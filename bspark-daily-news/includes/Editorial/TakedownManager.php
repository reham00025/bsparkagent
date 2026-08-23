<?php

namespace DBS\Editorial;

use DBS\Core\Database;
use DBS\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TakedownManager {

	public static function execute_takedown( int $article_id, string $reason, int $user_id = 0, bool $block_source = false ): array {
		$articles_table = Database::get_table( 'articles' );
		$article = Database::get_row( "SELECT * FROM {$articles_table} WHERE id = %d", array( $article_id ) );

		if ( ! $article ) {
			return array(
				'success' => false,
				'error'   => 'Article not found',
			);
		}

		$now = current_time( 'mysql', 1 );

		// 1. Update article state
		Database::update(
			'articles',
			array(
				'editorial_status' => 'taken_down',
				'rejection_reason' => $reason,
				'updated_at'       => $now,
			),
			array( 'id' => $article_id )
		);

		// 2. Update WordPress post if created
		if ( ! empty( $article->wp_post_id ) ) {
			wp_update_post( array(
				'ID'          => $article->wp_post_id,
				'post_status' => 'trash',
			) );

			update_post_meta( $article->wp_post_id, 'dbs_takedown_reason', sanitize_text_field( $reason ) );
			update_post_meta( $article->wp_post_id, 'dbs_takedown_at', $now );
			update_post_meta( $article->wp_post_id, 'dbs_takedown_actor', $user_id );
		}

		// 3. Optionally block source
		if ( $block_source && ! empty( $article->source_id ) ) {
			Database::update(
				'sources',
				array(
					'status'     => 'blocked',
					'updated_at' => $now,
				),
				array( 'id' => $article->source_id )
			);
		}

		// 4. Record Audit Event & Log
		Database::insert(
			'events',
			array(
				'event_version'  => '1.0',
				'event_type'     => 'article_takedown',
				'article_id'     => $article_id,
				'source_id'      => $article->source_id,
				'actor_type'     => $user_id ? 'user' : 'system',
				'user_id'        => $user_id,
				'previous_state' => $article->editorial_status,
				'new_state'      => 'taken_down',
				'details_json'   => wp_json_encode( array( 'reason' => $reason, 'block_source' => $block_source ) ),
				'created_at'     => $now,
			)
		);

		Logger::log( 'INFO', 'TakedownManager', "Takedown executed for article {$article_id}", array( 'reason' => $reason ) );

		return array(
			'success' => true,
			'article_id' => $article_id,
		);
	}
}
