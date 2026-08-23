<?php

namespace DBS\Publishing;

use DBS\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ApprovalGuard {

	public static function assert_approved( int $article_id, int $expected_approval_version ): object {
		$articles_table = Database::get_table( 'articles' );
		$article = Database::get_row(
			"SELECT * FROM {$articles_table} WHERE id = %d",
			array( $article_id )
		);

		if ( ! $article ) {
			throw new \RuntimeException( "ApprovalGuard Failure: Article {$article_id} does not exist." );
		}

		if ( $article->editorial_status !== 'approved' ) {
			throw new \RuntimeException( "ApprovalGuard Failure: Article {$article_id} has editorial_status '{$article->editorial_status}', required 'approved'." );
		}

		if ( (int) $article->approval_version !== $expected_approval_version ) {
			throw new \RuntimeException( "ApprovalGuard Failure: Article {$article_id} approval version mismatch (found {$article->approval_version}, expected {$expected_approval_version})." );
		}

		if ( empty( $article->approved_by ) ) {
			throw new \RuntimeException( "ApprovalGuard Failure: Article {$article_id} is missing active approved_by user ID." );
		}

		return $article;
	}
}
