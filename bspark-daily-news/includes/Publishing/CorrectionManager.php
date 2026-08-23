<?php

namespace DBS\Publishing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CorrectionManager {

	public static function apply_correction( int $wp_post_id, string $correction_text ) {
		$post = get_post( $wp_post_id );
		if ( ! $post ) {
			return false;
		}

		$now = current_time( 'mysql', 1 );
		update_post_meta( $wp_post_id, '_dbs_date_modified', $now );
		update_post_meta( $wp_post_id, '_dbs_correction_notice', sanitize_textarea_field( $correction_text ) );

		$notice_html = '<div class="dbs-correction-notice"><p><strong>Correction Notice (' . esc_html( $now ) . '):</strong> ' . esc_html( $correction_text ) . '</p></div>';

		wp_update_post( array(
			'ID'           => $wp_post_id,
			'post_content' => $notice_html . "\n\n" . $post->post_content,
		) );

		return true;
	}
}
