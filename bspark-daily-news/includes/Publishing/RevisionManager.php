<?php

namespace DBS\Publishing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RevisionManager {

	public static function record_revision( int $wp_post_id, int $approval_version, string $note = '' ) {
		$revisions = get_post_meta( $wp_post_id, '_dbs_revision_history', true );
		if ( ! is_array( $revisions ) ) {
			$revisions = array();
		}

		$revisions[] = array(
			'approval_version' => $approval_version,
			'timestamp'        => current_time( 'mysql', 1 ),
			'note'             => sanitize_text_field( $note ),
			'user_id'          => get_current_user_id(),
		);

		update_post_meta( $wp_post_id, '_dbs_revision_history', $revisions );
	}
}
